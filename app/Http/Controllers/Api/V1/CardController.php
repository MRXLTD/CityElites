<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\TierResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CardController extends Controller
{
    /**
     * My member card
     *
     * The creator's City Elites card, shown full screen at the door. Its QR
     * code holds `url` (the member's public code link): scanned by a brand,
     * in the app or with a phone camera, it opens the member's profile.
     *
     * @response array{code: string, number: string, name: string, handle: string, image_url: string|null, member_since: string, tier: string, badge: array{tier: string, label: string}|null, completed: int, finish: string, shimmer: string, url: string}
     */
    public function __invoke(Request $request, TierResolver $tiers): JsonResponse
    {
        $user = $request->user();
        $p = $user->influencerProfile;
        abort_unless($user->account_type === 'influencer' && $p, 403);

        $standing = Reputation::forCreator($p);
        $badge = $standing['badge'] ? ['tier' => (string) $standing['badge']['tier'], 'label' => (string) $standing['badge']['label']] : null;

        return response()->json([
            'code' => (string) $user->code,
            /** 8 digits; shown as two blocks of four. */
            'number' => $user->cardNumber(),
            'name' => (string) ($p->known_as ?: $user->name),
            'handle' => (string) $user->username,
            'image_url' => $p->profileImageUrl(),
            'member_since' => (string) $user->created_at->toIso8601String(),
            'tier' => (string) $tiers->tierFor($p),
            'badge' => $badge,
            'completed' => (int) $standing['completed'],
            'finish' => (string) ($user->card_finish ?: 'lime'),
            'shimmer' => (string) ($user->card_shimmer ?: 'sheen'),
            'url' => url('/'.$user->code),
        ]);
    }
}
