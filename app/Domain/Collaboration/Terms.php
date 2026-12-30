<?php

namespace App\Domain\Collaboration;

use App\Models\Offer;

/**
 * What brand and creator agreed on. A booking keeps its own copy from the
 * moment it is asked for; when the brand edits the invitation later, each booked
 * creator accepts the new terms or keeps these (user decision 2026-12-25).
 *
 * @phpstan-type Agreed array{title: string, description: string|null, brief: string|null, collaboration_type: string|null, rewards: list<array{type: string, details: string}>, guests_allowed: int, deliver_days: int, content: list<array{platform: string|null, format: string, count: int}>, languages: list<string>, gift_by: string|null, gift_details: string|null}
 */
final class Terms
{
    /** Days after the visit for the content: 7 and 14 are offered, any number between these is possible ... */
    public const DELIVER_DAYS_MIN = 3;

    public const DELIVER_DAYS_MAX = 90;

    public const DELIVER_DAYS = 7;

    /** ... and this says there is no deadline (user decision 2026-12-30): after 30 days the brand is asked what to do. */
    public const FLEXIBLE = 0;

    public const FLEXIBLE_DAYS = 30;

    /** What a brand changes only with the consent of those already booked. */
    public const NEED_CONSENT = ['brief', 'rewards', 'content', 'languages', 'guests_allowed', 'deliver_days'];

    /** @return Agreed */
    public static function of(Offer $offer): array
    {
        return [
            'title' => (string) $offer->displayName(),
            'description' => $offer->description,
            'brief' => $offer->brand_brief,
            'collaboration_type' => $offer->collaboration_type,
            'rewards' => array_values($offer->rewardList()),
            'guests_allowed' => (int) $offer->guests_allowed,
            'deliver_days' => (int) $offer->deliver_days,
            'content' => Content::from($offer->content),
            'languages' => array_values($offer->languages ?? []),
            'gift_by' => $offer->isGift() ? $offer->gift_by : null,
            'gift_details' => $offer->isGift() ? $offer->gift_details : null,
        ];
    }

    /**
     * What differs, of the things that need consent.
     *
     * @param  Agreed  $old
     * @param  Agreed  $new
     * @return list<string>
     */
    public static function changed(array $old, array $new): array
    {
        return array_values(array_filter(self::NEED_CONSENT, fn (string $key) => ($old[$key] ?? self::MISSING[$key] ?? null) != ($new[$key] ?? null)));
    }

    /** What a booking from before 0.20 says by not saying it. */
    private const MISSING = ['content' => [], 'languages' => []];

    /** How long the creator has after the visit. @param Agreed $terms */
    public static function daysFor(array $terms): int
    {
        return (int) ($terms['deliver_days'] ?? 14) ?: self::FLEXIBLE_DAYS;
    }

    /** @param Agreed $terms */
    public static function isFlexible(array $terms): bool
    {
        return (int) ($terms['deliver_days'] ?? 14) === self::FLEXIBLE;
    }
}
