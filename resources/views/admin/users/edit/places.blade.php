<div class="card">
            <div class="card-head">
                <h2 class="card-title">Locations ({{ $editedUser->brandProfile?->locations->count() ?? 0 }} / {{ \App\Models\BrandProfile::MAX_LOCATIONS }})</h2>
            </div>
            <div class="table-scroll">
                <table class="table">
                    <tbody>
                        @forelse ($editedUser->brandProfile?->locations ?? [] as $location)
                            <tr>
                                <td>{{ $location->remote ? $location->label().', '.$location->radius_km.' km around' : $location->displayLabel() }}
                                    @foreach (\App\Domain\Identity\About::hours($location->hours ?? []) as $h)<div class="muted small">{{ $h['days'] }} {{ $h['time'] }}</div>@endforeach
                                </td>
                                <td class="fit">
                                    <form method="POST" action="{{ route('admin.users.brand-locations.destroy', [$editedUser, $location]) }}" class="flex"
                                          onsubmit="return confirm('Remove this location?');">
                                        @csrf
                                        @method('DELETE')
                                        @if (! $location->remote && $location->isInUse())
                                            <select name="instead" class="select sm" style="width: 200px;" aria-label="Invitations and bookings move to" required>
                                                <option value="">Move bookings to&hellip;</option>
                                                @foreach ($editedUser->brandProfile->locations->where('id', '!=', $location->id) as $other)<option value="{{ $other->id }}">{{ $other->label() }}</option>@endforeach
                                            </select>
                                        @endif
                                        <button type="submit" class="btn btn--sm btn--outline-danger" aria-label="Remove"><i class="ti ti-trash" aria-hidden="true"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="muted">No locations yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-body ruled">
                @php
                    $has = $editedUser->brandProfile?->locations ?? collect();
                    $remote = $has->contains('remote', true);
                @endphp
                <form method="POST" action="{{ route('admin.users.brand-locations.store', $editedUser) }}">
                    @csrf
                    <div class="row form">
                        <div class="c8">
                            <input type="text" name="formatted_address" class="input" placeholder="Full address" aria-label="Full address" required>
                        </div>
                        <div class="c4">
                            <input type="text" name="city" class="input" placeholder="City" aria-label="City">
                        </div>
                        <div class="c4">
                            <input type="text" name="country" class="input" placeholder="Country" aria-label="Country">
                        </div>
                        <div class="c4">
                            <input type="number" step="0.0000001" name="latitude" class="input" placeholder="Latitude" aria-label="Latitude" required>
                        </div>
                        <div class="c4">
                            <input type="number" step="0.0000001" name="longitude" class="input" placeholder="Longitude" aria-label="Longitude" required>
                        </div>
                        @if (! $remote && $has->isNotEmpty())
                            <div class="c8">
                                <select name="replaces" class="select" aria-label="A new one, or in place of">
                                    <option value="">A new location</option>
                                    @foreach ($has as $l)<option value="{{ $l->id }}">In place of {{ $l->label() }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                        <div class="c4">
                            <button type="submit" class="btn btn--ghost full">Save address</button>
                        </div>
                    </div>
                </form>
                <div class="eyebrow muted mt-4 mb-2">Or without a place: Remote</div>
                <form method="POST" action="{{ route('admin.users.brand-locations.store', $editedUser) }}">
                    @csrf
                    <input type="hidden" name="remote" value="1">
                    <div class="flex wrap">
    <div class="dd-wrap grow" data-city-search="{{ route('admin.locations.search') }}" style="min-width: 200px">
<div class="input-icon"><span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span><input type="text" class="input" placeholder="Search for a city" autocomplete="off" aria-label="City"></div>
<input type="hidden" name="location_id">
<div class="dd-menu"></div>
    </div>
    <select name="radius_km" class="select" style="width: auto" aria-label="Radius">@foreach (\App\Domain\Collaboration\Places::RADIUS as $km)<option value="{{ $km }}" @selected($km === 50)>{{ $km }} km</option>@endforeach</select>
    <button type="submit" class="btn" data-needs-city disabled>Add city</button>
</div>
                    <div class="field-help mt-2">The first one of the other kind replaces what stands above, unless something still uses it.</div>
                </form>
            </div>
        </div>
