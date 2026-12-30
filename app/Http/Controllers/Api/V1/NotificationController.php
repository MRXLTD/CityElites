<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Reputation;
use App\Domain\Notices\Waiting;
use App\Domain\SupportDesk\SupportDesk;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Support\AppVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Notifications
     *
     * Behind the bell on Home. `waiting`: what the member has to answer or do,
     * the same bookings as the number on Bookings; it stays until it is done.
     * `data`: the 30 most recent updates, newest first, without those that only
     * say what stands in `waiting`; `unread` counts every new one. Messages are
     * not among them: they are in the conversations. Each person of a brand's
     * team has their own, about the brand they are working for.
     */
    public function index(Request $request): JsonResponse
    {
        $waiting = Waiting::for($request->user());
        $new = AppNotification::query()->mine()->updates()->whereNull('read_at')->get(['id', 'type', 'url']);
        // Older iPhone builds have the updates alone.
        $rows = AppNotification::query()->mine()->updates()->with('subject.brandProfile', 'subject.influencerProfile')->latest('id')->limit(60)->get()
            ->reject(fn (AppNotification $n) => ! AppVersion::isBefore($request, AppVersion::HAS_BELL) && $waiting->covers($n))->take(30);
        $elite = Reputation::elite($rows->map(fn (AppNotification $n) => $n->subject?->influencerProfile?->id));

        return response()->json([
            'waiting' => $waiting->rows($new->toBase()),
            'data' => $rows->map(fn (AppNotification $n) => [
                'id' => (int) $n->id,
                'type' => (string) $n->type,
                'category' => (string) $n->category(),
                // Names and photos are the member's current ones, never what they were when it was sent.
                'title' => (string) $n->currentTitle(),
                /** Line one: the member it is about (user decision 2026-12-19), else the title. */
                'headline' => (string) ($n->subject ? $n->subject->displayName() : $n->currentTitle()),
                /** Line two: what happened ("moved up from the waitlist"); null for rows about nobody and messages (the body is the line). */
                'action' => $n->subject ? self::action($n->currentTitle(), (string) $n->subject->displayName()) : null,
                'body' => $n->body === null ? null : (string) $n->body,
                'url' => $n->url === null ? null : self::link((string) $n->url),
                'image_url' => ($img = $n->currentImageUrl()) === null ? null : (string) $img,
                /** The member it is about (initials when they have no photo), or null for system rows. */
                'subject' => $n->subject ? ['name' => (string) $n->subject->displayName(), 'username' => (string) $n->subject->username, 'elite' => $elite[$n->subject->influencerProfile?->id] ?? false] : null,
                'read' => $n->read_at !== null,
                'created_at' => (string) $n->created_at?->toIso8601String(),
            ])->values()->all(),
            'unread' => (int) $new->count(),
        ]);
    }

    /** iPhone builds of 0.18 have support's conversations in the Inbox. */
    private static function link(string $url): string
    {
        return SupportDesk::inInbox() ? (string) preg_replace('#^/me/support/(T[A-Z]{4})$#', '/inbox/$1', $url) : $url;
    }

    /** The title without the member's name in front: "Mia moved up" → "moved up". */
    private static function action(string $title, string $name): ?string
    {
        if ($name !== '' && str_starts_with($title, $name)) {
            $rest = ltrim(substr($title, strlen($name)), ' ,:·-');

            return $rest === '' ? null : $rest;
        }

        return $title;
    }

    /**
     * Mark all notifications read
     */
    public function readAll(Request $request): JsonResponse
    {
        AppNotification::query()->mine()->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }
}
