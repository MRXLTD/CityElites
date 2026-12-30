<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Status;
use App\Domain\Messaging\CollabMessage;
use App\Domain\Messaging\ThreadService;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Oversight of v2 collaborations (the new bookings). Overrides go through the same state machine. */
class CollaborationController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status', 'all')->toString();
        $type = $request->string('type', 'all')->toString();
        $when = $request->string('when', 'all')->toString();
        $search = trim($request->string('q')->toString());

        $collaborations = Collaboration::query()
            ->with(['offer', 'brand', 'influencer.user', 'slot'])
            ->when($status !== 'all' && Status::tryFrom($status), fn ($q) => $q->where('status', $status))
            // Groups the dashboard links to.
            ->when($status === 'open', fn ($q) => $q->whereIn('status', Status::activeValues()))
            ->when($status === 'waiting', fn ($q) => $q->whereIn('status', [Status::Requested->value, Status::Waitlisted->value]))
            ->when($status === 'delivery', fn ($q) => $q->whereIn('status', [Status::CheckedIn->value, Status::Delivered->value]))
            ->when($status === 'unsuccessful', fn ($q) => $q->whereIn('status', [Status::Cancelled->value, Status::Declined->value, Status::Expired->value, Status::NoShow->value, Status::NotDelivered->value]))
            ->when($status === 'review', fn ($q) => $q->where('status', Status::Disputed->value))
            ->when($when === 'today', fn ($q) => $q->visitOn())
            ->when($when === 'reschedule', fn ($q) => $q->whereNotNull('proposed_slot_id'))
            ->when(array_key_exists($type, Offer::COLLABORATION_TYPES), fn ($q) => $q->whereHas('offer', fn ($o) => $o->where('collaboration_type', $type)))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($w) => $w
                    ->where('code', strtoupper($search))
                    ->orWhereHas('influencer.user', fn ($u) => $u->where('name', 'ilike', $like)->orWhere('username', 'ilike', $like)->orWhere('code', strtoupper($search)))
                    ->orWhereHas('influencer', fn ($i) => $i->where('known_as', 'ilike', $like))
                    ->orWhereHas('brand', fn ($b) => $b->where('business_name', 'ilike', $like)->orWhereHas('user', fn ($u) => $u->where('code', strtoupper($search))))
                    ->orWhereHas('offer', fn ($o) => $o->where('name', 'ilike', $like)->orWhere('code', strtoupper($search))));
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.collaborations.index', [
            'collaborations' => $collaborations,
            'status' => $status,
            'type' => $type,
            'types' => Offer::COLLABORATION_TYPES,
            'when' => $when,
            'search' => $search,
            'statuses' => collect(Status::cases())->mapWithKeys(fn (Status $s) => [$s->value => $s->label()])->all(),
        ]);
    }

    public function show(Collaboration $collaboration): View
    {
        $collaboration->load(['offer', 'brand.user', 'influencer.user', 'slot', 'proposedSlot', 'location', 'events.actor', 'deliveryItems']);

        $messages = CollabMessage::query()->where('collaboration_id', $collaboration->id)->with('sender', 'author')->orderBy('id')->get();

        // Dates it can move to: the invitation's other future dates (a full one only if it holds no place yet).
        $moveTo = ! $collaboration->is_gift && $collaboration->status->isActive() && in_array($collaboration->status, [Status::Requested, Status::Waitlisted, Status::Confirmed], true)
            ? $collaboration->offer->bookingSlots()->where('is_blackout', false)->where('starts_at', '>', now())->where('id', '!=', (int) $collaboration->offer_slot_id)->orderBy('starts_at')->get()
                ->reject(fn ($s) => $collaboration->status->holdsCapacity() && $s->isFull($collaboration->id))->values()
            : collect();

        return view('admin.collaborations.show', ['c' => $collaboration, 'messages' => $messages, 'moveTo' => $moveTo]);
    }

    /** A picture of the delivery, also one that isn't handed in yet. */
    public function picture(Collaboration $collaboration, int $picture): StreamedResponse
    {
        $item = $collaboration->deliveryItems()->where('kind', 'picture')->findOrFail($picture);
        abort_unless(Storage::disk('local')->exists((string) $item->path), 404);

        return Storage::disk('local')->response((string) $item->path, null, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        return $this->override($request, fn (string $reason) => $machine->adminCancel($collaboration, $request->user(), $reason), 'The booking was cancelled and both parties will see it.');
    }

    public function move(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        $slotId = (int) $request->validate(['slot_id' => ['required', 'integer']])['slot_id'];

        return $this->override($request, fn (string $reason) => $machine->adminMove($collaboration, $request->user(), $slotId, $reason), 'The booking moved to the new date. Both parties were told.');
    }

    public function attended(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        return $this->override($request, fn (string $reason) => $machine->adminCheckIn($collaboration, $request->user(), $reason), 'The visit is recorded as attended.');
    }

    public function complete(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        return $this->override($request, fn (string $reason) => $machine->adminComplete($collaboration, $request->user(), $reason), 'The collaboration is completed.');
    }

    public function confirm(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        return $this->override($request, fn (string $reason) => $machine->adminConfirm($collaboration, $request->user(), $reason), 'The booking is confirmed. Both parties were told.');
    }

    /** The creator's objection does not hold: the no-show stands. */
    public function noShow(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        return $this->override($request, fn (string $reason) => $machine->adminNoShow($collaboration, $request->user(), $reason), 'The no-show stands. Both parties were told.');
    }

    public function rate(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        $data = $request->validate([
            'brand_stars' => ['present', 'nullable', 'integer', 'min:1', 'max:5'],
            'creator_stars' => ['present', 'nullable', 'integer', 'min:1', 'max:5'],
        ]);
        $value = fn (string $key) => $data[$key] === null ? null : (int) $data[$key];

        return $this->override($request, fn (string $reason) => $machine->adminRate($collaboration, $request->user(), $value('brand_stars'), $value('creator_stars'), $reason), 'Ratings saved. Standing follows at once.');
    }

    public function removeMessage(CollabMessage $message, ThreadService $threads): RedirectResponse
    {
        $threads->adminRemove($message);

        return back()->with('admin_success', 'The message was removed for both parties.');
    }

    /** Opens a chat attachment (photo or file) for review. An unsent or removed one is gone. */
    public function attachment(CollabMessage $message): StreamedResponse
    {
        abort_unless($message->attachment_path && Storage::disk('local')->exists($message->attachment_path), 404);

        return Storage::disk('local')->response($message->attachment_path, $message->attachment_name, [
            'Content-Type' => $message->attachment_mime ?: 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $message->attachment_name !== null ? 'attachment' : 'inline');
    }

    /** Every override needs a reason (shown in the history) and reports a refused transition instead of failing. */
    private function override(Request $request, callable $do, string $done): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason'];

        try {
            $do($reason);
        } catch (CollaborationException $e) {
            return back()->with('admin_error', $e->getMessage());
        }

        return back()->with('admin_success', $done);
    }
}
