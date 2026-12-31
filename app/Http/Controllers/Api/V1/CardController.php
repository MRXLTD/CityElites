<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\CardStyle;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CardController extends Controller
{
    /**
     * My member card
     *
     * The creator's member card, shown full screen at the door. Its QR
     * code holds `url` (the member's public code link): scanned by a brand,
     * in the app or with a phone camera, it opens the member's profile.
     *
     * `tier` is the member's status (member, insider, club, city_elite) and
     * `tier_label` what the card prints top right (City Elite prints "Elite",
     * the card already says the app's name). `finish`/`shimmer` are what the
     * card shows: the member's pick while their status allows it, else
     * Standard and Matte. `unlocked` lists what they can pick now.
     * `early_access` is how many hours before everyone else each status sees a
     * new invitation (empty: everybody at once).
     *
     * @response array{code: string, number: string, name: string, handle: string, image_url: string|null, member_since: string, tier: string, tier_label: string, badge: array{tier: string, label: string}|null, completed: int, finish: string, shimmer: string, unlocked: array{finishes: list<string>, shimmers: list<string>}, early_access: list<array{status: string, label: string, hours: int}>, url: string}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $p = $user->influencerProfile;
        abort_unless($user->account_type === 'influencer' && $p, 403);
        // Once the card has been on a screen, others may have seen its number:
        // it no longer activates the account (see AuthController::activate).
        if (! $user->card_activated_at) {
            $user->forceFill(['card_activated_at' => now()])->save();
        }

        $standing = Reputation::forCreator($p);
        $badge = $standing['badge'] ? ['tier' => (string) $standing['badge']['tier'], 'label' => (string) $standing['badge']['label']] : null;
        $status = (string) $standing['status'];
        $shown = CardStyle::shown($user, $status);

        return response()->json([
            'code' => (string) $user->code,
            /** 8 digits; shown as two blocks of four. */
            'number' => $user->cardNumber(),
            'name' => (string) ($p->known_as ?: $user->name),
            'handle' => (string) $user->username,
            'image_url' => $p->profileImageUrl(),
            'member_since' => (string) $user->created_at->toIso8601String(),
            'tier' => $status,
            'tier_label' => $status === 'city_elite' ? w('Elite') : w(Reputation::LABELS[$status]),
            'badge' => $badge,
            'completed' => (int) $standing['completed'],
            'finish' => $shown['finish'],
            'shimmer' => $shown['shimmer'],
            'unlocked' => ['finishes' => CardStyle::finishesFor($status), 'shimmers' => CardStyle::shimmersFor($status)],
            'early_access' => EarlyAccess::ladder(),
            'url' => url('/'.$user->code),
        ]);
    }

    /**
     * Asked at the door
     *
     * While the card is on the screen: the brand that has just scanned it may
     * offer one of its invitations (a walk-in). `booking` is what to agree to,
     * with POST /collaborations/{code}/accept or /decline; null: nothing.
     *
     * @return array{booking: array{code: string, brand: string, title: string, cover_url: string|null, content_summary: string|null, reward: string|null}|null}
     */
    public function walkIn(Request $request): array
    {
        $p = $request->user()->influencerProfile;
        abort_unless($p, 403);
        $c = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::Requested->value)->where('walk_in', true)->where('initiated_by', 'brand')
            ->where('answer_by', '>', now())->with('offer', 'brand')->latest('id')->first();

        return ['booking' => $c === null ? null : [
            'code' => (string) $c->code,
            'brand' => (string) $c->brand->business_name,
            'title' => (string) $c->offer->displayName(),
            'cover_url' => $c->offer->featureImageUrl(),
            'content_summary' => Content::summary($c->agreed()['content'] ?? []) ?? ($c->offer->collaboration_type === 'attendance' ? null : w(Offer::COLLABORATION_TYPES[$c->offer->collaboration_type])),
            'reward' => ($words = $c->agreed()['rewards'][0]['details'] ?? null) === null ? null : (string) $words,
        ]];
    }
}
