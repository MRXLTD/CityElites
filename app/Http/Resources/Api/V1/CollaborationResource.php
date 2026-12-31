<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Collaboration\AskingAgain;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Collaboration\Terms;
use App\Domain\Collaboration\VisitCalendar;
use App\Domain\Identity\Languages;
use App\Domain\Messaging\ThreadService;
use App\Models\BrandLocation;
use App\Models\Offer;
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
        // The booking's own terms, not the invitation as it is now.
        $agreed = $c->agreed();
        $rewards = collect($agreed['rewards'] ?? []);
        $asked = $c->partyOf($user) === 'influencer' ? $c->terms_proposed : null;
        $place = isset($asked['location_id']) ? BrandLocation::query()->find($asked['location_id']) : null;

        return [
            'id' => (int) $c->id,
            'code' => (string) $c->code,
            'status' => (string) $c->status->value,
            'initiated_by' => $c->initiated_by,
            /** Where it stands while it is going on, for the list `now`: happening, arrival, gift, delivery, completed. */
            'stage' => ($party = $c->partyOf($user)) === null || ($stage = $c->stageFor($party)) === null ? null : (string) $stage,
            'my_role' => $c->partyOf($user),
            'party_size' => (int) $c->party_size,
            'intro_note' => $c->intro_note,
            'offer' => [
                'id' => $offer->id,
                'code' => (string) $offer->code,
                'title' => $offer->displayName(),
                'collaboration_type' => ($agreed['collaboration_type'] ?? null) === null ? null : (string) $agreed['collaboration_type'],
                /** The reward types, in order. */
                'reward_types' => $rewards->pluck('type')->map(fn ($t) => (string) $t)->all(),
                'cover_url' => $offer->featureImageUrl(),
                /** The cover first, then up to four more photos. */
                'images' => collect($offer->imageUrls())->map(fn ($u) => (string) $u)->values()->all(),
                'description' => ($agreed['description'] ?? null) === null ? null : (string) $agreed['description'],
                'brief' => ($agreed['brief'] ?? null) === null ? null : (string) $agreed['brief'],
                /** What the creator receives, in the brand's order, with the brand's words. */
                'rewards' => $rewards->map(fn ($r) => ['type' => (string) $r['type'], 'details' => (string) $r['details']])->values()->all(),
                /**
                 * What the creator makes, piece by piece, and in short: "1 Reel, 3 Stories" (null: the brief says it).
                 *
                 * @var list<array{kind: string, platform: string|null, platform_label: string|null, format: string, count: int, label: string}>
                 */
                'content' => Content::shown($agreed['content'] ?? []),
                'content_summary' => Content::summary($agreed['content'] ?? []),
                /**
                 * What the content may be in; empty: any language.
                 *
                 * @var list<array{code: string, name: string}>
                 */
                'languages' => Languages::shown($agreed['languages'] ?? []),
                /** Days after the visit to deliver the content; 0: flexible, no deadline. */
                'deliver_days' => (int) ($agreed['deliver_days'] ?? 14),
            /** What the brand may do with the content: none, own (its own channels) or ads (also paid ads). */
            ],
            /** The brand changed the invitation after the booking: the creator accepts these or keeps what was agreed (null: nothing to answer). */
            'terms_change' => $asked ? [
                /** @var list<string> */
                'changed' => [...Terms::changed($agreed, $asked), ...($place ? ['location'] : [])],
                /** Another address, when the brand has moved (null: the same). */
                'location' => $place ? ['label' => (string) $place->label(), 'address' => (string) $place->formatted_address] : null,
                'brief' => (string) ($asked['brief'] ?? ''),
                'rewards' => collect($asked['rewards'] ?? [])->map(fn ($r) => ['type' => (string) $r['type'], 'details' => (string) $r['details']])->values()->all(),
                'guests_allowed' => (int) ($asked['guests_allowed'] ?? 0),
                /** For iPhone builds before 0.20.0, which cannot read the answer without it. */
                'content_reuse' => 'none',
                /** @var list<array{kind: string, platform: string|null, platform_label: string|null, format: string, count: int, label: string}> */
                'content' => Content::shown($asked['content'] ?? []),
                'content_summary' => Content::summary($asked['content'] ?? []),
                /** @var list<array{code: string, name: string}> */
                'languages' => Languages::shown($asked['languages'] ?? []),
                'deliver_days' => (int) ($asked['deliver_days'] ?? 14),
            ] : null,
            /** Brands: a change this creator has not answered yet. */
            'terms_waiting' => $c->partyOf($user) === 'brand' && $c->terms_proposed !== null,
            /** A gift: nobody visits. What only its owner sees (the code, when to collect it) comes with the confirmation. */
            'gift' => $c->is_gift ? $this->gift($c, $agreed) : null,
            /** The brand let them in at the door; until they agree, they are asked on their phone. */
            'walk_in' => (bool) $c->walk_in,
            /** Until when the request can be answered. */
            'answer_by' => $c->status->value === 'requested' ? $c->answer_by?->toIso8601String() : null,
            /** Until when the content is due, and whether that has passed. */
            'deliver_by' => $c->status->value === 'checked_in' ? $c->deliver_by?->toIso8601String() : null,
            /** No deadline was agreed: `deliver_by` is only when the brand is asked what to do. */
            'deliver_flexible' => $c->status->value === 'checked_in' && Terms::isFlexible($agreed),
            'delivery_overdue' => $c->status->value === 'checked_in' && $c->deliver_overdue_at !== null,
            /** Cancelling now counts as late: say so before it happens. */
            'cancels_late' => (bool) $c->wouldCancelLate(),
            /** Brands: this creator has been here on the same invitation before. */
            'been_before' => $c->partyOf($user) === 'brand' && $c->hasBeenBefore(),
            /** Brands, for a request: what went wrong the last time this creator asked for the same invitation (declined, late_cancel or no_show), else null. */
            'asked_before' => $c->partyOf($user) === 'brand' && $c->status->value === 'requested' && $c->initiated_by === 'influencer' && $c->relationLoaded('events') ? $this->askedBefore($c) : null,
            /** Creators, on the booking's own page once it was completed, cancelled or a no-show: the brand lets creators come again and the invitation is still open to them, so they may request it again (at `offer.code`). */
            'may_ask_again' => (bool) $this->mayAskAgain($c, $c->partyOf($user)),
            /** What the creator wrote when objecting to a no-show. */
            'objection' => $c->objection_note === null ? null : (string) $c->objection_note,
            'brand' => [
                'id' => $c->brand->id,
                'name' => $c->brand->business_name,
                'username' => (string) $c->brand->user?->username,
                'image_url' => $c->brand->profileImageUrl(),
                /** On the booking's own page, for the creator: its stars, "4.9/5" (null: new, or a list). */
                'rating' => ($stars = $c->relationLoaded('events') && $c->partyOf($user) === 'influencer' ? Reputation::brandRating($c->brand)['label'] : null) === null ? null : (string) $stars,
            ],
            'creator' => [
                'id' => $c->influencer->id,
                'name' => $c->influencer->known_as ?: $c->influencer->user->name,
                'handle' => $c->influencer->user->username,
                /** On the booking's own page. */
                'city' => $c->relationLoaded('events') ? $this->city($c) : null,
                'image_url' => $c->influencer->profileImageUrl(),
                /** Their audience: followers on every platform together. */
                'followers' => $c->influencer->audience(),
                /** @var list<string> */
                'platforms' => $c->influencer->socials->pluck('platform')->map(fn ($p) => (string) $p)->values()->all(),
                /** Reputation badge (Well regarded / City Elite), shown when a brand decides. */
                'badge' => Reputation::forCreator($c->influencer)['badge'],
            ],
            'slot' => $c->slot ? [
                'id' => $c->slot->id,
                'starts_at' => $c->slot->starts_at->toIso8601String(),
                'any_time' => (bool) $c->slot->any_time,
                /** Any time between these hours, on the clock of the place (null: the whole day). */
                'any_from' => $c->slot->any_from === null ? null : (string) $c->slot->any_from,
                'any_until' => $c->slot->any_until === null ? null : (string) $c->slot->any_until,
            ] : null,
            /** On its own page, while it is confirmed: the visit for a calendar. `file` is a calendar file (Apple, Outlook and others), `google` and `outlook` open theirs in the browser. */
            'calendar' => $c->status->value === 'confirmed' && ! $c->is_gift && $c->slot && $c->relationLoaded('events') && $c->partyOf($user) ? VisitCalendar::of($c, (string) $c->partyOf($user)) : null,
            'location' => $c->location ? [
                'id' => $c->location->id,
                'label' => $c->location->remote ? w('Remote') : $c->location->label(),
                'address' => $c->location->formatted_address,
                'lat' => (float) $c->location->latitude,
                'lng' => (float) $c->location->longitude,
            ] : null,
            /** With a brand without a place of its own: nobody goes anywhere, the creator starts it on the day (`start`) and the brand may confirm it (`arrived`, `not_arrived`). */
            'remote' => (bool) $c->isRemote(),
            'confirmed_at' => $c->confirmed_at?->toIso8601String(),
            'checked_in_at' => $c->checked_in_at?->toIso8601String(),
            /** Brands, on the booking's own page: who of the team scanned the card (or said that they came). */
            'checked_in_by' => $c->partyOf($user) === 'brand' && $c->relationLoaded('events')
                ? $c->events->whereIn('type', ['checked_in'])->last()?->person_name
                : null,
            'delivered_at' => $c->delivered_at?->toIso8601String(),
            'completed_at' => $c->completed_at?->toIso8601String(),
            /** What the creator handed in; links and pictures on the booking's own page. */
            'delivery' => $c->delivered_at ? [
                'url' => $c->delivery_url,
                /** @var list<string> */
                'links' => $this->links($c),
                'pictures' => $this->pictures($c, true),
                'note' => $c->delivery_note,
                'rounds' => (int) $c->delivery_rounds,
                /** The creator says it is marked as an advertisement. */
                'ad_labelled' => $c->ad_labelled_at !== null,
            ] : null,
            /** Creators, while the content is to be handed in: the pictures they have uploaded for it, also those of the last time. */
            'delivery_draft' => $c->status->value === 'checked_in' && $c->partyOf($user) === 'influencer' && $c->relationLoaded('deliveryItems') ? [
                'pictures' => $this->pictures($c, false),
                'max' => DeliveryItem::MAX,
            ] : null,
            /** Advertisement content is signed off by the brand, who may send it back. */
            'content_approval' => (bool) $c->requiresContentApproval(),
            /** The brand's latest "request changes" (open while the status is checked_in). */
            'changes' => $c->changes_requested_at ? [
                'note' => (string) $c->changes_note,
                'at' => (string) $c->changes_requested_at->toIso8601String(),
                'open' => $c->status->value === 'checked_in',
            ] : null,
            /** A completed booking: until when its conversation stays open. */
            'conversation_until' => ($until = ThreadService::openUntil($c)) === null ? null : (string) $until->toIso8601String(),
            'rating' => $this->rating($c, $c->partyOf($user)),
            'reschedule' => $c->proposed_slot_id ? [
                'slot_id' => (int) $c->proposed_slot_id,
                'starts_at' => (string) $c->proposedSlot?->starts_at?->toIso8601String(),
                'any_time' => (bool) $c->proposedSlot?->any_time,
                'any_from' => $c->proposedSlot?->any_from === null ? null : (string) $c->proposedSlot?->any_from,
                'any_until' => $c->proposedSlot?->any_until === null ? null : (string) $c->proposedSlot?->any_until,
                'by_me' => (int) $c->reschedule_by_user_id === (int) $user->id,
            ] : null,
            /** Other open dates of the invitation, for "propose another date". */
            'reschedule_options' => in_array('reschedule', $c->availableActionsFor($user), true)
                ? $offer->bookingSlots()->where('is_blackout', false)->where('starts_at', '>', now())->where('id', '!=', (int) $c->offer_slot_id)->orderBy('starts_at')->get()
                    ->reject(fn ($s) => $s->isFull())
                    ->map(fn ($s) => ['id' => (int) $s->id, 'starts_at' => (string) $s->starts_at->toIso8601String(), 'any_time' => (bool) $s->any_time, 'any_from' => $s->any_from === null ? null : (string) $s->any_from, 'any_until' => $s->any_until === null ? null : (string) $s->any_until])->values()->all()
                : [],
            /**
             * What the signed-in user can do next. Clients must not re-derive this.
             *
             * @var list<string>
             */
            'available_actions' => array_map('strval', $c->availableActionsFor($user)),
            'events' => $this->whenLoaded('events', fn () => $c->events->map(fn ($e) => [
                'type' => $e->type,
                'at' => $e->created_at->toIso8601String(),
                'to_status' => $e->to_status,
                'mine' => (int) $e->actor_user_id === (int) $user->id,
                /** Brands: who of the team did it. */
                'by' => $c->partyOf($user) === 'brand' && $e->person_name !== null ? (string) $e->person_name : null,
                'starts_at' => is_array($e->payload) && isset($e->payload['starts_at']) ? (string) $e->payload['starts_at'] : null,
                'any_time' => (bool) (is_array($e->payload) && ($e->payload['any_time'] ?? false)),
                'note' => is_array($e->payload) && isset($e->payload['note']) ? (string) $e->payload['note'] : null,
            ])->values()),
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $agreed
     * @return array{by: string, label: string, details: string|null, address: array{name: string, line1: string, line2: string|null, postal_code: string, city: string, country: string}|null, address_at: string|null, sent_at: string|null, note: string|null}
     */
    private function gift(Collaboration $c, array $agreed): array
    {
        $by = (string) $c->giftBy();
        $theirs = $c->partyOf(request()->user()) === 'brand' || in_array($c->status->value, ['confirmed', 'completed'], true);
        $address = $theirs && is_array($c->gift_address) ? $c->gift_address : null;

        return [
            'by' => $by,
            'label' => w(Offer::GIFT_BY[$by] ?? ''),
            'details' => $theirs && ($agreed['gift_details'] ?? null) !== null ? (string) $agreed['gift_details'] : null,
            /** Where to send it; gone 30 days after the gift arrived. */
            'address' => $address === null ? null : [
                'name' => (string) $address['name'],
                'line1' => (string) $address['line1'],
                'line2' => ($address['line2'] ?? null) === null ? null : (string) $address['line2'],
                'postal_code' => (string) $address['postal_code'],
                'city' => (string) $address['city'],
                'country' => (string) $address['country'],
            ],
            'address_at' => $c->gift_address_at?->toIso8601String(),
            'sent_at' => $c->gift_sent_at?->toIso8601String(),
            /** The brand's word with the parcel, such as a tracking link. */
            'note' => $c->gift_note === null ? null : (string) $c->gift_note,
        ];
    }

    /** The button "Request again" (user decision 2026-12-31): by the brand's leave, and by the same rules as in Discover. */
    private function mayAskAgain(Collaboration $c, ?string $party): bool
    {
        if ($party !== 'influencer' || ! $c->relationLoaded('events') || ! in_array($c->status, [Status::Completed, Status::Cancelled, Status::NoShow], true)) {
            return false;
        }
        $offer = Offer::query()->openToCreators((int) $c->influencer->user_id)->where('repeat_allowed', true)
            ->with(['bookingSlots' => fn ($q) => $q->where('is_blackout', false)->where('starts_at', '>', now())])
            ->find($c->offer_id);

        return $offer !== null && AskingAgain::mayAsk($offer, Collaboration::query()->where('offer_id', $c->offer_id)->where('influencer_profile_id', $c->influencer_profile_id)->get());
    }

    private function askedBefore(Collaboration $c): ?string
    {
        return AskingAgain::note(Collaboration::query()->where('offer_id', $c->offer_id)->where('influencer_profile_id', $c->influencer_profile_id)->where('id', '<', $c->id)->get());
    }

    private function city(Collaboration $c): ?string
    {
        $city = $c->influencer->locations()->with('location')->orderBy('sort_order')->first()?->location?->name;

        return $city === null ? null : (string) $city;
    }

    /** @return list<string> */
    private function links(Collaboration $c): array
    {
        $urls = $c->relationLoaded('deliveryItems') ? $c->deliveryItems->where('kind', 'link')->pluck('url')->all() : [$c->delivery_url];

        return array_values(array_map('strval', array_filter($urls)));
    }

    /** @return list<array{id: int, url: string}> */
    private function pictures(Collaboration $c, bool $handedIn): array
    {
        return $c->relationLoaded('deliveryItems')
            ? $c->deliveryItems->where('kind', 'picture')->filter(fn (DeliveryItem $i) => ! $handedIn || $i->sent_at !== null)
                ->map(fn (DeliveryItem $i) => ['id' => (int) $i->id, 'url' => "/api/v1/collaborations/{$c->code}/pictures/{$i->id}"])->values()->all()
            : [];
    }

    /**
     * Blind until both have rated or the 7 days are over: you always see your
     * own, theirs only then. `mine` and `theirs` are for apps before 0.13.0.
     *
     * @return array{mine: bool|null, theirs: bool|null, revealed: bool, my_stars: int|null, my_comment: string|null, their_stars: int|null, their_comment: string|null, closes_at: string|null}
     */
    private function rating(Collaboration $c, ?string $party): array
    {
        $revealed = $c->ratingsShown();
        [$me, $them] = $party === 'brand' ? ['brand', 'creator'] : ['creator', 'brand'];
        $mine = $party === 'brand' ? $c->brand_rates_creator : ($party === 'influencer' ? $c->creator_rates_brand : null);
        $theirs = $party === 'brand' ? $c->creator_rates_brand : ($party === 'influencer' ? $c->brand_rates_creator : null);

        return [
            'mine' => $mine === null ? null : (bool) $mine,
            'theirs' => $revealed && $theirs !== null ? (bool) $theirs : null,
            'revealed' => $revealed,
            'my_stars' => $party === null || $c->{"{$me}_stars"} === null ? null : (int) $c->{"{$me}_stars"},
            'my_comment' => $party === null || $c->{"{$me}_comment"} === null ? null : (string) $c->{"{$me}_comment"},
            'their_stars' => ! $revealed || $party === null || $c->{"{$them}_stars"} === null ? null : (int) $c->{"{$them}_stars"},
            'their_comment' => ! $revealed || $party === null || $c->{"{$them}_comment"} === null ? null : (string) $c->{"{$them}_comment"},
            'closes_at' => $revealed ? null : $c->rating_closes_at?->toIso8601String(),
        ];
    }
}
