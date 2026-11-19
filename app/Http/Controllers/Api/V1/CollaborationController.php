<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListCollaborationsRequest;
use App\Http\Requests\Api\V1\RequestCollaborationRequest;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CollaborationController extends Controller
{
    public function __construct(private readonly CollaborationMachine $machine) {}

    /**
     * List my collaborations
     *
     * Requests, bookings and history for the signed-in creator or brand.
     * `scope`: requests, upcoming, delivery, past or all (default).
     */
    public function index(ListCollaborationsRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = Collaboration::query()->with(['offer.campaign', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location']);

        match ($user->account_type) {
            'influencer' => $query->where('influencer_profile_id', optional($user->influencerProfile)->id ?? 0),
            'brand' => $query->where('brand_profile_id', optional($user->brandProfile)->id ?? 0),
            default => abort(403),
        };

        $statuses = match ($request->string('scope')->toString()) {
            'requests' => [Status::Requested, Status::Waitlisted],
            'upcoming' => [Status::Confirmed],
            'delivery' => [Status::CheckedIn, Status::Delivered],
            'today' => [Status::Confirmed],
            'past' => [Status::Completed, Status::Declined, Status::Expired, Status::Cancelled, Status::NoShow],
            default => null,
        };
        if ($statuses) {
            $query->whereIn('status', array_map(fn (Status $s) => $s->value, $statuses));
        }
        if ($request->string('scope')->toString() === 'today') {
            $query->whereHas('slot', fn ($q) => $q->whereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()]));
        }

        return CollaborationResource::collection($query->latest('id')->paginate(min(50, max(1, (int) $request->integer('per_page', 20)))));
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
        if ((int) $user->account_status < 1) {
            throw CollaborationException::forbidden('email_unverified');
        }
        if (! $profile->profile_completed_at) {
            throw CollaborationException::forbidden('profile_incomplete');
        }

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
     * Generate the visit pass
     *
     * Creator only, on the day. The pass lasts a few minutes; show the QR code
     * (the token) and the PIN.
     *
     * @return array{token: string, pin: string, expires_at: string}
     */
    public function pass(Request $request, Collaboration $collaboration): JsonResponse
    {
        $pass = $this->machine->issuePass($this->owned($request, $collaboration), $request->user());

        return response()->json([
            'token' => $pass['token'],
            'pin' => $pass['pin'],
            'expires_at' => $pass['expires_at']->toIso8601String(),
        ]);
    }

    /**
     * Check in a visitor
     *
     * Brand only. Send the scanned QR token or the typed PIN.
     */
    public function checkIn(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);

        return $this->present($request, $this->machine->checkIn($this->owned($request, $collaboration), $request->user(), $data['code']));
    }

    /** Submit proof of delivery */
    public function deliver(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['url' => ['nullable', 'url', 'max:500'], 'note' => ['nullable', 'string', 'max:1000']]);

        return $this->present($request, $this->machine->deliver($this->owned($request, $collaboration), $request->user(), $data['url'] ?? null, $data['note'] ?? null));
    }

    /** Approve delivery and complete the collaboration */
    public function approve(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->approve($this->owned($request, $collaboration), $request->user()));
    }

    /**
     * Request changes to a delivery
     *
     * Advertisement only. Sends the delivery back to the creator with a note;
     * the booking returns to `checked_in` and the creator resubmits.
     */
    public function requestChanges(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->present($request, $this->machine->requestChanges($this->owned($request, $collaboration), $request->user(), trim($data['note'])));
    }

    /**
     * Rate the other side
     *
     * Blind mutual rating: `positive` yes/no, once each, after check-in.
     * Each side sees the other's answer only when both have rated.
     */
    public function rate(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['positive' => ['required', 'boolean']]);

        return $this->present($request, $this->machine->rate($this->owned($request, $collaboration), $request->user(), (bool) $data['positive']));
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
            $collaboration->load('events');
        }

        return new CollaborationResource($collaboration);
    }
}
