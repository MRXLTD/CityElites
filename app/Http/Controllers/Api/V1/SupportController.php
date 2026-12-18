<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\SupportRequestMail;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Support from the app (Me → Support, user decision 2026-12-18): the member
 * describes the problem; it lands in Admin → Messages (topic `support`) and is
 * emailed to the support address. The answer goes back by email.
 */
class SupportController extends Controller
{
    /**
     * Ask for help
     *
     * `message`: what happened, in the member's words (10 to 4000 characters).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:10', 'max:4000']]);
        $user = $request->user();

        $m = ContactMessage::create([
            'name' => (string) $user->displayName(),
            'email' => (string) $user->email,
            'topic' => 'support',
            'company' => $user->account_type === 'brand' ? $user->brandProfile?->business_name : null,
            'message' => trim($data['message']),
            'user_id' => $user->id,
            'ip' => $request->ip(),
        ]);

        if (filled(config('app.support_email'))) {
            Mail::to((string) config('app.support_email'))->send(new SupportRequestMail($m));
        }

        return response()->json(['status' => 'received'], 201);
    }
}
