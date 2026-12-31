@extends('admin.layouts.admin')

@section('title', 'Report about '.$r->about)
@section('back', route('admin.reports.index'))
@section('page_title', 'Report about '.$r->about)

@php
    $who = $r->reported;
    $brand = $who?->account_type === 'brand';
    $removes = ['profile' => 'Remove what is ticked', 'invitation' => 'Remove the invitation', 'conversation' => 'Remove their messages'][$r->subject];
    $removesHelp = [
        'profile' => 'Without a photo, the member has to add another one before they can go on. One photo or text alone: open the member.',
        'invitation' => 'Its open bookings are cancelled and both sides are told.',
        'conversation' => 'Everything '.($who?->displayName() ?? 'they').' wrote in this conversation goes, for both sides.',
    ][$r->subject];
@endphp

@section('content')


    <div class="row">
        <div class="l7">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ \App\Domain\Trust\Report::SUBJECTS[$r->subject] }} report</h2>
                    <div class="ms-auto"><span class="badge {{ $r->isOpen() ? 'warning' : ($r->status === 'dismissed' ? '' : 'danger') }}">{{ \App\Domain\Trust\Report::STATUSES[$r->status] ?? $r->status }}</span></div>
                </div>
                <div class="card-body">
                    <dl class="facts">
                        <dt>Reason</dt><dd>{{ \App\Domain\Trust\Report::REASONS[$r->reason] ?? $r->reason }}</dd>
                        <dt>What they wrote</dt><dd class="pre">{{ $r->details ?: '—' }}</dd>
                        <dt>From</dt><dd>@if ($r->reporter)<a href="{{ route('admin.users.edit', $r->reporter) }}">{{ $r->reporterName() }}</a>@else{{ $r->reporterName() }} <span class="muted">(not a member)</span>@endif @if ($r->reporterEmail())<span class="muted">{{ $r->reporterEmail() }}</span>@endif</dd>
                        <dt>Sent</dt><dd>@include('admin.partials.when', ['at' => $r->created_at])</dd>
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><h2 class="card-title">What it is about</h2></div>
                <div class="card-body">
                    @if ($who)
                        <div class="flex">
                            @if ($who->profileImageUrl())<img src="{{ $who->profileImageUrl() }}" alt="" class="thumb" style="border-radius: 50%">@endif
                            <div>
                                <div><a href="{{ route('admin.users.edit', $who) }}">{{ $who->displayName() }}</a> <span class="badge {{ $brand ? 'info' : 'primary' }}">{{ $who->typeLabel() }}</span> @if ($who->isSuspended())<span class="badge danger">Suspended</span>@endif</div>
                                <a class="muted" href="{{ url('/'.$who->username) }}" target="_blank" rel="noopener noreferrer">{{ '@'.$who->username }}</a>
                            </div>
                        </div>
                    @else
                        <p class="muted">The member is gone.</p>
                    @endif

                    @if ($r->subject === 'invitation')
                        <hr class="rule">
                        @if ($r->offer)
                            @if ($r->offer->featureImageUrl())<img src="{{ $r->offer->featureImageUrl() }}" alt="" class="mb-3" style="max-width: 100%; max-height: 240px;">@endif
                            <h4><a href="{{ route('admin.invitations.edit', $r->offer) }}">{{ $r->offer->displayName() }}</a></h4>
                            @if ($r->offer->description)<p class="pre">{{ $r->offer->description }}</p>@endif
                            <p class="pre">{{ $r->offer->brand_brief }}</p>
                        @else
                            <p class="muted">The invitation is gone.</p>
                        @endif
                    @endif

                    @if ($r->subject === 'conversation')
                        <hr class="rule">
                        @if ($r->collaboration)<p><a href="{{ route('admin.collaborations.show', $r->collaboration) }}">Open the booking</a></p>@endif
                        <div style="max-height: 480px; overflow-y: auto;">
                            @forelse ($messages as $m)
                                <div class="mb-3">
                                    <div class="small muted">{{ $m->sender?->displayName() ?? 'A former member' }}{{ $m->sender_user_id === $r->reported_user_id ? ' (reported)' : '' }}, @include('admin.partials.when', ['at' => $m->created_at])</div>
                                    <div class="pre">{{ $m->isGone() ? 'Removed' : ($m->body ?: ($m->attachment_name ?: 'A photo or place')) }}</div>
                                </div>
                            @empty
                                <p class="muted">Nothing was written.</p>
                            @endforelse
                        </div>
                    @endif
                </div>
            </div>

            @if ($others->isNotEmpty())
                <div class="card">
                    <div class="card-head"><h2 class="card-title">Other reports about them</h2></div>
                    <div class="list">
                        @foreach ($others as $o)
                            <a class="list-item" href="{{ route('admin.reports.show', $o) }}">{{ \App\Domain\Trust\Report::REASONS[$o->reason] ?? $o->reason }} <span class="muted">{{ \App\Domain\Trust\Report::STATUSES[$o->status] ?? $o->status }}, {{ $o->created_at->diffForHumans() }}</span></a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="l5">
            <div class="card">
                <div class="card-head"><h2 class="card-title">{{ $r->isOpen() ? 'Decision' : 'Outcome' }}</h2></div>
                @if ($r->isOpen())
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.reports.dismiss', $r) }}">
                            @csrf
                            <button class="btn btn--ghost full" type="submit">Nothing wrong, dismiss it</button>
                        </form>
                        @if ($who)
                            <hr class="rule">
                            <form method="POST" action="{{ route('admin.reports.warn', $r) }}">
                                @csrf
                                <label class="field-label" for="note">What you write to {{ $who->displayName() }}</label>
                                <textarea id="note" name="note" class="textarea" rows="4" minlength="10" maxlength="2000" required placeholder="What is wrong, and which of our terms it breaks">{{ old('note') }}</textarea>
                                <p class="field-help mt-1">They get this by email, with how to object. Whoever reported it only hears that we took action.</p>
                                <button class="btn btn--warning full mt-2" type="submit">Warn</button>
                                @if ($r->subject === 'profile')
                                    <div class="mt-3">
                                        <label class="check mb-1"><input type="checkbox" class="tick" name="what[]" value="photos" checked> <span>All their photos</span></label>
                                        <label class="check"><input type="checkbox" class="tick" name="what[]" value="texts"> <span>Intro line and About</span></label>
                                    </div>
                                @endif
                                <button class="btn btn--outline-danger full mt-2" type="submit" formaction="{{ route('admin.reports.remove', $r) }}" onclick="return confirm(@js($removes.'? '.$removesHelp))">{{ $removes }}</button>
                                @if (\App\Support\AdminRoles::allows(auth()->user(), 'admin.reports.suspend', reading: false))
                                    @if ($live > 0)
                                        <label class="check mt-3"><input type="checkbox" class="tick" name="cancel_bookings" value="1"> <span>With the suspension, also cancel their {{ $live }} open booking{{ $live === 1 ? '' : 's' }}</span></label>
                                    @endif
                                    <button class="btn btn--danger full mt-2" type="submit" formaction="{{ route('admin.reports.suspend', $r) }}" onclick="return confirm(@js('Suspend '.$who->displayName().'?'))">Suspend the {{ $brand ? 'brand' : 'creator' }}</button>
                                @endif
                            </form>
                        @endif
                    </div>
                @else
                    <div class="card-body">
                        <p class="mb-1">{{ \App\Domain\Trust\Report::STATUSES[$r->status] ?? $r->status }} by {{ $r->decider?->name ?? 'an admin' }}, @include('admin.partials.when', ['at' => $r->decided_at]).</p>
                        @if ($r->decision_note)<p class="muted pre">{{ $r->decision_note }}</p>@endif
                    </div>
                @endif
            </div>
        </div>
    </div>

@endsection
