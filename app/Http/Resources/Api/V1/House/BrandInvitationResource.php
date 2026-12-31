<?php

namespace App\Http\Resources\Api\V1\House;

use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\Reputation;
use App\Domain\Identity\Languages;
use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An invitation as its brand sees it, with bookings counts and slot occupancy.
 *
 * @mixin Offer
 */
class BrandInvitationResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Offer $offer */
        $offer = $this->resource;
        $counts = collect(request()->attributes->get('offer_counts', collect()))->get($offer->id, []);

        $reach = request()->attributes->get('offer_reach', [])[$offer->id] ?? null;
        $results = request()->attributes->get('offer_results', [])[$offer->id] ?? null;

        return [
            'id' => (int) $offer->id,
            'code' => (string) $offer->code,
            'title' => (string) $offer->displayName(),
            'status' => (string) $offer->status,
            'description' => (string) $offer->description,
            'brief' => (string) $offer->brand_brief,
            'collaboration_type' => (string) $offer->collaboration_type,
            'cover_url' => $offer->featureImageUrl(),
            /** The cover first, then up to four more; send the keys back to PUT .../images to reorder or remove. */
            'images' => collect($offer->imagePaths())->map(fn ($p) => ['key' => (string) Offer::imageKey((string) $p), 'url' => (string) Offer::imageUrl((string) $p)])->values()->all(),
            /** What the creator receives, in the brand's order: experience, product, gift_card or custom, each with the brand's words. */
            'rewards' => collect($offer->rewardList())->map(fn ($r) => ['type' => (string) $r['type'], 'details' => (string) $r['details']])->all(),
            /** @var list<string> */
            'platforms' => $offer->platforms->pluck('platform')->map(fn ($p) => (string) $p)->values()->all(),
            /**
             * What the creator makes, piece by piece (null: an invitation from before 0.20.0, where the brief says it), and in short: "1 Reel, 3 Stories".
             *
             * @var list<array{kind: string, platform: string|null, platform_label: string|null, format: string, count: int, label: string}>|null
             */
            'content' => $offer->content === null ? null : Content::shown($offer->content),
            'content_summary' => Content::summary($offer->content),
            /**
             * What the content may be in; empty: any language.
             *
             * @var list<array{code: string, name: string}>
             */
            'languages' => Languages::shown($offer->languages),
            /** A gift: how it reaches the creator, whether the first to ask gets it, and what only its owner sees. */
            'gift' => $offer->isGift() ? ['by' => (string) $offer->gift_by, 'label' => w(Offer::GIFT_BY[$offer->gift_by] ?? ''), 'first_come' => (bool) $offer->gift_first_come, 'details' => $offer->gift_details === null ? null : (string) $offer->gift_details] : null,
            'niches' => $offer->niches->map(fn ($n) => (string) $n->contentNiche?->label())->filter()->values()->all(),
            'niche_ids' => $offer->niches->pluck('content_niche_id')->map(fn ($i) => (int) $i)->values()->all(),
            'allow_ineligible_to_apply' => (bool) $offer->allow_ineligible_to_apply,
            'guests_allowed' => (int) $offer->guests_allowed,
            'deliver_days' => (int) $offer->deliver_days,
            /** For iPhone builds before 0.20.0, which cannot read the answer without it. */
            'content_reuse' => 'none',
            'repeat_allowed' => (bool) $offer->repeat_allowed,
            /** Only this status and above can ask (null: everyone), and "Club and up" for it. */
            'min_status' => $offer->min_status === null ? null : (string) $offer->min_status,
            'min_status_label' => $offer->min_status === null ? null : Reputation::andUp((string) $offer->min_status),
            'location_mode' => (string) $offer->location_mode,
            /** Where it can take place: the brand's locations this invitation uses. */
            /** Nobody goes anywhere: `locations` are the cities you work in. */
            'remote' => (bool) $offer->isRemote(),
            'locations' => $offer->eligibleLocations()->map(fn ($l) => ['id' => (int) $l->id, 'label' => $l->label(), 'address' => (string) $l->formatted_address, 'city' => $l->city === null ? null : (string) $l->city, /** An address for this invitation alone. */ 'own' => (bool) $l->one_off])->values()->all(),
            'window_start' => $offer->visit_window_start?->toDateString(),
            'window_end' => $offer->visit_window_end?->toDateString(),
            'is_live' => (bool) ($offer->isBookable() && $offer->status === 'active'),
            'slots' => $offer->bookingSlots->map(fn ($s) => [
                'id' => (int) $s->id,
                'starts_at' => (string) $s->starts_at->toIso8601String(),
                'any_time' => (bool) $s->any_time,
                /** Any time between these hours, on the clock of the place (null: the whole day). */
                'any_from' => $s->any_from === null ? null : (string) $s->any_from,
                'any_until' => $s->any_until === null ? null : (string) $s->any_until,
                'capacity' => (int) $s->capacity,
                'held' => (int) ($s->held_count ?? 0),
                'pending' => (int) ($s->pending_count ?? 0),
                'party_size_max' => (int) $s->party_size_max,
                'instant_book' => (bool) $s->instant_book,
                /** With instant_book: only for this status and above (null: everyone eligible). */
                'instant_status' => $s->instant_min_tier === null ? null : (string) $s->instant_min_tier,
                /** Takes no new requests; its bookings stay. */
                'closed' => (bool) $s->is_blackout,
            ])->values()->all(),
            'counts' => [
                'requests' => (int) (($counts['requested'] ?? 0) + ($counts['waitlisted'] ?? 0)),
                'upcoming' => (int) ($counts['confirmed'] ?? 0),
                'completed' => (int) ($counts['completed'] ?? 0),
                /** Creators who are asked when the terms change: booked, or with content to deliver. */
                'asked' => (int) (($counts['confirmed'] ?? 0) + ($counts['checked_in'] ?? 0)),
                /** Everybody who has or had a place. */
                'booked' => (int) (($counts['confirmed'] ?? 0) + ($counts['checked_in'] ?? 0) + ($counts['delivered'] ?? 0) + ($counts['completed'] ?? 0)),
            ],
            /** On its own page: how many members fit it now, and how many creators have opened it. */
            'reach' => $reach === null ? null : ['eligible' => (int) $reach['eligible'], 'seen' => (int) $reach['seen']],
            /** On its own page, null while the brand's plan leaves it out: creators who opened it, requests ever sent, visits that took place (for a gift, those received), and the audience of the creators who came. */
            'results' => $results === null ? null : ['seen' => (int) $results['seen'], 'requests' => (int) $results['requests'], 'visits' => (int) $results['visits'], 'audience' => (int) $results['audience']],
        ];
    }
}
