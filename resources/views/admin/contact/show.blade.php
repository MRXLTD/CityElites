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
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body d-flex flex-column gap-2">
                    <a class="btn btn-primary" href="mailto:{{ $m->email }}?subject={{ rawurlencode('Re: your message to '.config('app.name')) }}"><i class="ti ti-mail"></i> Reply by email</a>
                    <form method="POST" action="{{ route('admin.contact.unread', $m) }}">
                        @csrf
                        <button class="btn btn-outline-secondary w-100" type="submit">Mark as unread</button>
                    </form>
                    <form method="POST" action="{{ route('admin.contact.destroy', $m) }}" onsubmit="return confirm('Delete this message?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-outline-danger w-100" type="submit"><i class="ti ti-trash"></i> Delete</button>
                    </form>
                    <a href="{{ route('admin.contact.index') }}" class="btn btn-link">Back to messages</a>
                </div>
            </div>
        </div>
    </div>

@endsection
