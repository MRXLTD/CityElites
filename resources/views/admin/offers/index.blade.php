@extends('admin.layouts.admin')

@section('title', 'Invitations')
@section('page_title', 'Invitations')

@section('content')

    @include('admin.partials.states', ['states' => ['all' => 'All'] + \App\Http\Controllers\Admin\OfferController::STATES, 'counts' => ['all' => array_sum($counts)] + $counts])

    @if ($state === 'undated')
        <p class="muted">Made in the retired app, without bookable dates: creators never see them. Open one and add a date to bring it back.</p>
    @endif

    <div class="card">
        <form method="GET" action="{{ route('admin.invitations.index') }}" class="toolbar">
                <input type="hidden" name="state" value="{{ $state }}">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search name, code or brand&hellip;">
                    <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
                </div>
                <select name="type" class="select" aria-label="Collaboration type" onchange="this.form.submit()">
                    <option value="all">All types</option>
                    @foreach (\App\Models\Offer::COLLABORATION_TYPES as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="reward" class="select" aria-label="Reward" onchange="this.form.submit()">
                    <option value="all">All rewards</option>
                    @foreach (\App\Models\Offer::REWARD_LABELS as $value => $label)
                        <option value="{{ $value }}" {{ $reward === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn">Search</button>
            </form>

        <div class="table-scroll">
            <table class="table nowrap">
                <thead>
                    <tr><th>Code</th><th>Invitation</th><th>Brand</th><th>Type</th><th>Rewards</th><th>Next date</th><th>Requests</th><th>Booked</th><th>State</th><th class="fit"></th></tr>
                </thead>
                <tbody>
                    @forelse ($offers as $offer)
                        @php $s = \App\Http\Controllers\Admin\OfferController::stateOf($offer); @endphp
                        <tr data-href="{{ route('admin.invitations.edit', $offer) }}">
                            <td><code>{{ $offer->code }}</code></td>
                            <td>
                                <div class="flex">
                                    @if ($offer->featureImageUrl())<img src="{{ $offer->featureImageUrl() }}" alt="" width="64" height="36" class="fixed" style="object-fit: cover; border-radius: 4px;">@endif
                                    <span>{{ \Illuminate\Support\Str::limit($offer->displayName(), 40) }}</span>
                                </div>
                            </td>
                            <td>@if ($offer->brandProfile?->user)<a href="{{ route('admin.users.edit', $offer->brandProfile->user) }}">{{ $offer->brandProfile->business_name }}</a>@endif</td>
                            <td class="muted">{{ \App\Models\Offer::COLLABORATION_TYPES[$offer->collaboration_type] ?? '—' }}</td>
                            <td class="muted">{{ collect($offer->rewardList())->map(fn ($r) => \App\Models\Offer::REWARD_LABELS[$r['type']])->implode(', ') ?: '—' }}</td>
                            <td class="muted">@include('admin.partials.when', ['at' => $offer->next_date ? \Illuminate\Support\Carbon::parse($offer->next_date) : null, 'day' => true])</td>
                            <td>@if ($offer->requests_count)<a href="{{ route('admin.collaborations.index', ['q' => $offer->code, 'status' => 'waiting']) }}">{{ $offer->requests_count }}</a>@else <span class="muted">0</span>@endif</td>
                            <td>@if ($offer->booked_count)<a href="{{ route('admin.collaborations.index', ['q' => $offer->code]) }}">{{ $offer->booked_count }}</a>@else <span class="muted">0</span>@endif</td>
                            <td>@include('admin.partials.invitation-state', ['state' => $s])</td>
                            <td><a href="{{ route('admin.invitations.edit', $offer) }}" class="btn btn--sm btn--ghost btn--icon" aria-label="Edit"><i class="ti ti-chevron-right" aria-hidden="true"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="center muted empty">No invitations match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $offers->links('admin.partials.pager') }}
    </div>

@endsection
