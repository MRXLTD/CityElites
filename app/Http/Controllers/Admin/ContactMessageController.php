<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Messages sent from the public Contact page. */
class ContactMessageController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->string('filter', 'unread')->toString();
        $topic = $request->string('topic', 'all')->toString();
        $search = trim($request->string('q')->toString());

        $messages = ContactMessage::query()
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when(array_key_exists($topic, ContactMessage::TOPICS), fn ($q) => $q->where('topic', $topic))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%$search%")->orWhere('email', 'ilike', "%$search%")
                ->orWhere('company', 'ilike', "%$search%")->orWhere('message', 'ilike', "%$search%")))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.contact.index', [
            'messages' => $messages,
            'filter' => $filter,
            'topic' => $topic,
            'search' => $search,
            'unread' => ContactMessage::query()->whereNull('read_at')->count(),
            'total' => ContactMessage::query()->count(),
        ]);
    }

    public function show(ContactMessage $contactMessage): View
    {
        if (! $contactMessage->read_at) {
            $contactMessage->forceFill(['read_at' => now()])->save();
        }

        return view('admin.contact.show', ['m' => $contactMessage->load('user')]);
    }

    public function unread(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->forceFill(['read_at' => null])->save();

        return redirect()->route('admin.contact.index')->with('admin_success', 'Marked as unread.');
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->delete();

        return redirect()->route('admin.contact.index')->with('admin_success', 'Message deleted.');
    }
}
