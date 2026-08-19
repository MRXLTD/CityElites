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

    {{-- theme-source/page-tasks-dash.html's "Assigned to You" card list —
         h6 is the influencer's name (was the project name in the
         template), h5 is the campaign they applied to (was the task
         name). The right-hand "Tasks" label/value slot becomes "Status"
         + a status-coloured icon instead of a fraction, per explicit
         request. No profile-photo upload exists anywhere in this app yet
         (deliberately deferred, same as brand logo — see CLAUDE.md), so
         every row falls back to a themed icon badge rather than a real
         photo; swap this for $application->influencerProfile->user
         ->profilePhotoUrl() or similar the day that upload pipeline
         actually gets built. --}}
    <div class="card card-style">
        @foreach($applications as $application)
            @php
                $statusMeta = match($application->display_status) {
                    'rejected' => ['icon' => 'close-outline', 'color' => 'color-red-dark'],
                    'proposed' => ['icon' => 'calendar-outline', 'color' => 'color-blue-dark'],
                    'scheduled' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-yellow-dark'],
                    'completed' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-green-dark'],
                    default => ['icon' => 'flash-outline', 'color' => 'color-yellow-dark'],
                };
            @endphp

            <a href="#" class="content my-3 application-row" data-application-id="{{ $application->id }}">
                <div class="d-flex">
                    <div>
                        <div class="rounded-sm me-2 gradient-highlight d-flex align-items-center justify-content-center" style="width:35px; height:35px;">
                            <ion-icon name="person" class="color-white" style="width:18px; height:18px;"></ion-icon>
                        </div>
                    </div>
                    <div class="ps-1">
                        <h6 class="font-600 font-12 opacity-50 mb-0">
                            {{ $application->influencerProfile->user->name }}
                            {{-- Only shown on the mixed "All" view — the
                                 Applications/My Offers tabs already imply
                                 which is which, a redundant badge on
                                 every row there would just be noise. --}}
                            @if($type === 'all' && $application->initiated_by === 'brand')
                                <span class="badge rounded-s bg-theme color-theme font-10 ms-1">Your Offer</span>
                            @endif
                        </h6>
                        <h5 class="mb-1">{{ $application->campaign->name }}</h5>
                    </div>
                    <div class="ms-auto align-self-center text-center">
                        <h6 class="font-500 font-12 opacity-50 mb-0">Status</h6>
                        <h5 class="mb-1 {{ $statusMeta['color'] }}">
                            <ion-icon name="{{ $statusMeta['icon'] }}" style="width:20px; height:20px;"></ion-icon>
                        </h5>
                    </div>
                </div>
            </a>

            @if(!$loop->last)
                <div class="divider mb-0 mt-n2"></div>
            @endif
        @endforeach
    </div>

@endif
