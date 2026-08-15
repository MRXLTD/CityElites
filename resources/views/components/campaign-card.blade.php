{{-- Single campaign card — shared by the Active and Inactive sections in
     brand/campaigns/index.blade.php. Inactive cards render their
     background photo through a separate absolutely-positioned layer
     (rather than the plain inline background-image every active card
     uses) so it can carry its own blur filter independently of the
     grayscale filter on the card as a whole — CSS filters compose across
     nesting, so the photo ends up both blurred AND grayscaled while the
     card's own filter alone still grayscales the text/icons on top of it. --}}
@php
    $isInactive = $campaign->status === 'inactive';
@endphp

<div class="card card-style {{ $campaign->feature_image ? '' : 'gradient-highlight' }} {{ $isInactive ? 'campaign-card-inactive' : '' }}"
     data-card-height="300"
     @if($campaign->feature_image && ! $isInactive) style="background-image:url('{{ $campaign->featureImageUrl() }}');" @endif>

    @if($campaign->feature_image && $isInactive)
        <div class="campaign-card-bg" style="background-image:url('{{ $campaign->featureImageUrl() }}');"></div>
    @endif

    <div class="card-top">
        <a href="{{ route('brand.campaigns.offers.index', $campaign) }}"
           class="icon icon-s bg-theme color-black rounded-xl mt-3 me-3 float-end">
            <ion-icon name="arrow-forward"></ion-icon>
        </a>
        <a href="#"
           data-menu="menu-campaign-edit"
           data-campaign-id="{{ $campaign->id }}"
           data-campaign-name="{{ $campaign->name }}"
           data-campaign-status="{{ $campaign->status }}"
           class="icon icon-s bg-theme color-black rounded-xl mt-3 me-2 float-end campaign-edit-trigger">
            <ion-icon name="ellipsis-horizontal"></ion-icon>
        </a>
    </div>

    <div class="card-bottom mb-3 ms-3 me-3">
        <h1 class="color-white font-800 mb-n2 text-truncate">{{ $campaign->name }}</h1>
        @if($campaign->is_featured)
            <p class="color-white font-14 mb-2 opacity-60">Featured</p>
        @endif
    </div>

    @if($campaign->feature_image)
        <div class="card-overlay bg-black opacity-60"></div>
    @endif
</div>
