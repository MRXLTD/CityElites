@extends('admin.layouts.admin')

@section('title', 'Request from '.$r->displayName())
@section('page_title', 'Request from '.$r->displayName())

@section('content')

    <div class="mb-3">
        <a href="{{ route('admin.membership.index', ['status' => $r->status]) }}" class="btn btn-link ps-0"><i class="ti ti-arrow-left me-1"></i> Back to requests</a>
    </div>

    <div class="row row-cards">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">{{ ucfirst($r->type) }} request</h3>
                    <div class="card-actions"><span class="badge bg-{{ match($r->status) { 'approved' => 'green', 'declined' => 'red', 'waitlisted' => 'orange', default => 'yellow' } }}-lt">{{ ucfirst($r->status) }}</span></div>
                </div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-4">Name</dt><dd class="col-8">{{ $r->name }}</dd>
                        <dt class="col-4">Email</dt><dd class="col-8">{{ $r->email }}
                            @php $held = \App\Models\CancelledCard::forEmail($r->email); @endphp
                            @if ($held)
                                <div class="alert alert-warning mt-2 mb-0 py-2">Held a card before ({{ $held->card_number ? substr($held->card_number, 0, 4).' '.substr($held->card_number, 4) : $held->code }}), cancelled {{ $held->cancelled_at->format('d.m.Y') }}: {{ strtolower(\App\Models\CancelledCard::HOW[$held->how] ?? $held->how) }}@if ($held->reason) ("{{ $held->reason }}")@endif. <a href="{{ route('admin.cancelled.index', ['q' => $r->email]) }}">See the record</a>.</div>
                            @endif
                        </dd>
                        @if ($r->isCreator())
                            <dt class="col-4">Username</dt><dd class="col-8">{{ $r->handle }}</dd>
                        @else
                            <dt class="col-4">Business</dt><dd class="col-8">{{ $r->business_name }}</dd>
                            <dt class="col-4">Phone</dt><dd class="col-8">{{ $r->details['phone'] ?? '—' }}</dd>
                            @if ($r->user)<dt class="col-4">Profile</dt><dd class="col-8"><a href="{{ route('admin.users.edit', $r->user) }}">{{ '@'.$r->user->username }}</a>, with its photo and {{ $r->user->brandProfile?->locations->count() }} location{{ $r->user->brandProfile?->locations->count() === 1 ? '' : 's' }}</dd>@endif
                            <dt class="col-4">Website</dt><dd class="col-8">@if (! empty($r->details['website']))<a href="{{ $r->details['website'] }}" target="_blank" rel="noopener noreferrer">{{ $r->details['website'] }}</a>@else — @endif</dd>
                            <dt class="col-4">Registration no.</dt><dd class="col-8">{{ $r->details['registration_number'] ?? '—' }}</dd>
                            <dt class="col-4">Address</dt><dd class="col-8">{{ $r->details['address'] ?? '—' }}</dd>
                        @endif
                        <dt class="col-4">City</dt><dd class="col-8">{{ $r->details['city'] ?? '—' }}</dd>
                        @if (! empty($r->details['why']))<dt class="col-4">Why</dt><dd class="col-8">{{ $r->details['why'] }}</dd>@endif
                        <dt class="col-4">Sent</dt><dd class="col-8">@include('admin.partials.when', ['at' => $r->created_at])@if ($r->ip) from {{ $r->ip }}@endif</dd>
                        @if (! empty($r->details['born_on']))<dt class="col-4">Date of birth</dt><dd class="col-8">{{ \Illuminate\Support\Carbon::parse($r->details['born_on'])->format('d.m.Y') }} ({{ \Illuminate\Support\Carbon::parse($r->details['born_on'])->age }})</dd>@endif
                    </dl>
                </div>
            </div>

            @if ($r->isCreator())
                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title">Reach</h3>
                        <form method="POST" action="{{ route('admin.membership.crawl', $r) }}" class="card-actions">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Count now</button></form>
                    </div>
                    <div class="table-responsive">
                        <table class="table card-table">
                            <thead><tr><th>Platform</th><th>Account</th><th>Followers</th></tr></thead>
                            <tbody>
                                @foreach ($r->details['socials'] ?? [] as $s)
                                    <tr><td>{{ \App\Models\InfluencerSocial::PLATFORM_LABELS[$s['platform']] ?? $s['platform'] }}</td><td>@if ($url = \App\Domain\Social\Handle::profileUrl((string) $s['platform'], (string) $s['username']))<a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $s['username'] }}</a>@else{{ $s['username'] }} <span class="text-secondary">(not a valid handle)</span>@endif</td><td>@php $l = $lookups[$s['platform']] ?? null; @endphp @if ($l?->status === 'ok'){{ number_format((int) $l->followers) }} <span class="text-secondary small">{{ $l->checked_at->diffForHumans() }}</span>@elseif ($l?->status === 'not_found')<span class="text-red">Not found or hidden</span>@else<span class="text-secondary">Not counted yet</span>@endif</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-body border-top">
                        <strong>Niches:</strong> {{ $niches->implode(', ') ?: '—' }}
                        @if (! empty($r->details['languages']))<div class="mt-1"><strong>Languages:</strong> {{ \App\Domain\Identity\Languages::named($r->details['languages']) }}</div>@endif
                        @if ($r->proof_path)
                            <div class="mt-3">
                                <a href="{{ route('admin.membership.proof', $r) }}" target="_blank" rel="noopener noreferrer">
                                    <img src="{{ route('admin.membership.proof', $r) }}" alt="Audience statistics screenshot" class="img-fluid rounded border" style="max-height: 360px;">
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            @if (in_array($r->status, ['pending', 'waitlisted'], true))
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Decision</h3></div>
                    <div class="card-body d-flex flex-column gap-3">
                        <form method="POST" action="{{ route('admin.membership.approve', $r) }}">
                            @csrf
                            <button class="btn btn-success w-100" type="submit"><i class="ti ti-check"></i> {{ $r->isCreator() ? 'Approve and send the card' : 'Approve' }}</button>
                        </form>

                        <form method="POST" action="{{ route('admin.membership.waitlist', $r) }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-label" for="wl">Waitlist with a message</label>
                            <select id="wl" name="reason" class="form-select">
                                @foreach ($waitlistReasons as $text)<option>{{ $text }}</option>@endforeach
                            </select>
                            <input name="own_reason" class="form-control" placeholder="Or your own words (sent to the applicant)" aria-label="Your own words" minlength="10" maxlength="255">
                            <button class="btn btn-outline-warning" type="submit">Waitlist</button>
                        </form>

                        <form method="POST" action="{{ route('admin.membership.decline', $r) }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-label" for="dc">Decline with a message</label>
                            <select id="dc" name="reason" class="form-select">
                                @foreach ($declineReasons as $text)<option>{{ $text }}</option>@endforeach
                            </select>
                            <input name="own_reason" class="form-control" placeholder="Or your own words (sent to the applicant)" aria-label="Your own words" minlength="10" maxlength="255">
                            <button class="btn btn-outline-danger" type="submit">Decline</button>
                        </form>
                    </div>
                </div>
            @else
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Outcome</h3></div>
                    <div class="card-body">
                        <p class="mb-1">{{ ucfirst($r->status) }} by {{ $r->reviewer?->name ?? 'an admin' }} @if ($r->reviewed_at)on @include('admin.partials.when', ['at' => $r->reviewed_at])@endif.</p>
                        @if ($r->decision_reason)<p class="text-secondary">{{ $r->decision_reason }}</p>@endif
                        @if ($r->status === 'declined')
                            @if ($r->welcomed_again_at)<p class="mb-1">Told that they are welcome to apply again @include('admin.partials.when', ['at' => $r->welcomed_again_at]).</p>
                            @elseif ($r->ask_again_at)<p class="mb-1">They may ask again from {{ $r->ask_again_at->format('d.m.Y') }}, and are told so once on that day.</p>
                            @elseif ($r->user)<p class="mb-1">They have asked again since.</p>@endif
                        @endif
                        @if ($r->status === 'approved' && ! $r->accepted_at)
                            <form method="POST" action="{{ route('admin.membership.resend', $r) }}">@csrf<button class="btn btn-outline-secondary" type="submit">Create the account and send the welcome</button></form>
                        @elseif ($r->accepted_at)
                            <p class="text-success mb-0">Account created @include('admin.partials.when', ['at' => $r->accepted_at]).</p>
                            @if ($r->user && $r->user->account_type === 'influencer')
                                <p class="text-secondary mb-0">{{ $r->user->card_activated_at ? 'Card activated' : 'Card not activated yet' }}@if ($r->user->card_activated_at) @include('admin.partials.when', ['at' => $r->user->card_activated_at])@endif.</p>
                            @endif
                            @if ($r->user)<a class="btn btn-outline-secondary mt-2" href="{{ route('admin.users.edit', $r->user) }}">Open member</a>@endif
                            @if ($r->user && ! $r->user->card_activated_at)
                                <form method="POST" action="{{ route('admin.membership.resend', $r) }}" class="mt-2">@csrf<button class="btn btn-outline-secondary" type="submit">Send the welcome email again</button></form>
                            @endif
                        @endif
                        @if (! $r->accepted_at)
                            <form method="POST" action="{{ route('admin.membership.reopen', $r) }}" class="mt-2" onsubmit="return confirm(@js($r->status === 'approved' ? 'Withdraw this approval? The invitation link stops working.' : 'Put this request back in the queue?'))">@csrf<button class="btn btn-outline-secondary" type="submit">{{ $r->status === 'approved' ? 'Withdraw the approval' : 'Reconsider' }}</button></form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card mt-3">
                <div class="card-header"><h3 class="card-title">Private note</h3></div>
                <form method="POST" action="{{ route('admin.membership.note', $r) }}" class="card-body d-flex flex-column gap-2">
                    @csrf
                    <textarea name="admin_note" class="form-control" rows="3" maxlength="2000" aria-label="Private note" placeholder="Only admins see this">{{ $r->admin_note }}</textarea>
                    <button class="btn btn-outline-secondary" type="submit">Save note</button>
                </form>
            </div>

            <form method="POST" action="{{ route('admin.membership.destroy', $r) }}" class="mt-3" onsubmit="return confirm('{{ $r->user && ! $r->user->isApproved() ? 'Delete this request and the account that waits for it?' : 'Delete this request? The member’s account stays.' }}')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger w-100" type="submit"><i class="ti ti-trash me-1"></i> Delete request</button>
            </form>
        </div>
    </div>

@endsection
