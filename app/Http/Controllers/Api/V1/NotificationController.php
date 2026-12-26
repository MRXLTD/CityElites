<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Reputation;
use App\Domain\SupportDesk\SupportDesk;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Updates
     *
     * The 30 most recent updates for the signed-in account, newest first, with
     * the unread count (the Inbox's Updates tab). Chat messages are not among
     * them: they are in the conversations. Each person of a brand's team has
     * their own, about the brand they are working for.
     */
    public function index(Request $request): JsonResponse
    {
        $rows = AppNotification::query()->mine()->updates()->with('subject.brandProfile', 'subject.influencerProfile')->latest('id')->limit(30)->get();
        $elite = Reputation::elite($rows->map(fn (AppNotification $n) => $n->subject?->influencerProfile?->id));

        return response()->json([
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
            'unread' => (int) AppNotification::query()->mine()->updates()->whereNull('read_at')->count(),
        ]);
    }

    /** Older iPhone builds have support's conversations on a page of their own. */
    private static function link(string $url): string
    {
        return SupportDesk::inInbox() ? $url : (string) preg_replace('#^/inbox/(T[A-Z]{4})$#', '/me/support/$1', $url);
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
