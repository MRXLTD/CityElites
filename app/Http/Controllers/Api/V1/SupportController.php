<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Membership\Setup;
use App\Domain\SupportDesk\SupportDesk;
use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use App\Domain\Team\Acting;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SupportMessageResource;
use App\Http\Resources\Api\V1\SupportTicketResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Support as conversations (Me → Support, user decision 2026-12-18): each
 * request is a thread with the team, like a booking's chat. Either side can
 * close it; a closed request can be read but not answered or reopened. In a
 * brand's team everyone has their own.
 */
class SupportController extends Controller
{
    public function __construct(private readonly SupportDesk $desk) {}

    /**
     * Your Support requests, newest activity first
     *
     * `topics`: what a new one can be about (`topic` when it is opened).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $tickets = SupportTicket::query()
            ->where('user_id', Acting::login($request)->id)
            ->orderByRaw('closed_at is not null')
            ->orderByDesc('last_message_at')
            ->get();

        return SupportTicketResource::collection($tickets)->additional([
            /** @var list<array{key: string, label: string}> */
            'topics' => SupportDesk::topicsFor(Acting::login($request)),
        ]);
    }

    /**
     * Open a Support request
     *
     * `topic`: one of the list's `topics`. `body`: what happened, in the
     * member's words (10 to 4000 characters); optionally one `photo` (jpg, png, webp, 8 MB) or `file` (pdf, office,
     * text, zip, 10 MB). Returns the conversation.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'body' => ['required', 'string', 'min:'.SupportDesk::FIRST_MIN, 'max:'.SupportDesk::BODY_MAX],
            // Builds before 0.19.0 don't ask.
            'topic' => ['sometimes', 'nullable', 'string', Rule::in(array_column(SupportDesk::topicsFor(Acting::login($request)), 'key'))],
        ]);
        $ticket = $this->desk->open(Acting::login($request), $data['body'], $request->file('photo'), $request->file('file'), $data['topic'] ?? null);

        return response()->json($this->thread($request, $ticket), 201);
    }

    /**
     * The old one-shot request (app builds up to 43): opens a ticket.
     *
     * `message`: 10 to 4000 characters.
     */
    public function legacy(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:'.SupportDesk::FIRST_MIN, 'max:'.SupportDesk::BODY_MAX]]);
        $this->desk->open(Acting::login($request), $data['message']);

        return response()->json(['status' => 'received'], 201);
    }

    /**
     * Write to support without the app
     *
     * For whoever sees one page instead of the app: a suspended member, a brand
     * we didn't take, and who is stuck in the first setup. A second message
     * goes into the request that is still open. The answer comes by email,
     * whole: there is no Inbox to read it in.
     */
    public function suspended(Request $request): JsonResponse
    {
        $account = $request->user();
        $member = Acting::login($request);
        abort_unless($account->isSuspended() || $member->isSuspended() || $account->brandProfile?->declined_at !== null || ! $account->isApproved() || Setup::open($account) !== [], 404);
        $data = $request->validate(['message' => ['required', 'string', 'min:'.SupportDesk::FIRST_MIN, 'max:'.SupportDesk::BODY_MAX]]);

        $open = SupportTicket::query()->where('user_id', $member->id)->whereNull('closed_at')->latest('id')->first();
        $open ? $this->desk->write($open, $member, false, $data['message']) : $this->desk->open($member, $data['message']);

        return response()->json(['status' => 'sent', 'email' => (string) $member->email], 202);
    }

    /**
     * A Support conversation
     *
     * Every message, oldest first (`after`: only those after this id, for
     * polling). Marks the team's messages read.
     */
    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorizeOwner($request, $ticket);

        return response()->json($this->thread($request, $ticket, (int) $request->query('after', 0)));
    }

    /** Write in a Support request (refused once it is closed: `ticket_closed`) */
    public function message(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorizeOwner($request, $ticket);
        $data = $request->validate($this->rules() + ['body' => ['nullable', 'string', 'max:'.SupportDesk::BODY_MAX]]);
        $message = $this->desk->write($ticket, Acting::login($request), false, $data['body'] ?? null, $request->file('photo'), $request->file('file'));

        return (new SupportMessageResource($message))->response()->setStatusCode(201);
    }

    /** Close a Support request (it cannot be reopened) */
    public function close(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorizeOwner($request, $ticket);
        $this->desk->close($ticket, Acting::login($request), false);

        return response()->json($this->thread($request, $ticket->fresh()));
    }

    /** Download a Support photo or file (its member only) */
    public function attachment(Request $request, SupportMessage $message): StreamedResponse
    {
        $this->authorizeOwner($request, $message->ticket);
        abort_unless($message->attachment_path, 404);

        return Storage::disk('local')->response($message->attachment_path, $message->attachment_name, [
            'Content-Type' => $message->attachment_mime ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ], $message->attachment_name !== null ? 'attachment' : 'inline');
    }

    /** @return array<string, mixed> */
    private function thread(Request $request, SupportTicket $ticket, int $after = 0): array
    {
        $messages = $ticket->messages()->where('id', '>', $after)->get();
        $this->desk->markReadByMember($ticket);

        return [
            'code' => $ticket->code,
            'subject' => $ticket->subject,
            'topic' => SupportDesk::topicLabel($ticket->topic),
            'open' => ! $ticket->isClosed(),
            'closed_by' => $ticket->isClosed() ? ($ticket->closed_by_staff ? 'support' : 'you') : null,
            'closed_at' => $ticket->closed_at?->toIso8601String(),
            'created_at' => $ticket->created_at->toIso8601String(),
            'messages' => SupportMessageResource::collection($messages)->resolve($request),
            /** The team has read your messages up to this id. */
            'staff_read_up_to' => (int) $ticket->staff_read_up_to,
        ];
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return [
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip', 'max:10240'],
        ];
    }

    private function authorizeOwner(Request $request, ?SupportTicket $ticket): void
    {
        abort_unless($ticket && $ticket->user_id === Acting::login($request)->id, 404);
    }
}
