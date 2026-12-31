@extends('admin.layouts.admin')

@section('title', 'Request from '.$r->displayName())
@section('back', route('admin.membership.index', ['status' => $r->status]))
@section('page_title', 'Request from '.$r->displayName())

@section('content')

    @if ($taken->isNotEmpty())
        <div class="alert warning" role="alert"><span class="ico"><i class="ti ti-alert-triangle" aria-hidden="true"></i></span><div class="body">
            <strong>{{ $taken->count() === 1 ? 'Another account already has one of these social media profiles.' : 'Other accounts already have '.$taken->count().' of these social media profiles.' }}</strong>
            <ul>
                @foreach ($r->details['socials'] ?? [] as $s)
                    @foreach ($taken[$s['platform']] ?? [] as $u)
                        <li>{{ \App\Models\InfluencerSocial::PLATFORM_LABELS[$s['platform']] ?? $s['platform'] }} {{ '@'.ltrim((string) $s['username'], '@') }}: <a href="{{ route('admin.users.edit', $u) }}">{{ $u->displayName() }}</a>, {{ $u->account_type === 'brand' ? 'a brand' : 'a creator' }}{{ $u->isSuspended() ? ', suspended' : ($u->isApproved() ? '' : ', not approved') }}</li>
                    @endforeach
                @endforeach
            </ul>
            @if (in_array($r->status, ['pending', 'waitlisted'], true) && $taken->flatten()->contains(fn ($u) => $u->isApproved()))
                <div>If you approve this request, they are asked for another one in the first setup.</div>
            @endif
        </div></div>
    @endif

    <div class="row">
        <div class="l7">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ ucfirst($r->type) }} request</h2>
                    <div class="ms-auto"><span class="badge {{ match($r->status) { 'approved' => 'success', 'declined' => 'danger', 'waitlisted' => 'warning', default => 'warning' } }}">{{ ucfirst($r->status) }}</span></div>
                </div>
                <div class="card-body">
                    <dl class="facts">
                        <dt>Name</dt><dd>{{ $r->name }}</dd>
                        <dt>Email</dt><dd>{{ $r->email }}
                            @php $held = \App\Models\CancelledCard::forEmail($r->email); @endphp
                            @if ($held)
                                <div class="alert warning plain mt-2 py-2">Held a card before ({{ $held->card_number ? substr($held->card_number, 0, 4).' '.substr($held->card_number, 4) : $held->code }}), cancelled {{ $held->cancelled_at->format('d.m.Y') }}: {{ strtolower(\App\Models\CancelledCard::HOW[$held->how] ?? $held->how) }}@if ($held->reason) ("{{ $held->reason }}")@endif. <a href="{{ route('admin.cancelled.index', ['q' => $r->email]) }}">See the record</a>.</div>
                            @endif
                        </dd>
                        @if ($r->isCreator())
                            <dt>Username</dt><dd>{{ $r->handle }}</dd>
                        @else
                            <dt>Business</dt><dd>{{ $r->business_name }}</dd>
                            {{-- What only a brand that has set itself up, or an older request, says. --}}
                            @if (! empty($r->details['phone']))<dt>Phone</dt><dd>{{ $r->details['phone'] }}</dd>@endif
                            @if (! empty($r->details['website']))<dt>Website</dt><dd><a href="{{ $r->details['website'] }}" target="_blank" rel="noopener noreferrer">{{ $r->details['website'] }}</a></dd>@endif
                            @if (! empty($r->details['registration_number']))<dt>Registration no.</dt><dd>{{ $r->details['registration_number'] }}</dd>@endif
                            @if (! empty($r->details['address']))<dt>Address</dt><dd>{{ $r->details['address'] }}</dd>@endif
                            @if ($r->user)<dt>Account</dt><dd><a href="{{ route('admin.users.edit', $r->user) }}">{{ '@'.$r->user->username }}</a></dd>@endif
                        @endif
                        <dt>City</dt><dd>{{ $r->details['city'] ?? '—' }}</dd>
                        @if (! empty($r->details['why']))<dt>Why</dt><dd>{{ $r->details['why'] }}</dd>@endif
                        <dt>Sent</dt><dd>@include('admin.partials.when', ['at' => $r->created_at])@if ($r->ip) from {{ $r->ip }}@endif</dd>
                        @if (! empty($r->details['born_on']))<dt>Date of birth</dt><dd>{{ \Illuminate\Support\Carbon::parse($r->details['born_on'])->format('d.m.Y') }} ({{ \Illuminate\Support\Carbon::parse($r->details['born_on'])->age }})</dd>@endif
                    </dl>
                </div>
            </div>

            @if ($r->isCreator() || ! empty($r->details['socials']))
                <div class="card">
                    <div class="card-head"><h2 class="card-title">Reach</h2>
                        <form method="POST" action="{{ route('admin.membership.crawl', $r) }}" class="ms-auto">@csrf<button class="btn btn--sm btn--ghost" type="submit">Count now</button></form>
                    </div>
    @if ($counted = \App\Http\Controllers\Admin\UserController::counted('request:'.$r->id))<p class="muted small">{{ $counted }}</p>@endif
                    <div class="table-scroll">
                        <table class="table">
                            <thead><tr><th>Platform</th><th>Account</th><th>Followers</th></tr></thead>
                            <tbody>
                                @foreach ($r->details['socials'] ?? [] as $s)
                                    <tr><td>{{ \App\Models\InfluencerSocial::PLATFORM_LABELS[$s['platform']] ?? $s['platform'] }}</td><td>@if ($url = \App\Domain\Social\Handle::profileUrl((string) $s['platform'], (string) $s['username']))<a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $s['username'] }}</a>@else{{ $s['username'] }} <span class="muted">(not a valid handle)</span>@endif @if (isset($taken[$s['platform']])) <span class="badge danger">Taken</span>@endif</td><td>@php $l = $lookups[$s['platform']] ?? null; @endphp @if ($l?->status === 'ok'){{ number_format((int) $l->followers) }} <span class="muted small">{{ $l->checked_at->diffForHumans() }}</span>@elseif ($l?->status === 'not_found')<span class="bad">Not found or hidden</span>@else<span class="muted">Not counted yet</span>@endif</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($r->isCreator())<div class="card-body ruled">
                        <strong>Niches:</strong> {{ $niches->implode(', ') ?: '—' }}
                        @if (! empty($r->details['languages']))<div class="mt-1"><strong>Languages:</strong> {{ \App\Domain\Identity\Languages::named($r->details['languages']) }}</div>@endif
                        @if ($r->proof_path)
                            <div class="mt-3">
                                <a href="{{ route('admin.membership.proof', $r) }}" target="_blank" rel="noopener noreferrer">
                                    <img src="{{ route('admin.membership.proof', $r) }}" alt="Audience statistics screenshot" class="img-fluid" style="max-height: 360px;">
                                </a>
                            </div>
                        @endif
                    </div>@endif

                </div>
            @endif
        </div>

        <div class="l5">
            @if (in_array($r->status, ['pending', 'waitlisted'], true))
                <div class="card">
                    <div class="card-head"><h2 class="card-title">Decision</h2></div>
                    <div class="card-body vstack">
                        <form method="POST" action="{{ route('admin.membership.approve', $r) }}">
                            @csrf
                            <button class="btn btn--success full" type="submit"><i class="ti ti-check" aria-hidden="true"></i> {{ $r->isCreator() ? 'Approve and send the card' : 'Approve' }}</button>
                        </form>

                        <form method="POST" action="{{ route('admin.membership.waitlist', $r) }}" class="vstack">
                            @csrf
                            <label class="field-label" for="wl">Waitlist with a message</label>
                            <select id="wl" name="reason" class="select">
                                @foreach ($waitlistReasons as $text)<option>{{ $text }}</option>@endforeach
                            </select>
                            <input name="own_reason" class="input" placeholder="Or your own words (sent to the applicant)" aria-label="Your own words" minlength="10" maxlength="255">
                            <button class="btn btn--soft-warning" type="submit">Waitlist</button>
                        </form>

                        <form method="POST" action="{{ route('admin.membership.decline', $r) }}" class="vstack">
                            @csrf
                            <label class="field-label" for="dc">Decline with a message</label>
                            <select id="dc" name="reason" class="select">
                                @foreach ($declineReasons as $text)<option>{{ $text }}</option>@endforeach
                            </select>
                            <input name="own_reason" class="input" placeholder="Or your own words (sent to the applicant)" aria-label="Your own words" minlength="10" maxlength="255">
                            <button class="btn btn--outline-danger" type="submit">Decline</button>
                        </form>
                    </div>
                </div>
            @else
                <div class="card">
                    <div class="card-head"><h2 class="card-title">Outcome</h2></div>
                    <div class="card-body">
                        <p class="mb-1">{{ ucfirst($r->status) }} by {{ $r->reviewer?->name ?? 'an admin' }} @if ($r->reviewed_at)on @include('admin.partials.when', ['at' => $r->reviewed_at])@endif.</p>
                        @if ($r->decision_reason)<p class="muted">{{ $r->decision_reason }}</p>@endif
                        @if ($r->status === 'declined')
                            @if ($r->welcomed_again_at)<p class="mb-1">Told that they are welcome to apply again @include('admin.partials.when', ['at' => $r->welcomed_again_at]).</p>
                            @elseif ($r->ask_again_at)<p class="mb-1">They may ask again from {{ $r->ask_again_at->format('d.m.Y') }}, and are told so once on that day.</p>
                            @elseif ($r->user)<p class="mb-1">They have asked again since.</p>@endif
                        @endif
                        @if ($r->status === 'approved' && ! $r->accepted_at)
                            <form method="POST" action="{{ route('admin.membership.resend', $r) }}">@csrf<button class="btn btn--ghost" type="submit">Create the account and send the welcome</button></form>
                        @elseif ($r->accepted_at)
                            <p class="good">Account created @include('admin.partials.when', ['at' => $r->accepted_at]).</p>
                            @if ($r->user && $r->user->account_type === 'influencer')
                                <p class="muted">{{ $r->user->card_activated_at ? 'Card activated' : 'Card not activated yet' }}@if ($r->user->card_activated_at) @include('admin.partials.when', ['at' => $r->user->card_activated_at])@endif.</p>
                            @endif
                            @if ($r->user)<a class="btn btn--ghost mt-2" href="{{ route('admin.users.edit', $r->user) }}">Open member</a>@endif
                            @if ($r->user && ! $r->user->card_activated_at)
                                <form method="POST" action="{{ route('admin.membership.resend', $r) }}" class="mt-2">@csrf<button class="btn btn--ghost" type="submit">Send the welcome email again</button></form>
                            @endif
                        @endif
                        @if (! $r->accepted_at)
                            <form method="POST" action="{{ route('admin.membership.reopen', $r) }}" class="mt-2" onsubmit="return confirm(@js($r->status === 'approved' ? 'Withdraw this approval? The invitation link stops working.' : 'Put this request back in the queue?'))">@csrf<button class="btn btn--ghost" type="submit">{{ $r->status === 'approved' ? 'Withdraw the approval' : 'Reconsider' }}</button></form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-head"><h2 class="card-title">Private note</h2></div>
                <form method="POST" action="{{ route('admin.membership.note', $r) }}" class="card-body vstack">
                    @csrf
                    <textarea name="admin_note" class="textarea" rows="3" maxlength="2000" aria-label="Private note" placeholder="Only admins see this">{{ $r->admin_note }}</textarea>
                    <button class="btn btn--ghost" type="submit">Save note</button>
                </form>
            </div>

            <form method="POST" action="{{ route('admin.membership.destroy', $r) }}" class="mt-3" onsubmit="return confirm('{{ $r->user && ! $r->user->isApproved() ? 'Delete this request and the account that waits for it?' : 'Delete this request? The member’s account stays.' }}')">
                @csrf @method('DELETE')
                <button class="btn btn--outline-danger full" type="submit"><i class="ti ti-trash" aria-hidden="true"></i> Delete request</button>
            </form>
        </div>
    </div>

@endsection
