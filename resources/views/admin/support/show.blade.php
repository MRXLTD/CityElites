@extends('admin.layouts.admin')

@section('title', 'Support '.$ticket->code)
@section('back', route('admin.inbox.index'))
@section('page_title', 'Support '.$ticket->code)

@section('content')

    <div class="row">
        <div class="l8">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ $ticket->subject }}</h2>
                    <div class="ms-auto">
                        @if ($ticket->closed_at)
                            <span class="badge">Closed by {{ $ticket->closed_by_staff ? ($ticket->closer?->name ?? 'us') : 'the member' }}, <time data-local datetime="{{ $ticket->closed_at->toIso8601String() }}">{{ $ticket->closed_at->format('d.m.Y H:i') }}</time></span>
                        @else
                            <span class="badge success">Open</span>
                        @endif
                    </div>
                </div>
                <div class="talk">
                    @foreach ($ticket->messages as $m)
                        <div class="said {{ $m->staff ? 'ours' : '' }}"><div class="said-by">{{ $m->staff ? ($m->author?->name ?? 'Support').' (Support)' : ($ticket->user ? $ticket->from() : 'Member') }}, @include('admin.partials.when', ['at' => $m->created_at])</div>{{ $m->body }}@if ($m->attachment_path)@if ($m->attachment_name === null)<a href="{{ route('admin.support.attachment', $m) }}" target="_blank" rel="noopener"><img src="{{ route('admin.support.attachment', $m) }}" alt="Photo" style="display: block; margin-top: 8px; max-width: min(280px, 100%); max-height: 280px; border-radius: 10px"></a>@else<div class="mt-2"><a class="link" href="{{ route('admin.support.attachment', $m) }}"><i class="ti ti-paperclip" aria-hidden="true"></i> {{ $m->attachment_name }}</a></div>@endif @endif</div>
                    @endforeach
                </div>
            </div>

            @if (! $ticket->closed_at)
                <div class="card">
                    <div class="card-head"><h2 class="card-title">Answer</h2></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.support.reply', $ticket) }}" enctype="multipart/form-data">
                            @csrf
                            @if ($ticket->user?->isSuspended())
                                <div class="alert warning plain" role="note">This member is suspended and can't open the app. Your answer goes to {{ $ticket->user->email }}, whole and with its file; they answer by email, to {{ config('app.support_email') }}.</div>
                            @endif
                            <textarea class="textarea @error('body') is-invalid @enderror" name="body" rows="6" placeholder="{{ $ticket->user?->isSuspended() ? 'Your answer. The member gets it by email.' : 'Your answer. The member sees it in the app, with a notification and an email.' }}">{{ old('body') }}</textarea>
                            @error('body')<div class="field-error">{{ $message }}</div>@enderror
                            <input type="file" name="file" class="input mt-2 @error('file') is-invalid @enderror">
                            @error('file')<div class="field-error">{{ $message }}</div>@enderror
                            <label class="check mt-3">
                                <input class="tick" type="checkbox" name="close" value="1">
                                <span>Close the request after this answer</span>
                            </label>
                            <button class="btn btn--primary mt-3" type="submit"><i class="ti ti-send" aria-hidden="true"></i> Send</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
        <div class="l4">
            <div class="card">
                <div class="card-body">
                    <dl class="facts">
                        <dt>Member</dt><dd>@if ($ticket->user)<a href="{{ route('admin.users.edit', $ticket->user) }}">{{ $ticket->from() }}</a><div class="muted small">{{ $ticket->user->email }}</div>@else Deleted @endif</dd>
                        <dt>About</dt><dd>{{ \App\Domain\SupportDesk\SupportDesk::topicLabel($ticket->topic) ?? '—' }}</dd>
                        <dt>Opened</dt><dd><time data-local datetime="{{ $ticket->created_at->toIso8601String() }}">{{ $ticket->created_at->format('d.m.Y H:i') }}</time></dd>
                        <dt>Messages</dt><dd>{{ $ticket->messages->count() }}</dd>
                    </dl>
                </div>
                <div class="card-body ruled vstack">
                    @if (! $ticket->closed_at)
                        <form method="POST" action="{{ route('admin.support.close', $ticket) }}" onsubmit="return confirm('Close this request? Nobody can write in it again.')">
                            @csrf
                            <button class="btn btn--ghost full" type="submit"><i class="ti ti-lock" aria-hidden="true"></i> Close request</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

@endsection
