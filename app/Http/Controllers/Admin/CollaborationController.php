<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Oversight of v2 collaborations (the new bookings). Overrides go through the same state machine. */
class CollaborationController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status', 'all')->toString();
        $search = trim($request->string('q')->toString());

        $collaborations = Collaboration::query()
            ->with(['offer.campaign', 'brand', 'influencer.user', 'slot'])
            ->when($status !== 'all' && Status::tryFrom($status), fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($w) => $w
                    ->whereHas('influencer.user', fn ($u) => $u->where('name', 'ilike', $like)->orWhere('username', 'ilike', $like))
                    ->orWhereHas('brand', fn ($b) => $b->where('business_name', 'ilike', $like))
                    ->orWhereHas('offer', fn ($o) => $o->where('name', 'ilike', $like)));
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.collaborations.index', [
            'collaborations' => $collaborations,
            'status' => $status,
            'search' => $search,
            'statuses' => array_map(fn (Status $s) => $s->value, Status::cases()),
        ]);
    }

    public function show(Collaboration $collaboration): View
    {
        $collaboration->load(['offer.campaign', 'brand.user', 'influencer.user', 'slot', 'location', 'events']);

        $messages = \App\Domain\Messaging\CollabMessage::query()->where('collaboration_id', $collaboration->id)->with('sender')->orderBy('id')->get();

        return view('admin.collaborations.show', ['c' => $collaboration, 'messages' => $messages]);
    }

    public function cancel(Request $request, Collaboration $collaboration, CollaborationMachine $machine): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        try {
            $machine->adminCancel($collaboration, $request->user(), $data['reason']);
        } catch (CollaborationException $e) {
            return back()->with('admin_error', $e->getMessage());
        }

        return back()->with('admin_success', 'The booking was cancelled and both parties will see it.');
    }

    public function removeMessage(\App\Domain\Messaging\CollabMessage $message, \App\Domain\Messaging\ThreadService $threads): RedirectResponse
    {
        $threads->adminRemove($message);

        return back()->with('admin_success', 'The message was removed for both parties.');
    }
}
