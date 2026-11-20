<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Notifications
     *
     * The 30 most recent notifications for the signed-in account, newest first,
     * with the unread count.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = AppNotification::query()->where('user_id', $user->id)->with('subject.brandProfile', 'subject.influencerProfile')->latest('id')->limit(30)->get();

        return response()->json([
            'data' => $rows->map(fn (AppNotification $n) => [
                'id' => (int) $n->id,
                'type' => (string) $n->type,
                'category' => (string) $n->category(),
                // Names and photos are the member's current ones, never what they were when it was sent.
                'title' => (string) $n->currentTitle(),
                'body' => $n->body === null ? null : (string) $n->body,
                'url' => $n->url === null ? null : (string) $n->url,
                'image_url' => ($img = $n->currentImageUrl()) === null ? null : (string) $img,
                /** The member it is about (initials when they have no photo), or null for system rows. */
                'subject' => $n->subject ? ['name' => (string) $n->subject->displayName(), 'username' => (string) $n->subject->username] : null,
                'read' => $n->read_at !== null,
                'created_at' => (string) $n->created_at?->toIso8601String(),
            ])->values()->all(),
            'unread' => (int) AppNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    /**
     * Mark all notifications read
     */
    public function readAll(Request $request): JsonResponse
    {
        AppNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }
}
