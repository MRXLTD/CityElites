@extends('admin.layouts.admin')

@section('title', $editedUser->displayName())
@section('page_title', $editedUser->displayName())

@php
    $isSelf = $editedUser->id === auth()->id();
    $profile = $editedUser->account_type === 'brand' ? $editedUser->brandProfile : ($editedUser->account_type === 'influencer' ? $editedUser->influencerProfile : null);
@endphp

@section('content')

    <div class="mb-3">
        <a href="{{ route('admin.users.index') }}" class="btn btn-link ps-0"><i class="ti ti-arrow-left me-1"></i> Back to members</a>
    </div>

    @if ($missing)
        <div class="alert alert-warning" role="alert"><ul class="mb-0 ps-3">@foreach ($missing as $line)<li>{{ $line }}</li>@endforeach</ul></div>
    @endif

    <div class="row">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header">
                    <h3 class="card-title">
                        Account
                        <span class="badge bg-{{ match($editedUser->account_type) { 'admin' => 'purple', 'brand' => 'blue', 'team' => 'azure', default => 'teal' } }}-lt ms-2">
                            {{ $editedUser->typeLabel() }}
                        </span>
                        @if ($editedUser->isSuspended())
                            <span class="badge bg-red-lt ms-1">Suspended</span>
                        @endif
                    </h3>
                </div>

                <form method="POST" action="{{ route('admin.users.update', $editedUser) }}">
                    @csrf
                    @method('PATCH')

                    <div class="card-body">
                        <div class="row">
                            {{-- No generic "Name" field for a brand account — its
                                 Business Name + Contact Name below already cover
                                 the same ground; see CLAUDE.md's "Brand identity:
                                 business name + contact name, no separate
                                 personal name". --}}
                            @unless ($editedUser->account_type === 'brand')
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Name</label>
                                    <input type="text" name="name" class="form-control" value="{{ old('name', $editedUser->name) }}" required>
                                </div>
                            @endunless
                            @unless ($editedUser->account_type === 'team')
                                <div class="{{ $editedUser->account_type === 'brand' ? 'col-md-12' : 'col-md-6' }} mb-3">
                                    <label class="form-label">Username</label>
                                    <input type="text" name="username" class="form-control" value="{{ old('username', $editedUser->username) }}" required>
                                </div>
                            @endunless
                        </div>

                        @if ($editedUser->account_type === 'brand' && blank($editedUser->email))
                            @php $opener = $team->firstWhere('main', true)?->user; @endphp
                            <p class="mb-3">No login of its own: @if ($opener)<a href="{{ route('admin.users.edit', $opener) }}">{{ $opener->name }}</a> ({{ $opener->email }}) opened it beside another brand.@else nobody works for it. @endif</p>
                        @else
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="{{ old('email', $editedUser->email) }}" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">New Password</label>
                                <input type="password" name="password" class="form-control" autocomplete="new-password" minlength="8" placeholder="Leave blank to keep the current password">
                            </div>
                        @endif

                        @if ($editedUser->account_type === 'brand')
                            <hr>
                            <h4 class="mb-3">Business Details</h4>

                            <div class="mb-3">
                                <label class="form-label">Business Name</label>
                                <input type="text" name="business_name" class="form-control" value="{{ old('business_name', $editedUser->brandProfile?->business_name) }}" required>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Contact Name</label>
                                    <input type="text" name="contact_name" class="form-control" value="{{ old('contact_name', $editedUser->brandProfile?->contact_name) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Contact Phone</label>
                                    <input type="text" name="contact_phone" class="form-control" value="{{ old('contact_phone', $editedUser->brandProfile?->contact_phone) }}">
                                </div>
                            </div>
                        @endif

                        @if ($editedUser->account_type === 'influencer')
                            <hr>
                            <h4 class="mb-3">Profile Details</h4>

                            <div class="mb-3">
                                <label class="form-label">Known As</label>
                                <input type="text" name="known_as" class="form-control" value="{{ old('known_as', $editedUser->influencerProfile?->known_as) }}">
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label" for="phone">Phone</label>
                                    <input type="text" id="phone" name="phone" class="form-control" value="{{ old('phone', $editedUser->influencerProfile?->phone) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label" for="born_on">Date of birth</label>
                                    <input type="date" id="born_on" name="born_on" class="form-control" value="{{ old('born_on', $editedUser->influencerProfile?->born_on?->toDateString()) }}">
                                    @if ($editedUser->influencerProfile?->born_on)<p class="form-hint mb-0">{{ $editedUser->influencerProfile->born_on->age }} years old. Only admins see it.</p>@endif
                                </div>
                            </div>

                        @endif
                    </div>

                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>

            @if ($editedUser->account_type === 'brand')
                <div class="card mb-4">
                    <div class="card-header">
                        <h3 class="card-title">Locations ({{ $editedUser->brandProfile?->locations->count() ?? 0 }} / {{ \App\Models\BrandProfile::MAX_LOCATIONS }})</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table card-table table-vcenter">
                            <tbody>
                                @forelse ($editedUser->brandProfile?->locations ?? [] as $location)
                                    <tr>
                                        <td>{{ $location->remote ? $location->label().', '.$location->radius_km.' km around' : $location->displayLabel() }}
                                            @foreach (\App\Domain\Identity\About::hours($location->hours ?? []) as $h)<div class="text-secondary small">{{ $h['days'] }} {{ $h['time'] }}</div>@endforeach
                                        </td>
                                        <td class="w-1">
                                            <form method="POST" action="{{ route('admin.users.brand-locations.destroy', [$editedUser, $location]) }}" class="d-flex gap-2"
                                                  onsubmit="return confirm('Remove this location?');">
                                                @csrf
                                                @method('DELETE')
                                                @if (! $location->remote && $location->isInUse())
                                                    <select name="instead" class="form-select form-select-sm" style="width: 200px;" aria-label="Invitations and bookings move to" required>
                                                        <option value="">Move bookings to&hellip;</option>
                                                        @foreach ($editedUser->brandProfile->locations->where('id', '!=', $location->id) as $other)<option value="{{ $other->id }}">{{ $other->label() }}</option>@endforeach
                                                    </select>
                                                @endif
                                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove"><i class="ti ti-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td class="text-secondary py-3">No locations yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer">
                        @php
                            $has = $editedUser->brandProfile?->locations ?? collect();
                            $remote = $has->contains('remote', true);
                        @endphp
                        <form method="POST" action="{{ route('admin.users.brand-locations.store', $editedUser) }}">
                            @csrf
                            <div class="row g-2">
                                <div class="col-md-8">
                                    <input type="text" name="formatted_address" class="form-control" placeholder="Full address" aria-label="Full address" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="city" class="form-control" placeholder="City" aria-label="City">
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="country" class="form-control" placeholder="Country" aria-label="Country">
                                </div>
                                <div class="col-md-4">
                                    <input type="number" step="0.0000001" name="latitude" class="form-control" placeholder="Latitude" aria-label="Latitude" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="number" step="0.0000001" name="longitude" class="form-control" placeholder="Longitude" aria-label="Longitude" required>
                                </div>
                                @if (! $remote && $has->isNotEmpty())
                                    <div class="col-md-8">
                                        <select name="replaces" class="form-select" aria-label="A new one, or in place of">
                                            <option value="">A new location</option>
                                            @foreach ($has as $l)<option value="{{ $l->id }}">In place of {{ $l->label() }}</option>@endforeach
                                        </select>
                                    </div>
                                @endif
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-outline-primary w-100">Save address</button>
                                </div>
                            </div>
                        </form>
                        <div class="hr-text">or without a place: Remote</div>
                        <form method="POST" action="{{ route('admin.users.brand-locations.store', $editedUser) }}">
                            @csrf
                            <input type="hidden" name="remote" value="1">
                            <div class="d-flex gap-2">
                                <div class="input-icon flex-grow-1 position-relative">
                                    <input type="text" id="location-search" class="form-control" placeholder="Search for a city&hellip;" autocomplete="off" aria-label="City">
                                    <div id="location-results" class="list-group position-absolute w-100" style="z-index: 20; display: none; top: 100%;"></div>
                                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                                </div>
                                <input type="hidden" name="location_id" id="location-id">
                                <select name="radius_km" class="form-select w-auto" aria-label="Radius">
                                    @foreach (\App\Domain\Collaboration\Places::RADIUS as $km)<option value="{{ $km }}" @selected($km === 50)>{{ $km }} km</option>@endforeach
                                </select>
                                <button type="submit" class="btn btn-outline-primary" id="location-submit" disabled>Add city</button>
                            </div>
                            <div class="form-hint mt-2">The first one of the other kind replaces what stands above, unless something still uses it.</div>
                        </form>
                    </div>
                </div>
            @endif

            @if ($editedUser->brandProfile)
                @include('admin.users.socials', ['socials' => array_map(fn (array $s) => $s + ['following_count' => $s['followers']], \App\Domain\Social\FollowerSync::counts($editedUser->brandProfile->socials ?? []))])
            @endif

            @if ($editedUser->brandProfile)
                <div class="card mb-4">
                    <div class="card-header"><h3 class="card-title">Team ({{ $team->count() }})</h3></div>
                    <div class="table-responsive">
                        <table class="table card-table table-vcenter">
                            <tbody>
                                @foreach ($team as $seat)
                                    <tr>
                                        <td>
                                            @if ($seat->user->is($editedUser)){{ $seat->user->name }}@else<a href="{{ route('admin.users.edit', $seat->user) }}">{{ $seat->user->name }}</a>@endif
                                            <span class="badge bg-{{ $seat->main ? 'blue' : 'secondary' }}-lt ms-1">{{ ucfirst($seat->access()) }}</span>
                                            @if ($seat->user->isSuspended() && ! $seat->user->is($editedUser))<span class="badge bg-red-lt ms-1">Suspended</span>@endif
                                            <div class="text-secondary small">{{ $seat->user->email }}</div>
                                        </td>
                                        <td class="text-secondary">{{ $seat->all_locations ? 'All locations' : $seat->locations->map(fn ($l) => $l->label())->implode(' · ') }}</td>
                                        <td class="w-1">
                                            @unless ($seat->main)
                                                <div class="d-flex gap-2 justify-content-end">
                                                <form method="POST" action="{{ route('admin.users.team.role', [$editedUser, $seat]) }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="role" value="{{ $seat->isManager() ? 'staff' : 'manager' }}">
                                                    <button type="submit" class="btn btn-sm">{{ $seat->isManager() ? 'Make staff' : 'Make manager' }}</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.users.team.owner', [$editedUser, $seat]) }}" onsubmit="return confirm(@js('Make '.$seat->user->name.' the owner of this brand? The owner until now goes on as a manager and has to log in again.'));">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm">Make owner</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.users.team.destroy', [$editedUser, $seat]) }}" onsubmit="return confirm(@js('Take '.$seat->user->name.' out of the team? They are signed out at once.'));">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                                </form>
                                                </div>
                                            @endunless
                                        </td>
                                    </tr>
                                @endforeach
                                @foreach ($teamInvites as $invite)
                                    <tr>
                                        <td>{{ $invite->email }}<div class="text-secondary small">{{ ucfirst($invite->role) }}, invited {{ $invite->sent_at->diffForHumans() }}{{ $invite->expires_at->isPast() ? ', the link has expired' : '' }}</div></td>
                                        <td class="text-secondary">Not joined yet</td>
                                        <td class="w-1">
                                            <form method="POST" action="{{ route('admin.users.team-invites.destroy', [$editedUser, $invite]) }}">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Withdraw</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($editedUser->brandProfile)
                @include('admin.users.plan', ['brand' => $editedUser->brandProfile])
            @endif

            @if ($worksFor->isNotEmpty())
                <div class="card mb-4">
                    <div class="card-header"><h3 class="card-title">{{ $editedUser->brandProfile ? 'Also works for' : 'Works for' }}</h3></div>
                    <div class="list-group list-group-flush">
                        @foreach ($worksFor as $seat)
                            <a class="list-group-item list-group-item-action" href="{{ route('admin.users.edit', $seat->brand->user) }}">{{ $seat->brand->business_name }}@if ($seat->main) <span class="badge bg-{{ $seat->main ? 'blue' : 'secondary' }}-lt ms-1">{{ ucfirst($seat->access()) }}</span>@endif</a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($editedUser->account_type === 'influencer')
                <div class="card mb-4">
                    <div class="card-header">
                        <h3 class="card-title">City</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table card-table table-vcenter">
                            <tbody>
                                @forelse ($editedUser->influencerProfile?->locations->sortBy('sort_order') ?? [] as $location)
                                    <tr>
                                        <td>{{ $location->location?->name }}, {{ $location->location?->country }}</td>
                                        <td class="w-1">
                                            <form method="POST" action="{{ route('admin.users.influencer-locations.destroy', [$editedUser, $location]) }}"
                                                  onsubmit="return confirm('Remove this location?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="ti ti-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td class="text-secondary py-3">No city yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer">
                        <form method="POST" action="{{ route('admin.users.influencer-locations.store', $editedUser) }}" id="influencer-location-form">
                            @csrf
                            <div class="d-flex gap-2">
                                <div class="input-icon flex-grow-1 position-relative">
                                    <input type="text" id="location-search" class="form-control" placeholder="Search for a city&hellip;" autocomplete="off">
                                    <div id="location-results" class="list-group position-absolute w-100" style="z-index: 20; display: none; top: 100%;"></div>
                                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                                </div>
                                <input type="hidden" name="location_id" id="location-id">
                                <button type="submit" class="btn btn-outline-primary" id="location-submit" disabled>
                                    Change
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                @include('admin.users.socials', ['socials' => $editedUser->influencerProfile?->socials ?? collect()])

            @endif

            @if ($profile)
                <div class="card mb-4">
                    <div class="card-header">
                        <h3 class="card-title">{{ $editedUser->account_type === 'influencer' ? 'Niches and languages' : 'Niches' }}</h3>
                    </div>
                    <form method="POST" action="{{ route('admin.users.content.update', $editedUser) }}">
                        @csrf
                        <div class="card-body">
                            <label class="form-label">Niches (up to {{ \App\Models\InfluencerProfile::MAX_NICHES }})</label>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                @foreach ($niches as $niche)
                                    <label class="form-check form-check-inline">
                                        <input type="checkbox" name="niches[]" value="{{ $niche->id }}" class="form-check-input"
                                               {{ in_array($niche->id, old('niches', $selectedNicheIds)) ? 'checked' : '' }}>
                                        <span class="form-check-label">{{ $niche->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($editedUser->account_type === 'influencer')
                                @php $spoken = old('languages', \App\Domain\Identity\Languages::of($editedUser->influencerProfile)); @endphp
                                <div class="form-label">Languages (up to {{ \App\Domain\Identity\Languages::MAX }})</div>
                                <div class="border rounded p-2 overflow-auto" style="max-height: 12rem; columns: 9rem">
                                    @foreach (\App\Domain\Identity\Languages::NAMES as $code => $name)
                                        <label class="form-check mb-1">
                                            <input type="checkbox" class="form-check-input" name="languages[]" value="{{ $code }}" @checked(in_array($code, $spoken, true))>
                                            <span class="form-check-label">{{ $name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <div class="form-hint">{{ $spoken === [] ? 'None chosen yet: they count for every language until then.' : 'Now: '.\App\Domain\Identity\Languages::words($editedUser->influencerProfile) }}</div>
                            @endif

                        </div>
                        <div class="card-footer text-end">
                            <button type="submit" class="btn btn-primary">Save</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            @if ($profile)
                @php
                    $photos = $profile->photos();
                    $written = \App\Domain\Identity\About::of($editedUser);
                    $about = \App\Domain\Identity\About::shown($editedUser, $written);
                @endphp
                <div class="card mb-4">
                    <div class="card-header">
                        <h3 class="card-title">Photos</h3>
                        <div class="card-actions text-secondary small">{{ $photos->count() }} of {{ \App\Domain\Identity\ProfilePhotos::MAX }}</div>
                    </div>
                    <div class="card-body">
                        @forelse ($photos as $photo)
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <a href="{{ $photo->largeUrl() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Photo {{ $loop->iteration }}" class="rounded" style="width: 72px; height: 72px; object-fit: cover;"></a>
                                <div class="flex-grow-1">
                                    @if ($loop->first)
                                        <span class="badge bg-lime-lt">Main photo</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.photos.main', [$editedUser, $photo]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Make main photo</button>
                                        </form>
                                    @endif
                                </div>
                                <form method="POST" action="{{ route('admin.users.photos.destroy', [$editedUser, $photo]) }}" onsubmit="return confirm('Remove this photo?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            </div>
                        @empty
                            <p class="text-secondary">No photo yet.</p>
                        @endforelse

                        <form method="POST" action="{{ route('admin.users.avatar', $editedUser) }}" enctype="multipart/form-data">
                            @csrf
                            <input type="file" name="avatar" class="form-control mb-2" accept="image/*" data-frame="1200x1200" data-square aria-label="New photo" required>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-outline-primary flex-fill">{{ $photos->isEmpty() ? 'Upload' : 'Replace the main photo' }}</button>
                                @if ($photos->isNotEmpty() && $photos->count() < \App\Domain\Identity\ProfilePhotos::MAX)
                                    <button type="submit" name="add" value="1" class="btn btn-outline-secondary flex-fill">Add</button>
                                @endif
                            </div>
                        </form>
                    </div>
                </div>

                @if ($written->intro || $about)
                    <div class="card mb-4">
                        <div class="card-header"><h3 class="card-title">In their own words</h3></div>
                        <div class="list-group list-group-flush">
                            @foreach (array_filter([
                                'intro' => $written->intro ? ['Intro line', [$written->intro]] : null,
                                'answers' => ! empty($about['answers']) ? ['Questions', array_map(fn ($a) => $a['question'].': '.$a['answer'], $about['answers'])] : null,
                                'details' => ! empty($about['details']) ? ['Good to know', array_map(fn ($d) => $d['label'].': '.$d['value'], $about['details'])] : null,
                                'hours' => ! empty($about['hours']) ? ['Opening hours', array_map(fn ($h) => $h['days'].': '.$h['time'], $about['hours'])] : null,
                                'links' => ! empty($about['links']) ? ['Links', array_map(fn ($l) => $l['name'].' ('.$l['url'].')', $about['links'])] : null,
                                'more' => ! empty($about['more']) ? ['Anything else', [$about['more']]] : null,
                            ]) as $part => [$title, $lines])
                                <div class="list-group-item d-flex gap-3">
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <div class="text-secondary small">{{ $title }}</div>
                                        @foreach ($lines as $line)<div class="text-break">{{ $line }}</div>@endforeach
                                    </div>
                                    <form method="POST" action="{{ route('admin.users.about.destroy', $editedUser) }}" onsubmit="return confirm('Remove this from the profile?');">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="part" value="{{ $part }}">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif

            @if ($editedUser->account_type !== 'admin')
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">{{ $editedUser->account_type === 'influencer' ? 'Member Card & Status' : 'At a glance' }}</h3></div>
                    <div class="card-body">
                        <dl class="row mb-3">
                            <dt class="col-6">Code</dt><dd class="col-6"><code>{{ $editedUser->code }}</code></dd>
                            <dt class="col-6">Terms accepted</dt><dd class="col-6">@if ($editedUser->terms_accepted_at)@include('admin.partials.when', ['at' => $editedUser->terms_accepted_at, 'day' => true])@else Not yet @endif</dd>
                            @if ($editedUser->account_type === 'influencer')
                                <dt class="col-6">Card number</dt><dd class="col-6">{{ trim(chunk_split($editedUser->cardNumber(), 4, ' ')) }}</dd>
                            @endif
                            @if ($editedUser->account_type === 'influencer')
                                @php
                                    $statusProfile = $editedUser->influencerProfile;
                                    $statusLabels = \App\Domain\Collaboration\Reputation::LABELS;
                                @endphp
                                <dt class="col-6">Status</dt><dd class="col-6">{{ \App\Domain\Collaboration\Reputation::words($standing) }}@if ($standing['set_by_admin'] ?? false) <span class="badge bg-warning-lt">Set by admin</span>@endif</dd>
                                @if ($standing['set_by_admin'] ?? false)
                                    <dt class="col-6">Rules give</dt><dd class="col-6">{{ $statusLabels[$standing['earned']] ?? '—' }} <span class="text-secondary small">(set @include('admin.partials.when', ['at' => $statusProfile->status_override_at, 'day' => true]){{ $statusProfile->statusSetBy ? ' by '.$statusProfile->statusSetBy->name : '' }})</span></dd>
                                @endif
                            @endif
                            @if ($rating)
                                <dt class="col-6">Stars</dt><dd class="col-6">{{ $rating['label'] ?? 'New' }} <span class="text-secondary small">({{ $rating['count'] ?? 0 }} rated)</span></dd>
                            @endif
                            @if ($standing)
                                <dt class="col-6">Score</dt><dd class="col-6">{{ $standing['score'] === null ? '—' : $standing['score'].'%' }} <span class="text-secondary small">({{ $standing['rated'] }} rated{{ $standing['partners'] ? ' with '.$standing['partners'].' '.($editedUser->account_type === 'brand' ? 'creators' : 'brands') : '' }}, {{ $standing['completed'] }} completed)</span></dd>
                            @endif
                            @unless ($editedUser->account_type === 'team')<dt class="col-6">Bookings</dt><dd class="col-6"><a href="{{ route('admin.collaborations.index', ['q' => $editedUser->code]) }}">{{ $live }} open</a></dd>@endunless
                            @if ($editedUser->account_type === 'brand')<dt class="col-6">Invitations</dt><dd class="col-6"><a href="{{ route('admin.invitations.index', ['q' => $editedUser->code]) }}">See all</a></dd>@endif
                            @if ($editedUser->account_type === 'influencer')<dt class="col-6">Audience</dt><dd class="col-6">{{ number_format((int) $editedUser->influencerProfile?->audience()) }}</dd>@endif
                            @if ($savedCreators)<dt class="col-6">Saved creators</dt><dd class="col-6">{{ $savedCreators }}</dd>@endif
                            @if ($savedBrands)<dt class="col-6">Saved brands</dt><dd class="col-6">{{ $savedBrands }}</dd>@endif
                            @if ($savedBy)<dt class="col-6">Saved by</dt><dd class="col-6">{{ $savedBy }} {{ \Illuminate\Support\Str::plural('creator', $savedBy) }}</dd>@endif
                            <dt class="col-6">Last opened</dt><dd class="col-6">{{ $lastDay ? \Illuminate\Support\Carbon::parse($lastDay)->format('d.m.Y') : 'Not since 0.16.0' }}</dd>
                            <dt class="col-6">Appearance</dt><dd class="col-6">{{ ucfirst((string) $editedUser->theme_mode) }} · {{ ucfirst((string) $editedUser->accent_color) }}@if ($editedUser->account_type === 'influencer') · Discover as a {{ $editedUser->discover_view === 'grid' ? 'grid' : 'list' }}@endif</dd>
                            <dt class="col-6">Sounds</dt><dd class="col-6">{{ $editedUser->notification_sound_enabled ? 'On' : 'Off' }}</dd>
                        </dl>
                        @if ($editedUser->account_type === 'influencer')
                            <form method="POST" action="{{ route('admin.users.status.update', $editedUser) }}" class="d-flex flex-column gap-2 mb-4">
                                @csrf
                                <label class="form-label mb-0">Status</label>
                                <select name="status" class="form-select">
                                    <option value="auto" {{ ($standing['set_by_admin'] ?? false) ? '' : 'selected' }}>Automatic (the rules give {{ $statusLabels[$standing['earned']] ?? '—' }})</option>
                                    @foreach ($statusLabels as $value => $label)
                                        <option value="{{ $value }}" {{ ($standing['set_by_admin'] ?? false) && $standing['status'] === $value ? 'selected' : '' }}>{{ $label }}, set by admin</option>
                                    @endforeach
                                </select>
                                <p class="text-secondary small mb-0">A status set here stays, whatever the member's collaborations, until you choose Automatic again. It decides the card's status, its finishes and shimmers, and Instant Book.</p>
                                <button type="submit" class="btn btn-outline-primary">Save status</button>
                            </form>
                        @endif
                        @if ($editedUser->account_type === 'influencer')
                            <form method="POST" action="{{ route('admin.users.card-number.update', $editedUser) }}" class="mb-3">
                                @csrf
                                <label class="form-label" for="card-number">Card number</label>
                                <div class="d-flex flex-wrap gap-2">
                                    <input type="text" name="card_number" id="card-number" class="form-control font-monospace @error('card_number') is-invalid @enderror" inputmode="numeric" maxlength="9" value="{{ old('card_number', trim(chunk_split($editedUser->cardNumber(), 4, ' '))) }}">
                                    <button type="submit" class="btn btn-outline-primary flex-fill">Save</button>
                                    <button type="submit" name="next" value="1" class="btn btn-outline-secondary text-nowrap flex-fill" onclick="return confirm('Give this card another number?');">New number</button>
                                </div>
                                @error('card_number')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                <div class="form-hint">Never begins with 0 or 2. The member isn’t told; the QR code stays the same.</div>
                            </form>
                            <form method="POST" action="{{ route('admin.users.card.update', $editedUser) }}" class="d-flex flex-column gap-2">
                                @csrf
                                <label class="form-label mb-0">Card finish</label>
                                <select name="card_finish" class="form-select">
                                    @foreach (\App\Domain\Collaboration\CardStyle::FINISHES as $status => $finishes)
                                        <optgroup label="{{ \App\Domain\Collaboration\Reputation::LABELS[$status] }}">
                                            @foreach ($finishes as $finish)
                                                <option value="{{ $finish }}" {{ $editedUser->card_finish === $finish ? 'selected' : '' }}>{{ \App\Domain\Collaboration\CardStyle::LABELS[$finish] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <label class="form-label mb-0">Shimmer</label>
                                <select name="card_shimmer" class="form-select">
                                    @foreach (\App\Domain\Collaboration\CardStyle::SHIMMERS as $status => $shimmers)
                                        @foreach ($shimmers as $shimmer)
                                            <option value="{{ $shimmer }}" {{ $editedUser->card_shimmer === $shimmer ? 'selected' : '' }}>{{ \App\Domain\Collaboration\CardStyle::LABELS[$shimmer] }} ({{ \App\Domain\Collaboration\Reputation::LABELS[$status] }})</option>
                                        @endforeach
                                    @endforeach
                                </select>
                                <p class="text-secondary small mb-0">The card shows a finish or shimmer only while the member's status includes it; until then it shows Electric and Matte.</p>
                                <button type="submit" class="btn btn-outline-primary">Save card</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($reports->isNotEmpty() || $blocks->isNotEmpty())
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">Reports and blocks</h3></div>
                        <div class="list-group list-group-flush">
                            @foreach ($reports as $report)
                                <a class="list-group-item list-group-item-action" href="{{ route('admin.reports.show', $report) }}">Reported: {{ \App\Domain\Trust\Report::REASONS[$report->reason] ?? $report->reason }} <span class="text-secondary small">{{ \App\Domain\Trust\Report::STATUSES[$report->status] ?? $report->status }}, {{ $report->created_at->diffForHumans() }}</span></a>
                            @endforeach
                            @foreach ($blocks as $block)
                                @if ($block->blocked)<a class="list-group-item list-group-item-action" href="{{ route('admin.users.edit', $block->blocked) }}">Has blocked {{ $block->blocked->displayName() }} <span class="text-secondary small">{{ $block->created_at->diffForHumans() }}</span></a>@endif
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Recent Notifications</h3></div>
                    <div class="list-group list-group-flush">
                        @forelse ($notifications as $n)
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between gap-2">
                                    <span class="{{ $n->read_at ? 'text-secondary' : 'fw-bold' }}">{{ $n->title }}</span>
                                    <span class="text-secondary small text-nowrap"><time data-local datetime="{{ $n->created_at->toIso8601String() }}">{{ $n->created_at->format('d.m.Y H:i') }} UTC</time></span>
                                </div>
                                @if ($n->body)<div class="text-secondary small">{{ \Illuminate\Support\Str::limit($n->body, 90) }}</div>@endif
                            </div>
                        @empty
                            <div class="list-group-item text-secondary">No notifications yet.</div>
                        @endforelse
                    </div>
                </div>
            @endif

            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">Emails and push</h3>
                </div>
                @php
                    $pushDevices = $editedUser->pushSubscriptions()->latest()->get();
                    $phones = $editedUser->devices()->latest()->get();
                    $switchedOff = collect(\App\Domain\Notices\NoticeKind::settings($editedUser));
                    $off = array_filter(['Emails' => $switchedOff->where('email', false)->pluck('label')->implode(', '), 'Push' => $editedUser->account_type === 'admin' ? '' : $switchedOff->where('push', false)->pluck('label')->implode(', ')]);
                @endphp
                <div class="card-body">
                    @foreach ($off as $channel => $kinds)
                        <p class="mb-2">{{ $channel }} they turned off: <strong>{{ $kinds }}</strong></p>
                    @endforeach
                    @forelse ($pushDevices as $device)
                        <div class="d-flex align-items-center mb-2">
                            <div class="flex-grow-1">
                                <div>{{ $device->deviceLabel() }}</div>
                                <div class="text-secondary small">
                                    Added @include('admin.partials.when', ['at' => $device->created_at, 'day' => true])
                                    · Last delivered {{ $device->last_used_at?->diffForHumans() ?? 'never' }}
                                </div>
                            </div>
                            <form method="POST" action="{{ route('admin.users.push.destroy', [$editedUser, $device]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                        </div>
                    @empty
                        @if ($phones->isEmpty())<p class="text-secondary mb-0">Push isn't turned on for any device.</p>@endif
                    @endforelse
                    @foreach ($phones as $phone)
                        <div class="d-flex align-items-center mb-2">
                            <div class="flex-grow-1">
                                <div>iPhone app{{ $phone->app_version ? ' '.$phone->app_version : '' }}</div>
                                <div class="text-secondary small">
                                    Added @include('admin.partials.when', ['at' => $phone->created_at, 'day' => true])
                                    · Last delivered {{ $phone->last_used_at?->diffForHumans() ?? 'never' }}
                                </div>
                            </div>
                            <form method="POST" action="{{ route('admin.users.devices.destroy', [$editedUser, $phone]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                        </div>
                    @endforeach

                    @if ($pushDevices->isNotEmpty() || $phones->isNotEmpty())
                        <form method="POST" action="{{ route('admin.users.push.test', $editedUser) }}" class="mt-3">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary w-100">
                                <i class="ti ti-bell me-1"></i> Send a test
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($editedUser->account_type !== 'admin')
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Membership</h3></div>
                    <form method="POST" action="{{ route('admin.users.status', $editedUser) }}" class="card-body d-flex flex-column gap-2">
                        @csrf
                        <select name="account_status" class="form-select" aria-label="Account status">
                            @foreach (\App\Http\Controllers\Admin\UserController::ACCOUNT_STATUSES as $value => $label)
                                <option value="{{ $value }}" {{ (int) $editedUser->account_status === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-hint">Only approved members can use the app. Nobody is emailed.</div>
                        <button type="submit" class="btn btn-outline-primary">Save membership</button>
                    </form>
                </div>
            @endif

            @if ($editedUser->account_type === 'admin' && auth()->user()->adminRole() === 'owner')
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Role</h3></div>
                    <form method="POST" action="{{ route('admin.users.role', $editedUser) }}" class="card-body d-flex flex-column gap-2">
                        @csrf
                        @foreach (\App\Support\AdminRoles::HELP as $value => $help)
                            <label class="form-check mb-0"><input type="radio" name="admin_role" value="{{ $value }}" class="form-check-input" {{ $editedUser->adminRole() === $value ? 'checked' : '' }}> <span class="form-check-label">{{ \App\Support\AdminRoles::LABELS[$value] }} <span class="form-check-description">{{ $help }}</span></span></label>
                        @endforeach
                        <button type="submit" class="btn btn-outline-primary">Save role</button>
                    </form>
                    <div class="card-body border-top">
                        Two-factor sign-in is {{ $editedUser->hasTwoFactor() ? 'on' : 'off' }}.
                        @if ($editedUser->hasTwoFactor() && ! $isSelf)
                            <form method="POST" action="{{ route('admin.users.two-factor.reset', $editedUser) }}" class="mt-2" onsubmit="return confirm('Turn off two-factor for this admin and sign them out?')">@csrf<button class="btn btn-outline-warning w-100" type="submit">Reset two-factor</button></form>
                        @endif
                    </div>
                </div>
            @endif

            <a href="{{ route('admin.log.index', ['q' => $editedUser->code]) }}" class="btn btn-outline-secondary w-100 mb-3"><i class="ti ti-history me-1"></i> What admins did here</a>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Danger Zone</h3>
                </div>
                <div class="card-body">
                    @if ($isSelf)
                        <p class="text-secondary mb-0">
                            You can't suspend or delete your own account.
                        </p>
                    @else
                        <form method="POST" action="{{ route('admin.users.suspend', $editedUser) }}" class="mb-3">
                            @csrf
                            @if ($editedUser->isSuspended())
                                <button type="submit" class="btn btn-outline-success w-100">
                                    <i class="ti ti-lock-open me-1"></i> Unsuspend Account
                                </button>
                            @else
                                @if ($live)
                                    <label class="form-check mb-2"><input type="checkbox" name="cancel_bookings" value="1" class="form-check-input"> <span class="form-check-label">Also cancel {{ $live === 1 ? 'the open booking' : 'the '.$live.' open bookings' }} and tell the other side</span></label>
                                @endif
                                <button type="submit" class="btn btn-outline-warning w-100">
                                    <i class="ti ti-lock me-1"></i> Suspend Account
                                </button>
                                <div class="form-hint mt-2">@if ($editedUser->account_type === 'admin') Signs them out at once.@else Takes effect at once: {{ $editedUser->account_type === 'team' ? '' : 'their profile and invitations are hidden, and ' }}all they see is that they are suspended, with Get support and Log out.@if ($editedUser->account_type === 'team') The brand itself goes on.@endif @endif</div>
                            @endif
                        </form>

                        <form method="POST" action="{{ route('admin.users.destroy', $editedUser) }}"
                              onsubmit="return confirm(@js('Delete this account and everything tied to it? '.($live ? $live.' open booking(s) are cancelled first and the other side is told. ' : '').'This cannot be undone.'));">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="ti ti-trash me-1"></i> Delete Account
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

@endsection

@if ($editedUser->account_type === 'influencer')
@push('scripts')
<script>
    (function () {
        var searchInput = document.getElementById('location-search');
        var resultsBox = document.getElementById('location-results');
        var hiddenId = document.getElementById('location-id');
        var submitBtn = document.getElementById('location-submit');

        if (searchInput) {
            var debounceTimer = null;

            searchInput.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                hiddenId.value = '';
                submitBtn.disabled = true;

                var query = searchInput.value.trim();
                if (query.length < 2) {
                    resultsBox.style.display = 'none';
                    return;
                }

                debounceTimer = setTimeout(function () {
                    fetch('{{ route('admin.locations.search') }}?q=' + encodeURIComponent(query))
                        .then(function (r) { return r.json(); })
                        .then(function (locations) {
                            resultsBox.innerHTML = '';
                            if (!locations.length) {
                                resultsBox.style.display = 'none';
                                return;
                            }
                            locations.forEach(function (loc) {
                                var item = document.createElement('button');
                                item.type = 'button';
                                item.className = 'list-group-item list-group-item-action';
                                item.textContent = loc.name + ', ' + loc.country;
                                item.addEventListener('click', function () {
                                    searchInput.value = loc.name + ', ' + loc.country;
                                    hiddenId.value = loc.id;
                                    submitBtn.disabled = false;
                                    resultsBox.style.display = 'none';
                                });
                                resultsBox.appendChild(item);
                            });
                            resultsBox.style.display = '';
                        });
                }, 250);
            });
        }

        var socialsRows = document.getElementById('socials-rows');
        var addSocialBtn = document.getElementById('add-social-row');
        var socialIndex = {{ count($editedUser->influencerProfile?->socials ?? $editedUser->brandProfile?->socials ?? []) }};

        if (addSocialBtn) {
            addSocialBtn.addEventListener('click', function () {
                var row = document.createElement('div');
                row.className = 'row g-2 mb-2 social-row';
                row.innerHTML =
                    '<div class="col-md-3"><select name="socials[' + socialIndex + '][platform]" class="form-select">' +
                    '<option value="instagram">Instagram</option><option value="tiktok">TikTok</option>' +
                    '<option value="youtube">YouTube</option><option value="facebook">Facebook</option>' +
                    '<option value="x">X</option></select></div>' +
                    '<div class="col-md-4"><div class="input-icon"><input type="text" name="socials[' + socialIndex + '][username]" class="form-control" placeholder="username">' +
                    '<span class="input-icon-addon"><i class="ti ti-at"></i></span></div></div>' +
                    '<div class="col-md-3"><div class="form-control-plaintext text-secondary">' + (socialsRows.dataset.counted ? 'Crawled after saving' : '') + '</div></div>' +
                    '<div class="col-md-2"><button type="button" class="btn btn-outline-danger remove-row"><i class="ti ti-trash"></i></button></div>';
                socialsRows.appendChild(row);
                socialIndex++;
            });
        }

        if (socialsRows) {
            socialsRows.addEventListener('click', function (e) {
                var btn = e.target.closest('.remove-row');
                if (btn) {
                    btn.closest('.social-row').remove();
                }
            });
        }
    })();
</script>
@endpush
@endif
