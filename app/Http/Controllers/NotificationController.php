<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Drives both the footer-bar Chats icon AND the notification banner/
 * chime feature off the SAME global poll — this replaces the old
 * standalone ChatController::unreadStatus()/`/chats/unread-status`
 * rather than adding a second interval alongside it (explicit steer:
 * "we're already polling to know when to update the bottom menu icon").
 * app-notifications.js is the client-side half — this endpoint only
 * ever reports facts, every "should this actually show a banner/play a
 * chime right now" decision (current page, per-user banner/sound
 * preference) is made there.
 */
class NotificationController extends Controller
{
    private const HISTORY_LIMIT = 20;

    /**
     * `since` is the server's own clock at the last check (seeded from
     * $serverTime rendered into layouts/app.blade.php on first load,
     * then from this response's own server_time on every poll after) —
     * never the browser's clock, same clock-skew avoidance already
     * established by chat/show.blade.php's own poll cursor.
     */
    public function poll(Request $request): JsonResponse
    {
        $user = $request->user();

        $since = $request->query('since')
            ? Carbon::parse($request->query('since'))
            : now()->subMinute();

        $notifications = AppNotification::where('user_id', $user->id)
            ->where('created_at', '>', $since)
            ->oldest('id')
            ->get();

        if ($notifications->isNotEmpty()) {
            AppNotification::whereIn('id', $notifications->pluck('id'))->update(['read_at' => now()]);
        }

        return response()->json([
            'unread_messages' => $user->hasUnreadMessages(),
            'notifications' => $notifications->map(fn (AppNotification $notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->title,
                'body' => $notification->body,
                'url' => $notification->url,
                'image_url' => $notification->image_url,
                'icon' => $notification->icon(),
                'category' => $notification->category(),
                'chime' => $notification->chime(),
            ])->values(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * The sidebar's "Notifications" page — read-only history, capped at
     * the 20 most recent regardless of read state (read_at only tracks
     * whether poll() has already delivered a live banner for a row, not
     * whether it belongs in this list) and available regardless of this
     * account's own banner/sound preference toggles — those only gate
     * the LIVE poll's behavior, not this history.
     */
    public function index(Request $request): View
    {
        $notifications = AppNotification::where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get();

        return view('notifications.index', ['notifications' => $notifications]);
    }
}
