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
use App\Support\AppVersion;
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
    /** The order of the past, one kind after the other. */
    private const PAST = [Status::Delivered, Status::CheckedIn, Status::Disputed, Status::Completed, Status::NoShow, Status::NotDelivered, Status::Cancelled, Status::Declined, Status::Expired];

    public function __construct(private readonly CollaborationMachine $machine) {}

    /**
     * List my collaborations
     *
     * Requests, bookings and history for the signed-in creator or brand.
     * `scope`: now, requests, sent, upcoming, delivery, past or all (default). `now` is what
     * is going on, by `stage` (happening, arrival, gift, delivery, completed as long as
     * it can be rated); upcoming begins where it ends. Upcoming
     * and today list the soonest visit first, the others the newest.
     *
     * A brand's requests are the ones it received, those of creators with a
     * higher status first; those it sent to creators are `sent`. `past` comes together by how
     * it ended.
     */
    public function index(ListCollaborationsRequest $request): AnonymousResourceCollection
    {
        $query = $this->mine($request)->with(['offer', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location']);
        $scope = $request->string('scope')->toString();
        $this->scoped($query, $scope);
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        // Together by how they ended, as the apps put a heading over each (user decision 2026-12-30).
        if ($scope === 'past') {
            $order = array_map(fn (Status $s) => $s->value, self::PAST);
            $query->orderByRaw('array_position(array['.implode(',', array_fill(0, count($order), '?')).']::text[], status::text)', $order)
                ->orderByDesc(OfferSlot::query()->select('starts_at')->whereColumn('offer_slots.id', 'collaborations.offer_slot_id'));
        }
        if ($scope === 'requests' && $this->forBrand($request)) {
            $query->highestStatusFirst();
        }
        // What is ahead reads by date, the soonest first; what is over by its last visit, the rest newest first.
        if (in_array($scope, ['upcoming', 'today'], true)) {
            $query->orderBy(OfferSlot::query()->select('starts_at')->whereColumn('offer_slots.id', 'collaborations.offer_slot_id'));
        }

        return CollaborationResource::collection($query->latest('id')->paginate(min(50, max(1, (int) $request->integer('per_page', 20)))));
    }

    /**
     * Count my collaborations per scope
     *
     * For the badges on the list tabs. Past is history, so it is not counted;
     * `to_approve` is the content waiting for a brand, `to_answer` the requests this side
     * has to answer.
     *
     * @response array{now: int, requests: int, sent: int, today: int, upcoming: int, delivery: int, to_approve: int, to_answer: int}
     */
    public function counts(Request $request): JsonResponse
    {
        $counts = [];
        foreach (['now', 'requests', 'sent', 'today', 'upcoming', 'delivery'] as $scope) {
            $counts[$scope] = (int) $this->scoped($this->mine($request), $scope)->count();
        }
        $counts['to_approve'] = $this->forBrand($request) ? (int) $this->mine($request)->where('status', Status::Delivered->value)->count() : 0;

        $counts['to_answer'] = (int) $this->mine($request)->where('status', Status::Requested->value)->where('initiated_by', $this->forBrand($request) ? 'influencer' : 'brand')->count();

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
            // What is still on its way is under Now; older iPhone builds look for it here.
            'past' => [...($this->forBrand(request()) && AppVersion::isBefore(request(), AppVersion::HAS_NOW) ? [Status::Delivered, Status::CheckedIn] : []), Status::Completed, Status::Declined, Status::Expired, Status::Cancelled, Status::NoShow, Status::NotDelivered, Status::Disputed],
            default => null,
        };
        if ($statuses) {
            $query->whereIn('status', array_map(fn (Status $s) => $s->value, $statuses));
        }
        if ($scope === 'today') {
            $query->visitOn();
        }
        $party = $this->forBrand(request()) ? 'brand' : 'influencer';
        if ($scope === 'now') {
            $query->goingOn($party);
        } elseif ($scope === 'upcoming' && ! AppVersion::isBefore(request(), AppVersion::HAS_NOW)) {
            $query->whereKeyNot((clone $query)->goingOn($party)->pluck('id'));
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
        abort_unless($profile, 403, w('Only creators can request invitations.'));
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
        ], ['ad_labelled.accepted' => w('Mark your content as an ad first, then tick the box.'), 'links.*.url' => w('That link isn’t complete. Copy it once more.'), 'links.*.distinct' => w('The same link is there twice.'), 'links.max' => w('You can hand in up to {max} links.', ['max' => DeliveryItem::MAX])]);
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
        abort_unless(in_array('deliver', $c->availableActionsFor($request->user()), true), 409, w('Pictures go with your content, after the visit.'));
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
        $c->loadMissing('offer', 'slot', 'location', 'brand', 'influencer.user');

        return response(VisitCalendar::file($c, $party), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$c->code.'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Complete a collaboration
     *
     * Brands, whenever they are content: from the check-in on, also before the
     * content is handed in. It opens the ratings.
     */
    public function complete(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->complete($this->owned($request, $collaboration), $request->user()));
    }

    /**
     * Give the address for a gift
     *
     * Creators, once a gift that comes by post is theirs. Only this brand sees
     * it, and we delete it 30 days after the gift has arrived. Sending it again
     * corrects it, until the brand has posted the gift.
     */
    public function giftAddress(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'line1' => ['required', 'string', 'max:200'],
            'line2' => ['nullable', 'string', 'max:200'],
            'postal_code' => ['required', 'string', 'max:20'],
            'city' => ['required', 'string', 'max:120'],
            'country' => ['required', 'string', 'max:80'],
        ]);

        return $this->present($request, $this->machine->giveAddress($this->owned($request, $collaboration), $request->user(), [
            'name' => $data['name'], 'line1' => $data['line1'], 'line2' => $data['line2'] ?? null, 'postal_code' => $data['postal_code'], 'city' => $data['city'], 'country' => $data['country'],
        ]));
    }

    /** Say that a gift is on its way (brands), with a tracking link or a word if you like */
    public function giftSent(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);

        return $this->present($request, $this->machine->giftSent($this->owned($request, $collaboration), $request->user(), $data['note'] ?? null));
    }

    /** Say that the gift has arrived (creators): that completes it */
    public function received(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->received($this->owned($request, $collaboration), $request->user()));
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
     * for 7 days from the completion on. A gift is not rated. Each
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
     * Start a collaboration
     *
     * Creators, on the day, with a brand that has no place of its own (`remote`):
     * in place of the card. The brand may confirm it or say that it did not happen.
     */
    public function start(Request $request, Collaboration $collaboration): CollaborationResource
    {
        return $this->present($request, $this->machine->start($this->owned($request, $collaboration), $request->user()));
    }

    /**
     * Say whether the creator came
     *
     * After a visit nobody was scanned for: first the brand is asked, after
     * three days of silence the creator (`arrived` / `not_arrived` in
     * `available_actions`). Without a place of its own the brand answers the
     * same way once the creator has started.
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
        $collaboration->load(['offer', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location']);
        if ($withEvents) {
            $collaboration->load('events', 'deliveryItems');
        }

        return new CollaborationResource($collaboration);
    }
}
