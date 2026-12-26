<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\SupportReplyMail;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/** Admin → Inbox: a message from the website's contact form. It waits there until it is answered or put away. */
class ContactMessageController extends Controller
{
    public function show(ContactMessage $contactMessage): View
    {
        if (! $contactMessage->read_at) {
            $contactMessage->forceFill(['read_at' => now()])->save();
        }

        return view('admin.contact.show', ['m' => $contactMessage->load('user')]);
    }

    /**
     * Answer by email: branded, from the support address, the member's own
     * message quoted below; the reply is kept on the message. Answering again
     * sends a new email.
     */
    public function reply(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $data = $request->validate(['reply' => ['required', 'string', 'min:2', 'max:8000']]);
        $contactMessage->forceFill(['reply' => trim($data['reply']), 'replied_at' => now(), 'replied_by' => $request->user()->id, 'read_at' => $contactMessage->read_at ?? now(), 'closed_at' => now()])->save();
        Mail::to($contactMessage->email, $contactMessage->name)->send(new SupportReplyMail($contactMessage));

        return redirect()->route('admin.contact.show', $contactMessage)->with('admin_success', 'Reply sent to '.$contactMessage->email.'.');
    }

    /** Nothing to answer, or back among those that wait. */
    public function done(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $done = $request->boolean('done');
        $contactMessage->forceFill(['closed_at' => $done ? now() : null])->save();

        return redirect()->route('admin.inbox.index')->with('admin_success', $done ? 'Put away.' : 'Back in the inbox.');
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->delete();

        return redirect()->route('admin.inbox.index')->with('admin_success', 'Message deleted.');
    }
}
