@extends('admin.layouts.admin')

@section('title', 'Invitations')
@section('page_title', 'Invitations')

@section('content')

    <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
        <li class="nav-item">
            <a class="nav-link {{ $state === 'all' ? 'active' : '' }}" href="{{ route('admin.invitations.index', ['type' => $type, 'reward' => $reward, 'q' => $search ?: null]) }}">All <span class="badge bg-secondary-lt ms-1">{{ array_sum($counts) }}</span></a>
        </li>
        @foreach (\App\Http\Controllers\Admin\OfferController::STATES as $value => $label)
            <li class="nav-item">
                <a class="nav-link text-nowrap {{ $state === $value ? 'active' : '' }}" href="{{ route('admin.invitations.index', ['state' => $value, 'type' => $type, 'reward' => $reward, 'q' => $search ?: null]) }}">{{ $label }} <span class="badge bg-secondary-lt ms-1">{{ $counts[$value] }}</span></a>
            </li>
        @endforeach
    </ul>

    @if ($state === 'undated')
        <p class="text-secondary">Made in the retired app, without bookable dates: creators never see them. Open one and add a date to bring it back.</p>
    @endif

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.invitations.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <input type="hidden" name="state" value="{{ $state }}">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, code or brand&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <select name="type" class="form-select" style="max-width: 180px;" aria-label="Collaboration type" onchange="this.form.submit()">
                    <option value="all">All types</option>
                    @foreach (\App\Models\Offer::COLLABORATION_TYPES as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="reward" class="form-select" style="max-width: 180px;" aria-label="Reward" onchange="this.form.submit()">
                    <option value="all">All rewards</option>
                    @foreach (\App\Models\Offer::REWARD_LABELS as $value => $label)
                        <option value="{{ $value }}" {{ $reward === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr><th>Code</th><th>Invitation</th><th>Brand</th><th>Type</th><th>Rewards</th><th>Next date</th><th>Requests</th><th>Booked</th><th>State</th><th class="w-1"></th></tr>
                </thead>
                <tbody>
                    @forelse ($offers as $offer)
                        @php $s = \App\Http\Controllers\Admin\OfferController::stateOf($offer); @endphp
                        <tr>
                            <td><code>{{ $offer->code }}</code></td>
                            <td>
                                <div class="d-inline-flex align-items-center gap-2">
                                    @if ($offer->featureImageUrl())<img src="{{ $offer->featureImageUrl() }}" alt="" width="64" height="36" class="flex-shrink-0" style="object-fit: cover; border-radius: 4px;">@endif
                                    <span>{{ \Illuminate\Support\Str::limit($offer->displayName(), 40) }}</span>
                                </div>
                            </td>
                            <td>@if ($offer->campaign->brandProfile?->user)<a href="{{ route('admin.users.edit', $offer->campaign->brandProfile->user) }}">{{ $offer->campaign->brandProfile->business_name }}</a>@endif</td>
                            <td class="text-secondary">{{ \App\Models\Offer::COLLABORATION_TYPES[$offer->collaboration_type] ?? '—' }}</td>
                            <td class="text-secondary">{{ collect($offer->rewardList())->map(fn ($r) => \App\Models\Offer::REWARD_LABELS[$r['type']])->implode(', ') ?: '—' }}</td>
                            <td class="text-secondary">@include('admin.partials.when', ['at' => $offer->next_date ? \Illuminate\Support\Carbon::parse($offer->next_date) : null, 'day' => true])</td>
                            <td>@if ($offer->requests_count)<a href="{{ route('admin.collaborations.index', ['q' => $offer->code, 'status' => 'waiting']) }}">{{ $offer->requests_count }}</a>@else <span class="text-secondary">0</span>@endif</td>
                            <td>@if ($offer->booked_count)<a href="{{ route('admin.collaborations.index', ['q' => $offer->code]) }}">{{ $offer->booked_count }}</a>@else <span class="text-secondary">0</span>@endif</td>
                            <td>@include('admin.partials.invitation-state', ['state' => $s])</td>
                            <td><a href="{{ route('admin.campaigns.offers.edit', [$offer->campaign_id, $offer]) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-edit"></i> Edit</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-secondary py-4">No invitations match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $offers->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
