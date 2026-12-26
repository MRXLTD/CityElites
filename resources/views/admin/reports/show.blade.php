@extends('admin.layouts.admin')

@section('title', 'Report about '.$r->about)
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

    <div class="mb-3">
        <a href="{{ route('admin.reports.index') }}" class="btn btn-link ps-0"><i class="ti ti-arrow-left me-1"></i> Back to reports</a>
    </div>

    <div class="row row-cards">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">{{ \App\Domain\Trust\Report::SUBJECTS[$r->subject] }} report</h3>
                    <div class="card-actions"><span class="badge bg-{{ $r->isOpen() ? 'yellow' : ($r->status === 'dismissed' ? 'secondary' : 'red') }}-lt">{{ \App\Domain\Trust\Report::STATUSES[$r->status] ?? $r->status }}</span></div>
                </div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-4">Reason</dt><dd class="col-8">{{ \App\Domain\Trust\Report::REASONS[$r->reason] ?? $r->reason }}</dd>
                        <dt class="col-4">What they wrote</dt><dd class="col-8" style="white-space: pre-line;">{{ $r->details ?: '—' }}</dd>
                        <dt class="col-4">From</dt><dd class="col-8">@if ($r->reporter)<a href="{{ route('admin.users.edit', $r->reporter) }}">{{ $r->reporterName() }}</a>@else{{ $r->reporterName() }} <span class="text-secondary">(not a member)</span>@endif @if ($r->reporterEmail())<span class="text-secondary">{{ $r->reporterEmail() }}</span>@endif</dd>
                        <dt class="col-4">Sent</dt><dd class="col-8">@include('admin.partials.when', ['at' => $r->created_at])</dd>
                    </dl>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header"><h3 class="card-title">What it is about</h3></div>
                <div class="card-body">
                    @if ($who)
                        <div class="d-flex align-items-center gap-3">
                            @if ($who->profileImageUrl())<img src="{{ $who->profileImageUrl() }}" alt="" class="rounded-circle" style="width: 72px; height: 72px; object-fit: cover;">@endif
                            <div>
                                <div><a href="{{ route('admin.users.edit', $who) }}">{{ $who->displayName() }}</a> <span class="badge bg-{{ $brand ? 'blue' : 'teal' }}-lt">{{ $who->typeLabel() }}</span> @if ($who->isSuspended())<span class="badge bg-red-lt">Suspended</span>@endif</div>
                                <a class="text-secondary" href="{{ url('/'.$who->username) }}" target="_blank" rel="noopener noreferrer">{{ '@'.$who->username }}</a>
                            </div>
                        </div>
                    @else
                        <p class="text-secondary mb-0">The member is gone.</p>
                    @endif

                    @if ($r->subject === 'invitation')
                        <hr>
                        @if ($r->offer)
                            @if ($r->offer->featureImageUrl())<img src="{{ $r->offer->featureImageUrl() }}" alt="" class="rounded mb-3" style="max-width: 100%; max-height: 240px;">@endif
                            <h4><a href="{{ route('admin.invitations.edit', $r->offer) }}">{{ $r->offer->displayName() }}</a></h4>
                            @if ($r->offer->description)<p style="white-space: pre-line;">{{ $r->offer->description }}</p>@endif
                            <p class="mb-0" style="white-space: pre-line;">{{ $r->offer->brand_brief }}</p>
                        @else
                            <p class="text-secondary mb-0">The invitation is gone.</p>
                        @endif
                    @endif

                    @if ($r->subject === 'conversation')
                        <hr>
                        @if ($r->collaboration)<p><a href="{{ route('admin.collaborations.show', $r->collaboration) }}">Open the booking</a></p>@endif
                        <div style="max-height: 480px; overflow-y: auto;">
                            @forelse ($messages as $m)
                                <div class="mb-3">
                                    <div class="small text-secondary">{{ $m->sender?->displayName() ?? 'A former member' }}{{ $m->sender_user_id === $r->reported_user_id ? ' (reported)' : '' }}, @include('admin.partials.when', ['at' => $m->created_at])</div>
                                    <div style="white-space: pre-line;">{{ $m->isGone() ? 'Removed' : ($m->body ?: ($m->attachment_name ?: 'A photo or place')) }}</div>
                                </div>
                            @empty
                                <p class="text-secondary mb-0">Nothing was written.</p>
                            @endforelse
                        </div>
                    @endif
                </div>
            </div>

            @if ($others->isNotEmpty())
                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title">Other reports about them</h3></div>
                    <div class="list-group list-group-flush">
                        @foreach ($others as $o)
                            <a class="list-group-item list-group-item-action" href="{{ route('admin.reports.show', $o) }}">{{ \App\Domain\Trust\Report::REASONS[$o->reason] ?? $o->reason }} <span class="text-secondary">{{ \App\Domain\Trust\Report::STATUSES[$o->status] ?? $o->status }}, {{ $o->created_at->diffForHumans() }}</span></a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">{{ $r->isOpen() ? 'Decision' : 'Outcome' }}</h3></div>
                @if ($r->isOpen())
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.reports.dismiss', $r) }}">
                            @csrf
                            <button class="btn btn-outline-secondary w-100" type="submit">Nothing wrong, dismiss it</button>
                        </form>
                        @if ($who)
                            <hr>
                            <form method="POST" action="{{ route('admin.reports.warn', $r) }}">
                                @csrf
                                <label class="form-label" for="note">What you write to {{ $who->displayName() }}</label>
                                <textarea id="note" name="note" class="form-control" rows="4" minlength="10" maxlength="2000" required placeholder="What is wrong, and which of our terms it breaks">{{ old('note') }}</textarea>
                                <p class="form-hint mt-1">They get this by email, with how to object. Whoever reported it only hears that we took action.</p>
                                <button class="btn btn-warning w-100 mt-2" type="submit">Warn</button>
                                @if ($r->subject === 'profile')
                                    <div class="mt-3">
                                        <label class="form-check mb-1"><input type="checkbox" class="form-check-input" name="what[]" value="photos" checked> <span class="form-check-label">All their photos</span></label>
                                        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="what[]" value="texts"> <span class="form-check-label">Intro line and About</span></label>
                                    </div>
                                @endif
                                <button class="btn btn-outline-danger w-100 mt-2" type="submit" formaction="{{ route('admin.reports.remove', $r) }}" onclick="return confirm(@js($removes.'? '.$removesHelp))">{{ $removes }}</button>
                                @if (\App\Support\AdminRoles::allows(auth()->user(), 'admin.reports.suspend', reading: false))
                                    @if ($live > 0)
                                        <label class="form-check mt-3 mb-0"><input type="checkbox" class="form-check-input" name="cancel_bookings" value="1"> <span class="form-check-label">With the suspension, also cancel their {{ $live }} open booking{{ $live === 1 ? '' : 's' }}</span></label>
                                    @endif
                                    <button class="btn btn-danger w-100 mt-2" type="submit" formaction="{{ route('admin.reports.suspend', $r) }}" onclick="return confirm(@js('Suspend '.$who->displayName().'?'))">Suspend the {{ $brand ? 'brand' : 'creator' }}</button>
                                @endif
                            </form>
                        @endif
                    </div>
                @else
                    <div class="card-body">
                        <p class="mb-1">{{ \App\Domain\Trust\Report::STATUSES[$r->status] ?? $r->status }} by {{ $r->decider?->name ?? 'an admin' }}, @include('admin.partials.when', ['at' => $r->decided_at]).</p>
                        @if ($r->decision_note)<p class="text-secondary mb-0" style="white-space: pre-line;">{{ $r->decision_note }}</p>@endif
                    </div>
                @endif
            </div>
        </div>
    </div>

@endsection
