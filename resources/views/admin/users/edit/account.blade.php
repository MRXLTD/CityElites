<div class="row">
    <div class="l7">
        <div class="card">
            <div class="card-head"><h2 class="card-title">Login and name</h2></div>
<form method="POST" action="{{ route('admin.users.update', $editedUser) }}">
                @csrf
                @method('PATCH')

                <div class="card-body">
                    <div class="row form mb-3">
                        @unless ($editedUser->account_type === 'brand')
                            <div class="c6">
                                <label class="field-label">Name</label>
                                <input type="text" name="name" class="input" value="{{ old('name', $editedUser->name) }}" required>
                            </div>
                        @endunless
                        @unless ($editedUser->account_type === 'team')
                            <div class="{{ $editedUser->account_type === 'brand' ? '' : 'c6' }}">
                                <label class="field-label">Username</label>
                                <input type="text" name="username" class="input" value="{{ old('username', $editedUser->username) }}" required>
                            </div>
                        @endunless
                    </div>

                    @if ($editedUser->account_type === 'brand' && blank($editedUser->email))
                        @php $opener = $team->firstWhere('main', true)?->user; @endphp
                        <p class="mb-3">No login of its own: @if ($opener)<a href="{{ route('admin.users.edit', $opener) }}">{{ $opener->name }}</a> ({{ $opener->email }}) opened it beside another brand.@else nobody works for it. @endif</p>
                    @else
                        <div class="mb-3">
                            <label class="field-label">Email</label>
                            <input type="email" name="email" class="input" value="{{ old('email', $editedUser->email) }}" required>
                        </div>

                        <div class="mb-3">
                            <label class="field-label">New password</label>
                            <input type="password" name="password" class="input" autocomplete="new-password" minlength="8" placeholder="Leave blank to keep the current password">
                        </div>
                    @endif

                    @if ($editedUser->account_type === 'brand')
                        <div class="eyebrow muted mt-4 mb-2">Business</div>

                        <div class="mb-3">
                            <label class="field-label">Business name</label>
                            <input type="text" name="business_name" class="input" value="{{ old('business_name', $editedUser->brandProfile?->business_name) }}" required>
                        </div>

                        <div class="row form mb-3">
                            <div class="c6">
                                <label class="field-label">Contact name</label>
                                <input type="text" name="contact_name" class="input" value="{{ old('contact_name', $editedUser->brandProfile?->contact_name) }}">
                            </div>
                            <div class="c6">
                                <label class="field-label">Contact phone</label>
                                <input type="text" name="contact_phone" class="input" value="{{ old('contact_phone', $editedUser->brandProfile?->contact_phone) }}">
                            </div>
                        </div>
                    @endif

                    @unless ($editedUser->account_type === 'team' || $editedUser->account_type === 'admin')
                        <input type="hidden" name="guests_see_profile" value="0">
                        <label class="check mb-3"><input type="checkbox" name="guests_see_profile" value="1" class="tick" {{ old('guests_see_profile', $editedUser->guests_see_profile) ? 'checked' : '' }}> <span>Public profile: visitors who aren’t logged in see it, too. Members and brands always do.</span></label>
                    @endunless

                    @if ($editedUser->account_type === 'influencer')
                        <div class="eyebrow muted mt-4 mb-2">Profile</div>

                        <div class="mb-3">
                            <label class="field-label">Known as</label>
                            <input type="text" name="known_as" class="input" value="{{ old('known_as', $editedUser->influencerProfile?->known_as) }}">
                        </div>

                        <div class="row form mb-3">
                            <div class="c6">
                                <label class="field-label" for="phone">Phone</label>
                                <input type="text" id="phone" name="phone" class="input" value="{{ old('phone', $editedUser->influencerProfile?->phone) }}">
                            </div>
                            <div class="c6">
                                <label class="field-label" for="born_on">Date of birth</label>
                                <input type="date" id="born_on" name="born_on" class="input" value="{{ old('born_on', $editedUser->influencerProfile?->born_on?->toDateString()) }}">
                                @if ($editedUser->influencerProfile?->born_on)<p class="field-help">{{ $editedUser->influencerProfile->born_on->age }} years old. Only admins see it.</p>@endif
                            </div>
                        </div>

                    @endif
                </div>

                <div class="card-foot end">
                    <button type="submit" class="btn btn--primary">Save changes</button>
                </div>
            </form>
        </div>
    </div>
    <div class="l5">
@if ($type !== 'admin')
<div class="card">
    <div class="card-head"><h2 class="card-title">At a glance</h2></div>
<dl class="facts">
        <dt>Code</dt><dd><code>{{ $editedUser->code }}</code></dd>
        <dt>Terms accepted</dt><dd>@if ($editedUser->terms_accepted_at)@include('admin.partials.when', ['at' => $editedUser->terms_accepted_at, 'day' => true])@else Not yet @endif</dd>
        @if ($editedUser->account_type === 'influencer')
            <dt>Card number</dt><dd>{{ trim(chunk_split($editedUser->cardNumber(), 4, ' ')) }}</dd>
        @endif
        @if ($editedUser->account_type === 'influencer')
            @php
                $statusProfile = $editedUser->influencerProfile;
                $statusLabels = \App\Domain\Collaboration\Reputation::LABELS;
            @endphp
            <dt>Status</dt><dd>{{ \App\Domain\Collaboration\Reputation::words($standing) }}@if ($standing['set_by_admin'] ?? false) <span class="badge warning">Set by admin</span>@endif</dd>
            @if ($standing['set_by_admin'] ?? false)
                <dt>Rules give</dt><dd>{{ $statusLabels[$standing['earned']] ?? '—' }} <span class="muted small">(set @include('admin.partials.when', ['at' => $statusProfile->status_override_at, 'day' => true]){{ $statusProfile->statusSetBy ? ' by '.$statusProfile->statusSetBy->name : '' }})</span></dd>
            @endif
        @endif
        @if ($rating)
            <dt>Stars</dt><dd>{{ $rating['label'] ?? 'New' }} <span class="muted small">({{ $rating['count'] ?? 0 }} rated)</span></dd>
        @endif
        @if ($standing)
            <dt>Score</dt><dd>{{ $standing['score'] === null ? '—' : $standing['score'].'%' }} <span class="muted small">({{ $standing['rated'] }} rated{{ $standing['partners'] ? ' with '.$standing['partners'].' '.($editedUser->account_type === 'brand' ? 'creators' : 'brands') : '' }}, {{ $standing['completed'] }} completed)</span></dd>
        @endif
        @unless ($editedUser->account_type === 'team')<dt>Bookings</dt><dd><a href="{{ route('admin.collaborations.index', ['q' => $editedUser->code]) }}">{{ $live }} open</a></dd>@endunless
        @if ($editedUser->account_type === 'brand')<dt>Invitations</dt><dd><a href="{{ route('admin.invitations.index', ['q' => $editedUser->code]) }}">See all</a></dd>@endif
        @if ($editedUser->account_type === 'influencer')<dt>Audience</dt><dd>{{ number_format((int) $editedUser->influencerProfile?->audience()) }}</dd>@endif
        @if ($savedCreators)<dt>Saved creators</dt><dd>{{ $savedCreators }}</dd>@endif
        @if ($savedBrands)<dt>Saved brands</dt><dd>{{ $savedBrands }}</dd>@endif
        @if ($savedBy)<dt>Saved by</dt><dd>{{ $savedBy }} {{ \Illuminate\Support\Str::plural('creator', $savedBy) }}</dd>@endif
        <dt>Last opened</dt><dd>{{ $lastDay ? \Illuminate\Support\Carbon::parse($lastDay)->format('d.m.Y') : 'Not since 0.16.0' }}</dd>
        <dt>Appearance</dt><dd>{{ ucfirst((string) $editedUser->theme_mode) }} · {{ ucfirst((string) $editedUser->accent_color) }}@if ($editedUser->account_type === 'influencer') · Discover as a {{ $editedUser->discover_view === 'grid' ? 'grid' : 'list' }}@endif</dd>
        <dt>Sounds</dt><dd>{{ $editedUser->notification_sound_enabled ? 'On' : 'Off' }}</dd>
    </dl>
</div>
<div class="card">
            <div class="card-head"><h2 class="card-title">Membership</h2></div>
            <form method="POST" action="{{ route('admin.users.status', $editedUser) }}" class="card-body vstack">
                @csrf
                <select name="account_status" class="select" aria-label="Account status">
                    @foreach (\App\Http\Controllers\Admin\UserController::ACCOUNT_STATUSES as $value => $label)
                        <option value="{{ $value }}" {{ (int) $editedUser->account_status === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="field-help">Only approved members can use the app. Nobody is emailed.</div>
                <button type="submit" class="btn btn--ghost">Save membership</button>
            </form>
        </div>
@elseif (auth()->user()->adminRole() === 'owner')
<div class="card">
            <div class="card-head"><h2 class="card-title">Role</h2></div>
            <form method="POST" action="{{ route('admin.users.role', $editedUser) }}" class="card-body vstack">
                @csrf
                @foreach (\App\Support\AdminRoles::HELP as $value => $help)
                    <label class="check"><input type="radio" name="admin_role" value="{{ $value }}" class="tick" {{ $editedUser->adminRole() === $value ? 'checked' : '' }}> <span>{{ \App\Support\AdminRoles::LABELS[$value] }} <span class="field-help" style="display:block">{{ $help }}</span></span></label>
                @endforeach
                <button type="submit" class="btn btn--ghost">Save role</button>
            </form>
            <div class="card-body ruled">
                Two-factor sign-in is {{ $editedUser->hasTwoFactor() ? 'on' : 'off' }}.
                @if ($editedUser->hasTwoFactor() && ! $isSelf)
                    <form method="POST" action="{{ route('admin.users.two-factor.reset', $editedUser) }}" class="mt-2" onsubmit="return confirm('Turn off two-factor for this admin and sign them out?')">@csrf<button class="btn btn--soft-warning full" type="submit">Reset two-factor</button></form>
                @endif
            </div>
        </div>
@endif
<div class="card">
        <div class="card-head">
            <h2 class="card-title">Suspend or delete</h2>
        </div>
        <div class="card-body">
            @if ($isSelf)
                <p class="muted">
                    You can't suspend or delete your own account.
                </p>
            @else
                <form method="POST" action="{{ route('admin.users.suspend', $editedUser) }}" class="mb-3">
                    @csrf
                    @if ($editedUser->isSuspended())
                        <button type="submit" class="btn btn--soft-success">
                            <i class="ti ti-lock-open" aria-hidden="true"></i> Let them back in
                        </button>
                    @else
                        @if ($live)
                            <label class="check mb-2"><input type="checkbox" name="cancel_bookings" value="1" class="tick"> <span>Also cancel {{ $live === 1 ? 'the open booking' : 'the '.$live.' open bookings' }} and tell the other side</span></label>
                        @endif
                        <button type="submit" class="btn btn--soft-warning">
                            <i class="ti ti-lock" aria-hidden="true"></i> Suspend
                        </button>
                        <div class="field-help mt-2">@if ($editedUser->account_type === 'admin') Signs them out at once.@else Takes effect at once: {{ $editedUser->account_type === 'team' ? '' : 'their profile and invitations are hidden, and ' }}all they see is that they are suspended, with Get support and Log out.@if ($editedUser->account_type === 'team') The brand itself goes on.@endif @endif</div>
                    @endif
                </form>

                <form method="POST" action="{{ route('admin.users.destroy', $editedUser) }}"
                      onsubmit="return confirm(@js('Delete this account and everything tied to it? '.($live ? $live.' open booking(s) are cancelled first and the other side is told. ' : '').'This cannot be undone.'));">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn--outline-danger">
                        <i class="ti ti-trash" aria-hidden="true"></i> Delete
                    </button>
                </form>
            @endif
        </div>
    </div>
    </div>
</div>
