<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Membership\Setup;
use App\Domain\Team\Acting;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Check-in at the door. The creator shows their Member card: the brand scans
 * it (or types its card number when the camera cannot read it), compares the
 * photo, and confirms one of today's bookings (user decision 2026-12-18).
 */
class ScanController extends Controller
{
    private const WITH = ['offer', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location'];

    public function __construct(private readonly CollaborationMachine $machine) {}

    /**
     * Look up a scanned Member card
     *
     * `member` is the code in the card's QR (MXXXX) or the card number typed
     * by staff (8 digits, spaces allowed; checked before any lookup: a number
     * that fails the check is `pass_invalid_number`). Returns who it belongs to
     * and their bookings with you that can be checked in today. Nothing changes
     * until you confirm with POST /house/scan.
     *
     * `others`: what they have with you on another day, or have asked for: send
     * it to POST /house/scan with `today` true and they are in at once (an
     * invitation of yours they never answered: they agree to it on their phone).
     * `invitations`: your live ones, for a walk-in (POST /house/scan/walk-in).
     *
     * @response array{member: array{code: string, name: string, username: string, image_url: string, badge: array{tier: string, label: string}|null}, bookings: CollaborationResource[], others: CollaborationResource[], invitations: list<array{code: string, title: string, cover_url: string|null, content_summary: string|null}>}
     */
    public function card(Request $request, string $member): JsonResponse
    {
        $brand = $request->user()->brandProfile;
        abort_unless($brand, 403);
        $this->throttle($request);

        $digits = preg_replace('/\s+/', '', $member);
        if (ctype_digit($digits)) {
            if (! User::isCardNumber($digits)) {
                RateLimiter::hit('collab-checkin:'.Acting::login($request)->id, 60);
                throw CollaborationException::pass('invalid_number');
            }
            $user = User::query()->where('card_number', $digits)->where('account_type', 'influencer')->whereNull('suspended_at')->first();
        } else {
            $user = User::query()->where('code', strtoupper($member))->where('account_type', 'influencer')->whereNull('suspended_at')->first();
        }
        if (! $user?->influencerProfile) {
            RateLimiter::hit('collab-checkin:'.Acting::login($request)->id, 60);
            throw CollaborationException::pass('unknown_card');
        }

        $bookings = $this->today($brand->id)->where('influencer_profile_id', $user->influencerProfile->id)->with(self::WITH)->get();

        $others = Collaboration::query()->where('brand_profile_id', $brand->id)->where('influencer_profile_id', $user->influencerProfile->id)->visits()
            ->whereIn('status', [Status::Confirmed->value, Status::Requested->value, Status::Waitlisted->value])->whereNotIn('id', $bookings->pluck('id'))
            ->with(self::WITH)->orderBy('id')->get();
        $live = Offer::query()->bookable()->where('brand_profile_id', $brand->id)->where('status', 'active')->where('collaboration_type', '!=', 'gift')
            // Not what they are in the middle of, their content included.
            ->whereNotIn('id', Collaboration::query()->where('influencer_profile_id', $user->influencerProfile->id)->whereIn('status', Status::activeValues())->select('offer_id'))->latest('id')->limit(50)->get()->reject(fn (Offer $o) => $o->isRemote());

        return response()->json([
            'member' => [
                'code' => (string) $user->code,
                'name' => (string) $user->displayName(),
                'username' => (string) $user->username,
                'image_url' => (string) $user->profileImageUrl(),
                /** Reputation badge (Well regarded / City Elite). */
                'badge' => Reputation::forCreator($user->influencerProfile)['badge'],
            ],
            'bookings' => CollaborationResource::collection($bookings)->resolve(),
            'others' => CollaborationResource::collection($others)->resolve(),
            'invitations' => $live->map(fn (Offer $o) => ['code' => (string) $o->code, 'title' => (string) $o->displayName(), 'cover_url' => $o->featureImageUrl(), 'content_summary' => Content::summary($o->content)])->values()->all(),
        ]);
    }

    /**
     * Check in a visitor
     *
     * Send the booking (`collaboration_id`, one of today's, or with `today` any
     * other of theirs) with the scanned card's member code (`card`), after
     * comparing the photo. Throttled.
     */
    public function __invoke(Request $request): CollaborationResource
    {
        $data = $request->validate([
            'collaboration_id' => ['required', 'integer'],
            /** The member code from the scanned card (MXXXX). */
            'card' => ['required', 'string', 'max:16'],
            /** true when staff typed the card number instead of scanning. */
            'typed' => ['nullable', 'boolean'],
            /** Their booking is for another day, or not answered yet: move it to today. */
            'today' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $brand = $user->brandProfile;
        abort_unless($brand, 403);

        $this->throttle($request);
        $collaboration = Collaboration::query()->where('brand_profile_id', $brand->id)->whereIn('status', ! empty($data['today']) ? [Status::Confirmed->value, Status::Requested->value, Status::Waitlisted->value] : [Status::Confirmed->value])->find($data['collaboration_id']);
        if (! $collaboration) {
            RateLimiter::hit('collab-checkin:'.Acting::login($request)->id, 60);
            throw CollaborationException::pass('invalid');
        }

        try {
            $method = ! empty($data['typed']) ? 'card_number' : 'card';
            $checkedIn = match (true) {
                empty($data['today']) => $this->machine->checkInByCard($collaboration, $user, $data['card'], $method),
                $collaboration->status === Status::Confirmed => $this->machine->checkInToday($collaboration, $user, $data['card'], $method),
                default => $this->machine->walkIn($user, $collaboration->influencer, $collaboration->offer, $data['card']),
            };
        } catch (CollaborationException $e) {
            RateLimiter::hit('collab-checkin:'.Acting::login($request)->id, 60);
            throw $e;
        }
        $checkedIn->load([...self::WITH, 'events']);

        return new CollaborationResource($checkedIn);
    }

    /**
     * Let in a walk-in
     *
     * Somebody nobody expected, for one of your live invitations (`invitation`,
     * its code). They agree to it on their own phone and are checked in with
     * that; the answer is `requested` until then. Good for two hours.
     */
    public function walkIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'invitation' => ['required', 'string', 'max:5'],
            /** The member code from the scanned card (MXXXX). */
            'card' => ['required', 'string', 'max:16'],
            /** Where they are, if the invitation has several places. */
            'location_id' => ['nullable', 'integer'],
        ]);
        $brand = $request->user()->brandProfile;
        abort_unless($brand, 403);
        $this->throttle($request);
        Setup::require($request->user());
        $offer = Offer::query()->where('brand_profile_id', $brand->id)->where('code', strtoupper($data['invitation']))->first();
        $creator = User::query()->where('code', strtoupper($data['card']))->where('account_type', 'influencer')->whereNull('suspended_at')->first()?->influencerProfile;
        if (! $offer || ! $creator) {
            RateLimiter::hit('collab-checkin:'.Acting::login($request)->id, 60);
            throw CollaborationException::pass('invalid');
        }
        $c = $this->machine->walkIn($request->user(), $creator, $offer, $data['card'], isset($data['location_id']) ? (int) $data['location_id'] : null);
        $c->load([...self::WITH, 'events']);

        return (new CollaborationResource($c))->response()->setStatusCode(201);
    }

    /** @return Builder<Collaboration> Confirmed bookings with this brand whose date is today. */
    private function today(int $brandId): Builder
    {
        return Collaboration::query()
            ->where('brand_profile_id', $brandId)
            ->where('status', Status::Confirmed->value)
            ->whereDoesntHave('location', fn ($q) => $q->where('remote', true))
            ->visitOn();
    }

    private function throttle(Request $request): void
    {
        if (RateLimiter::tooManyAttempts('collab-checkin:'.Acting::login($request)->id, (int) config('collaboration.checkin_attempts_per_minute'))) {
            throw CollaborationException::tooManyAttempts();
        }
    }
}
