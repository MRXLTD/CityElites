<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Billing\Billing;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Where Stripe tells us what happened to a subscription or an invoice. */
class StripeWebhookController extends Controller
{
    /** Older than this is a copy somebody kept. */
    private const SECONDS = 300;

    #[ExcludeRouteFromDocs]
    public function __invoke(Request $request, Billing $billing): JsonResponse
    {
        abort_unless($this->isFromStripe($request), 400);
        $event = $request->json()->all();
        abort_unless(is_string($event['id'] ?? null) && is_string($event['type'] ?? null), 400);
        $billing->handle($event);

        return response()->json(['received' => true]);
    }

    /** "t=<time>,v1=<signature>": the body, signed with the secret only Stripe and we know. */
    private function isFromStripe(Request $request): bool
    {
        $secret = (string) config('services.stripe.webhook_secret');
        $header = (string) $request->header('Stripe-Signature');
        if ($secret === '' || ! preg_match('/(?:^|,)t=(\d+)/', $header, $time) || abs(time() - (int) $time[1]) > self::SECONDS) {
            return false;
        }
        preg_match_all('/(?:^|,)v1=([0-9a-f]+)/', $header, $signatures);
        $right = hash_hmac('sha256', $time[1].'.'.$request->getContent(), $secret);

        return array_filter($signatures[1], fn (string $s) => hash_equals($right, $s)) !== [];
    }
}
