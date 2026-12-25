<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Notices\AdminAlerts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Contact\ContactRequest;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;

/**
 * The public Contact page.
 *
 * @unauthenticated
 */
class ContactController extends Controller
{
    /**
     * Send a message
     *
     * Stores the message for the team (Admin → Messages). Five an hour per
     * address. A filled-in hidden `website` field is answered the same way
     * but nothing is kept.
     *
     * @response 202 array{status: string}
     */
    public function store(ContactRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (blank($data['website'] ?? null)) {
            AdminAlerts::contact(ContactMessage::create([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'topic' => $data['topic'],
                'company' => filled($data['company'] ?? null) ? trim($data['company']) : null,
                'message' => trim($data['message']),
                'user_id' => $request->user('sanctum')?->id,
                'ip' => $request->ip(),
            ]));
        }

        return response()->json(['status' => 'received'], 202);
    }
}
