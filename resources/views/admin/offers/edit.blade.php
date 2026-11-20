@extends('admin.layouts.admin')

@section('title', 'Edit Offer')
@section('page_title', 'Edit Offer — '.$campaign->name)

@section('content')

    <div class="mb-3">
        <a href="{{ route('admin.campaigns.edit', $campaign) }}" class="btn btn-link ps-0">
            <i class="ti ti-arrow-left me-1"></i> Back to {{ $campaign->name }}
        </a>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('admin.campaigns.offers.update', [$campaign, $offer]) }}" enctype="multipart/form-data">
            @csrf
            @method('PATCH')

            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Offer Name</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $offer->name) }}" maxlength="255">
                    <small class="form-hint">Optional — falls back to the campaign name ({{ $campaign->name }}) when blank. Shown on the Chats list and in chat event cards.</small>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Collaboration Type</label>
                        <select name="collaboration_type" class="form-select">
                            <option value="advertisement" {{ old('collaboration_type', $offer->collaboration_type) === 'advertisement' ? 'selected' : '' }}>Advertisement</option>
                            <option value="review" {{ old('collaboration_type', $offer->collaboration_type) === 'review' ? 'selected' : '' }}>Review</option>
                            <option value="attendance" {{ old('collaboration_type', $offer->collaboration_type) === 'attendance' ? 'selected' : '' }}>Attendance</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Min. Followers</label>
                        <input type="number" name="min_followers" min="{{ config('app.min_followers_threshold') }}" required class="form-control" value="{{ old('min_followers', $offer->min_followers) }}">
                        <small class="form-hint">App-wide floor is {{ number_format(config('app.min_followers_threshold')) }} — change it at <a href="{{ route('admin.settings.index') }}">Settings</a>.</small>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Brand Brief</label>
                    <textarea name="brand_brief" class="form-control" rows="3" required>{{ old('brand_brief', $offer->brand_brief) }}</textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">Cover Image</label>
                    @if ($offer->feature_image)
                        <div class="mb-2">
                            <img src="{{ $offer->featureImageUrl() }}" alt="" style="max-width: 320px; border-radius: 8px;">
                        </div>
                    @endif
                    <input type="file" name="feature_image" class="form-control" accept="image/*">
                    <small class="form-hint">Leave blank to keep the current image. Auto-cropped to 1200×675.</small>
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
                    <input type="file" name="gallery_images[]" class="form-control" accept="image/*" multiple>
                    <small class="form-hint">Adds photos after the existing ones. Auto-cropped to 1200×675.</small>
                    @error('gallery_images')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label">Payment Type</label>
                    <select name="payment_type" id="payment_type" class="form-select">
                        <option value="cash" {{ old('payment_type', $offer->payment_type) === 'cash' ? 'selected' : '' }}>Cash</option>
                        <option value="comped" {{ old('payment_type', $offer->payment_type) === 'comped' ? 'selected' : '' }}>Comped</option>
                        <option value="both" {{ old('payment_type', $offer->payment_type) === 'both' ? 'selected' : '' }}>Both</option>
                    </select>
                </div>

                <div class="row" id="cash_fields">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Cash Amount</label>
                        <input type="number" name="cash_amount" min="0" class="form-control" value="{{ old('cash_amount', $offer->cash_amount !== null ? (int) $offer->cash_amount : null) }}">
                    </div>
                    <div class="col-md-8 mb-3">
                        <label class="form-label">Cash Description</label>
                        <textarea name="cash_description" class="form-control" rows="2">{{ old('cash_description', $offer->cash_description) }}</textarea>
                    </div>
                </div>

                <div class="mb-3" id="comped_field">
                    <label class="form-label">Comped Description</label>
                    <textarea name="comped_description" class="form-control" rows="2">{{ old('comped_description', $offer->comped_description) }}</textarea>
                </div>

                <div class="mb-3 form-check form-switch">
                    <input type="checkbox" name="allow_ineligible_to_apply" value="1" class="form-check-input" id="allow_ineligible" {{ old('allow_ineligible_to_apply', $offer->allow_ineligible_to_apply) ? 'checked' : '' }}>
                    <label class="form-check-label" for="allow_ineligible">Allow ineligible influencers to apply</label>
                </div>

                <div class="mb-3">
                    <label class="form-label">Platforms</label>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach (['instagram', 'tiktok', 'youtube', 'facebook', 'x'] as $platform)
                            <label class="form-check form-check-inline">
                                <input type="checkbox" name="platforms[]" value="{{ $platform }}" class="form-check-input"
                                       {{ in_array($platform, old('platforms', $selectedPlatforms)) ? 'checked' : '' }}>
                                <span class="form-check-label text-capitalize">{{ $platform }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Location Mode</label>
                    <select name="location_mode" id="location_mode" class="form-select">
                        <option value="all" {{ old('location_mode', $offer->location_mode) === 'all' ? 'selected' : '' }}>All brand locations</option>
                        <option value="specific" {{ old('location_mode', $offer->location_mode) === 'specific' ? 'selected' : '' }}>Specific locations</option>
                    </select>
                </div>

                <div class="mb-3" id="location_ids_wrap">
                    <label class="form-label">Locations</label>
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

                @if ($hasSlots)
                    {{-- A v2 invitation: its dates (below) drive the window and capacity, so they are not edited here. --}}
                    <div class="mb-3">
                        <label class="form-label">Guests Allowed</label>
                        <input type="number" name="guests_allowed" min="0" class="form-control" value="{{ old('guests_allowed', $offer->guests_allowed) }}">
                    </div>
                @else
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Slots</label>
                        <input type="number" name="slots" min="1" class="form-control" value="{{ old('slots', $offer->slots) }}">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Guests Allowed</label>
                        <input type="number" name="guests_allowed" min="0" class="form-control" value="{{ old('guests_allowed', $offer->guests_allowed) }}">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Timing Mode</label>
                    <select name="timing_mode" id="timing_mode" class="form-select">
                        <option value="range" {{ old('timing_mode', $timingMode) === 'range' ? 'selected' : '' }}>Date range</option>
                        <option value="specific" {{ old('timing_mode', $timingMode) === 'specific' ? 'selected' : '' }}>Specific date</option>
                    </select>
                </div>

                <div class="row" id="range_fields">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Visit Window Start</label>
                        <input type="date" name="visit_window_start" class="form-control" value="{{ old('visit_window_start', $offer->visit_window_start?->format('Y-m-d')) }}">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Visit Window End</label>
                        <input type="date" name="visit_window_end" class="form-control" value="{{ old('visit_window_end', $offer->visit_window_end?->format('Y-m-d')) }}">
                    </div>
                </div>

                <div class="mb-3" id="specific_date_field">
                    <label class="form-label">Visit Date</label>
                    <input type="date" name="dates[]" class="form-control" value="{{ old('dates.0', $prefillDate) }}">
                </div>
                @endif
            </div>

            <div class="card-footer text-end">
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>

    @if ($hasSlots)
        <div class="card mt-3">
            <div class="card-header"><h3 class="card-title">Dates ({{ $slots->count() }})</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>When</th><th>Places</th><th>Booked</th><th>Instant Book</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($slots as $slot)
                            <tr>
                                <td>@include('admin.partials.slot-time', ['slot' => $slot])</td>
                                <td>{{ $slot->capacity }}</td>
                                <td>{{ $slot->held_count }} held @if ($slot->active_count > $slot->held_count)<span class="text-secondary">· {{ $slot->active_count - $slot->held_count }} waiting</span>@endif</td>
                                <td>{{ $slot->instant_book ? 'Yes' : 'No' }}</td>
                                <td class="text-end">
                                    @if ($slot->active_count === 0)
                                        <form method="POST" action="{{ route('admin.offer-slots.destroy', $slot) }}" onsubmit="return confirm('Remove this date?');">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Remove</button>
                                        </form>
                                    @else
                                        <span class="text-secondary small">Has bookings</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body border-top">
                <form method="POST" action="{{ route('admin.campaigns.offers.slots.store', [$campaign, $offer]) }}" class="row g-2 align-items-end" data-local-time-form>
                    @csrf
                    <input type="hidden" name="tz" value="UTC">
                    <div class="col-md-3"><label class="form-label">Date</label><input type="date" name="day" class="form-control" required></div>
                    <div class="col-md-2"><label class="form-label">Time <span class="text-secondary">(optional)</span></label><input type="time" name="time" class="form-control"></div>
                    <div class="col-md-2"><label class="form-label">Places</label><input type="number" name="capacity" min="1" max="200" value="2" class="form-control" required></div>
                    <div class="col-md-2"><label class="form-check mb-2"><input type="checkbox" name="instant_book" value="1" class="form-check-input"> <span class="form-check-label">Instant Book</span></label></div>
                    <div class="col-md-3 text-end"><button class="btn btn-primary" type="submit">Add date</button></div>
                    <div class="col-12 form-hint">Times are in your browser's time zone. Leave Time empty for "Any time".</div>
                </form>
            </div>
        </div>
    @endif

@endsection

@push('scripts')
<script>
    (function () {
        var paymentType = document.getElementById('payment_type');
        var cashFields = document.getElementById('cash_fields');
        var compedField = document.getElementById('comped_field');

        function togglePayment() {
            if (!paymentType) return;
            var v = paymentType.value;
            cashFields.style.display = (v === 'cash' || v === 'both') ? '' : 'none';
            compedField.style.display = (v === 'comped' || v === 'both') ? '' : 'none';
        }

        var locationMode = document.getElementById('location_mode');
        var locationIdsWrap = document.getElementById('location_ids_wrap');

        function toggleLocations() {
            if (!locationMode) return;
            locationIdsWrap.style.display = locationMode.value === 'specific' ? '' : 'none';
        }

        var timingMode = document.getElementById('timing_mode');
        var rangeFields = document.getElementById('range_fields');
        var specificField = document.getElementById('specific_date_field');

        function toggleTiming() {
            if (!timingMode) return;
            var isSpecific = timingMode.value === 'specific';
            rangeFields.style.display = isSpecific ? 'none' : '';
            specificField.style.display = isSpecific ? '' : 'none';
        }

        if (paymentType) { paymentType.addEventListener('change', togglePayment); togglePayment(); }
        if (locationMode) { locationMode.addEventListener('change', toggleLocations); toggleLocations(); }
        if (timingMode) { timingMode.addEventListener('change', toggleTiming); toggleTiming(); }
    })();
</script>
@endpush
