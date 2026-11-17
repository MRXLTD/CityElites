<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Offer;
use App\Services\CampaignEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An invitation is what the database still calls an Offer.
 *
 * @mixin Offer
 */
class InvitationResource extends JsonResource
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
        $brand = $campaign->brandProfile;
        $inputs = $request->attributes->get('eligibility_inputs');
        $mine = $request->attributes->get('collaborations_by_offer', collect())->get($offer->id);

        return [
            'id' => $offer->id,
            'title' => $offer->displayName(),
            'description' => $campaign->description,
            'brief' => $offer->brand_brief,
            'collaboration_type' => $offer->collaboration_type,
            'cover_url' => $offer->featureImageUrl() ?? $campaign->featureImageUrl(),
            'brand' => [
                'id' => $brand->id,
                'name' => $brand->business_name,
                'image_url' => $brand->profileImageUrl(),
            ],
            'payment' => [
                'type' => $offer->payment_type,
                'cash_amount' => $offer->cash_amount !== null ? (float) $offer->cash_amount : null,
                'cash_description' => $offer->cash_description,
                'comped_description' => $offer->comped_description,
            ],
            'min_followers' => $offer->min_followers,
            'platforms' => $offer->platforms->pluck('platform')->values(),
            'window_start' => $offer->visit_window_start?->toDateString(),
            'window_end' => $offer->visit_window_end?->toDateString(),
            'guests_allowed' => (int) $offer->guests_allowed,
            'locations' => $offer->eligibleLocations()->map(fn ($l) => [
                'id' => $l->id,
                'address' => $l->formatted_address,
                'city' => $l->city,
            ])->values(),
            'slots' => $offer->bookingSlots->map(fn ($s) => [
                'id' => $s->id,
                'starts_at' => $s->starts_at->toIso8601String(),
                'capacity' => (int) $s->capacity,
                'remaining' => max(0, (int) $s->capacity - (int) ($s->held_count ?? 0)),
                'party_size_max' => (int) $s->party_size_max,
                'instant_book' => (bool) $s->instant_book,
            ])->values(),
            'eligibility' => $inputs ? $this->eligibility($campaign, $offer, $inputs, $offer->allow_ineligible_to_apply) : null,
            'my_collaboration' => $mine ? ['id' => $mine->id, 'status' => $mine->status->value] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array{eligible: bool, may_request: bool, reasons: array<string, mixed>}
     */
    private function eligibility($campaign, Offer $offer, array $inputs, bool $allowIneligible): array
    {
        $service = app(CampaignEligibilityService::class);
        $eligible = $service->isEligible($campaign, $offer, $inputs);

        return [
            'eligible' => $eligible,
            'may_request' => $eligible || $allowIneligible,
            'reasons' => $service->explain($campaign, $offer, $inputs),
        ];
    }
}
