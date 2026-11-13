{{-- Results-only partial — shared between the full-page render
     (brand/applications/index.blade.php on first load / direct link)
     and the AJAX refetch triggered by the Status/Sort filters (see that
     file's own script), so switching a filter only ever replaces this
     fragment instead of Turbo re-rendering (and fading) the whole page
     including the filter controls themselves. --}}
@if($applications->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <h4>{{ $type === 'offers' ? 'No offers' : 'No applications' }} {{ $status === 'all' ? 'yet' : 'here' }}</h4>
            <p class="color-theme opacity-60 mb-0">
                @if($status !== 'all')
                    Try a different status filter.
                @elseif($type === 'offers')
                    Proactive offers you send to influencers will show up here.
                @else
                    When influencers apply to your campaigns, they'll show up here.
                @endif
            </p>
        </div>
    </div>

@else

    {{-- Shared offer-card design. The card is about WHO applied: the
         applicant's photo (campaign cover as fallback) with their name
         as the headline and the offer as the subtitle. --}}
    <div class="card-grid">
        @foreach($applications as $application)
            @php
                $statusMeta = match($application->display_status) {
                    'rejected' => ['icon' => 'close-outline', 'color' => 'color-red-dark'],
                    'proposed' => ['icon' => 'calendar-outline', 'color' => 'color-blue-dark'],
                    'scheduled' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-yellow-dark'],
                    'completed' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-green-dark'],
                    'no_show' => ['icon' => 'alert-circle-outline', 'color' => 'color-orange-dark'],
                    'expired' => ['icon' => 'time', 'color' => 'color-gray-dark'],
                    default => ['icon' => 'flash-outline', 'color' => 'color-yellow-dark'],
                };

                $applicationBadges = [];

                // Only shown on the mixed "All" view — the Applications/
                // My Offers tabs already imply which is which, a
                // redundant badge on every card there would just be
                // noise.
                if ($type === 'all' && $application->initiated_by === 'brand') {
                    $applicationBadges[] = ['text' => 'Your Offer', 'class' => 'bg-theme color-theme'];
                }
            @endphp

            @include('components.offer-card', [
                // The applicant's own photo when they have one — this list is
                // about WHO applied; the campaign cover is the fallback.
                'imageUrl' => $application->influencerProfile->profileImageUrl() ?? $application->campaign->featureImageUrl(),
                'icon' => 'person',
                'headline' => $application->influencerProfile->known_as ?: $application->influencerProfile->user->name,
                'subtitle' => $application->offer?->displayName() ?? $application->campaign->name,
                'metaText' => '<ion-icon name="'.$statusMeta['icon'].'" class="icon-inline-sm '.$statusMeta['color'].'"></ion-icon> '.e(\App\Models\Application::displayStatusLabel($application->display_status)),
                'badges' => $applicationBadges,
                'tapClass' => 'application-row',
                'dataAttr' => 'data-application-id',
                'dataValue' => $application->id,
            ])
        @endforeach
    </div>

@endif
