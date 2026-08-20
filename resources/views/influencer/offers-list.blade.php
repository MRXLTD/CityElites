{{-- Results-only partial — shared between the full-page render
     (influencer/offers.blade.php on first load / direct link) and the
     AJAX refetch triggered by the Status/Sort filters (see that file's
     own script), so switching a filter only ever replaces this fragment
     instead of Turbo re-rendering (and fading) the whole page including
     the filter controls themselves. --}}
@if($applications->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <h4>No applications {{ $status === 'all' ? 'yet' : 'here' }}</h4>
            <p class="color-theme opacity-60 mb-3">
                @if($status === 'all')
                    Browse campaigns and apply to start collaborating.
                @else
                    Try a different status filter.
                @endif
            </p>
            @if($status === 'all')
                <a href="{{ route('campaigns.discover') }}" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700">
                    Discover Campaigns
                </a>
            @endif
        </div>
    </div>

@else

    <div class="card-grid">
        @foreach($applications as $application)
            @php
                $offerBadges = [];

                if ($application->initiated_by === 'brand') {
                    $offerBadges[] = ['text' => 'Invited You', 'class' => 'color-white bg-blue-dark'];
                }

                $offerBadges[] = ['text' => $application->status_label, 'class' => 'color-white '.$application->badge_class];
            @endphp

            @include('components.offer-card', [
                'imageUrl' => $application->campaign->featureImageUrl(),
                'icon' => $application->offer?->collaboration_type === 'advertisement' ? 'megaphone' : 'star',
                'headline' => $application->campaign->name,
                'subtitle' => $application->campaign->brandProfile?->business_name,
                'metaText' => '<ion-icon name="calendar" class="icon-inline-sm"></ion-icon> '.e($application->date_label),
                'badges' => $offerBadges,
                'tapClass' => 'offer-row',
                'dataAttr' => 'data-application-id',
                'dataValue' => $application->id,
            ])
        @endforeach
    </div>

@endif
