<?php

namespace App\Domain\Collaboration;

use App\Models\Offer;
use Illuminate\Support\Collection;

/**
 * Whether a creator may ask for an invitation once more, by how it went before
 * (user decision 2026-12-30): expired or cancelled in time counts for nothing;
 * after a no, a late cancellation or a no-show the brand always decides, and is
 * told; after a second no it is over. Who has been there comes back only if the
 * brand allows it, and on another date.
 */
final class AskingAgain
{
    /** Nothing in the way: the first time, or as if it were. */
    public const FRESH = 'fresh';

    /** Been there; another date, if the brand lets creators come back. */
    public const REPEAT = 'repeat';

    /** The brand decides, never at once. */
    public const BY_REQUEST = 'by_request';

    public const OVER = 'over';

    /** One is still open. */
    public const OPEN = 'open';

    /**
     * @param  Collection<int, Collaboration>  $before  this creator's bookings of this invitation
     * @return self::FRESH|self::REPEAT|self::BY_REQUEST|self::OVER|self::OPEN
     */
    public static function verdict(Offer $offer, Collection $before): string
    {
        if ($before->contains(fn (Collaboration $c) => $c->status->isActive())) {
            return self::OPEN;
        }
        if ($before->filter(self::brandDeclined(...))->count() >= 2) {
            return self::OVER;
        }
        if ($before->contains(fn (Collaboration $c) => in_array($c->status, [Status::Completed, Status::NotDelivered], true))) {
            return $offer->repeat_allowed && ! $offer->isGift() ? self::REPEAT : self::OVER;
        }

        return self::note($before) === null ? self::FRESH : self::BY_REQUEST;
    }

    /**
     * Whether there is something for them to ask for: whoever comes back needs another date than last time.
     *
     * @param  Collection<int, Collaboration>  $before
     */
    public static function mayAsk(Offer $offer, Collection $before): bool
    {
        $last = $before->sortByDesc('id')->first();

        return match (self::verdict($offer, $before)) {
            self::OPEN, self::OVER => false,
            self::REPEAT => $offer->bookingSlots->contains(fn ($s) => (int) $s->id !== (int) $last?->offer_slot_id),
            default => true,
        };
    }

    /**
     * What the brand should know when they ask again: the last thing that went wrong.
     *
     * @param  Collection<int, Collaboration>  $before
     * @return 'declined'|'late_cancel'|'no_show'|null
     */
    public static function note(Collection $before): ?string
    {
        foreach ($before->sortByDesc('id') as $c) {
            $said = match (true) {
                $c->status === Status::NoShow => 'no_show',
                $c->status === Status::Cancelled && $c->late_cancel && $c->cancelled_by === 'influencer' => 'late_cancel',
                self::brandDeclined($c) => 'declined',
                default => null,
            };
            if ($said !== null) {
                return $said;
            }
        }

        return null;
    }

    /** A creator's request the brand said no to; a creator's own no is not held against them. */
    private static function brandDeclined(Collaboration $c): bool
    {
        return $c->status === Status::Declined && $c->initiated_by === 'influencer';
    }
}
