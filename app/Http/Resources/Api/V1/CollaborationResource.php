<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Reputation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Collaboration
 */
class CollaborationResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collaboration $c */
        $c = $this->resource;
        $user = $request->user();
        $offer = $c->offer;

        return [
            'id' => (int) $c->id,
            'code' => (string) $c->code,
            'status' => (string) $c->status->value,
            'initiated_by' => $c->initiated_by,
            'my_role' => $c->partyOf($user),
            'party_size' => (int) $c->party_size,
            'intro_note' => $c->intro_note,
            'offer' => [
                'id' => $offer->id,
                'code' => (string) $offer->code,
                'title' => $offer->displayName(),
                'collaboration_type' => $offer->collaboration_type,
                /** The reward types, in order. */
                'reward_types' => collect($offer->rewardList())->pluck('type')->map(fn ($t) => (string) $t)->all(),
                'cover_url' => $offer->featureImageUrl() ?? $offer->campaign->featureImageUrl(),
                /** The cover first, then up to four more photos. */
                'images' => collect($offer->imageUrls())->map(fn ($u) => (string) $u)->values()->all(),
                'description' => $offer->campaign?->description === null ? null : (string) $offer->campaign->description,
                'brief' => $offer->brand_brief === null ? null : (string) $offer->brand_brief,
                /** What the creator receives, in the brand's order, with the brand's words. */
                'rewards' => collect($offer->rewardList())->map(fn ($r) => ['type' => (string) $r['type'], 'details' => (string) $r['details']])->values()->all(),
            ],
            'brand' => [
                'id' => $c->brand->id,
                'name' => $c->brand->business_name,
                'username' => (string) $c->brand->user?->username,
                'image_url' => $c->brand->profileImageUrl(),
            ],
            'creator' => [
                'id' => $c->influencer->id,
                'name' => $c->influencer->known_as ?: $c->influencer->user->name,
                'handle' => $c->influencer->user->username,
                'image_url' => $c->influencer->profileImageUrl(),
                /** Their audience: followers on every platform together. */
                'followers' => $c->influencer->audience(),
                'platforms' => $c->influencer->socials->pluck('platform')->map(fn ($p) => (string) $p)->values()->all(),
                /** Reputation badge (Well regarded / City Elite), shown when a brand decides. */
                'badge' => Reputation::forCreator($c->influencer)['badge'],
            ],
            'slot' => $c->slot ? [
                'id' => $c->slot->id,
                'starts_at' => $c->slot->starts_at->toIso8601String(),
                'any_time' => (bool) $c->slot->any_time,
            ] : null,
            'location' => $c->location ? [
                'id' => $c->location->id,
                'label' => $c->location->label(),
                'address' => $c->location->formatted_address,
                'lat' => (float) $c->location->latitude,
                'lng' => (float) $c->location->longitude,
            ] : null,
            'confirmed_at' => $c->confirmed_at?->toIso8601String(),
            'checked_in_at' => $c->checked_in_at?->toIso8601String(),
            'delivered_at' => $c->delivered_at?->toIso8601String(),
            'completed_at' => $c->completed_at?->toIso8601String(),
            'delivery' => $c->delivered_at ? ['url' => $c->delivery_url, 'note' => $c->delivery_note, 'rounds' => (int) $c->delivery_rounds] : null,
            /** Advertisement content is signed off by the brand, who may send it back. */
            'content_approval' => (bool) $c->requiresContentApproval(),
            /** The brand's latest "request changes" (open while the status is checked_in). */
            'changes' => $c->changes_requested_at ? [
                'note' => (string) $c->changes_note,
                'at' => (string) $c->changes_requested_at->toIso8601String(),
                'open' => $c->status->value === 'checked_in',
            ] : null,
            'rating' => $this->rating($c, $c->partyOf($user)),
            'reschedule' => $c->proposed_slot_id ? [
                'slot_id' => (int) $c->proposed_slot_id,
                'starts_at' => (string) $c->proposedSlot?->starts_at?->toIso8601String(),
                'any_time' => (bool) $c->proposedSlot?->any_time,
                'by_me' => (int) $c->reschedule_by_user_id === (int) $user->id,
            ] : null,
            /** Other open dates of the invitation, for "propose another date". */
            'reschedule_options' => in_array('reschedule', $c->availableActionsFor($user), true)
                ? $offer->bookingSlots()->where('is_blackout', false)->where('starts_at', '>', now())->where('id', '!=', (int) $c->offer_slot_id)->orderBy('starts_at')->get()
                    ->reject(fn ($s) => $s->isFull())
                    ->map(fn ($s) => ['id' => (int) $s->id, 'starts_at' => (string) $s->starts_at->toIso8601String(), 'any_time' => (bool) $s->any_time])->values()->all()
                : [],
            /** What the signed-in user can do next. Clients must not re-derive this. */
            'available_actions' => array_map('strval', $c->availableActionsFor($user)),
            'events' => $this->whenLoaded('events', fn () => $c->events->map(fn ($e) => [
                'type' => $e->type,
                'at' => $e->created_at->toIso8601String(),
                'to_status' => $e->to_status,
                'mine' => (int) $e->actor_user_id === (int) $user->id,
                'starts_at' => is_array($e->payload) && isset($e->payload['starts_at']) ? (string) $e->payload['starts_at'] : null,
                'any_time' => (bool) (is_array($e->payload) && ($e->payload['any_time'] ?? false)),
                'note' => is_array($e->payload) && isset($e->payload['note']) ? (string) $e->payload['note'] : null,
            ])->values()),
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    /**
     * Blind until both have rated: you always see your own answer, theirs only once both are in.
     *
     * @return array{mine: bool|null, theirs: bool|null, revealed: bool}
     */
    private function rating(Collaboration $c, ?string $party): array
    {
        $revealed = $c->brand_rated_at !== null && $c->creator_rated_at !== null;
        $mine = $party === 'brand' ? $c->brand_rates_creator : ($party === 'influencer' ? $c->creator_rates_brand : null);
        $theirs = $party === 'brand' ? $c->creator_rates_brand : ($party === 'influencer' ? $c->brand_rates_creator : null);

        return [
            'mine' => $mine === null ? null : (bool) $mine,
            'theirs' => $revealed && $theirs !== null ? (bool) $theirs : null,
            'revealed' => $revealed,
        ];
    }
}
