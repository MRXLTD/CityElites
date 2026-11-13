<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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
 * carries read-receipt/edit/unsend state (see poll() below) rather than
 * adding separate endpoints/intervals for each — one 4s cycle already
 * running on every open conversation, so piggybacking is cheaper than a
 * second leak-prone setInterval per CLAUDE.md's own Turbo Drive gotchas.
 */
class ChatController extends Controller
{
    // How many messages show() and olderMessages() each load per page —
    // see show()'s own docblock for why the initial render is capped at
    // all.
    private const MESSAGES_PAGE_SIZE = 50;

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
                'firstEventMessage',
            ])
            ->withExists(['messages as has_unread' => fn ($query) => $query
                ->where('sender_user_id', '!=', $user->id)
                ->whereNull('read_at')])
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
        $conversations->each(function (Conversation $conversation) use ($user) {
            $conversation->preview = $this->previewText($conversation->latestMessage->first(), $conversation, $user->id);
            $conversation->otherPartyImageUrl = $conversation->otherPartyImageUrl($user);

            // The offer this thread is about — reuses the subtitle every
            // logEvent() call already populates with the offer's own
            // display name (see Offer::displayName()), read from the
            // conversation's EARLIEST event card rather than its latest
            // message, since the latest message stops being an event
            // card the moment real chat messages start flowing. Avoids a
            // live Conversation -> Application -> Offer join, which would
            // break for a conversation whose application_id has since
            // been nulled by ApplicationController::cancel()'s
            // nullOnDelete().
            $conversation->offerName = $conversation->firstEventMessage->first()?->event_subtitle;
        });

        return view('chat.index', [
            'conversations' => $conversations,
            'accountType' => $user->account_type,
        ]);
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

        // application.visit is what Message::eventAction() reads for an
        // offer_accepted card (whether an accepted-no-visit application
        // can still be cancelled/withdrawn right now) — eager-loaded once
        // here rather than per-message, same reasoning as the existing
        // visit.application.offer eager-load on the messages query below.
        $conversation->load(['brandProfile', 'influencerProfile.user', 'application.visit']);

        // Only the most recent page loads with the thread itself — a
        // long-running conversation rendering its ENTIRE history on
        // every visit doesn't scale, and nobody needs to scroll past
        // months of old messages just to see what's new. "Show older
        // messages" (see olderMessages() below) fetches earlier pages on
        // demand, oldest-of-what's-loaded backwards, same cursor idea as
        // poll()'s own after_id but walking the other direction.
        $messages = $conversation->messages()
            ->with('sender', 'visit.application.offer')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::MESSAGES_PAGE_SIZE)
            ->get()
            ->reverse()
            ->values();

        $hasOlderMessages = $messages->isNotEmpty()
            && $conversation->messages()->where('id', '<', $messages->first()->id)->exists();

        // Read receipts cover the FULL history, not just this page —
        // opening the conversation means having seen it up to now
        // regardless of how far back the initial render actually scrolls.
        $conversation->messages()
            ->where('sender_user_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $otherPartyName = $conversation->otherPartyName($user);
        $otherPartyImageUrl = $conversation->otherPartyImageUrl($user);

        return view('chat.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'hasOlderMessages' => $hasOlderMessages,
            'otherPartyName' => $otherPartyName,
            'otherPartyImageUrl' => $otherPartyImageUrl,
            // Anti-spam gate (see Conversation::canUserSendMessage()) —
            // the composer itself is hidden/replaced client-side when
            // false, and store()/attach() enforce the same rule
            // server-side regardless of what the client shows.
            'canSendMessage' => $conversation->canUserSendMessage($user),
            'lockReason' => $conversation->messagingLockReason($user),
            // Seeds the client's "since" cursor for poll()'s edit/unsend
            // sync (see poll() below) — using the SERVER's own clock as
            // the very first value avoids any client/server clock-skew
            // ever entering the comparison.
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    /**
     * "Show older messages" — the page before whichever one $before_id
     * belongs to, oldest-of-what's-loaded walking backwards (mirrors
     * poll()'s own after_id cursor, just in the other direction and
     * driven by a click instead of a timer). Returns the same messages-
     * list.blade.php partial the initial page render itself uses (see
     * chat.show), so the bubble markup for a text/attachment/event-card
     * message is never duplicated a third time on top of the Blade loop
     * and appendBubble()'s JS mirror of it — chat/show.blade.php's own
     * script just splices the returned HTML in at the top and adjusts
     * scroll to keep the reading position stable.
     */
    public function olderMessages(Request $request, Conversation $conversation): View
    {
        $this->authorizeConversation($request, $conversation);

        $beforeId = (int) $request->query('before_id', 0);

        $messages = $conversation->messages()
            ->with('sender', 'visit.application.offer')
            ->where('id', '<', $beforeId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::MESSAGES_PAGE_SIZE)
            ->get()
            ->reverse()
            ->values();

        $hasOlderMessages = $messages->isNotEmpty()
            && $conversation->messages()->where('id', '<', $messages->first()->id)->exists();

        return view('chat.older-messages-fragment', [
            'conversation' => $conversation,
            'messages' => $messages,
            'hasOlderMessages' => $hasOlderMessages,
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
        $this->authorizeCanSendMessage($conversation, $user);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $message = $conversation->messages()->create([
            'sender_user_id' => $user->id,
            'body' => $validated['body'],
        ]);

        $conversation->touch();
        $this->notifyOtherParty($conversation, $user, $message);

        return response()->json($this->formatMessage($message, $conversation, $user->id));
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

        return response()->json($this->formatMessage($message, $conversation, $user->id));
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
        $this->authorizeCanSendMessage($conversation, $user);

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
        $this->notifyOtherParty($conversation, $user, $message);

        return response()->json($this->formatMessage($message, $conversation, $user->id));
    }

    /**
     * Polled every few seconds by the open conversation screen. Three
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
     */
    public function poll(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->authorizeConversation($request, $conversation);

        $afterId = (int) $request->query('after_id', 0);

        // Client-echoed server timestamp; anything unparseable is ignored
        // rather than reaching the SQL comparison (a 500 before).
        try {
            $since = $request->query('since') ? \Illuminate\Support\Carbon::parse((string) $request->query('since')) : null;
        } catch (\Throwable) {
            $since = null;
        }

        $messages = $conversation->messages()
            ->with('visit.application.offer')
            ->where('id', '>', $afterId)
            ->where('sender_user_id', '!=', $user->id)
            ->orderBy('created_at')
            ->get();

        $messages->whereNull('read_at')->each(fn (Message $message) => $message->update(['read_at' => now()]));

        $updatedMessages = collect();

        if ($since) {
            $updatedMessages = $conversation->messages()
                ->with('visit.application.offer')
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

        return response()->json([
            'messages' => $messages->map(fn (Message $message) => $this->formatMessage($message, $conversation, $user->id))->values(),
            'updated_messages' => $updatedMessages->map(fn (Message $message) => $this->formatMessage($message, $conversation, $user->id))->values(),
            'deleted_message_ids' => $deletedMessageIds->values(),
            'read_up_to' => $readUpToId,
            // Lets an already-open thread unlock live (or lock — e.g. the
            // other party just declined) without needing a full reload,
            // same "ride the existing poll cycle" reasoning the read
            // receipts above already use.
            'can_send' => $conversation->canUserSendMessage($user),
            'lock_reason' => $conversation->messagingLockReason($user),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Polled every 3s from the Chats list itself (chat/index.blade.php)
     * so a conversation's preview text and unread dot update live — the
     * footer-bar's own icon is now driven by NotificationController::
     * poll() instead (folded in alongside the notification banner/chime
     * feature — see that controller's own docblock for why). Keeps the
     * payload minimal (id/preview/has_unread only) since names/avatars
     * never change between polls, only message state does.
     */
    public function listUpdates(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $this->currentProfile($user);

        abort_unless($profile, 404);

        // Polled every 3s — unread flags come from one withExists()
        // subquery instead of a query per conversation.
        $conversations = $profile->conversations()
            ->with('latestMessage')
            ->withExists(['messages as has_unread' => fn ($query) => $query
                ->where('sender_user_id', '!=', $user->id)
                ->whereNull('read_at')])
            ->get();

        return response()->json([
            'conversations' => $conversations->map(fn (Conversation $conversation) => [
                'id' => $conversation->id,
                'preview' => $this->previewText($conversation->latestMessage->first(), $conversation, $user->id),
                'has_unread' => (bool) $conversation->has_unread,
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
    private function formatMessage(Message $message, Conversation $conversation, int $viewerUserId): array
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
            'event_title' => $message->isEventCard() ? $message->eventTitleFor($conversation, $viewerUserId) : null,
            'event_subtitle' => $message->event_subtitle,
            'event_note' => $message->event_note,
            'event_icon' => $message->eventIcon(),
            'event_gradient_class' => $message->eventGradientClass(),
            'is_clickable_event_card' => $message->isClickableEventCard(),
            'event_action' => $message->isClickableEventCard() ? $message->eventAction($conversation, $viewerUserId) : null,
            'visit_id' => $message->visit_id,
            // A conversation has at most one application, so this is a
            // conversation-level fact reused across every message, not a
            // per-message column — the offer_accepted card (no visit_id
            // yet) reads it to open the application/offer detail sheet
            // instead (see isClickableEventCard()/eventAction()).
            'application_id' => $conversation->application_id,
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
    private function previewText(?Message $message, Conversation $conversation, int $viewerUserId): ?string
    {
        if (! $message) {
            return null;
        }

        if ($message->isEventCard()) {
            return $message->eventTitleFor($conversation, $viewerUserId);
        }

        return match ($message->attachment_type) {
            'file' => '📎 '.($message->attachment_name ?: 'File'),
            'photo' => '📷 Photo',
            'location' => '📍 Location',
            default => $message->body,
        };
    }

    /**
     * AppNotification::send() call site for a real chat message —
     * reuses previewText() so the notification body always matches what
     * the Chats list itself would show for the same message. The
     * recipient's own suppression rules (already on this exact thread,
     * or on the Chats list where the preview already updates live) are
     * entirely client-side (app-notifications.js) — this always creates
     * the row unconditionally, same "server always records the fact,
     * client decides how loudly to surface it" split as the rest of
     * this feature.
     */
    private function notifyOtherParty(Conversation $conversation, User $sender, Message $message): void
    {
        $recipient = $conversation->otherUser($sender);

        if (! $recipient) {
            return;
        }

        AppNotification::send(
            recipient: $recipient,
            type: 'message',
            title: $conversation->otherPartyName($recipient),
            body: $this->previewText($message, $conversation, $recipient->id),
            url: route('chats.show', $conversation->id, absolute: false),
            imageUrl: $conversation->otherPartyImageUrl($recipient)
        );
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
     * Real server-side enforcement of the anti-spam gate (see
     * Conversation::canUserSendMessage()) — the client hides/replaces the
     * composer when this is false, but that alone would only be a UI
     * suggestion; this is what actually stops the request.
     */
    private function authorizeCanSendMessage(Conversation $conversation, User $user): void
    {
        abort_unless(
            $conversation->canUserSendMessage($user),
            403,
            $conversation->messagingLockReason($user) ?? 'Messaging is not available yet.'
        );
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
