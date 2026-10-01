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

    {{-- Same big campaign-card-style design as everywhere else offers/
         applications render (components/offer-card.blade.php) — was a
         theme-source/page-tasks-dash.html "Assigned to You" row list
         before 2026-08-20 (h6 influencer name, h5 campaign name, a
         status icon on the right); the influencer name/status now live
         as the card's subtitle/badge instead. No profile-photo upload
         exists anywhere in this app yet (deliberately deferred, same as
         brand logo — see CLAUDE.md), so the card always falls back to
         the campaign's own cover image / gradient-highlight, never an
         applicant photo — swap the icon for $application->
         influencerProfile->user->profilePhotoUrl() or similar the day
         that upload pipeline actually gets built. --}}
    <div class="card-grid">
        @foreach($applications as $application)
            @php
                $statusMeta = match($application->display_status) {
                    'rejected' => ['icon' => 'close-outline', 'color' => 'color-red-dark'],
                    'proposed' => ['icon' => 'calendar-outline', 'color' => 'color-blue-dark'],
                    'scheduled' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-yellow-dark'],
                    'completed' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-green-dark'],
                    'no_show' => ['icon' => 'alert-circle-outline', 'color' => 'color-orange-dark'],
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
                'imageUrl' => $application->campaign->featureImageUrl(),
                'icon' => 'person',
                'headline' => $application->campaign->name,
                'subtitle' => $application->influencerProfile->known_as ?: $application->influencerProfile->user->name,
                'metaText' => '<ion-icon name="'.$statusMeta['icon'].'" class="icon-inline-sm '.$statusMeta['color'].'"></ion-icon> '.e(\App\Models\Application::displayStatusLabel($application->display_status)),
                'badges' => $applicationBadges,
                'tapClass' => 'application-row',
                'dataAttr' => 'data-application-id',
                'dataValue' => $application->id,
            ])
        @endforeach
    </div>

@endif
