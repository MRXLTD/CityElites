{{-- Shared "offer-shaped" card — same big background-image design as
     components/campaign-card.blade.php (220px, gradient-highlight
     fallback when there's no image, card-top/card-bottom split, white
     overlaid text) instead of each of its three call sites' own
     previously-distinct row/strip layouts. Purely presentational: every
     call site computes its own values via a local inline-PHP block
     (matching how each already computed $dateLabel/$statusMeta/etc.
     inline before this existed) and passes them in — this partial has no model
     knowledge of Offer vs Application, just renders whatever it's given.

     Used by:
     - brand/campaigns/offers/index.blade.php (an Offer within one
       campaign — the whole card opens the Edit Offer sheet)
     - influencer/offers-list.blade.php (an Application, from the
       influencer's own side — the whole card opens offer-detail-sheet)
     - brand/applications/list.blade.php (an Application, from the
       brand's own side — the whole card opens application-detail-sheet)

     Required: $icon, $headline, $tapClass, $dataAttr, $dataValue.
     Optional: $imageUrl (null falls back to gradient-highlight + a
     centered icon, same as campaign-card), $subtitle, $metaText (a
     single already-formatted line, icons included — kept as one string
     rather than a structured list since each call site's meta content
     differs enough that a shared structure would fight more than it'd
     help), $badges (array of ['text' => ..., 'class' => ...], rendered
     stacked under the headline — $badge['class'] must include its own
     color-white/color-theme, this partial doesn't assume one). --}}
@php
    $badges = $badges ?? [];
@endphp

<a href="#"
   class="card card-style d-block color-theme {{ $tapClass }} {{ $imageUrl ? '' : 'gradient-highlight' }}"
   data-card-height="220"
   {{ $dataAttr }}="{{ $dataValue }}"
   @if($imageUrl) style="background-image:url('{{ $imageUrl }}');" @endif>

    <div class="card-top">
        @unless($imageUrl)
            <div class="card-center text-center">
                <ion-icon name="{{ $icon }}" class="color-white" style="width:32px; height:32px;"></ion-icon>
            </div>
        @else
            <ion-icon name="{{ $icon }}" class="color-white" style="width:20px; height:20px; margin:12px;"></ion-icon>
        @endunless
    </div>

    <div class="card-bottom mb-3 ms-3 me-3">
        @if($metaText)
            <p class="color-white font-11 opacity-80 mb-1">{!! $metaText !!}</p>
        @endif

        <h1 class="color-white font-800 mb-n2 text-truncate">{{ $headline }}</h1>

        @if($subtitle ?? null)
            <p class="color-white font-11 opacity-60 mb-0 text-truncate mt-1">{{ $subtitle }}</p>
        @endif

        @foreach($badges as $badge)
            <span class="badge rounded-s font-10 mt-1 me-1 {{ $badge['class'] }}">{{ $badge['text'] }}</span>
        @endforeach
    </div>

    {{-- Bottom-fade scrim so the white headline/badges stay legible over
         any cover photo (same AppKit overlay Discover's cards use). --}}
    @if($imageUrl)
        <div class="card-overlay bg-gradient"></div>
    @endif

</a>
