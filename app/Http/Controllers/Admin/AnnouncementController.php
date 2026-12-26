<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Notices\Announcement;
use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\AppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin → Announcements: something every member, all creators or all brands should know. */
class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements.index', [
            'sent' => Announcement::query()->with('author')->latest('id')->paginate(20),
            'people' => collect(Announcement::AUDIENCES)->map(fn (string $label, string $audience) => Announcement::people($audience)->count())->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
            // A page of the app or the site, never another one.
            'url' => ['nullable', 'string', 'max:200', 'regex:#^/(?!/)#'],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
            'as_update' => ['nullable', 'boolean'],
            'as_push' => ['nullable', 'boolean'],
            'as_email' => ['nullable', 'boolean'],
            'test' => ['nullable', 'boolean'],
        ], ['url.regex' => 'Begin with a slash, for example /discover.']);
        $ways = ['as_update' => $request->boolean('as_update'), 'as_push' => $request->boolean('as_push'), 'as_email' => $request->boolean('as_email')];

        if ($request->boolean('test')) {
            $me = $request->user();
            $notice = new AppNotification(['user_id' => $me->id, 'type' => 'announcement', 'title' => $data['title'], 'body' => $data['body'], 'url' => $data['url'] ?? null]);
            Mail::to($me->email)->send(new NoticeMail($me, $notice, 'news'));

            return back()->withInput()->with('admin_success', "Only you have it: an email to {$me->email}.");
        }
        if (! in_array(true, $ways, true)) {
            return back()->withInput()->withErrors(['ways' => 'Choose at least one way.']);
        }
        Announcement::query()->create([...collect($data)->only(['title', 'body', 'url', 'audience'])->all(), ...$ways, 'created_by' => $request->user()->id]);

        return redirect()->route('admin.announcements.index')->with('admin_success', 'On its way. It reaches a hundred people a minute.');
    }

    public function stop(Announcement $announcement): RedirectResponse
    {
        if ($announcement->finished_at === null) {
            $announcement->forceFill(['stopped_at' => now()])->save();
        }

        return redirect()->route('admin.announcements.index')->with('admin_success', "Stopped. {$announcement->recipients} already have it.");
    }
}
