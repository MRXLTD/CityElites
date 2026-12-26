<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Domain\Collaboration\VisitCalendar;
use App\Domain\Membership\Setup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListCollaborationsRequest;
use App\Http\Requests\Api\V1\RequestCollaborationRequest;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Models\Offer;
use App\Services\ImageCropService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CollaborationController extends Controller
{
    public function __construct(private readonly CollaborationMachine $machine) {}

    /**
     * List my collaborations
     *
     * Requests, bookings and history for the signed-in creator or brand.
     * `scope`: requests, sent, upcoming, delivery, past or all (default). Upcoming
     * and today list the soonest visit first, the others the newest.
     *
     * A brand's requests are the ones it received, those of creators with a
     * higher status first; those it sent to creators are `sent`. Its `past` begins with the visit: content waiting for its
     * approval comes first, then content still to be delivered.
     */
    public function index(ListCollaborationsRequest $request): AnonymousResourceCollection
    {
        $query = $this->mine($request)->with(['offer.campaign', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location']);
        $scope = $request->string('scope')->toString();
        $this->scoped($query, $scope);
        if ($scope === 'past' && $this->forBrand($request)) {
            $query->orderByRaw('case status when ? then 0 when ? then 1 else 2 end', [Status::Delivered->value, Status::CheckedIn->value]);
        }
        if ($scope === 'requests' && $this->forBrand($request)) {
            $query->highestStatusFirst();
        }
        // What is ahead reads by date, the soonest first; everything else newest first.
        if (in_array($scope, ['upcoming', 'today'], true)) {
            $query->orderBy(OfferSlot::query()->select('starts_at')->whereColumn('offer_slots.id', 'collaborations.offer_slot_id'));
        }

        return CollaborationResource::collection($query->latest('id')->paginate(min(50, max(1, (int) $request->integer('per_page', 20)))));
    }

    /**
     * Count my collaborations per scope
     *
     * For the badges on the list tabs. Past is history, so it is not counted;
     * `to_approve` is the content waiting for a brand there.
     *
     * @response array{requests: int, sent: int, today: int, upcoming: int, delivery: int, to_approve: int}
     */
    public function counts(Request $request): JsonResponse
    {
        $counts = [];
        foreach (['requests', 'sent', 'today', 'upcoming', 'delivery'] as $scope) {
            $counts[$scope] = (int) $this->scoped($this->mine($request), $scope)->count();
        }
        $counts['to_approve'] = $this->forBrand($request) ? (int) $this->mine($request)->where('status', Status::Delivered->value)->count() : 0;

        return response()->json($counts);
    }

    /** The signed-in member's own collaborations. */
    private function mine(Request $request): Builder
    {
        $user = $request->user();
        $query = Collaboration::query();

        match ($user->account_type) {
            'influencer' => $query->where('influencer_profile_id', optional($user->influencerProfile)->id ?? 0),
            'brand' => $query->where('brand_profile_id', optional($user->brandProfile)->id ?? 0),
            default => abort(403),
        };

        return $query;
    }

    private function forBrand(Request $request): bool
    {
        return $request->user()->account_type === 'brand';
    }

    /** The one definition of each list scope, shared by the list and its counts. */
    private function scoped(Builder $query, string $scope): Builder
    {
        $statuses = match ($scope) {
            'requests', 'sent' => [Status::Requested, Status::Waitlisted],
            'upcoming' => [Status::Confirmed],
            'delivery' => [Status::CheckedIn, Status::Delivered],
            'today' => [Status::Confirmed],
            // A brand has no list of its own for deliveries: they follow the visit (user decision 2026-12-25).
            'past' => [...($this->forBrand(request()) ? [Status::Delivered, Status::CheckedIn] : []), Status::Completed, Status::Declined, Status::Expired, Status::Cancelled, Status::NoShow, Status::NotDelivered, Status::Disputed],
            default => null,
        };
        if ($statuses) {
            $query->whereIn('status', array_map(fn (Status $s) => $s->value, $statuses));
        }
        if ($scope === 'today') {
            $query->visitOn();
        }
        // What a brand received and what it sent are two lists; a creator has one (user decision 2026-12-25).
        if ($scope === 'sent') {
            $query->where('initiated_by', 'brand');
            if (! $this->forBrand(request())) {
                $query->whereRaw('false');
            }
        } elseif ($scope === 'requests' && $this->forBrand(request())) {
            $query->where('initiated_by', 'influencer');
        }

        return $query;
    }

    /**
     * Show a collaboration
     *
     * Includes the event timeline and the actions available to you.
     */
    public function show(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->owned($request, $collaboration), withEvents: true);
    }

    /**
     * Request a place
     *
     * A creator asks for a place on an invitation. Instant Book slots confirm
     * at once. A full slot puts the request on the waitlist.
     */
    public function store(RequestCollaborationRequest $request, Offer $offer): JsonResponse
    {
        $user = $request->user();
        $profile = $user->account_type === 'influencer' ? $user->influencerProfile : null;
        abort_unless($profile, 403, 'Only creators can request invitations.');
        Setup::require($user);

        $slot = $request->filled('slot_id') ? OfferSlot::query()->where('offer_id', $offer->id)->find($request->integer('slot_id')) : null;
        if ($request->filled('slot_id') && ! $slot) {
            throw CollaborationException::notBookable('slot_mismatch');
        }

        $collaboration = $this->machine->request(
            $profile,
            $offer,
            $slot,
            $request->input('note'),
            (int) $request->integer('party_size', 1),
            $request->filled('location_id') ? $request->integer('location_id') : null,
        );

        return $this->present($request, $collaboration)->response()->setStatusCode(201);
    }

    /** Accept a request or invite */
    public function accept(Request $request, Collaboration $collaboration): CollaborationResource
    {
        Setup::require($request->user());

        return $this->present($request, $this->machine->accept($this->owned($request, $collaboration), $request->user()));
    }

    /** Decline a request or invite */
    public function decline(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return $this->present($request, $this->machine->decline($this->owned($request, $collaboration), $request->user(), $data['reason'] ?? null));
    }

    /** Cancel before the visit */
    public function cancel(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return $this->present($request, $this->machine->cancel($this->owned($request, $collaboration), $request->user(), $data['reason'] ?? null));
    }

    /**
     * Create a check-in PIN
     *
     * Creator only, on the day. The Member card is the pass; this PIN is the
     * fallback when the card cannot be scanned. It lasts a few minutes and
     * works for this booking only.
     *
     * @return array{pin: string, expires_at: string}
     */
    public function pass(Request $request, Collaboration $collaboration): JsonResponse
    {
        $pass = $this->machine->issuePass($this->owned($request, $collaboration), $request->user());

        return response()->json([
            'pin' => $pass['pin'],
            'expires_at' => $pass['expires_at']->toIso8601String(),
        ]);
    }

    /**
     * Check in a visitor
     *
     * Brand only, by PIN: send the creator's PIN for this booking (`code`). To check in by Member card, use the Scan endpoints.
     */
    public function checkIn(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);

        return $this->present($request, $this->machine->checkIn($this->owned($request, $collaboration), $request->user(), $data['code']));
    }

    /**
     * Hand in the content
     *
     * Up to ten `links`, the pictures uploaded before (see "Add a picture") and
     * a note; at least one of them. Handing in again replaces the links.
     * `ad_labelled`: the creator ticked that the content says it is an
     * advertisement; the apps ask for it (user decision 2026-12-25).
     */
    public function deliver(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate([
            'links' => ['nullable', 'array', 'max:'.DeliveryItem::MAX],
            'links.*' => ['required', 'url:http,https', 'max:500', 'distinct'],
            /** One link, from apps before 0.16.0. */
            'url' => ['nullable', 'url', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
            // Older iPhone builds don't send it.
            'ad_labelled' => ['sometimes', 'accepted'],
        ], ['ad_labelled.accepted' => 'Mark your content as an ad first, then tick the box.', 'links.*.url' => 'That link isn’t complete. Copy it once more.', 'links.*.distinct' => 'The same link is there twice.', 'links.max' => 'You can hand in up to '.DeliveryItem::MAX.' links.']);
        $links = array_values($data['links'] ?? array_filter([$data['url'] ?? null]));

        return $this->present($request, $this->machine->deliver($this->owned($request, $collaboration), $request->user(), $links, $data['note'] ?? null, isset($data['ad_labelled'])));
    }

    /**
     * Add a picture to the delivery
     *
     * Creators, before they hand in: a photo or a screenshot, up to ten, one
     * request each. The brand sees them once they are handed in. Answers with
     * the booking; its `delivery_draft` has the new picture.
     */
    public function addPicture(Request $request, Collaboration $collaboration, ImageCropService $images): JsonResponse
    {
        $request->validate(['picture' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360']]);
        $c = $this->owned($request, $collaboration);
        abort_unless(in_array('deliver', $c->availableActionsFor($request->user()), true), 409, 'Pictures go with your content, after the visit.');
        $path = $images->saveWhole($request->file('picture'), DeliveryItem::folder((int) $c->id), 2000);
        try {
            $this->machine->addPicture($c, $request->user(), $path);
        } catch (CollaborationException $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return $this->present($request, $c->fresh())->response()->setStatusCode(201);
    }

    /** Take a picture out of the delivery */
    public function removePicture(Request $request, Collaboration $collaboration, int $picture): CollaborationResource
    {
        $c = $this->owned($request, $collaboration);
        $this->machine->removePicture($c, $request->user(), $picture);

        return $this->present($request, $c->fresh());
    }

    /** Download a picture of the delivery (both parties; the brand once it is handed in) */
    public function picture(Request $request, Collaboration $collaboration, int $picture): StreamedResponse
    {
        $c = $this->owned($request, $collaboration);
        $item = $c->deliveryItems()->where('kind', 'picture')
            ->when($c->partyOf($request->user()) === 'brand', fn ($q) => $q->whereNotNull('sent_at'))->findOrFail($picture);
        abort_unless(Storage::disk('local')->exists((string) $item->path), 404);

        return Storage::disk('local')->response((string) $item->path, null, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * The visit as a calendar file
     *
     * For Apple's, Outlook's and every other calendar, with the address and a
     * reminder. Only while the booking is confirmed, and only through the
     * signed link in the booking (`calendar.file`), which is good for a day.
     */
    public function calendar(Collaboration $collaboration, string $party): Response
    {
        $c = $collaboration;
        abort_unless($c->status === Status::Confirmed && $c->slot !== null, 404);
        $c->loadMissing('offer.campaign', 'slot', 'location', 'brand', 'influencer.user');

        return response(VisitCalendar::file($c, $party), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$c->code.'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Approve delivery and complete the collaboration */
    public function approve(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->approve($this->owned($request, $collaboration), $request->user()));
    }

    /**
     * Request changes to a delivery
     *
     * Sends the delivery back to the creator with a note: an advertisement with
     * what to change, a review because something agreed is missing. The booking
     * returns to `checked_in` and the creator resubmits.
     */
    public function requestChanges(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->present($request, $this->machine->requestChanges($this->owned($request, $collaboration), $request->user(), trim($data['note'])));
    }

    /**
     * Rate the other side
     *
     * Blind mutual rating: `stars` 1 to 5 and an optional `comment`, once each,
     * from the delivery on (an event: from the check-in) and for 14 days. Each
     * side sees the other's when both have rated or the time is over.
     */
    public function rate(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate([
            'stars' => ['required_without:positive', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
            /** From apps before 0.13.0: yes is five stars, no is two. */
            'positive' => ['nullable', 'boolean'],
        ]);
        $stars = isset($data['stars']) ? (int) $data['stars'] : ($request->boolean('positive') ? 5 : 2);

        return $this->present($request, $this->machine->rate($this->owned($request, $collaboration), $request->user(), $stars, $data['comment'] ?? null));
    }

    /**
     * Say whether the creator came
     *
     * After a visit nobody was scanned for: first the brand is asked, after
     * three days of silence the creator (`arrived` / `not_arrived` in
     * `available_actions`).
     */
    public function arrival(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['came' => ['required', 'boolean']]);

        return $this->present($request, $this->machine->answerArrival($this->owned($request, $collaboration), $request->user(), (bool) $data['came']));
    }

    /**
     * Object to a no-show
     *
     * Creators, within seven days: the booking goes in review and our team settles it.
     */
    public function object(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->present($request, $this->machine->object($this->owned($request, $collaboration), $request->user(), trim($data['note'])));
    }

    /**
     * Give more time to deliver
     *
     * Brands, once the deadline has passed.
     */
    public function extendDelivery(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['days' => ['required', 'integer', Rule::in([3, 7, 14])]]);

        return $this->present($request, $this->machine->extendDelivery($this->owned($request, $collaboration), $request->user(), (int) $data['days']));
    }

    /**
     * Close as not delivered
     *
     * Brands, once the deadline has passed.
     */
    public function closeUndelivered(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->closeUndelivered($this->owned($request, $collaboration), $request->user()));
    }

    /**
     * Answer changed terms
     *
     * The brand changed the invitation after you were booked: `accept` true
     * takes the new terms, false keeps what was agreed.
     */
    public function answerTerms(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['accept' => ['required', 'boolean']]);

        return $this->present($request, $this->machine->answerTerms($this->owned($request, $collaboration), $request->user(), (bool) $data['accept']));
    }

    /**
     * Propose another date
     *
     * `slot_id` is another open date of the same invitation (see
     * `reschedule_options`). The other side accepts or declines.
     */
    public function reschedule(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['slot_id' => ['required', 'integer']]);

        return $this->present($request, $this->machine->proposeReschedule($this->owned($request, $collaboration), $request->user(), (int) $data['slot_id']));
    }

    /**
     * Accept the proposed date
     */
    public function acceptReschedule(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->acceptReschedule($this->owned($request, $collaboration), $request->user()));
    }

    /**
     * Decline (or withdraw) the proposed date
     */
    public function declineReschedule(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->declineReschedule($this->owned($request, $collaboration), $request->user()));
    }

    /** A collaboration is invisible (404) to anyone who is not one of its two parties. */
    private function owned(Request $request, Collaboration $collaboration): Collaboration
    {
        $collaboration->loadMissing('influencer.user', 'brand');
        abort_unless($collaboration->isParty($request->user()), 404);

        return $collaboration;
    }

    private function present(Request $request, Collaboration $collaboration, bool $withEvents = true): CollaborationResource
    {
        $collaboration->load(['offer.campaign', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location']);
        if ($withEvents) {
            $collaboration->load('events', 'deliveryItems');
        }

        return new CollaborationResource($collaboration);
    }
}
