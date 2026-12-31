<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationEvent;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Messaging\CollabMessage;
use App\Domain\Messaging\ThreadService;
use App\Domain\SupportDesk\SupportDesk;
use App\Domain\SupportDesk\SupportTicket;
use App\Domain\Team\Acting;
use App\Domain\Team\TeamMember;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Http\Resources\Api\V1\ThreadMessageResource;
use App\Models\AppNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessageController extends Controller
{
    public function __construct(private readonly ThreadService $threads) {}

    /**
     * Inbox
     *
     * One row per conversation, newest activity first. Every request, invitation and
     * booking has one from the start, whether or not someone has written (user decision
     * 2026-12-31): `last_message` is what was written last, or null when something
     * happened after it, which `last_event` names (`invited`: the brand asked first).
     * `group` says where it belongs: `requests` (undecided), `upcoming` (agreed,
     * until it is over) or `past`; `recent`: something was said or done in the last week. iPhone builds of 0.18 also get their requests
     * to Member Support here (`kind` support, `group` null).
     *
     * @return array{data: list<array{kind: 'booking'|'support', collaboration_id: int|null, code: string, status: string, group: 'upcoming'|'requests'|'past'|null, title: string, image_url: string|null, starts_at: string|null, any_time: bool, other: array{name: string, image_url: string|null, elite: bool}, last_message: string|null, last_event: string|null, last_mine: bool, last_at: string|null, recent: bool, unread: int}>}
     */
    public function inbox(Request $request): JsonResponse
    {
        $user = $request->user();
        $col = $user->account_type === 'brand' ? 'brand_profile_id' : 'influencer_profile_id';
        $profileId = $user->account_type === 'brand' ? optional($user->brandProfile)->id : optional($user->influencerProfile)->id;
        abort_unless($profileId, 403);

        $collabs = Collaboration::query()
            ->where($col, $profileId)
            ->whereDoesntHave($user->account_type === 'brand' ? 'influencer' : 'brand', fn ($q) => $q->whereIn('user_id', Blocks::around($user->id)))
            ->with(['offer', 'brand', 'influencer.user', 'slot'])
            ->orderByRaw('greatest(collaborations.updated_at, (select max(m.created_at) from collab_messages m where m.collaboration_id = collaborations.id)) desc')->limit(100)->get();
        $ids = $collabs->pluck('id')->all();
        $unread = $this->threads->unreadByCollaboration($user, $ids);
        $last = CollabMessage::query()->whereIn('id', CollabMessage::query()->whereIn('collaboration_id', $ids)->selectRaw('max(id)')->groupBy('collaboration_id'))
            ->get()->keyBy('collaboration_id');
        // Ratings are nobody's business before both are in.
        $done = CollaborationEvent::query()->whereIn('id', CollaborationEvent::query()->whereIn('collaboration_id', $ids)->where('type', '!=', 'rated')->selectRaw('max(id)')->groupBy('collaboration_id'))
            ->get()->keyBy('collaboration_id');

        $elite = $user->account_type === 'brand' ? Reputation::elite($collabs->pluck('influencer_profile_id')) : [];

        $rows = $collabs->map(function (Collaboration $c) use ($user, $unread, $last, $done, $elite) {
            $m = $last->get($c->id);
            $e = $done->get($c->id);
            // Whichever came later.
            if ($m && $e && $e->created_at->gt($m->created_at)) {
                $m = null;
            } elseif ($m) {
                $e = null;
            }
            $at = $m->created_at ?? $e->created_at ?? $c->created_at;
            $brandSide = $user->account_type === 'brand';
            $preview = $m ? ($m->isGone() ? w('Message removed') : ($m->body ?: w('Photo'))) : null;

            return [
                'kind' => 'booking',
                'collaboration_id' => (int) $c->id,
                'code' => (string) $c->code,
                'status' => (string) $c->status->value,
                'group' => match ($c->status) {
                    Status::Requested, Status::Waitlisted => 'requests',
                    Status::Confirmed, Status::CheckedIn, Status::Delivered, Status::Disputed => 'upcoming',
                    default => 'past',
                },
                'title' => $c->offer->displayName(),
                /** The invitation's cover. */
                'image_url' => $c->offer->featureImageUrl(),
                'starts_at' => $c->slot?->starts_at?->toIso8601String(),
                'any_time' => (bool) $c->slot?->any_time,
                'other' => [
                    'name' => $brandSide ? ($c->influencer->known_as ?: $c->influencer->user->name) : $c->brand->business_name,
                    'image_url' => $brandSide ? $c->influencer->profileImageUrl() : $c->brand->profileImageUrl(),
                    /** A City Elite creator: their photo wears the crown. */
                    'elite' => $elite[$c->influencer_profile_id] ?? false,
                ],
                'last_message' => $preview ? mb_strimwidth($preview, 0, 120, '…') : null,
                'last_event' => $e === null ? null : ($e->type === 'requested' && $c->initiated_by === 'brand' ? 'invited' : (string) $e->type),
                /** They wrote it themselves ("You: …"). */
                'last_mine' => $m !== null && (int) $m->sender_user_id === (int) $user->id,
                'last_at' => $at->toIso8601String(),
                /** What is over stays in the Inbox for a week after the last thing in it. */
                'recent' => $at->gt(now()->subDays(7)),
                'unread' => (int) ($unread[$c->id] ?? 0),
            ];
        })->toBase()->concat(SupportDesk::inInbox() ? $this->support(Acting::login($request)) : [])
            ->sortByDesc(fn (array $row) => CarbonImmutable::parse((string) $row['last_at'])->getTimestamp())->values();

        return response()->json(['data' => $rows]);
    }

    /**
     * Their requests to Member Support, the latest hundred (iPhone builds of 0.18).
     *
     * @return list<array<string, mixed>>
     */
    private function support(User $person): array
    {
        return SupportTicket::query()->where('user_id', $person->id)->with('latestMessage')->orderByDesc('last_message_at')->limit(100)->get()
            ->map(function (SupportTicket $t) {
                $last = $t->latestMessage;

                return [
                    'kind' => 'support',
                    'collaboration_id' => null,
                    'code' => (string) $t->code,
                    'status' => $t->isClosed() ? 'closed' : 'open',
                    'group' => null,
                    'title' => (string) $t->subject,
                    'image_url' => null,
                    'starts_at' => null,
                    'any_time' => false,
                    'other' => ['name' => SupportDesk::NAME, 'image_url' => null, 'elite' => false],
                    'last_message' => $last ? mb_strimwidth((string) ($last->body ?? $last->attachment_name ?? w('Photo')), 0, 120, '…') : null,
                    'last_event' => null,
                    'last_mine' => $last !== null && ! $last->staff,
                    'last_at' => ($t->last_message_at ?? $t->created_at)->toIso8601String(),
                    'recent' => true,
                    'unread' => $last?->staff ? $t->unreadForMember() : 0,
                ];
            })->all();
    }

    /**
     * Unread count
     *
     * Cheap; the shell polls it. `messages`: the number on the Inbox. `updates`:
     * the one on Home's bell. `support`: answers from our team, for the dot on
     * Me and the number on its Support row. `unread`: all of them together, for
     * the app's icon. `elsewhere`: what
     * waits in the other brands of the same login. `bookings`: how many bookings
     * wait for this member (requests and invitations to answer, content to
     * deliver or approve, questions), for the badge on Bookings.
     *
     * @return array{unread: int, messages: int, updates: int, support: int, elsewhere: int, bookings: int}
     */
    public function summary(Request $request): JsonResponse
    {
        $support = SupportDesk::unread(Acting::login($request));
        $messages = $this->threads->unreadTotal($request->user()) + (SupportDesk::inInbox() ? $support : 0);
        $updates = AppNotification::query()->mine()->updates()->whereNull('read_at')->count();

        $login = Acting::login($request);
        $others = Acting::seats($login)->reject(fn (TeamMember $s) => $s->brand->user->is($request->user()));
        $elsewhere = $others->isEmpty() ? 0 : (int) $others->sum(fn (TeamMember $s) => $this->threads->unreadTotal($s->brand->user))
            + AppNotification::query()->where('user_id', $login->id)->whereIn('brand_profile_id', $others->pluck('brand_profile_id'))->updates()->whereNull('read_at')->count();

        $user = $request->user();
        $bookings = match ($user->account_type) {
            'brand' => Collaboration::query()->where('brand_profile_id', $user->brandProfile->id ?? 0)->waitingFor($user)->count(),
            'influencer' => Collaboration::query()->where('influencer_profile_id', $user->influencerProfile->id ?? 0)->waitingFor($user)->count(),
            default => 0,
        };

        return response()->json(['unread' => $messages + $updates + (SupportDesk::inInbox() ? 0 : $support), 'messages' => $messages, 'updates' => $updates, 'support' => $support, 'elsewhere' => $elsewhere, 'bookings' => $bookings]);
    }

    /**
     * Read older messages
     *
     * The 50 messages before the message id `before`, oldest first, and
     * whether there are more. For scrolling up in a conversation.
     *
     * @return array{messages: list<array<string, mixed>>, has_older: bool}
     */
    public function older(Request $request, Collaboration $collaboration): JsonResponse
    {
        $this->authorizeParty($collaboration, $request->user());
        $data = $request->validate(['before' => ['required', 'integer', 'min:1']]);
        $messages = $this->threads->older($collaboration, (int) $data['before']);

        return response()->json([
            'messages' => ThreadMessageResource::collection($messages)->resolve($request),
            'has_older' => $this->threads->hasBefore($collaboration, $messages->first()?->id),
        ]);
    }

    /**
     * Read a thread
     *
     * First call (`after=0`) returns the latest 50 messages. Later calls pass the
     * highest message id seen as `after` and the `marker` from the previous
     * response as `since`, and receive new messages, edited ones and the ids
     * removed.
     *
     * An open conversation asks every few seconds with the `version` of the
     * last answer: as long as nothing changed the answer is only
     * `{"unchanged": true}`. `wait` (seconds, max 20) held the request open
     * instead; only iPhone builds before 0.16.0 still send it, and no `version`.
     *
     * @return array{unchanged: true}|array{version: string, collaboration_id: int, code: string, status: string, title: string, other: array{name: string, image_url: string|null, elite: bool, username: string}, invitation: array{title: string, image_url: string|null, starts_at: string|null, any_time: bool, by_brand: bool}, can_send: bool, lock_reason: string|null, messages: list<array<string, mixed>>, has_older: bool, removed_ids: list<int>, other_read_up_to: int, marker: string, events: list<array{type: string, at: string}>}
     */
    public function thread(Request $request, Collaboration $collaboration): JsonResponse
    {
        $user = $request->user();
        $this->authorizeParty($collaboration, $user);
        $after = max(0, (int) $request->integer('after'));
        $since = $request->input('since');
        // The marker of the last answer, as it was; anything else counts as none.
        $since = is_string($since) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(\.\d{1,6})?$/', $since) ? $since : null;
        $known = $request->input('version');
        $wait = $known === null ? min(20, max(0, (int) $request->integer('wait'))) : 0;

        // Ahead of everything else: what changes while the answer is put together comes with the next one.
        $version = $this->threads->version($collaboration, $user);
        if (is_string($known) && $known !== '' && $known === $version) {
            return response()->json(['unchanged' => true]);
        }

        if ($after > 0 && $wait > 0) {
            // Until something is there that this side hasn't got: also what came between two polls.
            $deadline = microtime(true) + $wait;
            while (microtime(true) < $deadline && ! connection_aborted() && ! $this->threads->hasNews($collaboration, $after, $since)) {
                usleep(700_000);
            }
        }

        $changes = $this->threads->changes($collaboration, $after, $since);
        $live = $changes['messages']->reject(fn (CollabMessage $m) => $m->isGone());
        $removed = $changes['messages']->filter(fn (CollabMessage $m) => $m->isGone())->pluck('id')->map(fn ($i) => (int) $i)->values();
        $lastSeen = (int) ($live->last()?->id ?? $after);
        if ($live->isNotEmpty()) {
            $this->threads->markRead($collaboration, $user, $lastSeen);
        } else {
            $this->threads->markRead($collaboration, $user);
        }

        $collaboration->loadMissing('offer', 'brand', 'influencer.user', 'events', 'slot');
        $brandSide = $user->account_type === 'brand';
        $otherUserId = $brandSide ? $collaboration->influencerUserId() : $collaboration->brandUserId();
        $reason = $this->threads->lockReason($collaboration, $user);

        return response()->json([
            /** Goes along with the next question. */
            'version' => $version,
            'collaboration_id' => (int) $collaboration->id,
            'code' => (string) $collaboration->code,
            'status' => (string) $collaboration->status->value,
            'title' => $collaboration->offer->displayName(),
            'other' => [
                'name' => $brandSide ? ($collaboration->influencer->known_as ?: $collaboration->influencer->user->name) : $collaboration->brand->business_name,
                'image_url' => $brandSide ? $collaboration->influencer->profileImageUrl() : $collaboration->brand->profileImageUrl(),
                /** A City Elite creator: their photo wears the crown. */
                'elite' => $brandSide && (Reputation::elite([$collaboration->influencer_profile_id])[$collaboration->influencer_profile_id] ?? false),
                /** Opens their profile at /{username}. */
                'username' => (string) ($brandSide ? $collaboration->influencer->user->username : $collaboration->brand->user->username),
            ],
            /** What it is about: shown in the first notice, "Request sent" (user decision 2026-12-23). */
            'invitation' => [
                'title' => (string) $collaboration->offer->displayName(),
                'image_url' => $collaboration->offer->imageUrls()[0] ?? null,
                'starts_at' => $collaboration->slot?->starts_at->toIso8601String(),
                'any_time' => (bool) $collaboration->slot?->any_time,
                /** The brand invited; otherwise the creator asked. */
                'by_brand' => $collaboration->initiated_by === 'brand',
            ],
            'can_send' => $reason === null,
            'lock_reason' => $reason,
            'messages' => ThreadMessageResource::collection($live->values())->resolve($request),
            /** Whether there is more before the first of these messages (GET …/thread/older). */
            'has_older' => $this->threads->hasBefore($collaboration, $changes['messages']->first()?->id),
            'removed_ids' => $removed,
            'other_read_up_to' => $this->threads->lastReadBy($collaboration, $otherUserId),
            'marker' => $changes['marker'],
            /** Booking milestones, shown as cards between the messages. */
            'events' => $collaboration->events
                ->reject(fn ($e) => $e->type === 'rated')
                ->map(fn ($e) => [
                    'type' => (string) $e->type,
                    'at' => $e->created_at->toIso8601String(),
                    'mine' => (int) $e->actor_user_id === (int) $user->id,
                    'starts_at' => is_array($e->payload) && isset($e->payload['starts_at']) ? (string) $e->payload['starts_at'] : null,
                    'any_time' => (bool) (is_array($e->payload) && ($e->payload['any_time'] ?? false)),
                ])->values(),
            'available_actions' => array_map('strval', $collaboration->availableActionsFor($user)),
        ]);
    }

    /**
     * Send a message
     *
     * Text, a photo (jpg, png, webp, up to 8 MB), a file (pdf, office, text,
     * zip, up to 10 MB) or a location (`lat` + `lng`). While a request is
     * undecided nobody writes until the brand starts the conversation.
     */
    public function store(Request $request, Collaboration $collaboration): JsonResponse
    {
        $this->authorizeParty($collaboration, $request->user());
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip', 'max:10240'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);
        $location = isset($data['lat'], $data['lng']) ? ['lat' => (float) $data['lat'], 'lng' => (float) $data['lng']] : null;
        $message = $this->threads->send($collaboration, $request->user(), $data['body'] ?? null, $request->file('photo'), $request->file('file'), $location);

        return (new ThreadMessageResource($message))->response()->setStatusCode(201);
    }

    /**
     * Start the conversation (brand)
     *
     * Opens an undecided request's thread for both sides; accepting opens it
     * too. Returns the booking.
     */
    public function start(Request $request, Collaboration $collaboration): CollaborationResource
    {
        $this->authorizeParty($collaboration, $request->user());

        $c = $this->threads->start($collaboration, $request->user())->fresh(['offer', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location', 'events']);

        return new CollaborationResource($c);
    }

    /** Edit a message (within 15 minutes) */
    public function update(Request $request, CollabMessage $message): ThreadMessageResource
    {
        $this->authorizeParty($message->collaboration, $request->user());
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        return new ThreadMessageResource($this->threads->edit($message, $request->user(), $data['body']));
    }

    /** Unsend a message (within 15 minutes) */
    public function destroy(Request $request, CollabMessage $message): JsonResponse
    {
        $this->authorizeParty($message->collaboration, $request->user());
        $this->threads->unsend($message, $request->user());

        return response()->json(['ok' => true]);
    }

    /** Download a photo from a thread (parties only) */
    public function attachment(Request $request, CollabMessage $message): StreamedResponse
    {
        $this->authorizeParty($message->collaboration, $request->user());
        abort_if($message->isGone() || ! $message->attachment_path, 404);

        $download = $message->attachment_name !== null;

        return Storage::disk('local')->response($message->attachment_path, $message->attachment_name, [
            'Content-Type' => $message->attachment_mime ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ], $download ? 'attachment' : 'inline');
    }

    private function authorizeParty(Collaboration $collaboration, $user): void
    {
        $collaboration->loadMissing('influencer', 'brand');
        abort_unless($collaboration->isParty($user), 404);
    }
}
