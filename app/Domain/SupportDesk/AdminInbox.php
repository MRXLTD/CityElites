<?php

namespace App\Domain\SupportDesk;

use App\Models\ContactMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The admin's one inbox (user decision 2026-12-25): members' Support requests
 * and what comes through the website's contact form, the latest first.
 */
final class AdminInbox
{
    public const FILTERS = ['waiting' => 'Waiting for us', 'open' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

    public const FROM = ['member' => 'Member', 'website' => 'Website'];

    /** How many wait for an answer: the number in the menu. */
    public static function waiting(): int
    {
        return SupportTicket::query()->whereNull('closed_at')->awaitingStaff()->count()
            + ContactMessage::query()->whereNull('closed_at')->count();
    }

    /** @return array<string, int> */
    public static function counts(?string $from, ?string $topic = null): array
    {
        $row = self::items($from, '', $topic)->selectRaw('count(*) as "all", count(*) filter (where waiting) as waiting, count(*) filter (where not closed) as open, count(*) filter (where closed) as closed')->first();

        return ['waiting' => (int) $row->waiting, 'open' => (int) $row->open, 'closed' => (int) $row->closed, 'all' => (int) $row->all];
    }

    /** @return LengthAwarePaginator<int, object{kind: string, item: SupportTicket|ContactMessage, waiting: bool, closed: bool}> */
    public static function page(string $filter, ?string $from, string $search, ?string $topic = null): LengthAwarePaginator
    {
        $page = self::items($from, $search, $topic)
            ->when($filter === 'waiting', fn (Builder $q) => $q->where('waiting', true))
            ->when($filter === 'open', fn (Builder $q) => $q->where('closed', false))
            ->when($filter === 'closed', fn (Builder $q) => $q->where('closed', true))
            ->orderByDesc('at')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        $ids = $page->getCollection()->groupBy('kind')->map(fn ($rows) => $rows->pluck('id'));
        $items = [
            'member' => SupportTicket::query()->with('user')->findMany($ids['member'] ?? [])->keyBy('id'),
            'website' => ContactMessage::query()->findMany($ids['website'] ?? [])->keyBy('id'),
        ];

        return $page->through(fn (object $row) => (object) [
            'kind' => (string) $row->kind, 'item' => $items[$row->kind][$row->id], 'waiting' => (bool) $row->waiting, 'closed' => (bool) $row->closed,
        ]);
    }

    /** Only members choose a topic: with one, the website's messages are left out. */
    private static function items(?string $from, string $search, ?string $topic): Builder
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $members = SupportTicket::query()->toBase()
            ->selectRaw("'member' as kind, support_tickets.id, COALESCE(last_message_at, created_at) as at, closed_at IS NOT NULL as closed")
            ->selectRaw('closed_at IS NULL AND support_tickets.id IN ('.SupportTicket::query()->awaitingStaff()->select('support_tickets.id')->toBase()->toSql().') as waiting')
            ->when($topic !== null, fn (Builder $q) => $q->where('topic', $topic))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('code', strtoupper($search))->orWhere('subject', 'ilike', $like)
                ->orWhereIn('user_id', DB::table('users')->select('id')->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('code', strtoupper($search)))));
        $website = ContactMessage::query()->toBase()
            ->selectRaw("'website' as kind, id, created_at as at, closed_at IS NOT NULL as closed, closed_at IS NULL as waiting")
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)
                ->orWhere('company', 'ilike', $like)->orWhere('message', 'ilike', $like)));

        return DB::query()->fromSub(match ($topic !== null ? 'member' : $from) {
            'member' => $members,
            'website' => $website,
            default => $members->unionAll($website),
        }, 'inbox');
    }
}
