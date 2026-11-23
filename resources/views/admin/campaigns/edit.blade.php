@extends('admin.layouts.admin')

@section('title', $campaign->name)
@section('page_title', 'Edit Campaign')

@section('content')

    <div class="row">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header">
                    <h3 class="card-title">{{ $campaign->name }}</h3>
                    <div class="card-subtitle">{{ $campaign->brandProfile?->business_name }}</div>
                </div>

                <form method="POST" action="{{ route('admin.campaigns.update', $campaign) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PATCH')

                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" class="form-control" value="{{ old('name', $campaign->name) }}" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" required>{{ old('description', $campaign->description) }}</textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Cover Image</label>
                            @if ($campaign->feature_image)
                                <div class="mb-2">
                                    <img src="{{ $campaign->featureImageUrl() }}" alt="" style="max-width: 320px; border-radius: 8px;">
                                </div>
                            @endif
                            <input type="file" name="feature_image" class="form-control" accept="image/*">
                            <small class="form-hint">Leave blank to keep the current image. Auto-cropped to 1200×675.</small>
                        </div>

                        <div class="mb-3 form-check form-switch">
                            <input type="checkbox" name="is_featured" value="1" class="form-check-input" id="is_featured" {{ old('is_featured', $campaign->is_featured) ? 'checked' : '' }}>
                            <label class="form-check-label" for="is_featured">Featured</label>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Starts At</label>
                                <input type="date" name="starts_at" class="form-control" value="{{ old('starts_at', $campaign->starts_at?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Ends At</label>
                                <input type="date" name="ends_at" class="form-control" value="{{ old('ends_at', $campaign->ends_at?->format('Y-m-d')) }}">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Capacity Mode</label>
                                <select name="capacity_mode" class="form-select" id="capacity_mode">
                                    <option value="campaign" {{ old('capacity_mode', $campaign->capacity_mode) === 'campaign' ? 'selected' : '' }}>Per campaign</option>
                                    <option value="offer" {{ old('capacity_mode', $campaign->capacity_mode) === 'offer' ? 'selected' : '' }}>Per offer</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3" id="total_slots_wrap">
                                <label class="form-label">Total Slots</label>
                                <input type="number" name="total_slots" min="1" class="form-control" value="{{ old('total_slots', $campaign->total_slots) }}">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active" {{ old('status', $campaign->status) === 'active' ? 'selected' : '' }}>Active</option>
                                <option value="inactive" {{ old('status', $campaign->status) === 'inactive' ? 'selected' : '' }}>Inactive</option>
                            </select>
                        </div>

                        <div class="mb-1">
                            <label class="form-label">Content Niches</label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($niches as $niche)
                                    <label class="form-check form-check-inline">
                                        <input type="checkbox" name="niches[]" value="{{ $niche->id }}" class="form-check-input"
                                               {{ in_array($niche->id, old('niches', $selectedNicheIds)) ? 'checked' : '' }}>
                                        <span class="form-check-label">{{ $niche->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Offers ({{ $campaign->offers->count() }})</h3>
                </div>
                <div class="table-responsive">
                    <table class="table card-table table-vcenter text-nowrap">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Rewards</th>
                                <th>Visit Window</th>
                                <th>Slots</th>
                                <th class="w-1"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($campaign->offers as $offer)
                                <tr>
                                    <td>{{ $offer->displayName() }}</td>
                                    <td class="text-capitalize">{{ $offer->collaboration_type }}</td>
                                    <td class="text-secondary">{{ collect($offer->rewardList())->pluck('type')->map(fn ($t) => ['experience' => 'Experience', 'product' => 'Product', 'gift_card' => 'Gift card', 'custom' => 'Custom terms'][$t])->implode(', ') ?: '—' }}</td>
                                    <td class="text-secondary">
                                        {{ $offer->visit_window_start?->format('M j, Y') }} &ndash; {{ $offer->visit_window_end?->format('M j, Y') }}
                                    </td>
                                    <td class="text-secondary">{{ $offer->slots ?? '—' }}</td>
                                    <td class="d-flex gap-1">
                                        <a href="{{ route('admin.campaigns.offers.edit', [$campaign, $offer]) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="ti ti-edit"></i>
                                        </a>
                                        <form method="POST" action="{{ route('admin.campaigns.offers.destroy', [$campaign, $offer]) }}"
                                              onsubmit="return confirm(@js('Delete this offer with its '.$offer->collaborations_count.' booking(s) and '.$offer->applications_count.' legacy application(s)? Their history and chats go too. This can\'t be undone.'));">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="ti ti-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-secondary py-4">No offers on this campaign yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Danger Zone</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.campaigns.toggle-status', $campaign) }}" class="mb-3">
                        @csrf
                        @if ($campaign->status === 'active')
                            <button type="submit" class="btn btn-outline-warning w-100">
                                <i class="ti ti-player-pause me-1"></i> Deactivate Campaign
                            </button>
                        @else
                            <button type="submit" class="btn btn-outline-success w-100">
                                <i class="ti ti-player-play me-1"></i> Activate Campaign
                            </button>
                        @endif
                    </form>

                    <form method="POST" action="{{ route('admin.campaigns.destroy', $campaign) }}"
                          onsubmit="return confirm(@js('Permanently delete this campaign, its '.$campaign->offers->count().' offer(s), their '.$campaign->offers->sum('collaborations_count').' booking(s) and every legacy application? This can\'t be undone.'));">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="ti ti-trash me-1"></i> Delete Campaign
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
<script>
    (function () {
        var capacityMode = document.getElementById('capacity_mode');
        var totalSlotsWrap = document.getElementById('total_slots_wrap');

        function toggleSlots() {
            if (!capacityMode || !totalSlotsWrap) return;
            totalSlotsWrap.style.display = capacityMode.value === 'campaign' ? '' : 'none';
        }

        if (capacityMode) {
            capacityMode.addEventListener('change', toggleSlots);
            toggleSlots();
        }
    })();
</script>
@endpush
