<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Team\Acting;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Check-in at the door. The creator shows their Member card: the brand scans
 * it (or types its card number when the camera cannot read it), compares the
 * photo, and confirms one of today's bookings (user decision 2026-12-18: no
 * PIN in the apps any more; the `code` route stays for older clients).
 */
class ScanController extends Controller
{
    private const WITH = ['offer.campaign', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location'];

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
     * @response array{member: array{code: string, name: string, username: string, image_url: string, badge: array{tier: string, label: string}|null}, bookings: CollaborationResource[]}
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
        ]);
    }

    /**
     * Check in a visitor
     *
     * Send the booking (`collaboration_id`, one of today's) with either the
     * scanned card's member code (`card`, after comparing the photo) or the
     * creator's 4-digit PIN for that booking (`code`). Throttled; repeated
     * wrong PINs lock the PIN.
     */
    public function __invoke(Request $request): CollaborationResource
    {
        $data = $request->validate([
            'collaboration_id' => ['required', 'integer'],
            /** The member code from the scanned card (MXXXX). */
            'card' => ['nullable', 'required_without:code', 'string', 'max:16'],
            /** The creator's PIN for this booking (older clients only). */
            'code' => ['nullable', 'required_without:card', 'string', 'max:16'],
            /** true when staff typed the card number instead of scanning. */
            'typed' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $brand = $user->brandProfile;
        abort_unless($brand, 403);

        $collaboration = Collaboration::query()->where('brand_profile_id', $brand->id)->where('status', Status::Confirmed->value)->find($data['collaboration_id']);
        if (! $collaboration) {
            $this->throttle($request);
            RateLimiter::hit('collab-checkin:'.Acting::login($request)->id, 60);
            throw CollaborationException::pass('invalid');
        }

        $checkedIn = ! empty($data['card'])
            ? $this->machine->checkInByCard($collaboration, $user, $data['card'], ! empty($data['typed']) ? 'card_number' : 'card')
            : $this->machine->checkIn($collaboration, $user, $data['code']);
        $checkedIn->load([...self::WITH, 'events']);

        return new CollaborationResource($checkedIn);
    }

    /** @return Builder<Collaboration> Confirmed bookings with this brand whose date is today. */
    private function today(int $brandId): Builder
    {
        return Collaboration::query()
            ->where('brand_profile_id', $brandId)
            ->where('status', Status::Confirmed->value)
            ->visitOn();
    }

    private function throttle(Request $request): void
    {
        if (RateLimiter::tooManyAttempts('collab-checkin:'.Acting::login($request)->id, (int) config('collaboration.checkin_attempts_per_minute'))) {
            throw CollaborationException::tooManyAttempts();
        }
    }
}
