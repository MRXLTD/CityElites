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
        $rows = AppNotification::query()->where('user_id', $user->id)->latest('id')->limit(30)->get();

        return response()->json([
            'data' => $rows->map(fn (AppNotification $n) => [
                'id' => (int) $n->id,
                'type' => (string) $n->type,
                'category' => (string) $n->category(),
                'title' => (string) $n->title,
                'body' => $n->body === null ? null : (string) $n->body,
                'url' => $n->url === null ? null : (string) $n->url,
                'image_url' => $n->image_url === null ? null : (string) $n->image_url,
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
