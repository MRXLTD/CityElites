<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CollaborationResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class ScanController extends Controller
{
    public function __construct(private readonly CollaborationMachine $machine) {}

    /**
     * Check in a visitor
     *
     * Send the scanned QR token on its own: it identifies the booking. Or send
     * the 4-digit PIN together with the `collaboration_id` picked from today's
     * arrivals. Shares the check-in throttle and the burn-after-misses rule.
     */
    public function __invoke(Request $request): CollaborationResource
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            /** Required with a PIN. Not needed for a QR token. */
            'collaboration_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $brand = $user->brandProfile;
        abort_unless($brand, 403);

        $key = 'collab-checkin:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('collaboration.checkin_attempts_per_minute'))) {
            throw CollaborationException::tooManyAttempts();
        }

        $code = trim($data['code']);
        $query = Collaboration::query()->where('brand_profile_id', $brand->id)->where('status', Status::Confirmed->value);
        $collaboration = strlen($code) > 8
            ? $query->where('pass_token', $code)->first()
            : (isset($data['collaboration_id']) ? $query->find($data['collaboration_id']) : null);

        if (! $collaboration) {
            RateLimiter::hit($key, 60);
            throw CollaborationException::pass('invalid');
        }

        $checkedIn = $this->machine->checkIn($collaboration, $user, $code);
        $checkedIn->load(['offer.campaign', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location', 'events']);

        return new CollaborationResource($checkedIn);
    }
}
