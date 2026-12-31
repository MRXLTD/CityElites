<?php

namespace App\Domain\Collaboration;

enum Status: string
{
    case Requested = 'requested';
    case Waitlisted = 'waitlisted';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Declined = 'declined';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    /** The brand closed a visit whose content never came. */
    case NotDelivered = 'not_delivered';
    case Disputed = 'disputed';

    /** The words the app uses for this state (i18n `bookings.status`); admin shows the same. */
    public function label(): string
    {
        return match ($this) {
            self::CheckedIn => w('Checked in'),
            self::NoShow => w('No-show'),
            self::NotDelivered => w('Not delivered'),
            self::Disputed => w('In review'),
            self::Requested => w('Requested'),
            self::Waitlisted => w('Waitlisted'),
            self::Confirmed => w('Confirmed'),
            self::Delivered => w('Delivered'),
            self::Completed => w('Completed'),
            self::Declined => w('Declined'),
            self::Cancelled => w('Cancelled'),
            self::Expired => w('Expired'),
        };
    }

    /** States that count against a slot's capacity. */
    public function holdsCapacity(): bool
    {
        return in_array($this, [self::Confirmed, self::CheckedIn, self::Delivered, self::Completed, self::Disputed], true);
    }

    /** States where the deal is still alive (mirrors the partial unique index). */
    public function isActive(): bool
    {
        return in_array($this, [self::Requested, self::Waitlisted, self::Confirmed, self::CheckedIn, self::Delivered, self::Disputed], true);
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return array_values(array_map(fn (self $s) => $s->value, array_filter(self::cases(), fn (self $s) => $s->isActive())));
    }

    /** @return list<string> */
    public static function holdingValues(): array
    {
        return array_values(array_map(fn (self $s) => $s->value, array_filter(self::cases(), fn (self $s) => $s->holdsCapacity())));
    }
}
