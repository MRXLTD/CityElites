<?php

namespace App\Domain\Trust;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Status;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Blocking (user decision 2026-12-25) hides two members from each other, both
 * ways: no profile, invitation, request or message between them any more, and
 * their conversations leave the Inbox. Nobody is told. What they did together
 * stays in their past bookings. Every list of members or invitations leaves
 * out `around()`.
 */
final class Blocks
{
    public function __construct(private readonly CollaborationMachine $machine) {}

    public static function between(?int $a, ?int $b): bool
    {
        return $a !== null && $b !== null && Block::query()
            ->where(fn ($q) => $q->where(['user_id' => $a, 'blocked_user_id' => $b]))
            ->orWhere(fn ($q) => $q->where(['user_id' => $b, 'blocked_user_id' => $a]))->exists();
    }

    /** The user ids this member neither sees nor is seen by, as a subquery for `whereNotIn`. */
    public static function around(?int $userId): Builder
    {
        return DB::table('blocks')->selectRaw('CASE WHEN user_id = ? THEN blocked_user_id ELSE user_id END AS blocked_user_id', [$userId ?? 0])
            ->where(fn (Builder $q) => $q->where('user_id', $userId ?? 0)->orWhere('blocked_user_id', $userId ?? 0));
    }

    /** Undecided requests between them end; an upcoming booking has to be called off first. */
    public function add(User $user, User $other): void
    {
        $upcoming = $this->together($user, $other, [Status::Confirmed])->first();
        if ($upcoming) {
            throw CollaborationException::upcomingBooking((string) $upcoming->code);
        }
        foreach ($this->together($user, $other, [Status::Requested, Status::Waitlisted]) as $c) {
            $c->receiverUserId() === $user->id ? $this->machine->decline($c, $user) : $this->machine->cancel($c, $user);
        }
        Block::query()->firstOrCreate(['user_id' => $user->id, 'blocked_user_id' => $other->id]);
    }

    public function remove(User $user, User $other): void
    {
        Block::query()->where(['user_id' => $user->id, 'blocked_user_id' => $other->id])->delete();
    }

    /**
     * @param  list<Status>  $statuses
     * @return \Illuminate\Support\Collection<int, Collaboration>
     */
    private function together(User $a, User $b, array $statuses): \Illuminate\Support\Collection
    {
        [$brand, $creator] = $a->account_type === 'brand' ? [$a, $b] : [$b, $a];

        return Collaboration::query()
            ->where('brand_profile_id', $brand->brandProfile?->id ?? 0)->where('influencer_profile_id', $creator->influencerProfile?->id ?? 0)
            ->whereIn('status', array_map(fn (Status $s) => $s->value, $statuses))->orderBy('id')->get();
    }
}
