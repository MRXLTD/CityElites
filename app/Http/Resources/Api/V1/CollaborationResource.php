<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Collaboration\Collaboration;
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
            'status' => (string) $c->status->value,
            'initiated_by' => $c->initiated_by,
            'my_role' => $c->partyOf($user),
            'party_size' => (int) $c->party_size,
            'intro_note' => $c->intro_note,
            'offer' => [
                'id' => $offer->id,
                'title' => $offer->displayName(),
                'collaboration_type' => $offer->collaboration_type,
                'payment_type' => $offer->payment_type,
                'cover_url' => $offer->featureImageUrl() ?? $offer->campaign->featureImageUrl(),
            ],
            'brand' => [
                'id' => $c->brand->id,
                'name' => $c->brand->business_name,
                'image_url' => $c->brand->profileImageUrl(),
            ],
            'creator' => [
                'id' => $c->influencer->id,
                'name' => $c->influencer->known_as ?: $c->influencer->user->name,
                'handle' => $c->influencer->user->username,
                'image_url' => $c->influencer->profileImageUrl(),
                'followers' => (int) ($c->influencer->socials->max('following_count') ?? 0),
                'platforms' => $c->influencer->socials->pluck('platform')->map(fn ($p) => (string) $p)->values()->all(),
            ],
            'slot' => $c->slot ? [
                'id' => $c->slot->id,
                'starts_at' => $c->slot->starts_at->toIso8601String(),
            ] : null,
            'location' => $c->location ? ['id' => $c->location->id, 'address' => $c->location->formatted_address] : null,
            'confirmed_at' => $c->confirmed_at?->toIso8601String(),
            'checked_in_at' => $c->checked_in_at?->toIso8601String(),
            'delivered_at' => $c->delivered_at?->toIso8601String(),
            'completed_at' => $c->completed_at?->toIso8601String(),
            'delivery' => $c->delivered_at ? ['url' => $c->delivery_url, 'note' => $c->delivery_note] : null,
            /** What the signed-in user can do next. Clients must not re-derive this. */
            'available_actions' => array_map('strval', $c->availableActionsFor($user)),
            'events' => $this->whenLoaded('events', fn () => $c->events->map(fn ($e) => [
                'type' => $e->type,
                'at' => $e->created_at->toIso8601String(),
                'to_status' => $e->to_status,
            ])->values()),
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }
}
