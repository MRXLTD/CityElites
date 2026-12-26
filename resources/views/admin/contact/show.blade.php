@extends('admin.layouts.admin')

@section('title', 'Message from '.$m->name)
@section('page_title', 'Message from '.$m->name)

@section('content')

    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">{{ $m->topicLabel() }}</h3>
                    <div class="card-actions"><time class="text-secondary" data-local datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->format('M j, Y H:i') }}</time></div>
                </div>
                <div class="card-body">
                    <dl class="row">
                        <dt class="col-4">Name</dt><dd class="col-8">{{ $m->name }}</dd>
                        <dt class="col-4">Email</dt><dd class="col-8"><a href="mailto:{{ $m->email }}">{{ $m->email }}</a></dd>
                        <dt class="col-4">Business</dt><dd class="col-8">{{ $m->company ?: '—' }}</dd>
                        <dt class="col-4">Member</dt><dd class="col-8">@if ($m->user)<a href="{{ route('admin.users.edit', $m->user) }}">{{ $m->user->displayName() }}</a>@else Not signed in @endif</dd>
                        <dt class="col-4">From</dt><dd class="col-8 text-secondary">{{ $m->ip ?: '—' }}</dd>
                    </dl>
                    <div class="border-top pt-3" style="white-space: pre-line;">{{ $m->message }}</div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header">
                    <h3 class="card-title">Reply by email</h3>
                    @if ($m->replied_at)
                        <div class="card-actions text-secondary">Last answered <time data-local datetime="{{ $m->replied_at->toIso8601String() }}">{{ $m->replied_at->format('M j, Y H:i') }}</time>@if ($m->repliedBy) by {{ $m->repliedBy->name }}@endif</div>
                    @endif
                </div>
                <div class="card-body">
                    @if ($m->reply)
                        <div class="mb-3 p-3 bg-body-tertiary rounded" style="white-space: pre-line;">{{ $m->reply }}</div>
                    @endif
                    <form method="POST" action="{{ route('admin.contact.reply', $m) }}">
                        @csrf
                        <textarea class="form-control @error('reply') is-invalid @enderror" name="reply" rows="7" required placeholder="Your answer. It is sent from {{ config('app.support_email') }}, branded, with their message quoted below.">{{ old('reply') }}</textarea>
                        @error('reply')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint mt-2">To {{ $m->email }}. They can reply to the email to carry on.</div>
                        <button class="btn btn-primary mt-3" type="submit"><i class="ti ti-send"></i> Send reply</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body d-flex flex-column gap-2">
                    <form method="POST" action="{{ route('admin.contact.done', $m) }}">
                        @csrf
                        <input type="hidden" name="done" value="{{ $m->closed_at ? 0 : 1 }}">
                        <button class="btn btn-outline-secondary w-100" type="submit">{{ $m->closed_at ? 'Back to waiting' : 'Nothing to answer' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.contact.destroy', $m) }}" onsubmit="return confirm('Delete this message?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-outline-danger w-100" type="submit"><i class="ti ti-trash"></i> Delete</button>
                    </form>
                    <a href="{{ route('admin.inbox.index') }}" class="btn btn-link">Back to the inbox</a>
                </div>
            </div>
        </div>
    </div>

@endsection
