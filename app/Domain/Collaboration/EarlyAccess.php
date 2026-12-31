<?php

namespace App\Domain\Collaboration;

use App\Models\Offer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Higher statuses see a new invitation first (user decision 2026-12-25): City
 * Elite 24 hours before everyone else, Club 12, Insider 6. The hours are club
 * rules in the admin. A date that is close ends the head start: with less than
 * two days left an invitation is open to everyone.
 */
final class EarlyAccess
{
    public const CLOSE_HOURS = 48;

    /** How many hours before everyone else a status sees it. A higher status never has less than a lower one. */
    public static function hours(string $status): int
    {
        $hours = 0;
        foreach (Reputation::STATUSES as $s) {
            $hours = max($hours, (int) config("collaboration.early_access.{$s}", 0));
            if ($s === $status) {
                break;
            }
        }

        return $hours;
    }

    /** @return list<array{status: string, label: string, hours: int}> the statuses with a head start */
    public static function ladder(): array
    {
        return array_values(array_filter(array_map(
            fn (string $s) => ['status' => $s, 'label' => w(Reputation::LABELS[$s]), 'hours' => self::hours($s)],
            array_slice(Reputation::STATUSES, 1),
        ), fn (array $row) => $row['hours'] > 0));
    }

    /** How many hours after it was published a status sees it. */
    public static function wait(string $status): int
    {
        return self::hours(Reputation::STATUSES[array_key_last(Reputation::STATUSES)]) - self::hours($status);
    }

    /** When it opens to a status: null once it has. (`bookingSlots` holds the open dates.) */
    public static function opensAt(Offer $offer, string $status): ?CarbonInterface
    {
        $at = $offer->created_at?->copy()->addHours(self::wait($status));
        if ($at === null || $at->lte(now())) {
            return null;
        }
        $first = $offer->bookingSlots->filter(fn (OfferSlot $s) => ! $s->is_blackout && $s->starts_at->isFuture())->min('starts_at');
        $close = $first?->copy()->subHours(self::CLOSE_HOURS);
        if ($close !== null && $close->lt($at)) {
            $at = $close;
        }

        return $at->lte(now()) ? null : $at;
    }

    /** Those already open to a status. Guests and brands see what is open to everyone. @param Builder<Offer> $offers */
    public static function scope(Builder $offers, string $status = 'member'): Builder
    {
        $wait = self::wait($status);
        if ($wait <= 0) {
            return $offers;
        }

        return $offers->where(fn (Builder $q) => $q->where('offers.created_at', '<=', now()->subHours($wait))
            ->orWhereHas('bookingSlots', fn (Builder $s) => $s->where('is_blackout', false)->where('starts_at', '>', now())->where('starts_at', '<', now()->addHours(self::CLOSE_HOURS))));
    }
}
