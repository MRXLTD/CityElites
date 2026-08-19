{{-- Single campaign card — shared by the Active, Inactive, and Ended
     sections in brand/campaigns/index.blade.php. Dimmed cards (inactive
     OR ended — see $isDimmed below) render their background photo
     through a separate absolutely-positioned layer (rather than the
     plain inline background-image every live card uses) so it can carry
     its own blur filter independently of the grayscale filter on the
     card as a whole — CSS filters compose across nesting, so the photo
     ends up both blurred AND grayscaled while the card's own filter
     alone still grayscales the text/icons on top of it.

     $inSlider (set true only from the Inactive/Ended sections, which are
     rendered as horizontal Splide sliders — see theme-source/page-
     grocery-home-2.html's own "single-slider" pattern) swaps the card's
     margin from card-style's default (0 top, 15px sides, 30px bottom —
     meant for vertically-stacked cards) to `ms-3 mb-1` (16px left, 4px
     bottom), matching that reference file's own slide-card margin
     exactly: bottom margin shrinks since slides sit side-by-side rather
     than stacked, and the left margin compensates for the slider not
     inheriting the page's usual gutter the way a plain stacked card
     does. Right margin is deliberately left at card-style's own 15px —
     combined with the outer .visible-slider's own padding-right:70px,
     that's what lets the next slide "peek in" from the edge. --}}
@php
    $isInactive = $campaign->status === 'inactive';
    $isEnded = $isEnded ?? false;
    $isDimmed = $isInactive || $isEnded;
    $inSlider = $inSlider ?? false;
@endphp

<div class="card card-style campaign-card-tap-target {{ $inSlider ? 'ms-3 mb-1' : '' }} {{ $campaign->feature_image ? '' : 'gradient-highlight' }} {{ $isDimmed ? 'campaign-card-inactive' : '' }}"
     data-card-height="300"
     data-offers-url="{{ route('brand.campaigns.offers.index', $campaign) }}"
     @if($campaign->feature_image && ! $isDimmed) style="background-image:url('{{ $campaign->featureImageUrl() }}');" @endif>

    @if($campaign->feature_image && $isDimmed)
        <div class="campaign-card-bg" style="background-image:url('{{ $campaign->featureImageUrl() }}');"></div>
    @endif

    <div class="card-top">
        {{-- Purely decorative now — tapping ANYWHERE on the card (see the
             .campaign-card-tap-target delegated click handler in
             brand/campaigns/index.blade.php) opens the offers page;
             requiring a precise tap on this small arrow was reported as a
             real UX cost. Kept as a plain, non-interactive badge (not an
             <a>) rather than removed outright, since it still signals "this
             card leads somewhere" at a glance. Deliberately NOT wrapping
             the whole card in a real <a> instead (the more obvious-looking
             approach) — the Manage Campaign trigger just below is a real
             <a>, and a nested <a> inside an <a> is invalid HTML with
             inconsistent browser recovery behavior, so the whole-card tap
             target is JS-driven instead, same pattern already used for
             .campaign-edit-trigger/.offer-edit-trigger elsewhere. --}}
        <div class="icon icon-s bg-theme color-theme rounded-xl mt-3 me-3 float-end">
            <ion-icon name="arrow-forward"></ion-icon>
        </div>
        <a href="#"
           data-menu="menu-campaign-edit"
           data-campaign-id="{{ $campaign->id }}"
           data-campaign-name="{{ $campaign->name }}"
           data-campaign-status="{{ $campaign->status }}"
           class="icon icon-s bg-theme color-theme rounded-xl mt-3 me-2 float-end campaign-edit-trigger">
            <ion-icon name="ellipsis-horizontal"></ion-icon>
        </a>
    </div>

    <div class="card-bottom mb-3 ms-3 me-3">
        <div class="d-flex align-items-center mb-1">
            <ion-icon name="gift" class="color-white icon-inline-sm"></ion-icon>
            <span class="color-white font-11 opacity-80 me-3">
                {{ $campaign->offers_count }} {{ Str::plural('offer', $campaign->offers_count) }}
            </span>

            <ion-icon name="people" class="color-white icon-inline-sm"></ion-icon>
            <span class="color-white font-11 opacity-80">
                {{ $campaign->applications_count }} {{ Str::plural('applicant', $campaign->applications_count) }}
            </span>

            @if($campaign->pending_applications_count > 0)
                <span class="badge rounded-s color-white font-10 bg-yellow-dark ms-2">
                    {{ $campaign->pending_applications_count }} pending
                </span>
            @endif
        </div>

        <h1 class="color-white font-800 mb-n2 text-truncate">{{ $campaign->name }}</h1>

        @php
            $nicheNames = $campaign->niches->pluck('contentNiche.name')->filter();
        @endphp

        @if($nicheNames->isNotEmpty())
            <p class="color-white font-11 opacity-60 mb-0 text-truncate mt-1">
                {{ $nicheNames->join(' · ') }}
            </p>
        @endif

        @if($campaign->is_featured)
            <p class="color-white font-14 mb-2 opacity-60">Featured</p>
        @endif

        {{-- Distinguishes "ended" (every offer's own visit window has
             passed — automatic, date-driven) from a merely brand-paused
             "inactive" campaign, since Ended takes priority over the
             Active/Inactive grouping and a campaign could technically be
             both at once (paused AND out of bookable dates). --}}
        @if($isEnded)
            <p class="color-white font-14 mb-2 opacity-60">Ended</p>
        @endif
    </div>

    @if($campaign->feature_image)
        <div class="card-overlay bg-black opacity-60"></div>
    @endif
</div>
