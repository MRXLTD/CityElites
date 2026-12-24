@extends('admin.layouts.admin')

@section('title', $campaign->name)
@section('page_title', 'Collection: '.$campaign->name)

@section('content')

    <div class="mb-3">
        <a href="{{ route('admin.campaigns.index') }}" class="btn btn-link ps-0"><i class="ti ti-arrow-left me-1"></i> Back to collections</a>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card mb-4">
                <form method="POST" action="{{ route('admin.campaigns.update', $campaign) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PATCH')

                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="name">Name</label>
                            <input id="name" type="text" name="name" class="form-control" value="{{ old('name', $campaign->name) }}" minlength="5" maxlength="30" required>
                            <small class="form-hint">Only shown where an invitation has no name of its own.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="description">Description</label>
                            <textarea id="description" name="description" class="form-control" rows="3" minlength="{{ config('app.description_min_length') }}" maxlength="{{ config('app.description_max_length') }}" required>{{ old('description', $campaign->description) }}</textarea>
                            <small class="form-hint">What creators read first on each of its invitations.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="feature_image">Cover photo</label>
                            @if ($campaign->feature_image)
                                <div class="mb-2">
                                    <img src="{{ $campaign->featureImageUrl() }}" alt="" style="max-width: 320px; width: 100%; border-radius: 8px;">
                                </div>
                            @endif
                            <input id="feature_image" type="file" name="feature_image" class="form-control" accept="image/*" data-frame="1600x900">
                            <small class="form-hint">Used where an invitation has no cover of its own. Leave blank to keep it. A new one is framed here first, 16:9: drag and zoom it into place.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="status">Status</label>
                            <select id="status" name="status" class="form-select">
                                <option value="active" {{ old('status', $campaign->status) === 'active' ? 'selected' : '' }}>Live</option>
                                <option value="inactive" {{ old('status', $campaign->status) === 'inactive' ? 'selected' : '' }}>Paused</option>
                            </select>
                        </div>

                        <div class="mb-1">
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
                        </div>
                    </div>

                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h3 class="card-title">Invitations ({{ $campaign->offers->count() }})</h3>
                </div>
                <div class="table-responsive">
                    <table class="table card-table table-vcenter text-nowrap">
                        <thead>
                            <tr><th>Code</th><th>Name</th><th>Type</th><th>Rewards</th><th>Dates</th><th>Bookings</th><th>State</th><th class="w-1"></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($campaign->offers as $offer)
                                <tr>
                                    <td><code>{{ $offer->code }}</code></td>
                                    <td>{{ $offer->displayName() }}</td>
                                    <td class="text-secondary">{{ \App\Models\Offer::COLLABORATION_TYPES[$offer->collaboration_type] ?? '—' }}</td>
                                    <td class="text-secondary">{{ collect($offer->rewardList())->map(fn ($r) => \App\Models\Offer::REWARD_LABELS[$r['type']])->implode(', ') ?: '—' }}</td>
                                    <td class="text-secondary">{{ $offer->booking_slots_count }}</td>
                                    <td class="text-secondary">{{ $offer->collaborations_count }}</td>
                                    <td>@include('admin.partials.invitation-state', ['state' => \App\Http\Controllers\Admin\OfferController::stateOf($offer)])</td>
                                    <td><a href="{{ route('admin.campaigns.offers.edit', [$campaign, $offer]) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-edit"></i> Edit</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-secondary py-4">No invitations in this collection.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Actions</h3></div>
                <div class="card-body d-flex flex-column gap-3">
                    @if ($campaign->brandProfile?->user)
                        <a href="{{ route('admin.users.edit', $campaign->brandProfile->user) }}" class="btn btn-outline-secondary w-100"><i class="ti ti-building me-1"></i> {{ $campaign->brandProfile->business_name }}</a>
                    @endif
                    <form method="POST" action="{{ route('admin.campaigns.toggle-status', $campaign) }}">
                        @csrf
                        @if ($campaign->status === 'active')
                            <button type="submit" class="btn btn-outline-warning w-100"><i class="ti ti-player-pause me-1"></i> Pause</button>
                        @else
                            <button type="submit" class="btn btn-outline-success w-100"><i class="ti ti-player-play me-1"></i> Make live</button>
                        @endif
                    </form>

                    <form method="POST" action="{{ route('admin.campaigns.destroy', $campaign) }}"
                          onsubmit="return confirm(@js('Delete this collection, its '.$campaign->offers->count().' invitation(s), their '.$campaign->offers->sum('collaborations_count').' booking(s)'.($campaign->offers->sum('applications_count') ? ' and '.$campaign->offers->sum('applications_count').' legacy application(s)' : '').'? '.($live ? $live.' open booking(s) are cancelled first and both parties are told. ' : '').'This cannot be undone.'));">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger w-100"><i class="ti ti-trash me-1"></i> Delete collection</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

@endsection
