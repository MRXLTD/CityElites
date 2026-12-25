<?php

namespace App\Domain\Collaboration;

use App\Models\Offer;

/**
 * What brand and creator agreed on. A booking keeps its own copy from the
 * moment it is asked for; when the brand edits the invitation later, each booked
 * creator accepts the new terms or keeps these (user decision 2026-12-25).
 *
 * @phpstan-type Agreed array{title: string, description: string|null, brief: string|null, collaboration_type: string|null, rewards: list<array{type: string, details: string}>, guests_allowed: int, deliver_days: int, content_reuse: string}
 */
final class Terms
{
    /** Days after the visit a brand may give for the content. */
    public const DELIVER_DAYS = [3, 7, 14, 30];

    /** What the brand may do with the content afterwards. */
    public const REUSE = ['none', 'own', 'ads'];

    /** What a brand changes only with the consent of those already booked. */
    public const NEED_CONSENT = ['brief', 'rewards', 'guests_allowed', 'content_reuse'];

    /** @return Agreed */
    public static function of(Offer $offer): array
    {
        return [
            'title' => (string) $offer->displayName(),
            'description' => $offer->campaign?->description,
            'brief' => $offer->brand_brief,
            'collaboration_type' => $offer->collaboration_type,
            'rewards' => array_values($offer->rewardList()),
            'guests_allowed' => (int) $offer->guests_allowed,
            'deliver_days' => (int) ($offer->deliver_days ?: 14),
            'content_reuse' => (string) ($offer->content_reuse ?: 'none'),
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
        return array_values(array_filter(self::NEED_CONSENT, fn (string $key) => ($old[$key] ?? null) != ($new[$key] ?? null)));
    }
}
