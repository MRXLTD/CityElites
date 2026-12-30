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
                            @unless ($offer->isGift())
                                <div class="col-md-6 mb-3">
                                    <label class="form-label" for="deliver_days">Content due, in days after the visit</label>
                                    <input id="deliver_days" type="number" name="deliver_days" min="0" max="{{ \App\Domain\Collaboration\Terms::DELIVER_DAYS_MAX }}" class="form-control" value="{{ old('deliver_days', $offer->deliver_days) }}">
                                    <small class="form-hint">3 to 90 days; 0 is flexible: no deadline, and after 30 days the brand is asked what to do.</small>
                                </div>
                            @endunless
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="description">Description</label>
                            <textarea id="description" name="description" class="form-control" rows="3" maxlength="{{ config('app.description_max_length') }}">{{ old('description', $offer->description) }}</textarea>
                            <small class="form-hint">What creators read first. It may stay empty.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="brand_brief">Brief</label>
                            <textarea id="brand_brief" name="brand_brief" class="form-control" rows="3" minlength="{{ config('app.description_min_length') }}" maxlength="{{ config('app.description_max_length') }}">{{ old('brand_brief', $offer->brand_brief) }}</textarea>
                            <small class="form-hint">What to show, in the brand's words. It may stay empty.</small>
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

                        @if ($offer->isGift())
                            <div class="mb-3">
                                <label class="form-label" for="gift_details">The gift: {{ \App\Models\Offer::GIFT_BY[$offer->gift_by] ?? '' }}</label>
                                <textarea id="gift_details" name="gift_details" class="form-control" rows="2" maxlength="{{ \App\Models\Offer::GIFT_DETAILS_MAX }}">{{ old('gift_details', $offer->gift_details) }}</textarea>
                                <small class="form-hint">The code or link, or when to collect it. Only those who have the gift see it.</small>
                                <label class="form-check mt-2"><input type="checkbox" name="gift_first_come" value="1" class="form-check-input" {{ old('gift_first_come', $offer->gift_first_come) ? 'checked' : '' }}> <span class="form-check-label">First come, first served: no answer from the brand needed</span></label>
                            </div>
                        @else
                            <fieldset class="mb-3">
                                <legend class="form-label mb-1">What the creator makes</legend>
                                @foreach ($contentKinds as $kind)
                                    <div class="text-secondary small mt-2">{{ $kind['label'] }}</div>
                                    <div class="row g-2">
                                        @foreach ($kind['choices'] as $choice)
                                            @foreach ($choice['formats'] as $format)
                                                @php($key = ($choice['platform'] ?? 'any').':'.$format['format'])
                                                <div class="col-sm-6 col-md-4"><label class="input-group input-group-sm"><input type="number" name="content_counts[{{ $key }}]" min="0" max="{{ \App\Domain\Collaboration\Content::MAX_COUNT }}" value="{{ old('content_counts.'.$key, $contentCounts[$key] ?? 0) }}" class="form-control flex-grow-0" style="width: 64px;"><span class="input-group-text flex-grow-1">{{ $choice['platform'] ? $choice['label'].': '.$format['label'] : $format['label'].' ('.lcfirst($choice['label']).')' }}</span></label></div>
                                            @endforeach
                                        @endforeach
                                    </div>
                                @endforeach
                                <small class="form-hint">Creators need an account on every platform named here.@if ($offer->content === null) This invitation is from before 0.20: its brief says what is wanted{{ $offer->platforms->isNotEmpty() ? ', on '.$offer->platforms->pluck('platform')->map(fn ($p) => \App\Domain\Collaboration\Content::PLATFORMS[$p] ?? $p)->implode(' or ') : '' }}.@endif</small>
                            </fieldset>
                        @endif

                        <div class="mb-3">
                            <label class="form-label">Languages of the content</label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach (\App\Domain\Identity\Languages::NAMES as $code => $language)
                                    <label class="form-check form-check-inline"><input type="checkbox" name="languages[]" value="{{ $code }}" class="form-check-input" {{ in_array($code, old('languages', $offer->languages ?? []), true) ? 'checked' : '' }}> <span class="form-check-label">{{ $language }}</span></label>
                                @endforeach
                            </div>
                            <small class="form-hint">None: any language.</small>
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

                        <div class="mb-3">
                            <label class="form-label" for="location_mode">Where</label>
                            <select name="location_mode" id="location_mode" class="form-select">
                                <option value="all" {{ old('location_mode', $offer->location_mode) === 'all' ? 'selected' : '' }}>All of the brand's locations</option>
                                <option value="specific" {{ old('location_mode', $offer->location_mode) === 'specific' ? 'selected' : '' }}>Only these locations</option>
                            </select>
                        </div>

                        <div class="mb-3" id="location_ids_wrap">
                            <div class="d-flex flex-column gap-1">
                                @if ($ownPlace)
                                    <label class="form-check">
                                        <input type="checkbox" name="location_ids[]" value="{{ $ownPlace->id }}" class="form-check-input" {{ in_array($ownPlace->id, old('location_ids', $selectedLocationIds)) ? 'checked' : '' }}>
                                        <span class="form-check-label">{{ $ownPlace->displayLabel() }} <span class="text-secondary">(for this invitation alone)</span></span>
                                    </label>
                                @endif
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
                        <dt class="col-5">Members who fit</dt><dd class="col-7">{{ $reach }}</dd>
                        <dt class="col-5">Opened by</dt><dd class="col-7">{{ $seen }} {{ $seen === 1 ? 'creator' : 'creators' }}</dd>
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
        <div class="card-header"><h3 class="card-title">{{ $offer->isGift() ? 'Available until' : 'Dates ('.$slots->count().')' }}</h3></div>
        @if ($slots->isEmpty())
            <div class="card-body text-secondary">No bookable date, so creators do not see this invitation. Add one below to bring it back.</div>
        @else
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>When</th><th>Booked</th><th>Places</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($slots as $slot)
                            <tr @class(['text-secondary' => $slot->starts_at->isPast()])>
                                <td>@include('admin.partials.slot-time', ['slot' => $slot]) @if ($slot->starts_at->isPast())<span class="badge bg-secondary-lt">Past</span>@endif</td>
                                <td class="text-nowrap">{{ $slot->held_count }} held @if ($slot->active_count > $slot->held_count)<span class="text-secondary">· {{ $slot->active_count - $slot->held_count }} waiting</span>@endif</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.offer-slots.update', $slot) }}" class="d-flex flex-wrap align-items-center gap-2">
                                        @csrf @method('PATCH')
                                        <input type="number" name="capacity" value="{{ $slot->capacity }}" min="{{ max(1, $slot->held_count) }}" max="200" class="form-control" style="width: 88px;" aria-label="Places" required>
                                        @unless ($offer->isGift())<label class="form-check mb-0"><input type="checkbox" name="instant_book" value="1" class="form-check-input" {{ $slot->instant_book ? 'checked' : '' }}> <span class="form-check-label">Instant Book</span></label>
                                        <select name="instant_status" class="form-select form-select-sm w-auto" aria-label="Instant Book for"><option value="">for everyone</option>@foreach (\App\Models\Offer::PERK_STATUSES as $status)<option value="{{ $status }}" @selected($slot->instant_min_tier === $status)>{{ \App\Domain\Collaboration\Reputation::andUp($status) }}</option>@endforeach</select>@endunless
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
        <div class="card-body border-top" @if ($offer->isGift()) hidden @endif>
            <form method="POST" action="{{ route('admin.invitations.slots.store', $offer) }}" class="row g-2 align-items-end" data-local-time-form>
                @csrf
                <input type="hidden" name="tz" value="UTC">
                <div class="col-md-3"><label class="form-label" for="slot-day">Date</label><input id="slot-day" type="date" name="day" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label" for="slot-time">Time <span class="text-secondary">(optional)</span></label><input id="slot-time" type="time" name="time" class="form-control"></div>
                <div class="col-md-3"><label class="form-label" for="slot-from">Or any time between</label><div class="d-flex gap-2"><input id="slot-from" type="time" name="any_from" class="form-control" aria-label="Any time from"><input type="time" name="any_until" class="form-control" aria-label="Any time until"></div></div>
                <div class="col-md-2"><label class="form-label" for="slot-capacity">Places</label><input id="slot-capacity" type="number" name="capacity" min="1" max="200" value="2" class="form-control" required></div>
                <div class="col-md-2"><label class="form-check mb-2"><input type="checkbox" name="instant_book" value="1" class="form-check-input"> <span class="form-check-label">Instant Book</span></label></div>
                <div class="col-md-3 text-end"><button class="btn btn-primary" type="submit">Add date</button></div>
                <div class="col-12 form-hint">Times are in your browser's time zone. Leave Time empty for "Any time", all day or between two times on the clock of the place. New places move the waitlist up.</div>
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
