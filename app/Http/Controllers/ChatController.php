<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * In-app chat, shared by both account types — a brand and an influencer
 * viewing the SAME Conversation each see it from their own side (whoever
 * is NOT the current viewer's own messages render as "incoming"). "Simple
 * send + reload/poll" model per explicit decision, not real-time/
 * WebSocket-based — matches this app's existing architecture (no
 * broadcasting/queue infrastructure exists anywhere in it today): sending
 * is a plain POST, and the open conversation polls for new messages every
 * few seconds via a GET with an `after_id` cursor. That same poll also
 * carries read-receipt/typing/edit/unsend state (see poll() below) rather
 * than adding separate endpoints/intervals for each — one 4s cycle already
 * running on every open conversation, so piggybacking is cheaper than a
 * second leak-prone setInterval per CLAUDE.md's own Turbo Drive gotchas.
 */
class ChatController extends Controller
{
    private const TYPING_CACHE_TTL_SECONDS = 6;

    /**
     * The "Chats" bottom-nav tab / sidebar link destination —
     * theme-source/page-chat-list.html's list pattern. Each row shows
     * the OTHER party (brand sees the influencer's name, influencer sees
     * the brand's business name) and the latest message preview.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $profile = $this->currentProfile($user);

        abort_unless($profile, 404);

        $conversations = $profile->conversations()
            ->with([
                'brandProfile.user',
                'influencerProfile.user',
                'latestMessage',
            ])
            ->get()
            ->sortByDesc(fn (Conversation $conversation) => $conversation->latestMessage->first()?->created_at ?? $conversation->created_at)
            ->values();

        // A raw ->body would be blank for an attachment message or an
        // event card (both are body-less by design) — previewText()
        // handles that, but chat/index.blade.php's own INITIAL render
        // is server-side, not the AJAX listUpdates() poll that already
        // called it below; decorating it here too means the first paint
        // and every later poll agree, instead of a several-second flash
        // of "No messages yet." until the first poll corrects it.
        $conversations->each(function (Conversation $conversation) {
            $conversation->preview = $this->previewText($conversation->latestMessage->first());
        });

        return view('chat.index', [
            'conversations' => $conversations,
            'accountType' => $user->account_type,
        ]);
    }

    /**
     * /chats/@{username} — the conversation with that specific user,
     * found or created on the fly (Conversation::findOrCreateFor(), the
     * same helper InfluencerProfileController::message() and
     * BrandApplicationController::updateStatus() already use for the
     * identical "jump straight into a chat with them" need). Reached
     * from chat/index.blade.php's own row links, plus everywhere else
     * in the app that lands on a conversation directly. The two users
     * must be opposite account types — a Conversation only ever exists
     * between one brand and one influencer, so chatting with someone of
     * your own account type isn't a real destination.
     */
    public function showByUsername(Request $request, string $username): View
    {
        $user = $request->user();
        $profile = $this->currentProfile($user);

        abort_unless($profile, 404);

        $otherUser = User::where('username', $username)->firstOrFail();

        abort_unless($otherUser->account_type !== $user->account_type, 404);

        $otherProfile = $otherUser->account_type === 'brand'
            ? $otherUser->brandProfile
            : $otherUser->influencerProfile;

        abort_unless($otherProfile, 404);

        $conversation = $user->account_type === 'brand'
            ? Conversation::findOrCreateFor($profile->id, $otherProfile->id)
            : Conversation::findOrCreateFor($otherProfile->id, $profile->id);

        return $this->show($request, $conversation);
    }

    /**
     * The message thread itself — theme-source/page-chat.html's speech-
     * bubble pattern, with OUTGOING (the current viewer's own messages)
     * using the accent bg-highlight colour per explicit request
     * ("outgoing chat bubbles in the user's selected theme colour") —
     * the template actually colours the opposite side by default, see
     * chat/show.blade.php's own comment for the swap. Opening a
     * conversation marks every message NOT sent by the current user as
     * read. Soft-deleted (unsent) messages are excluded automatically —
     * SoftDeletes' global scope on Message means an unsent message never
     * reaches this query at all, no explicit filtering needed here.
     */
    public function show(Request $request, Conversation $conversation): View
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);

        $conversation->load(['brandProfile', 'influencerProfile.user']);

        $messages = $conversation->messages()
            ->with('sender')
            ->orderBy('created_at')
            ->get();

        $messages->where('sender_user_id', '!=', $user->id)
            ->whereNull('read_at')
            ->each(fn (Message $message) => $message->update(['read_at' => now()]));

        $otherPartyName = $user->account_type === 'brand'
            ? $conversation->influencerProfile->user->name
            : $conversation->brandProfile->business_name;

        return view('chat.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'otherPartyName' => $otherPartyName,
            // Seeds the client's "since" cursor for poll()'s edit/unsend
            // sync (see poll() below) — using the SERVER's own clock as
            // the very first value avoids any client/server clock-skew
            // ever entering the comparison.
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    /**
     * Send a message. JSON in, JSON out (the page appends the bubble
     * itself rather than reloading, for a chat-like feel) — the OTHER
     * party picks it up via the polling GET below, not a push.
     */
    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $message = $conversation->messages()->create([
            'sender_user_id' => $user->id,
            'body' => $validated['body'],
        ]);

        $conversation->touch();

        return response()->json($this->formatMessage($message));
    }

    /**
     * Edit a previously-sent TEXT message (attachments/locations have
     * nothing to "edit", and an event card is system-generated, never
     * user-editable). Restricted to the message's own sender — "both
     * conversation participants can edit their own messages" doesn't
     * mean either can edit the other's — and to Message::isEditable()'s
     * 15-minute window.
     */
    public function updateMessage(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);
        $this->authorizeOwnMessage($message, $conversation, $user);

        abort_unless($message->attachment_type === null && ! $message->isEventCard(), 422);
        abort_unless($message->isEditable(), 422, 'This message can no longer be edited.');

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $message->update([
            'body' => $validated['body'],
            'edited_at' => now(),
        ]);

        return response()->json($this->formatMessage($message));
    }

    /**
     * Unsend — a real delete, via Message's SoftDeletes (see the
     * add_events_and_edit_state_to_messages_table migration for why):
     * once soft-deleted, the row silently drops out of every existing
     * query (messages(), latestMessage(), unread checks, the reply-time
     * stat) with no tombstone bubble anywhere. A stored attachment file
     * is removed from disk too — soft-deleting the ROW doesn't reclaim
     * the FILE on its own. Same ownership + 15-minute window as editing.
     */
    public function destroyMessage(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);
        $this->authorizeOwnMessage($message, $conversation, $user);

        abort_unless(! $message->isEventCard(), 422);
        abort_unless($message->isUnsendable(), 422, 'This message can no longer be unsent.');

        if ($message->attachment_path) {
            Storage::disk('public')->delete($message->attachment_path);
        }

        $message->delete();

        return response()->json(['success' => true]);
    }

    /**
     * File/Photo/Camera/Location attachments — theme-source/page-
     * chat.html's #menu-upload sheet (File/Photo/Video/Camera/Location),
     * minus Video, which wasn't asked for. An attachment message has no
     * body (see the add_attachments_to_messages_table migration — body
     * is nullable now specifically for this). File and Photo both
     * upload a real file to the SAME public disk/symlink campaign cover
     * images already use (storage/app/public/chat-attachments/, no new
     * storage:link needed); Location is just lat/lng, no file at all.
     * Photo gets a lightweight resize-and-webp pass (matching this app's
     * one other image pipeline, CampaignController::uploadCoverImage())
     * — capped by longest edge, NOT cropped to a fixed ratio, since a
     * chat photo should keep its own aspect ratio unlike a cover image.
     * File is stored as-is (no image processing applies), restricted to
     * document types only (pdf/doc/docx/xls/xlsx/ppt/pptx/txt/csv) —
     * deliberately excludes images (Photo/Camera already cover those)
     * and archives, matching explicit instruction to keep this narrow.
     */
    public function attach(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:file,photo,location'],
        ]);

        $attributes = [
            'sender_user_id' => $user->id,
            'attachment_type' => $validated['type'],
        ];

        if ($validated['type'] === 'location') {
            $coords = $request->validate([
                'lat' => ['required', 'numeric', 'between:-90,90'],
                'lng' => ['required', 'numeric', 'between:-180,180'],
            ]);

            $attributes['attachment_lat'] = $coords['lat'];
            $attributes['attachment_lng'] = $coords['lng'];
        } elseif ($validated['type'] === 'photo') {
            $request->validate([
                'attachment' => ['required', 'file', 'image', 'max:10240'],
            ]);

            $attributes['attachment_path'] = $this->storePhoto($request->file('attachment'));
        } else {
            // Document types only, deliberately — Photo/Camera already
            // cover images, so "File" doesn't need to overlap with those,
            // and this is a strict ALLOWLIST (mimes: only ever PASSES a
            // listed type; nothing else gets through), so bin/exe/dmg/
            // php/js/sql/etc. were never reachable regardless — this
            // isn't a blocklist that needs remembering to extend.
            $request->validate([
                'attachment' => [
                    'required', 'file', 'max:10240',
                    'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv',
                ],
            ]);

            $file = $request->file('attachment');
            $attributes['attachment_path'] = $this->storeFile($file);
            $attributes['attachment_name'] = $file->getClientOriginalName();
            $attributes['attachment_size'] = $file->getSize();
        }

        $message = $conversation->messages()->create($attributes);

        $conversation->touch();

        return response()->json($this->formatMessage($message));
    }

    /**
     * Marks the current user as actively typing in this conversation —
     * called (debounced client-side) while composing, not on every
     * keystroke. Deliberately Cache, not a DB column: this is transient
     * UI-only state with a few seconds' relevance, not something that
     * needs to survive a restart or ever be queried historically — a
     * short TTL entry is the whole mechanism, no explicit "stopped
     * typing" call needed (see poll()'s own read of this key).
     */
    public function typing(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);

        Cache::put($this->typingCacheKey($conversation, $user->id), true, now()->addSeconds(self::TYPING_CACHE_TTL_SECONDS));

        return response()->json(['success' => true]);
    }

    /**
     * Polled every few seconds by the open conversation screen. Four
     * independent pieces of state ride along on the one request:
     *
     * - messages: brand new messages from the OTHER party (id > after_id,
     *   the original behavior, unchanged).
     * - updated_messages: the other party's ALREADY-seen messages
     *   (id <= after_id) edited since $since — catches a live edit to a
     *   message this viewer already has rendered.
     * - deleted_message_ids: the other party's ALREADY-seen messages
     *   unsent since $since — an unsent message is soft-deleted (see
     *   Message::isUnsendable()'s own comment), so it drops out of the
     *   two queries above entirely; onlyTrashed() is the only way to
     *   still find it, purely to hand back its id so the client can
     *   remove that bubble from its own already-rendered DOM.
     * - read_up_to: the highest id among MY OWN messages the other party
     *   has read — drives the sent/read checkmark on my own bubbles.
     *   Recomputed fresh every poll rather than diffed, since it's a
     *   single cheap MAX() and always-correct beats stateful.
     * - other_typing: whether the OTHER party's typing cache key is
     *   still fresh.
     */
    public function poll(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);

        $afterId = (int) $request->query('after_id', 0);
        $since = $request->query('since');

        $messages = $conversation->messages()
            ->where('id', '>', $afterId)
            ->where('sender_user_id', '!=', $user->id)
            ->orderBy('created_at')
            ->get();

        $messages->whereNull('read_at')->each(fn (Message $message) => $message->update(['read_at' => now()]));

        $updatedMessages = collect();

        if ($since) {
            $updatedMessages = $conversation->messages()
                ->where('id', '<=', $afterId)
                ->where('sender_user_id', '!=', $user->id)
                ->where('updated_at', '>', $since)
                ->orderBy('updated_at')
                ->get();
        }

        $deletedMessageIds = collect();

        if ($since) {
            $deletedMessageIds = Message::onlyTrashed()
                ->where('conversation_id', $conversation->id)
                ->where('id', '<=', $afterId)
                ->where('sender_user_id', '!=', $user->id)
                ->where('deleted_at', '>', $since)
                ->pluck('id');
        }

        $readUpToId = (int) $conversation->messages()
            ->where('sender_user_id', $user->id)
            ->whereNotNull('read_at')
            ->max('id');

        $otherUserId = $this->otherUserId($conversation, $user);

        return response()->json([
            'messages' => $messages->map(fn (Message $message) => $this->formatMessage($message))->values(),
            'updated_messages' => $updatedMessages->map(fn (Message $message) => $this->formatMessage($message))->values(),
            'deleted_message_ids' => $deletedMessageIds->values(),
            'read_up_to' => $readUpToId,
            'other_typing' => $otherUserId !== null && Cache::has($this->typingCacheKey($conversation, $otherUserId)),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Polled every 3s from every page's footer-bar (see app-theme.js,
     * "GLOBAL UNREAD-MESSAGE POLLING" below) to drive the Chats tab's
     * mail-outline / mail-unread-outline icon swap live, without waiting
     * for a full navigation. Reuses User::hasUnreadMessages() — the same
     * check layouts/app.blade.php already calls for the icon's initial
     * server-rendered state on first paint.
     */
    public function unreadStatus(Request $request): JsonResponse
    {
        return response()->json([
            'unread' => $request->user()->hasUnreadMessages(),
        ]);
    }

    /**
     * Polled every 3s from the Chats list itself (chat/index.blade.php)
     * so a conversation's preview text and unread dot update live —
     * same cadence/rationale as unreadStatus() above, just scoped to
     * this one list page instead of the shared footer icon. Keeps the
     * payload minimal (id/preview/has_unread only) since names/avatars
     * never change between polls, only message state does.
     */
    public function listUpdates(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $this->currentProfile($user);

        abort_unless($profile, 404);

        $conversations = $profile->conversations()->with('latestMessage')->get();

        return response()->json([
            'conversations' => $conversations->map(fn (Conversation $conversation) => [
                'id' => $conversation->id,
                'preview' => $this->previewText($conversation->latestMessage->first()),
                'has_unread' => $conversation->hasUnreadFor($user->id),
            ])->values(),
        ]);
    }

    /**
     * Shared JSON shape for a single message — used by store(), attach(),
     * updateMessage(), and poll() alike, so none of them drift on what a
     * message looks like over the wire (poll() in particular needs to
     * hand back attachments/event cards exactly the same shape a
     * freshly-sent one already has, or chat/show.blade.php's one
     * appendBubble() function would need separate code paths per origin).
     */
    private function formatMessage(Message $message): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'created_at' => $message->created_at->toIso8601String(),
            'time_label' => $message->created_at->format('g:i A'),
            'attachment_type' => $message->attachment_type,
            'attachment_url' => $message->attachmentUrl(),
            'attachment_name' => $message->attachment_name,
            'attachment_size' => $message->attachment_size,
            'attachment_lat' => $message->attachment_lat !== null ? (float) $message->attachment_lat : null,
            'attachment_lng' => $message->attachment_lng !== null ? (float) $message->attachment_lng : null,
            'event_type' => $message->event_type,
            'event_title' => $message->event_title,
            'event_subtitle' => $message->event_subtitle,
            'event_icon' => $message->eventIcon(),
            'event_gradient_class' => $message->eventGradientClass(),
            'edited' => $message->edited_at !== null,
            'read' => $message->read_at !== null,
        ];
    }

    /**
     * The Chats list's own preview line (chat/index.blade.php,
     * listUpdates() above) — an attachment message has no body to show,
     * so it gets a short label instead, matching how a real chat app's
     * conversation list represents "they sent a photo" without needing
     * to render a thumbnail in a list row. An event card's own title IS
     * already a short preview-ready sentence, used as-is.
     */
    private function previewText(?Message $message): ?string
    {
        if (! $message) {
            return null;
        }

        if ($message->isEventCard()) {
            return $message->event_title;
        }

        return match ($message->attachment_type) {
            'file' => '📎 '.($message->attachment_name ?: 'File'),
            'photo' => '📷 Photo',
            'location' => '📍 Location',
            default => $message->body,
        };
    }

    /**
     * Resize-and-webp, matching CampaignController::uploadCoverImage()'s
     * own pipeline in spirit — capped by longest edge (1600px) rather
     * than cropped to a fixed ratio, since a chat photo should keep its
     * own aspect ratio, unlike a campaign cover image. Same known gap as
     * that pipeline: neither GD nor this server's Imagick build can
     * decode HEIC, so an iPhone photo shared in its native format
     * surfaces as a clean validation error here too, not a crash.
     */
    private function storePhoto(UploadedFile $file): string
    {
        $image = @imagecreatefromstring(file_get_contents($file->getRealPath()));

        abort_unless($image, 422, 'Please choose a JPEG, PNG, WEBP, or GIF photo.');

        $width = imagesx($image);
        $height = imagesy($image);
        $maxDimension = 1600;

        if (max($width, $height) > $maxDimension) {
            $scale = $maxDimension / max($width, $height);
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagedestroy($image);
            $image = $resized;
        }

        // imagewebp() writes via a raw filesystem path, bypassing the
        // Storage facade entirely (unlike storeFile()'s putFileAs()
        // below, which creates intermediate directories on its own) —
        // needs the directory to already exist, same as
        // CampaignController::uploadCoverImage()'s own
        // makeDirectory('campaigns') call for the identical reason.
        Storage::disk('public')->makeDirectory('chat-attachments');

        $filename = 'chat-attachments/'.Str::uuid().'.webp';
        imagewebp($image, storage_path('app/public/'.$filename), 82);
        imagedestroy($image);

        return $filename;
    }

    /**
     * Stored as-is (no image processing applies to an arbitrary
     * document) — same public disk as storePhoto() above, just a plain
     * putFileAs() rather than a GD round-trip. The stored extension
     * deliberately comes from $file->extension() (Symfony's
     * guessExtension(), derived from the DETECTED mime type), never
     * $file->getClientOriginalExtension() — the latter trusts whatever
     * filename the browser sent, which is exactly the classic polyglot-
     * upload risk: a file crafted to pass the mimes: check above for an
     * allowed type (its real, detected content) while carrying an
     * attacker-chosen filename like shell.php. The mimes: rule itself
     * only validates the file's CONTENT, not what it gets saved as —
     * this is what keeps the two from ever disagreeing. attachment_name
     * (the display filename shown in the chat bubble) still uses the
     * original client name, which is fine — that's cosmetic text, never
     * used as a real filesystem path.
     */
    private function storeFile(UploadedFile $file): string
    {
        $filename = Str::uuid().'.'.($file->extension() ?: 'bin');

        Storage::disk('public')->putFileAs('chat-attachments', $file, $filename);

        return 'chat-attachments/'.$filename;
    }

    private function currentProfile($user)
    {
        return $user->account_type === 'brand' ? $user->brandProfile : $user->influencerProfile;
    }

    /**
     * The OTHER participant's user id — used only for the typing-cache
     * lookup in poll(), so a lazy relation load per call is fine (this
     * already runs at 4s polling cadence, same cost class as every other
     * lazy-loaded relation this controller touches).
     */
    private function otherUserId(Conversation $conversation, $user): ?int
    {
        $conversation->loadMissing(['brandProfile', 'influencerProfile']);

        return $user->account_type === 'brand'
            ? $conversation->influencerProfile?->user_id
            : $conversation->brandProfile?->user_id;
    }

    private function typingCacheKey(Conversation $conversation, int $userId): string
    {
        return "chat-typing:{$conversation->id}:{$userId}";
    }

    private function authorizeConversation(Request $request, Conversation $conversation): void
    {
        $user = $request->user();
        $profile = $this->currentProfile($user);

        abort_unless($profile, 404);

        $isParticipant = $user->account_type === 'brand'
            ? $conversation->brand_profile_id === $profile->id
            : $conversation->influencer_profile_id === $profile->id;

        abort_unless($isParticipant, 403);
    }

    /**
     * Shared guard for updateMessage()/destroyMessage() — the message
     * must belong to THIS conversation (never trust the route's two
     * bound models to already agree with each other) and to the current
     * user specifically, never their conversation partner's.
     */
    private function authorizeOwnMessage(Message $message, Conversation $conversation, $user): void
    {
        abort_unless($message->conversation_id === $conversation->id, 404);
        abort_unless($message->sender_user_id === $user->id, 403);
    }
}
