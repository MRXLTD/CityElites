@extends('admin.layouts.admin')

@section('title', 'Support '.$ticket->code)
@section('page_title', 'Support '.$ticket->code)

@section('content')

    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">{{ $ticket->subject }}</h3>
                    <div class="card-actions">
                        @if ($ticket->closed_at)
                            <span class="badge bg-secondary-lt">Closed by {{ $ticket->closed_by_staff ? ($ticket->closer?->name ?? 'us') : 'the member' }}, <time data-local datetime="{{ $ticket->closed_at->toIso8601String() }}">{{ $ticket->closed_at->format('d.m.Y H:i') }}</time></span>
                        @else
                            <span class="badge bg-green-lt">Open</span>
                        @endif
                    </div>
                </div>
                <div class="card-body d-flex flex-column gap-3">
                    @foreach ($ticket->messages as $m)
                        <div class="d-flex {{ $m->staff ? 'justify-content-end' : '' }}">
                            <div class="p-3 rounded {{ $m->staff ? 'bg-primary-lt' : 'bg-body-tertiary' }}" style="max-width: 80%;">
                                <div class="small text-secondary mb-1">
                                    {{ $m->staff ? ($m->author?->name ?? 'Support').' (Support)' : ($ticket->user ? $ticket->from() : 'Member') }}
                                    · <time data-local datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->format('d.m.Y H:i') }}</time>
                                </div>
                                @if ($m->body)<div style="white-space: pre-line;">{{ $m->body }}</div>@endif
                                @if ($m->attachment_path)
                                    @if ($m->attachment_name === null)
                                        <a href="{{ route('admin.support.attachment', $m) }}" target="_blank" rel="noopener"><img src="{{ route('admin.support.attachment', $m) }}" alt="Photo" class="rounded mt-2" style="max-width: 280px; max-height: 280px;"></a>
                                    @else
                                        <div class="mt-2"><a href="{{ route('admin.support.attachment', $m) }}"><i class="ti ti-paperclip"></i> {{ $m->attachment_name }}</a></div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            @if (! $ticket->closed_at)
                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title">Answer</h3></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.support.reply', $ticket) }}" enctype="multipart/form-data">
                            @csrf
                            @if ($ticket->user?->isSuspended())
                                <div class="alert alert-warning" role="note">This member is suspended and can't open the app. Your answer goes to {{ $ticket->user->email }}, whole and with its file; they answer by email, to {{ config('app.support_email') }}.</div>
                            @endif
                            <textarea class="form-control @error('body') is-invalid @enderror" name="body" rows="6" placeholder="{{ $ticket->user?->isSuspended() ? 'Your answer. The member gets it by email.' : 'Your answer. The member sees it in the app, with a notification and an email.' }}">{{ old('body') }}</textarea>
                            @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <input type="file" name="file" class="form-control mt-2 @error('file') is-invalid @enderror">
                            @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <label class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" name="close" value="1">
                                <span class="form-check-label">Close the request after this answer</span>
                            </label>
                            <button class="btn btn-primary mt-3" type="submit"><i class="ti ti-send"></i> Send</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-4">Member</dt><dd class="col-8">@if ($ticket->user)<a href="{{ route('admin.users.edit', $ticket->user) }}">{{ $ticket->from() }}</a><div class="text-secondary small">{{ $ticket->user->email }}</div>@else Deleted @endif</dd>
                        <dt class="col-4">About</dt><dd class="col-8">{{ \App\Domain\SupportDesk\SupportDesk::topicLabel($ticket->topic) ?? '—' }}</dd>
                        <dt class="col-4">Opened</dt><dd class="col-8"><time data-local datetime="{{ $ticket->created_at->toIso8601String() }}">{{ $ticket->created_at->format('d.m.Y H:i') }}</time></dd>
                        <dt class="col-4">Messages</dt><dd class="col-8">{{ $ticket->messages->count() }}</dd>
                    </dl>
                </div>
                <div class="card-body border-top d-flex flex-column gap-2">
                    @if (! $ticket->closed_at)
                        <form method="POST" action="{{ route('admin.support.close', $ticket) }}" onsubmit="return confirm('Close this request? Nobody can write in it again.')">
                            @csrf
                            <button class="btn btn-outline-secondary w-100" type="submit"><i class="ti ti-lock"></i> Close request</button>
                        </form>
                    @endif
                    <a href="{{ route('admin.inbox.index') }}" class="btn btn-link">Back to the inbox</a>
                </div>
            </div>
        </div>
    </div>

@endsection
