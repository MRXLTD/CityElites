<?php

namespace App\Http\Resources\Api\V1\House;

use App\Domain\Collaboration\Reputation;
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
        $campaign = $offer->campaign;
        $counts = collect(request()->attributes->get('offer_counts', collect()))->get($offer->id, []);

        return [
            'id' => (int) $offer->id,
            'code' => (string) $offer->code,
            'title' => (string) $offer->displayName(),
            'status' => (string) $campaign->status,
            'description' => (string) $campaign->description,
            'brief' => (string) $offer->brand_brief,
            'collaboration_type' => (string) $offer->collaboration_type,
            'cover_url' => $offer->featureImageUrl() ?? $campaign->featureImageUrl(),
            /** The cover first, then up to four more; send the keys back to PUT .../images to reorder or remove. */
            'images' => collect($offer->imagePaths())->map(fn ($p) => ['key' => (string) Offer::imageKey((string) $p), 'url' => (string) Offer::imageUrl((string) $p)])->values()->all(),
            /** What the creator receives, in the brand's order: experience, product, gift_card or custom, each with the brand's words. */
            'rewards' => collect($offer->rewardList())->map(fn ($r) => ['type' => (string) $r['type'], 'details' => (string) $r['details']])->all(),
            'min_followers' => $offer->min_followers !== null ? (int) $offer->min_followers : null,
            'platforms' => $offer->platforms->pluck('platform')->map(fn ($p) => (string) $p)->values()->all(),
            'niche_ids' => $campaign->niches->pluck('content_niche_id')->map(fn ($i) => (int) $i)->values()->all(),
            'allow_ineligible_to_apply' => (bool) $offer->allow_ineligible_to_apply,
            'guests_allowed' => (int) $offer->guests_allowed,
            'deliver_days' => (int) $offer->deliver_days,
            'content_reuse' => (string) $offer->content_reuse,
            'repeat_allowed' => (bool) $offer->repeat_allowed,
            /** Only this status and above can ask (null: everyone), and "Club and up" for it. */
            'min_status' => $offer->min_status === null ? null : (string) $offer->min_status,
            'min_status_label' => $offer->min_status === null ? null : Reputation::andUp((string) $offer->min_status),
            /** Something on top from a status up. */
            'extra' => ($extra = $offer->extra()) === null ? null : [
                'status' => (string) $extra['status'],
                'label' => Reputation::andUp((string) $extra['status']),
                'guests' => (int) $extra['guests'],
                'details' => $extra['details'] === null ? null : (string) $extra['details'],
            ],
            'location_mode' => (string) $offer->location_mode,
            /** Where it can take place: the brand's locations this invitation uses. */
            'locations' => $offer->eligibleLocations()->map(fn ($l) => ['id' => (int) $l->id, 'label' => $l->label(), 'address' => (string) $l->formatted_address, 'city' => $l->city === null ? null : (string) $l->city])->values()->all(),
            'window_start' => $offer->visit_window_start?->toDateString(),
            'window_end' => $offer->visit_window_end?->toDateString(),
            'is_live' => (bool) ($offer->isBookable() && $campaign->status === 'active'),
            'slots' => $offer->bookingSlots->map(fn ($s) => [
                'id' => (int) $s->id,
                'starts_at' => (string) $s->starts_at->toIso8601String(),
                'any_time' => (bool) $s->any_time,
                'capacity' => (int) $s->capacity,
                'held' => (int) ($s->held_count ?? 0),
                'pending' => (int) ($s->pending_count ?? 0),
                'party_size_max' => (int) $s->party_size_max,
                'instant_book' => (bool) $s->instant_book,
                /** With instant_book: only for this status and above (null: everyone eligible). */
                'instant_status' => $s->instant_min_tier === null ? null : (string) $s->instant_min_tier,
                /** Offered for today, at this one location. */
                'tonight' => (bool) $s->tonight,
                'location_id' => $s->brand_location_id === null ? null : (int) $s->brand_location_id,
                /** Takes no new requests; its bookings stay. */
                'closed' => (bool) $s->is_blackout,
            ])->values()->all(),
            'counts' => [
                'requests' => (int) (($counts['requested'] ?? 0) + ($counts['waitlisted'] ?? 0)),
                'upcoming' => (int) ($counts['confirmed'] ?? 0),
                'completed' => (int) ($counts['completed'] ?? 0),
            ],
        ];
    }
}
