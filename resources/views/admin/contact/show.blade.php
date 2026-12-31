@extends('admin.layouts.admin')

@section('title', 'Message from '.$m->name)
@section('back', route('admin.inbox.index'))
@section('page_title', 'Message from '.$m->name)

@section('content')

    <div class="row">
        <div class="l8">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ $m->topicLabel() }}</h2>
                    <div class="ms-auto"><time class="muted" data-local datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->format('d.m.Y H:i') }}</time></div>
                </div>
                <div class="card-body">
                    <dl class="facts">
                        <dt>Name</dt><dd>{{ $m->name }}</dd>
                        <dt>Email</dt><dd><a href="mailto:{{ $m->email }}">{{ $m->email }}</a></dd>
                        <dt>Business</dt><dd>{{ $m->company ?: '—' }}</dd>
                        <dt>Member</dt><dd>@if ($m->user)<a href="{{ route('admin.users.edit', $m->user) }}">{{ $m->user->displayName() }}</a>@else Not signed in @endif</dd>
                        <dt>From</dt><dd class="muted">{{ $m->ip ?: '—' }}</dd>
                    </dl>
                    <div class="ruled mt-3 pre">{{ $m->message }}</div>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Reply by email</h2>
                    @if ($m->replied_at)
                        <div class="ms-auto muted">Last answered <time data-local datetime="{{ $m->replied_at->toIso8601String() }}">{{ $m->replied_at->format('d.m.Y H:i') }}</time>@if ($m->repliedBy) by {{ $m->repliedBy->name }}@endif</div>
                    @endif
                </div>
                <div class="card-body">
                    @if ($m->reply)
                        <div class="said ours mb-3">{{ $m->reply }}</div>
                    @endif
                    <form method="POST" action="{{ route('admin.contact.reply', $m) }}">
                        @csrf
                        <textarea class="textarea @error('reply') is-invalid @enderror" name="reply" rows="7" required placeholder="Your answer. It is sent from {{ config('app.support_email') }}, branded, with their message quoted below.">{{ old('reply') }}</textarea>
                        @error('reply')<div class="field-error">{{ $message }}</div>@enderror
                        <div class="field-help mt-2">To {{ $m->email }}. They can reply to the email to carry on.</div>
                        <button class="btn btn--primary mt-3" type="submit"><i class="ti ti-send" aria-hidden="true"></i> Send reply</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="l4">
            <div class="card">
                <div class="card-body vstack">
                    <form method="POST" action="{{ route('admin.contact.done', $m) }}">
                        @csrf
                        <input type="hidden" name="done" value="{{ $m->closed_at ? 0 : 1 }}">
                        <button class="btn btn--ghost full" type="submit">{{ $m->closed_at ? 'Back to waiting' : 'Nothing to answer' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.contact.destroy', $m) }}" onsubmit="return confirm('Delete this message?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn--outline-danger full" type="submit"><i class="ti ti-trash" aria-hidden="true"></i> Delete</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

@endsection
