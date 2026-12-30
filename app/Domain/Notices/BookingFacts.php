<?php

namespace App\Domain\Notices;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\OfferSlot;

/** A booking in four lines, for an email: what, with whom, when and where. */
final class BookingFacts
{
    /** @return array<string, string> label => value */
    public static function of(Collaboration $c, string $side): array
    {
        $c->loadMissing('offer', 'slot', 'location', 'brand', 'influencer.user');
        $creator = $c->influencer?->known_as ?: $c->influencer?->user?->name;

        return array_filter([
            'Invitation' => (string) ($c->agreed()['title'] ?? $c->offer?->displayName()),
            $side === 'brand' ? 'Creator' : 'Brand' => (string) ($side === 'brand' ? $creator : $c->brand?->business_name),
            'When' => $c->slot && ! $c->is_gift ? self::when($c->slot, $c->timezone()) : '',
            'Where' => (string) $c->location?->label(),
        ], fn (string $value) => $value !== '');
    }

    /** In the time of the place: "25.12.2026, 19:00". */
    public static function when(OfferSlot $slot, string $timezone): string
    {
        return $slot->any_time
            ? $slot->starts_at->format('d.m.Y').', '.$slot->anyTimeWords()
            : $slot->starts_at->copy()->setTimezone($timezone)->format('d.m.Y, H:i');
    }
}
