<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Billing\Plans;
use App\Domain\Collaboration\AskingAgain;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Collaboration\Reputation;
use App\Domain\Identity\Languages;
use App\Models\Offer;
use App\Services\EligibilityService;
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
        $brand = $offer->brandProfile;
        $inputs = $request->attributes->get('eligibility_inputs');
        $mine = $request->attributes->get('collaborations_by_offer', collect())->get($offer->id);
        $before = $request->attributes->get('all_collaborations_by_offer', collect())->get($offer->id, collect());
        // How it went before decides whether they may ask once more, and whether the brand answers first.
        $again = $inputs ? AskingAgain::verdict($offer, $before) : null;
        $places = $offer->bookingSlots->sum(fn ($s) => max(0, (int) $s->capacity - (int) ($s->held_count ?? 0)));
        $elig = $inputs ? $this->eligibility($offer, $inputs) : null;
        $instant = Plans::hasInstantBook($brand);
        // What it is for them: their status may book it at once, or see it later than others.
        $status = Reputation::STATUSES[(int) ($inputs['rank'] ?? 0)];
        $opens = $inputs && $mine === null ? EarlyAccess::opensAt($offer, $status) : null;

        $early = $inputs !== null && $opens === null && EarlyAccess::opensAt($offer, 'member') !== null;

        return [
            'id' => $offer->id,
            'code' => (string) $offer->code,
            'title' => $offer->displayName(),
            'description' => $offer->description,
            'brief' => $offer->brand_brief,
            'collaboration_type' => $offer->collaboration_type,
            'cover_url' => $offer->featureImageUrl(),
            /** The cover first, then up to four more photos. */
            'images' => collect($offer->imageUrls())->map(fn ($u) => (string) $u)->values()->all(),
            'brand' => [
                'id' => $brand->id,
                'name' => $brand->business_name,
                'username' => (string) $brand->user?->username,
                'image_url' => $brand->profileImageUrl(),
                /** On the invitation's own page: its stars, "4.9/5" (null: new, or a list). */
                'rating' => ($stars = request()->attributes->get('brand_rating')) === null ? null : (string) $stars,
            ],
            /** What the creator receives, in the brand's order: experience, product, gift_card or custom, each with the brand's words. */
            'rewards' => collect($offer->rewardList())->map(fn ($r) => ['type' => (string) $r['type'], 'details' => (string) $r['details']])->all(),
            /**
             * What the creator makes, piece by piece (null: the brief says it), and in short: "1 Reel, 3 Stories".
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
            /** A gift: how it reaches the creator, whether it is theirs at once, and until when it can be asked for. */
            'gift' => $offer->isGift() ? [
                'by' => (string) $offer->gift_by,
                'label' => (string) (Offer::GIFT_BY[$offer->gift_by] ?? ''),
                'first_come' => (bool) $offer->gift_first_come,
                'until' => (string) $offer->bookingSlots->first()?->starts_at?->toIso8601String(),
                'left' => (int) $places,
            ] : null,
            /** @var list<string> */
            'platforms' => $offer->platforms->pluck('platform')->values(),
            'window_start' => $offer->visit_window_start?->toDateString(),
            'window_end' => $offer->visit_window_end?->toDateString(),
            'guests_allowed' => (int) $offer->guests_allowed,
            /** Kept for a status and above: its key and "Club and up" (null: for everyone). */
            'min_status' => $offer->min_status === null ? null : ['status' => (string) $offer->min_status, 'label' => Reputation::andUp((string) $offer->min_status)],
            /** Higher statuses see new invitations first: when this one opens to them (null: it is open). */
            'opens_at' => $opens === null ? null : (string) $opens->toIso8601String(),
            /** Their status shows it to them before everyone else. */
            'early' => (bool) $early,
            /** ... and who they are then: "an Insider Member", "a Club Member", "an Elite Member". */
            'early_as' => $early ? (string) Reputation::member($status) : null,
            /** Days after the visit to deliver the content; 0: flexible. */
            'deliver_days' => (int) $offer->deliver_days,
            /** Of a brand without a place of its own: nobody goes anywhere, `locations` are the cities it works in. */
            'remote' => (bool) $offer->isRemote(),
            /** @var list<array{id: int, label: string, address: string, city: string|null, lat: float, lng: float, radius_km: int|null}> */
            'locations' => $offer->eligibleLocations()->map(fn ($l) => [
                'id' => (int) $l->id,
                /** Street and city, for choosing and listing. */
                'label' => (string) $l->label(),
                'address' => (string) $l->formatted_address,
                'city' => $l->city === null ? null : (string) $l->city,
                'lat' => (float) $l->latitude,
                'lng' => (float) $l->longitude,
                /** Of a remote brand's city: how far around it they work. */
                'radius_km' => $l->radius_km === null ? null : (int) $l->radius_km,
            ])->values()->all(),
            'niches' => $offer->niches->map(fn ($n) => (string) $n->contentNiche?->name)->filter()->values()->all(),
            'created_at' => (string) $offer->created_at?->toIso8601String(),
            'slots' => $offer->bookingSlots->map(fn ($s) => [
                'id' => (int) $s->id,
                'starts_at' => (string) $s->starts_at->toIso8601String(),
                'any_time' => (bool) $s->any_time,
                /** Any time between these hours, on the clock of the place (null: the whole day). */
                'any_from' => $s->any_from === null ? null : (string) $s->any_from,
                'any_until' => $s->any_until === null ? null : (string) $s->any_until,
                'capacity' => (int) $s->capacity,
                'remaining' => (int) max(0, (int) $s->capacity - (int) ($s->held_count ?? 0)),
                'party_size_max' => (int) $s->party_size_max,
                /** Booked at once, without waiting for an answer (for this creator: a brand may keep that for a status). */
                'instant_book' => $again !== AskingAgain::BY_REQUEST && $s->instant_book && $instant && ($s->instant_min_tier === null || Reputation::atLeast($status, $s->instant_min_tier)),
            ])->values()->all(),
            'eligibility' => $elig === null ? null : [
                'eligible' => (bool) $elig['eligible'],
                'may_request' => (bool) $elig['may_request'],
                'reasons' => [
                    'followers' => [
                        'ok' => (bool) $elig['reasons']['followers']['ok'],
                        'need' => $elig['reasons']['followers']['need'] === null ? null : (int) $elig['reasons']['followers']['need'],
                        'have' => (int) $elig['reasons']['followers']['have'],
                    ],
                    'niche' => ['ok' => (bool) $elig['reasons']['niche']['ok']],
                    'language' => ['ok' => (bool) $elig['reasons']['language']['ok']],
                    'platform' => [
                        'ok' => (bool) $elig['reasons']['platform']['ok'],
                        'need' => array_map('strval', $elig['reasons']['platform']['need']),
                    ],
                    'status' => ['ok' => (bool) $elig['reasons']['status']['ok']],
                ],
            ],
            /** Whether they may ask: `fresh`, `repeat` (they have been there: another date), `by_request` (the brand answers first, never at once), `over` or `open` (one is under way). */
            'ask' => $again,
            /** The same in short, for iPhone builds before 0.20.0. */
            'may_repeat' => $mine !== null && $offer->bookingSlots->isNotEmpty() && (in_array($again, [AskingAgain::FRESH, AskingAgain::BY_REQUEST], true)
                || ($again === AskingAgain::REPEAT && $offer->bookingSlots->contains(fn ($s) => (int) $s->id !== (int) $mine->offer_slot_id))),
            /** `by_brand`: the brand invited them, whatever the invitation asks for. */
            'my_collaboration' => $mine ? ['id' => (int) $mine->id, 'code' => (string) $mine->code, 'status' => (string) $mine->status->value, 'by_brand' => $mine->initiated_by === 'brand'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array{eligible: bool, may_request: bool, reasons: array<string, mixed>}
     */
    private function eligibility(Offer $offer, array $inputs): array
    {
        $service = app(EligibilityService::class);

        return [
            'eligible' => $service->isEligible($offer, $inputs),
            'may_request' => $service->mayRequest($offer, $inputs),
            'reasons' => $service->explain($offer, $inputs),
        ];
    }
}
