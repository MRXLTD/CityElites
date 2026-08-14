@extends('layouts.app')

@section('title', $campaign->name . ' — Offers')

@section('content')

<div class="page-title page-title-fixed">
    <h1>{{ $campaign->name }}</h1>

    <a href="#"
       id="add-offer-trigger"
       class="page-title-icon shadow-xl bg-theme color-theme"
       data-menu="menu-add-offer-step-1">
        <ion-icon name="add"></ion-icon>
    </a>
</div>

<div class="page-title-clear"></div>

@if($offers->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <img src="{{ asset('gfx/images/undraw/2.svg') }}" class="img-fluid mb-3" style="max-height:160px;">
            <h4>No offers yet</h4>
            <p class="color-theme opacity-60">
                Tap the + button above to add an offer to this campaign.
            </p>
        </div>
    </div>

@else

    <div class="content mb-0">
        <div class="row text-center mb-0">
            @foreach($offers as $offer)
                @php
                    $dateLabel = '—';

                    if ($offer->visit_window_start && $offer->visit_window_end) {
                        $dateLabel = $offer->visit_window_start->equalTo($offer->visit_window_end)
                            ? $offer->visit_window_start->format('M j, Y')
                            : $offer->visit_window_start->format('M j').' – '.$offer->visit_window_end->format('M j, Y');
                    }

                    $slots = $campaign->capacity_mode === 'offer' ? $offer->slots : null;
                @endphp

                <div class="col-6 mb-4">
                    <a href="{{ route('brand.campaigns.offers.edit', [$campaign, $offer]) }}" class="d-block color-theme">
                        <div class="card card-style mx-0 mb-2" style="height:100px;">
                            <div class="card-center text-center">
                                <ion-icon name="{{ $campaign->collaboration_type === 'advertisement' ? 'megaphone' : 'star' }}"
                                          class="color-highlight"
                                          style="width:28px; height:28px;"></ion-icon>
                            </div>
                        </div>

                        <h5 class="mb-0">{{ $dateLabel }}</h5>
                        <p class="font-11 opacity-60 mb-0">
                            @if($slots)
                                {{ $slots }} {{ Str::plural('slot', $slots) }}
                            @endif
                            @if($offer->guests_allowed > 0)
                                @if($slots) &middot; @endif
                                {{ $offer->guests_allowed }} {{ Str::plural('guest', $offer->guests_allowed) }} each
                            @endif
                        </p>
                    </a>
                </div>
            @endforeach
        </div>
    </div>

@endif

@include('components.add-offer-wizard', ['campaign' => $campaign])

@endsection
