@extends('admin.layouts.admin')

@section('title', $offer->displayName())
@section('page_title', $offer->displayName())

@php
    $brandUser = $offer->brandProfile?->user;
    $offered = collect($offer->rewardList())->pluck('details', 'type');
@endphp

@section('content')

    <div class="mb-3">
        <a href="{{ route('admin.invitations.index') }}" class="btn btn-link ps-0">
            <i class="ti ti-arrow-left me-1"></i> Back to invitations
        </a>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card mb-4">
                <form method="POST" action="{{ route('admin.invitations.update', $offer) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PATCH')

                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="name">Name</label>
                            <input id="name" type="text" name="name" class="form-control" value="{{ old('name', $offer->name) }}" minlength="5" maxlength="60" required>
                            <small class="form-hint">5 to 60 characters.</small>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="collaboration_type">Collaboration type</label>
                                <select id="collaboration_type" name="collaboration_type" class="form-select">
                                    @foreach (\App\Models\Offer::COLLABORATION_TYPES as $value => $label)
                                        <option value="{{ $value }}" {{ old('collaboration_type', $offer->collaboration_type) === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @if ($live)<small class="form-hint">Cannot change while bookings are open.</small>@endif
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="min_followers">Min. followers</label>
                                <input id="min_followers" type="number" name="min_followers" min="{{ config('app.min_followers_threshold') }}" required class="form-control" value="{{ old('min_followers', $offer->min_followers) }}">
                                <small class="form-hint">On one platform. The floor is {{ number_format(config('app.min_followers_threshold')) }} (<a href="{{ route('admin.settings.index') }}">Settings</a>).</small>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="description">Description</label>
                            <textarea id="description" name="description" class="form-control" rows="3" maxlength="{{ config('app.description_max_length') }}">{{ old('description', $offer->description) }}</textarea>
                            <small class="form-hint">What creators read first. It may stay empty.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="brand_brief">Brief</label>
                            <textarea id="brand_brief" name="brand_brief" class="form-control" rows="3" minlength="{{ config('app.description_min_length') }}" maxlength="{{ config('app.description_max_length') }}" required>{{ old('brand_brief', $offer->brand_brief) }}</textarea>
                            <small class="form-hint">What the brand needs from the creator.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="feature_image">Cover photo</label>
                            @if ($offer->feature_image)
                                <div class="mb-2">
                                    <img src="{{ $offer->featureImageUrl() }}" alt="" style="max-width: 320px; width: 100%; border-radius: 8px;">
                                </div>
                            @endif
                            <input id="feature_image" type="file" name="feature_image" class="form-control" accept="image/*" data-frame="1600x900">
                            <small class="form-hint">Leave blank to keep it. A new one is framed here first, 16:9: drag and zoom it into place.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Gallery ({{ count($offer->gallery ?? []) }} of {{ \App\Models\Offer::MAX_IMAGES - 1 }} after the cover)</label>
                            @if (! empty($offer->gallery))
                                <div class="d-flex flex-wrap gap-3 mb-2">
                                    @foreach ($offer->gallery as $path)
                                        <label class="text-center">
                                            <img src="{{ \App\Models\Offer::imageUrl($path) }}" alt="" style="width: 160px; border-radius: 8px; display: block;">
                                            <span class="form-check mt-1 d-inline-block">
                                                <input type="checkbox" class="form-check-input" name="remove_gallery[]" value="{{ \App\Models\Offer::imageKey($path) }}">
                                                <span class="form-check-label">Remove</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                            <input type="file" name="gallery_images[]" class="form-control" accept="image/*" multiple aria-label="Add gallery photos">
                            <small class="form-hint">Adds photos after the existing ones, cropped to 16:9 from the centre.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Rewards</label>
                            <div class="form-hint mb-2">Fill in each reward the creator receives; leave the others empty. Cash is not offered. Gift cards are the brand's own; anything involving money in custom terms is agreed between brand and creator directly.</div>
                            @foreach (\App\Models\Offer::REWARD_LABELS as $type => $label)
                                <label class="form-label text-secondary small mt-2" for="reward-{{ $type }}">{{ $label }}</label>
                                <textarea id="reward-{{ $type }}" name="reward_details[{{ $type }}]" class="form-control" rows="2" maxlength="{{ \App\Models\Offer::REWARD_DETAILS_MAX }}">{{ old('reward_details.'.$type, $offered[$type] ?? '') }}</textarea>
                            @endforeach
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Niches</label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($niches as $niche)
                                    <label class="form-check form-check-inline">
                                        <input type="checkbox" name="niches[]" value="{{ $niche->id }}" class="form-check-input"
                                               {{ in_array($niche->id, old('niches', $selectedNicheIds)) ? 'checked' : '' }}>
                                        <span class="form-check-label">{{ $niche->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <small class="form-hint">Up to {{ \App\Models\Offer::MAX_NICHES }}. None: every creator.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Platforms</label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach (\App\Models\InfluencerSocial::PLATFORM_LABELS as $platform => $label)
                                    <label class="form-check form-check-inline">
                                        <input type="checkbox" name="platforms[]" value="{{ $platform }}" class="form-check-input"
                                               {{ in_array($platform, old('platforms', $selectedPlatforms)) ? 'checked' : '' }}>
                                        <span class="form-check-label">{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="mb-3 form-check form-switch">
                            <input type="checkbox" name="allow_ineligible_to_apply" value="1" class="form-check-input" id="allow_ineligible" {{ old('allow_ineligible_to_apply', $offer->allow_ineligible_to_apply) ? 'checked' : '' }}>
                            <label class="form-check-label" for="allow_ineligible">Creators who are not eligible may still request</label>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="guests_allowed">Guests the creator may bring</label>
                            <input id="guests_allowed" type="number" name="guests_allowed" min="0" max="{{ \App\Models\Offer::GUESTS_MAX }}" class="form-control" value="{{ old('guests_allowed', $offer->guests_allowed) }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="min_status">Open to</label>
                            <select id="min_status" name="min_status" class="form-select">
                                <option value="">Everyone who meets the rest</option>
                                @foreach (\App\Models\Offer::PERK_STATUSES as $status)
                                    <option value="{{ $status }}" @selected(old('min_status', $offer->min_status) === $status)>{{ \App\Domain\Collaboration\Reputation::andUp($status) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <fieldset class="mb-3">
                            <legend class="form-label mb-1">Something on top for a status</legend>
                            <div class="row g-2">
                                <div class="col-sm-6"><select name="extra[status]" class="form-select" aria-label="From which status"><option value="">Nothing</option>@foreach (\App\Models\Offer::PERK_STATUSES as $status)<option value="{{ $status }}" @selected(old('extra.status', $offer->extra_status) === $status)>{{ \App\Domain\Collaboration\Reputation::andUp($status) }}</option>@endforeach</select></div>
                                <div class="col-sm-6"><div class="input-group"><input type="number" name="extra[guests]" min="0" max="{{ \App\Models\Offer::GUESTS_MAX }}" value="{{ old('extra.guests', (int) $offer->extra_guests) }}" class="form-control" aria-label="More guests"><span class="input-group-text">more guests</span></div></div>
                                <div class="col-12"><textarea name="extra[details]" rows="2" maxlength="{{ \App\Models\Offer::EXTRA_DETAILS_MAX }}" class="form-control" aria-label="What they get" placeholder="What they get, such as a bottle of wine">{{ old('extra.details', $offer->extra_details) }}</textarea></div>
                            </div>
                            <div class="form-hint">Whoever is booked with these terms keeps them until they accept the change.</div>
                        </fieldset>

                        <div class="mb-3">
                            <label class="form-label" for="location_mode">Where</label>
                            <select name="location_mode" id="location_mode" class="form-select">
                                <option value="all" {{ old('location_mode', $offer->location_mode) === 'all' ? 'selected' : '' }}>All of the brand's locations</option>
                                <option value="specific" {{ old('location_mode', $offer->location_mode) === 'specific' ? 'selected' : '' }}>Only these locations</option>
                            </select>
                        </div>

                        <div class="mb-3" id="location_ids_wrap">
                            <div class="d-flex flex-column gap-1">
                                @forelse ($brandLocations as $location)
                                    <label class="form-check">
                                        <input type="checkbox" name="location_ids[]" value="{{ $location->id }}" class="form-check-input"
                                               {{ in_array($location->id, old('location_ids', $selectedLocationIds)) ? 'checked' : '' }}>
                                        <span class="form-check-label">{{ $location->displayLabel() }}</span>
                                    </label>
                                @empty
                                    <span class="text-secondary">This brand has no locations.</span>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">About</h3>
                    <div class="card-actions">@include('admin.partials.invitation-state', ['state' => $state])</div>
                </div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">Code</dt><dd class="col-7"><code>{{ $offer->code }}</code></dd>
                        <dt class="col-5">Brand</dt><dd class="col-7">@if ($brandUser)<a href="{{ route('admin.users.edit', $brandUser) }}">{{ $offer->brandProfile->business_name }}</a>@else{{ $offer->brandProfile?->business_name }}@endif @if ($brandUser?->isSuspended())<span class="badge bg-red-lt">Suspended</span>@endif</dd>
                        <dt class="col-5">Bookings</dt><dd class="col-7"><a href="{{ route('admin.collaborations.index', ['q' => $offer->code]) }}">{{ $total }} in all, {{ $live }} open</a></dd>
                        <dt class="col-5">Published</dt><dd class="col-7">@include('admin.partials.when', ['at' => $offer->created_at, 'day' => true])</dd>
                    </dl>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header"><h3 class="card-title">Actions</h3></div>
                <div class="card-body d-flex flex-column gap-3">
                    <form method="POST" action="{{ route('admin.invitations.toggle-status', $offer) }}">
                        @csrf
                        @if ($offer->isActive())
                            <button type="submit" class="btn btn-outline-warning w-100"><i class="ti ti-player-pause me-1"></i> Pause</button>
                        @else
                            <button type="submit" class="btn btn-outline-success w-100"><i class="ti ti-player-play me-1"></i> Make live</button>
                        @endif
                    </form>
                    <form method="POST" action="{{ route('admin.invitations.destroy', $offer) }}"
                          onsubmit="return confirm(@js('Delete this invitation with its '.$total.' booking(s)'.'? '.($live ? $live.' open booking(s) are cancelled first and both parties are told. ' : '').'History and chats go too. This cannot be undone.'));">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger w-100"><i class="ti ti-trash me-1"></i> Delete invitation</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Dates ({{ $slots->count() }})</h3></div>
        @if ($slots->isEmpty())
            <div class="card-body text-secondary">No bookable date, so creators do not see this invitation. Add one below to bring it back.</div>
        @else
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>When</th><th>Booked</th><th>Places</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($slots as $slot)
                            <tr @class(['text-secondary' => $slot->starts_at->isPast()])>
                                <td>@include('admin.partials.slot-time', ['slot' => $slot]) @if ($slot->starts_at->isPast())<span class="badge bg-secondary-lt">Past</span>@endif @if ($slot->tonight)<span class="badge bg-purple-lt">Same day</span>@endif</td>
                                <td class="text-nowrap">{{ $slot->held_count }} held @if ($slot->active_count > $slot->held_count)<span class="text-secondary">· {{ $slot->active_count - $slot->held_count }} waiting</span>@endif</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.offer-slots.update', $slot) }}" class="d-flex flex-wrap align-items-center gap-2">
                                        @csrf @method('PATCH')
                                        <input type="number" name="capacity" value="{{ $slot->capacity }}" min="{{ max(1, $slot->held_count) }}" max="200" class="form-control" style="width: 88px;" aria-label="Places" required>
                                        <label class="form-check mb-0"><input type="checkbox" name="instant_book" value="1" class="form-check-input" {{ $slot->instant_book ? 'checked' : '' }}> <span class="form-check-label">Instant Book</span></label>
                                        <select name="instant_status" class="form-select form-select-sm w-auto" aria-label="Instant Book for"><option value="">for everyone</option>@foreach (\App\Models\Offer::PERK_STATUSES as $status)<option value="{{ $status }}" @selected($slot->instant_min_tier === $status)>{{ \App\Domain\Collaboration\Reputation::andUp($status) }}</option>@endforeach</select>
                                        <button class="btn btn-sm btn-outline-secondary" type="submit">Save</button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    @if ($slot->active_count === 0 && $slots->count() > 1)
                                        <form method="POST" action="{{ route('admin.offer-slots.destroy', $slot) }}" onsubmit="return confirm('Remove this date?');">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Remove</button>
                                        </form>
                                    @else
                                        <span class="text-secondary small">{{ $slot->active_count ? 'Has bookings' : 'Last date' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <div class="card-body border-top">
            <form method="POST" action="{{ route('admin.invitations.slots.store', $offer) }}" class="row g-2 align-items-end" data-local-time-form>
                @csrf
                <input type="hidden" name="tz" value="UTC">
                <div class="col-md-3"><label class="form-label" for="slot-day">Date</label><input id="slot-day" type="date" name="day" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label" for="slot-time">Time <span class="text-secondary">(optional)</span></label><input id="slot-time" type="time" name="time" class="form-control"></div>
                <div class="col-md-2"><label class="form-label" for="slot-capacity">Places</label><input id="slot-capacity" type="number" name="capacity" min="1" max="200" value="2" class="form-control" required></div>
                <div class="col-md-2"><label class="form-check mb-2"><input type="checkbox" name="instant_book" value="1" class="form-check-input"> <span class="form-check-label">Instant Book</span></label></div>
                <div class="col-md-3 text-end"><button class="btn btn-primary" type="submit">Add date</button></div>
                <div class="col-12 form-hint">Times are in your browser's time zone. Leave Time empty for "Any time". New places move the waitlist up.</div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
<script>
    (function () {
        var locationMode = document.getElementById('location_mode');
        var locationIdsWrap = document.getElementById('location_ids_wrap');
        if (! locationMode || ! locationIdsWrap) { return; }

        function toggleLocations() {
            locationIdsWrap.style.display = locationMode.value === 'specific' ? '' : 'none';
        }

        locationMode.addEventListener('change', toggleLocations);
        toggleLocations();
    })();
</script>
@endpush
