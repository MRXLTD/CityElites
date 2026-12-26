<?php

namespace App\Http\Controllers\Admin;

use App\Domain\SupportDesk\SupportDesk;
use App\Domain\SupportDesk\SupportDeskException;
use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Inbox: a member's Support request as a conversation. Answer in the
 * thread (the member is notified and emailed) or close the request; a closed
 * request stays readable and takes no more messages from either side.
 */
class SupportTicketController extends Controller
{
    public function __construct(private readonly SupportDesk $desk) {}

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['user', 'closer', 'messages.author']);
        $this->desk->markReadByStaff($ticket);

        return view('admin.support.show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:'.SupportDesk::BODY_MAX, 'required_without:file'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip', 'max:10240'],
            'close' => ['nullable', 'boolean'],
        ]);
        $upload = $request->file('file');
        $isPhoto = $upload && str_starts_with((string) $upload->getMimeType(), 'image/');

        try {
            $this->desk->write($ticket, $request->user(), true, $data['body'] ?? null, $isPhoto ? $upload : null, $isPhoto ? null : $upload);
        } catch (SupportDeskException $e) {
            return back()->with('admin_error', $e->getMessage());
        }
        if ($request->boolean('close')) {
            $this->desk->close($ticket, $request->user(), true);
        }

        return redirect()->route('admin.support.show', $ticket)->with('admin_success', ($ticket->user?->isSuspended() ? 'Answer emailed.' : 'Answer sent. The member is notified.').($request->boolean('close') ? ' The request is closed.' : ''));
    }

    public function close(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->desk->close($ticket, $request->user(), true);

        return redirect()->route('admin.support.show', $ticket)->with('admin_success', 'Request closed.');
    }

    public function attachment(SupportMessage $message): StreamedResponse
    {
        abort_unless($message->attachment_path, 404);

        return Storage::disk('local')->response($message->attachment_path, $message->attachment_name, [
            'Content-Type' => $message->attachment_mime ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ], $message->attachment_name !== null ? 'attachment' : 'inline');
    }
}
