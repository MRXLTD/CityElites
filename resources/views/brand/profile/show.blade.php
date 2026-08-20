@extends('layouts.app')

@section('title', $brandProfile->business_name)

@section('content')

<div class="page-title page-title-fixed">
    <h1>Profile</h1>
</div>

<div class="page-title-clear"></div>

{{-- theme-source/page-profile-1.html's hero card — the brand-side
     analog of brand/influencers/show.blade.php's own hero. Falls back to
     the same themed gradient only when there's no profile picture yet
     (shouldn't happen for a fully onboarded brand — BrandOnboardingController::
     complete() requires one — but a defensive fallback costs nothing). --}}
@php $brandHeroImageUrl = $brandProfile->profileImageUrl(); @endphp
<div class="card card-style {{ $brandHeroImageUrl ? '' : 'gradient-highlight' }}"
     data-card-height="380"
     @if($brandHeroImageUrl) style="background-image:url('{{ $brandHeroImageUrl }}'); background-size:cover; background-position:center;" @endif>
    <div class="card-top"></div>
    <div class="card-bottom ms-3 me-3">
        <h1 class="font-40 line-height-xl color-white">{{ $brandProfile->business_name }}</h1>

        @if($reputationBadge)
            <span class="badge rounded-s color-white font-10 mb-2 {{ $reputationBadge['tier'] === 'gold' ? 'bg-yellow-dark' : 'bg-teal-dark' }}">
                {{ $reputationBadge['label'] }}
            </span>
        @endif

        @if($location)
            <p class="color-white opacity-60">
                <ion-icon name="location" class="icon-inline-sm"></ion-icon> {{ $location->city ?? $location->formatted_address }}
            </p>
        @endif
    </div>
    <div class="card-overlay bg-gradient"></div>
</div>

<div class="card card-style">
    <div class="content mb-3">

        {{-- Brand-relevant analog of the influencer profile's own
             Completed/Collab-Score/Avg-Reply stat row: how much this
             brand currently has running, how many collaborations
             they've actually completed, and how quickly they reply.
             The raw collaboration-score percentage itself still isn't
             shown as a fourth number here (BrandProfile::
             collaborationScorePercent() went unused for a while, per
             CLAUDE.md) — it's surfaced instead as the reputationBadge()
             pill above, next to the business name, the same "shown
             where a decision actually gets made" placement used
             everywhere else this signal appears now. --}}
        <div class="row mb-0 text-center">
            <div class="col-4">
                <h1 class="mb-n1">{{ $activeCampaignsCount }}</h1>
                <p class="font-10 mb-0 pb-0">Active</p>
            </div>
            <div class="col-4">
                <h1 class="mb-n1">{{ $completedCollabsCount }}</h1>
                <p class="font-10 mb-0 pb-0">Completed Collabs</p>
            </div>
            <div class="col-4">
                <h1 class="mb-n1">{{ $replyTimeLabel }}</h1>
                <p class="font-10 mb-0 pb-0">Avg Reply</p>
            </div>
        </div>

        <div class="divider mb-4 mt-3"></div>

        <p class="color-highlight font-600 mb-n1 font-12">{{ $brandProfile->business_name }}</p>
        <h4>Active Campaigns</h4>

        @if($campaigns->isEmpty())

            <p class="color-theme opacity-60 mb-0">No active campaigns right now.</p>

        @else

            {{-- Same square-grid shape as the influencer profile's own
                 "Completed Campaigns" cells, but these are live, tappable
                 campaigns rather than a read-only photo history — for an
                 authenticated influencer viewer, tapping one opens the
                 exact same campaign-detail-sheet.blade.php used on the
                 discovery page (window.openCampaignDetail), so applying
                 works identically from either entry point. Everyone
                 else (a guest, another brand, or the brand viewing its
                 own profile) sees the same grid as plain, non-
                 interactive tiles — there's nothing to apply to either
                 without being logged in as an influencer, or when it's
                 your own campaign. --}}
            <div class="row text-center row-cols-2 mb-n1">
                @foreach($campaigns as $campaign)
                    @php $imageUrl = $campaign->featureImageUrl(); @endphp

                    <div class="col mb-4">
                        <div class="rounded-xs position-relative overflow-hidden {{ $imageUrl ? '' : 'gradient-highlight' }} {{ $canApply ? 'brand-profile-campaign-tap' : '' }}"
                             @if($canApply) data-campaign-id="{{ $campaign->id }}" style="cursor:pointer; aspect-ratio:1/1; @if($imageUrl) background-image:url('{{ $imageUrl }}'); background-size:cover; background-position:center; @endif" @else style="aspect-ratio:1/1; @if($imageUrl) background-image:url('{{ $imageUrl }}'); background-size:cover; background-position:center; @endif" @endif>

                            @unless($imageUrl)
                                <div class="d-flex align-items-center justify-content-center h-100">
                                    <ion-icon name="megaphone" class="color-white" style="width:22px; height:22px;"></ion-icon>
                                </div>
                            @endunless

                            <div class="position-absolute start-0 end-0 bottom-0 p-2" style="background:linear-gradient(transparent, rgba(0,0,0,.75));">
                                <p class="color-white font-11 font-600 mb-0 text-truncate">{{ $campaign->name }}</p>
                            </div>

                            @if($campaign->is_featured)
                                <ion-icon name="star" class="color-yellow-dark position-absolute" style="top:8px; right:8px; width:16px; height:16px;"></ion-icon>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

        @endif

    </div>
</div>

@if($canApply)
    @include('components.campaign-detail-sheet')

    <script>
    document.addEventListener('DOMContentLoaded', function () {

        document.querySelectorAll('.brand-profile-campaign-tap').forEach(function (el) {
            el.addEventListener('click', function (event) {
                event.preventDefault();

                if (window.openCampaignDetail) {
                    window.openCampaignDetail(Number(this.dataset.campaignId));
                }
            });
        });

    });
    </script>
@endif

@endsection
