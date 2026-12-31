@extends('admin.layouts.admin')

@section('title', $offer->displayName())
@section('back', route('admin.invitations.index'))
@section('page_title', $offer->displayName())
@section('page_sub', $offer->brandProfile?->business_name)

@section('page_actions')
                    <form method="POST" action="{{ route('admin.invitations.toggle-status', $offer) }}">
                        @csrf
                        @if ($offer->isActive())
                            <button type="submit" class="btn btn--soft-warning"><i class="ti ti-player-pause" aria-hidden="true"></i> Pause</button>
                        @else
                            <button type="submit" class="btn btn--soft-success"><i class="ti ti-player-play" aria-hidden="true"></i> Make live</button>
                        @endif
                    </form>
                    <form method="POST" action="{{ route('admin.invitations.destroy', $offer) }}"
                          onsubmit="return confirm(@js('Delete this invitation with its '.$total.' booking(s)'.'? '.($live ? $live.' open booking(s) are cancelled first and both parties are told. ' : '').'History and chats go too. This cannot be undone.'));">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn--outline-danger"><i class="ti ti-trash" aria-hidden="true"></i> Delete invitation</button>
                    </form>
@endsection

@php
    $brandUser = $offer->brandProfile?->user;
    $offered = collect($offer->rewardList())->pluck('details', 'type');
@endphp

@section('content')

    <div class="tabs" role="tablist" data-tabs aria-label="{{ $offer->displayName() }}">
        <button type="button" class="tab is-active" role="tab" data-tab="invitation" aria-controls="tab-invitation" aria-selected="true">Invitation</button>
        <button type="button" class="tab" role="tab" data-tab="dates" aria-controls="tab-dates" aria-selected="false">{{ $offer->isGift() ? 'Available until' : 'Dates' }}@if ($slots->isEmpty()) <span class="badge warning">None</span>@endif</button>
    </div>

    <div class="tab-panel is-active" id="tab-invitation" role="tabpanel">


    <form method="POST" action="{{ route('admin.invitations.update', $offer) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PATCH')

    <div class="row">
        <div class="l7 stack">
                    <div class="card">
                        <div class="card-head"><h2 class="card-title">What it says</h2></div>
                        <div class="mb-3">
                            <label class="field-label" for="name">Name</label>
                            <input id="name" type="text" name="name" class="input" value="{{ old('name', $offer->name) }}" minlength="5" maxlength="60" required>
                            <div class="field-help">5 to 60 characters.</div>
                        </div>

                        <div class="row">
                            <div class="c6 mb-3">
                                <label class="field-label" for="collaboration_type">Collaboration type</label>
                                <select id="collaboration_type" name="collaboration_type" class="select">
                                    @foreach (\App\Models\Offer::COLLABORATION_TYPES as $value => $label)
                                        <option value="{{ $value }}" {{ old('collaboration_type', $offer->collaboration_type) === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @if ($live)<div class="field-help">Cannot change while bookings are open.</div>@endif
                            </div>
                            @unless ($offer->isGift())
                                <div class="c6 mb-3">
                                    <label class="field-label" for="deliver_days">Content due, in days after the visit</label>
                                    <input id="deliver_days" type="number" name="deliver_days" min="0" max="{{ \App\Domain\Collaboration\Terms::DELIVER_DAYS_MAX }}" class="input" value="{{ old('deliver_days', $offer->deliver_days) }}">
                                    <div class="field-help">3 to 90 days; 0 is flexible: no deadline, and after 30 days the brand is asked what to do.</div>
                                </div>
                            @endunless
                        </div>

                        <div class="mb-3">
                            <label class="field-label" for="description">Description</label>
                            <textarea id="description" name="description" class="textarea" rows="3" maxlength="{{ config('app.description_max_length') }}">{{ old('description', $offer->description) }}</textarea>
                            <div class="field-help">What creators read first. It may stay empty.</div>
                        </div>

                        <div class="mb-3">
                            <label class="field-label" for="brand_brief">Brief</label>
                            <textarea id="brand_brief" name="brand_brief" class="textarea" rows="3" minlength="{{ config('app.description_min_length') }}" maxlength="{{ config('app.description_max_length') }}">{{ old('brand_brief', $offer->brand_brief) }}</textarea>
                            <div class="field-help">What to show, in the brand's words. It may stay empty.</div>
                        </div>

                        </div>
                    <div class="card">
                        <div class="card-head"><h2 class="card-title">Rewards</h2></div>
                        <div class="mb-3">
                            <label class="field-label">Rewards</label>
                            <div class="field-help mb-2">Fill in each reward the creator receives; leave the others empty. Cash is not offered. Gift cards are the brand's own; anything involving money in custom terms is agreed between brand and creator directly.</div>
                            @foreach (\App\Models\Offer::REWARD_LABELS as $type => $label)
                                <label class="field-label muted small mt-2" for="reward-{{ $type }}">{{ $label }}</label>
                                <textarea id="reward-{{ $type }}" name="reward_details[{{ $type }}]" class="textarea" rows="2" maxlength="{{ \App\Models\Offer::REWARD_DETAILS_MAX }}">{{ old('reward_details.'.$type, $offered[$type] ?? '') }}</textarea>
                            @endforeach
                        </div>

                        </div>
                    <div class="card">
                        <div class="card-head"><h2 class="card-title">{{ $offer->isGift() ? 'The gift' : 'Content' }}</h2></div>
                        @if ($offer->isGift())
                            <div class="mb-3">
                                <label class="field-label" for="gift_details">The gift: {{ \App\Models\Offer::GIFT_BY[$offer->gift_by] ?? '' }}</label>
                                <textarea id="gift_details" name="gift_details" class="textarea" rows="2" maxlength="{{ \App\Models\Offer::GIFT_DETAILS_MAX }}">{{ old('gift_details', $offer->gift_details) }}</textarea>
                                <div class="field-help">The code or link, or when to collect it. Only those who have the gift see it.</div>
                                <label class="check mt-2"><input type="checkbox" name="gift_first_come" value="1" class="tick" {{ old('gift_first_come', $offer->gift_first_come) ? 'checked' : '' }}> <span>First come, first served: no answer from the brand needed</span></label>
                            </div>
                        @else
                            <fieldset class="mb-3">
                                <legend class="field-label mb-1">What the creator makes</legend>
                                @foreach ($contentKinds as $kind)
                                    <div class="muted small mt-2">{{ $kind['label'] }}</div>
                                    <div class="row form">
                                        @foreach ($kind['choices'] as $choice)
                                            @foreach ($choice['formats'] as $format)
                                                @php($key = ($choice['platform'] ?? 'any').':'.$format['format'])
                                                <div class="c4"><label class="input-group"><input type="number" name="content_counts[{{ $key }}]" min="0" max="{{ \App\Domain\Collaboration\Content::MAX_COUNT }}" value="{{ old('content_counts.'.$key, $contentCounts[$key] ?? 0) }}" class="input flex-grow-0" style="width: 64px;"><span class="addon grow">{{ $choice['platform'] ? $choice['label'].': '.$format['label'] : $format['label'].' ('.lcfirst($choice['label']).')' }}</span></label></div>
                                            @endforeach
                                        @endforeach
                                    </div>
                                @endforeach
                                <div class="field-help">Creators need an account on every platform named here.@if ($offer->content === null) This invitation is from before 0.20: its brief says what is wanted{{ $offer->platforms->isNotEmpty() ? ', on '.$offer->platforms->pluck('platform')->map(fn ($p) => \App\Domain\Collaboration\Content::PLATFORMS[$p] ?? $p)->implode(' or ') : '' }}.@endif</div>
                            </fieldset>
                        @endif

                        <div class="mb-3">
                            <label class="field-label">Languages of the content</label>
                            <div class="checks">
                                @foreach (\App\Domain\Identity\Languages::NAMES as $code => $language)
                                    <label class="check"><input type="checkbox" name="languages[]" value="{{ $code }}" class="tick" {{ in_array($code, old('languages', $offer->languages ?? []), true) ? 'checked' : '' }}> <span>{{ $language }}</span></label>
                                @endforeach
                            </div>
                            <div class="field-help">None: any language.</div>
                        </div>

                        </div>
        </div>
        <div class="l5 stack">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">About</h2>
                    <div class="ms-auto">@include('admin.partials.invitation-state', ['state' => $state])</div>
                </div>
                <div class="card-body">
                    <dl class="facts">
                        <dt>Code</dt><dd><code>{{ $offer->code }}</code></dd>
                        <dt>Brand</dt><dd>@if ($brandUser)<a href="{{ route('admin.users.edit', $brandUser) }}">{{ $offer->brandProfile->business_name }}</a>@else{{ $offer->brandProfile?->business_name }}@endif @if ($brandUser?->isSuspended())<span class="badge danger">Suspended</span>@endif</dd>
                        <dt>Bookings</dt><dd><a href="{{ route('admin.collaborations.index', ['q' => $offer->code]) }}">{{ $total }} in all, {{ $live }} open</a></dd>
                        <dt>Members who fit</dt><dd>{{ $reach }}</dd>
                        <dt>Opened by</dt><dd>{{ $results['seen'] }} {{ $results['seen'] === 1 ? 'creator' : 'creators' }}</dd>
                        <dt>Requests ever</dt><dd>{{ $results['requests'] }}</dd>
                        <dt>{{ $offer->isGift() ? 'Gifts received' : 'Visits' }}</dt><dd>{{ $results['visits'] }}</dd>
                        <dt>Audience of those who came</dt><dd>{{ number_format($results['audience']) }}</dd>
                        <dt>Published</dt><dd>@include('admin.partials.when', ['at' => $offer->created_at, 'day' => true])</dd>
                    </dl>
                </div>
            </div>

                    <div class="card">
                        <div class="card-head"><h2 class="card-title">Photos</h2></div>
                        <div class="mb-3">
                            <label class="field-label" for="feature_image">Cover photo</label>
                            @if ($offer->feature_image)
                                <div class="mb-2">
                                    <img src="{{ $offer->featureImageUrl() }}" alt="" style="max-width: 320px; width: 100%; border-radius: 8px;">
                                </div>
                            @endif
                            <input id="feature_image" type="file" name="feature_image" class="input" accept="image/*" data-frame="1600x900">
                            <div class="field-help">Leave blank to keep it. A new one is framed here first, 16:9: drag and zoom it into place.</div>
                        </div>

                        <div class="mb-3">
                            <label class="field-label">Gallery ({{ count($offer->gallery ?? []) }} of {{ \App\Models\Offer::MAX_IMAGES - 1 }} after the cover)</label>
                            @if (! empty($offer->gallery))
                                <div class="flex wrap mb-2">
                                    @foreach ($offer->gallery as $path)
                                        <label class="center">
                                            <img src="{{ \App\Models\Offer::imageUrl($path) }}" alt="" style="width: 160px; border-radius: 8px; display: block;">
                                            <span class="check mt-1">
                                                <input type="checkbox" class="tick" name="remove_gallery[]" value="{{ \App\Models\Offer::imageKey($path) }}">
                                                <span>Remove</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                            <input type="file" name="gallery_images[]" class="input" accept="image/*" multiple aria-label="Add gallery photos">
                            <div class="field-help">Adds photos after the existing ones, cropped to 16:9 from the centre.</div>
                        </div>

                        </div>
                    <div class="card">
                        <div class="card-head"><h2 class="card-title">Who and where</h2></div>
                        <div class="mb-3">
                            <label class="field-label">Niches</label>
                            <div class="checks">
                                @foreach ($niches as $niche)
                                    <label class="check">
                                        <input type="checkbox" name="niches[]" value="{{ $niche->id }}" class="tick"
                                               {{ in_array($niche->id, old('niches', $selectedNicheIds)) ? 'checked' : '' }}>
                                        <span>{{ $niche->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="field-help">Up to {{ \App\Models\Offer::MAX_NICHES }}. None: every creator.</div>
                        </div>

                        <div class="mb-3 check">
                            <input type="checkbox" name="allow_ineligible_to_apply" value="1" class="tick" id="allow_ineligible" {{ old('allow_ineligible_to_apply', $offer->allow_ineligible_to_apply) ? 'checked' : '' }}>
                            <label for="allow_ineligible">Creators who are not eligible may still request</label>
                        </div>

                        <div class="mb-3">
                            <label class="field-label" for="guests_allowed">Guests the creator may bring</label>
                            <input id="guests_allowed" type="number" name="guests_allowed" min="0" max="{{ \App\Models\Offer::GUESTS_MAX }}" class="input" value="{{ old('guests_allowed', $offer->guests_allowed) }}">
                        </div>

                        <div class="mb-3">
                            <label class="field-label" for="min_status">Open to</label>
                            <select id="min_status" name="min_status" class="select">
                                <option value="">Everyone who meets the rest</option>
                                @foreach (\App\Models\Offer::PERK_STATUSES as $status)
                                    <option value="{{ $status }}" @selected(old('min_status', $offer->min_status) === $status)>{{ \App\Domain\Collaboration\Reputation::andUp($status) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="field-label" for="location_mode">Where</label>
                            <select name="location_mode" id="location_mode" class="select">
                                <option value="all" {{ old('location_mode', $offer->location_mode) === 'all' ? 'selected' : '' }}>All of the brand's locations</option>
                                <option value="specific" {{ old('location_mode', $offer->location_mode) === 'specific' ? 'selected' : '' }}>Only these locations</option>
                            </select>
                        </div>

                        <div class="mb-3" id="location_ids_wrap">
                            <div class="vstack">
                                @if ($ownPlace)
                                    <label class="check">
                                        <input type="checkbox" name="location_ids[]" value="{{ $ownPlace->id }}" class="tick" {{ in_array($ownPlace->id, old('location_ids', $selectedLocationIds)) ? 'checked' : '' }}>
                                        <span>{{ $ownPlace->displayLabel() }} <span class="muted">(for this invitation alone)</span></span>
                                    </label>
                                @endif
                                @forelse ($brandLocations as $location)
                                    <label class="check">
                                        <input type="checkbox" name="location_ids[]" value="{{ $location->id }}" class="tick"
                                               {{ in_array($location->id, old('location_ids', $selectedLocationIds)) ? 'checked' : '' }}>
                                        <span>{{ $location->displayLabel() }}</span>
                                    </label>
                                @empty
                                    <span class="muted">This brand has no locations.</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
        </div>
    </div>
    <div class="card save-bar">
        <button type="submit" class="btn btn--primary">Save changes</button>
    </div>
    </form>

    </div>

    <div class="tab-panel" id="tab-dates" role="tabpanel">
    <div class="card">
        <div class="card-head"><h2 class="card-title">{{ $offer->isGift() ? 'Available until' : 'Dates ('.$slots->count().')' }}</h2></div>
        @if ($slots->isEmpty())
            <div class="card-body muted">No bookable date, so creators do not see this invitation. Add one below to bring it back.</div>
        @else
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>When</th><th>Booked</th><th>Places</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($slots as $slot)
                            <tr @class(['muted' => $slot->starts_at->isPast()])>
                                <td>@include('admin.partials.slot-time', ['slot' => $slot]) @if ($slot->starts_at->isPast())<span class="badge">Past</span>@endif</td>
                                <td class="nowrap">{{ $slot->held_count }} held @if ($slot->active_count > $slot->held_count)<span class="muted">· {{ $slot->active_count - $slot->held_count }} waiting</span>@endif</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.offer-slots.update', $slot) }}" class="flex wrap">
                                        @csrf @method('PATCH')
                                        <input type="number" name="capacity" value="{{ $slot->capacity }}" min="{{ max(1, $slot->held_count) }}" max="200" class="input" style="width: 88px;" aria-label="Places" required>
                                        @unless ($offer->isGift())<label class="check"><input type="checkbox" name="instant_book" value="1" class="tick" {{ $slot->instant_book ? 'checked' : '' }}> <span>Instant Book</span></label>
                                        <select name="instant_status" class="select sm" style="width: auto" aria-label="Instant Book for"><option value="">for everyone</option>@foreach (\App\Models\Offer::PERK_STATUSES as $status)<option value="{{ $status }}" @selected($slot->instant_min_tier === $status)>{{ \App\Domain\Collaboration\Reputation::andUp($status) }}</option>@endforeach</select>@endunless
                                        <button class="btn btn--sm btn--ghost" type="submit">Save</button>
                                    </form>
                                </td>
                                <td class="right">
                                    @if ($slot->active_count === 0 && $slots->count() > 1)
                                        <form method="POST" action="{{ route('admin.offer-slots.destroy', $slot) }}" onsubmit="return confirm('Remove this date?');">
                                            @csrf @method('DELETE')
                                            <button class="btn btn--sm btn--outline-danger" type="submit">Remove</button>
                                        </form>
                                    @else
                                        <span class="muted small">{{ $slot->active_count ? 'Has bookings' : 'Last date' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <div class="card-body ruled" @if ($offer->isGift()) hidden @endif>
            <form method="POST" action="{{ route('admin.invitations.slots.store', $offer) }}" class="row form" data-local-time-form>
                @csrf
                <input type="hidden" name="tz" value="UTC">
                <div class="c3"><label class="field-label" for="slot-day">Date</label><input id="slot-day" type="date" name="day" class="input" required></div>
                <div class="c2"><label class="field-label" for="slot-time">Time <span class="muted">(optional)</span></label><input id="slot-time" type="time" name="time" class="input"></div>
                <div class="c3"><label class="field-label" for="slot-from">Or any time between</label><div class="flex"><input id="slot-from" type="time" name="any_from" class="input" aria-label="Any time from"><input type="time" name="any_until" class="input" aria-label="Any time until"></div></div>
                <div class="c2"><label class="field-label" for="slot-capacity">Places</label><input id="slot-capacity" type="number" name="capacity" min="1" max="200" value="2" class="input" required></div>
                <div class="c2" style="align-self: end"><label class="check mb-2"><input type="checkbox" name="instant_book" value="1" class="tick"> <span>Instant Book</span></label></div>
                <div class="c3" style="align-self: end"><button class="btn btn--primary" type="submit">Add date</button></div>
                <div class="field-help">Times are in your browser's time zone. Leave Time empty for "Any time", all day or between two times on the clock of the place. New places move the waitlist up.</div>
            </form>
        </div>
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
