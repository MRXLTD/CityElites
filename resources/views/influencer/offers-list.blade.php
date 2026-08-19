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

    <div class="card card-style">
        <div class="content mb-0">
            @foreach($applications as $application)
                <a href="#" class="d-flex mb-3 offer-row" data-application-id="{{ $application->id }}" style="text-decoration:none;">
                    <div>
                        @if($application->campaign->featureImageUrl())
                            <img src="{{ $application->campaign->featureImageUrl() }}" class="rounded-sm" width="70" style="height:70px; object-fit:cover;">
                        @else
                            <span class="icon icon-m rounded-sm gradient-highlight">
                                <ion-icon name="{{ $application->offer?->collaboration_type === 'advertisement' ? 'megaphone' : 'star' }}"></ion-icon>
                            </span>
                        @endif
                    </div>
                    <div class="w-100 ms-3 pt-1">
                        <h6 class="font-500 font-14 mb-0 text-truncate color-theme">{{ $application->campaign->name }}</h6>
                        <p class="font-11 opacity-60 mb-1">
                            {{ $application->campaign->brandProfile?->business_name }}
                            @if($application->initiated_by === 'brand')
                                <span class="badge rounded-s color-white font-10 bg-blue-dark ms-1">Invited You</span>
                            @endif
                        </p>
                        <p class="font-11 opacity-60 mb-0">
                            <ion-icon name="calendar" class="icon-inline-sm"></ion-icon> {{ $application->date_label }}
                        </p>
                    </div>
                    <div class="align-self-center ms-2 text-end">
                        <span class="badge rounded-s color-white font-10 {{ $application->badge_class }}">{{ $application->status_label }}</span>
                    </div>
                </a>

                @if(!$loop->last)
                    <div class="divider mb-3"></div>
                @endif
            @endforeach
        </div>
    </div>

@endif
