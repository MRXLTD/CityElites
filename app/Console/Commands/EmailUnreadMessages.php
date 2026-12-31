<?php

namespace App\Console\Commands;

use App\Domain\Notices\NoticeKind;
use App\Domain\Notices\Outbox;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Mail\UnreadMessagesMail;
use App\Models\User;
use App\Domain\Words\Words;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One email about messages nobody has read for an hour (user decision
 * 2026-12-25). Everything unread goes into it, and no other follows until
 * they have read the conversation.
 */
class EmailUnreadMessages extends Command
{
    protected $signature = 'messages:email-unread';

    protected $description = 'Email members about messages they have not read for an hour, once.';

    public function handle(): int
    {
        // Per conversation and reader: unread messages, none of which an email told them about.
        $rows = DB::select(
            <<<'SQL'
            SELECT m.collaboration_id, p.user_id, count(*) AS n, max(m.id) AS last_id, min(m.created_at) AS since
            FROM collab_messages m
            JOIN collaborations c ON c.id = m.collaboration_id
            JOIN influencer_profiles i ON i.id = c.influencer_profile_id
            JOIN brand_profiles b ON b.id = c.brand_profile_id
            CROSS JOIN LATERAL (VALUES (i.user_id, b.user_id), (b.user_id, i.user_id)) AS p(user_id, other_id)
            LEFT JOIN collab_reads r ON r.collaboration_id = m.collaboration_id AND r.user_id = p.user_id
            WHERE m.sender_user_id = p.other_id AND m.deleted_at IS NULL AND m.removed_by_admin_at IS NULL
              AND m.created_at >= ?
              AND m.id > COALESCE(r.last_read_message_id, 0)
              AND COALESCE(r.emailed_message_id, 0) <= COALESCE(r.last_read_message_id, 0)
            GROUP BY m.collaboration_id, p.user_id
            SQL,
            [now()->subHours((int) config('notices.unread_up_to_hours'))],
        );

        $sent = 0;
        foreach (collect($rows)->groupBy('user_id') as $userId => $unread) {
            // The oldest decides when; then the others come along in the same email.
            if ($unread->min('since') > now()->subMinutes((int) config('notices.unread_after_minutes'))->toDateTimeString()) {
                continue;
            }
            $user = User::query()->find($userId);
            if (! $user) {
                continue;
            }
            foreach ($unread as $row) {
                DB::statement(
                    'INSERT INTO collab_reads (collaboration_id, user_id, last_read_message_id, emailed_message_id, updated_at) VALUES (?, ?, 0, ?, now())
                     ON CONFLICT (collaboration_id, user_id) DO UPDATE SET emailed_message_id = EXCLUDED.emailed_message_id',
                    [$row->collaboration_id, $userId, $row->last_id],
                );
            }
            foreach ($this->readers($user, $unread) as [$person, $theirs]) {
                if (NoticeKind::wants($person, 'messages', 'email')) {
                    $brand = Acting::hasSeveral($person) ? (string) $user->displayName() : null;
                    Outbox::send($person, new UnreadMessagesMail($person, Words::to($person, fn () => $this->conversations($user, $theirs->sortByDesc('last_id')->all())), $brand));
                    $sent++;
                }
            }
        }
        $this->info("Unread messages: {$sent} email(s).");

        return self::SUCCESS;
    }

    /**
     * A creator reads for themselves; in a brand's team everyone hears about the places they work at.
     *
     * @param  Collection<int, object>  $unread
     * @return list<array{User, Collection<int, object>}>
     */
    private function readers(User $user, Collection $unread): array
    {
        $brand = $user->account_type === 'brand' ? $user->brandProfile : null;
        if ($brand === null) {
            return [[$user, $unread]];
        }
        if ($user->paused_at !== null || $user->isSuspended()) {
            return [];
        }
        $places = DB::table('collaborations')->whereIn('id', $unread->pluck('collaboration_id'))->pluck('brand_location_id', 'id');
        $readers = [];
        foreach ($unread as $row) {
            $place = $places[$row->collaboration_id] ?? null;
            foreach (Team::audience($brand, $place === null ? null : (int) $place) as $person) {
                $readers[$person->id] ??= [$person, collect()];
                $readers[$person->id][1]->push($row);
            }
        }

        return array_values($readers);
    }

    /**
     * @param  array<int, object>  $unread
     * @return list<array{name: string, code: string, title: string, count: int, preview: string}>
     */
    private function conversations(User $user, array $unread): array
    {
        $about = \App\Domain\Collaboration\Collaboration::query()->whereKey(array_column($unread, 'collaboration_id'))->with('offer', 'brand.user', 'influencer.user')->get()->keyBy('id');
        $last = \App\Domain\Messaging\CollabMessage::query()->whereKey(array_column($unread, 'last_id'))->get()->keyBy('id');

        return array_values(array_map(function (object $row) use ($user, $about, $last) {
            $c = $about[$row->collaboration_id];
            $other = $user->account_type === 'brand' ? $c->influencer->user : $c->brand->user;

            return [
                'name' => (string) $other->displayName(),
                'code' => (string) $c->code,
                'title' => (string) ($c->agreed()['title'] ?? ''),
                'count' => (int) $row->n,
                'preview' => \App\Domain\Messaging\ThreadService::preview($last[$row->last_id]),
            ];
        }, $unread));
    }
}
