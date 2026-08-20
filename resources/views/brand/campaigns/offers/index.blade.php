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
            <h4>No offers yet</h4>
            <p class="color-theme opacity-60 mb-3">
                Add an offer to make this campaign bookable.
            </p>
            <a href="#"
               data-menu="menu-add-offer-step-1"
               class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700">
                Create an Offer
            </a>
        </div>
    </div>

@else

    <div class="card-grid">
        @foreach($offers as $offer)
            @php
                $dateLabel = '—';

                if ($offer->visit_window_start && $offer->visit_window_end) {
                    $dateLabel = $offer->visit_window_start->equalTo($offer->visit_window_end)
                        ? $offer->visit_window_start->format('M j, Y')
                        : $offer->visit_window_start->format('M j').' – '.$offer->visit_window_end->format('M j, Y');
                }

                $slots = $campaign->capacity_mode === 'offer' ? $offer->slots : null;
                $offerIcon = $offer->collaboration_type === 'advertisement' ? 'megaphone' : 'star';

                $offerMetaParts = [
                    '<ion-icon name="'.$offerIcon.'" class="icon-inline-sm"></ion-icon> '
                        .($offer->collaboration_type === 'advertisement' ? 'Advertisement' : 'Review'),
                ];

                if ($slots) {
                    $offerMetaParts[] = $slots.' '.Str::plural('slot', $slots);
                }

                if ($offer->guests_allowed > 0) {
                    $offerMetaParts[] = $offer->guests_allowed.' '.Str::plural('guest', $offer->guests_allowed).' each';
                }
            @endphp

            @include('components.offer-card', [
                'imageUrl' => $offer->featureImageUrl(),
                'icon' => $offerIcon,
                'headline' => $dateLabel,
                'subtitle' => $offer->name,
                'metaText' => implode(' &middot; ', $offerMetaParts),
                'badges' => [],
                'tapClass' => 'offer-edit-trigger',
                'dataAttr' => 'data-offer-id',
                'dataValue' => $offer->id,
            ])
        @endforeach
    </div>

@endif

@include('components.add-offer-wizard', ['campaign' => $campaign, 'locations' => $locations])
@include('components.offer-edit-sheet', ['campaign' => $campaign, 'locations' => $locations])

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Edit Offer opens the shared action-sheet (components/offer-edit-
    // sheet.blade.php) in place, instead of navigating to a dedicated
    // page — window.openOfferEditSheet (defined in that component)
    // fetches the offer's current data and populates the sheet with it.
    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('.offer-edit-trigger');

        if (!trigger) {
            return;
        }

        event.preventDefault();

        window.openOfferEditSheet({{ $campaign->id }}, trigger.dataset.offerId);
    });

});
</script>

@if(session('campaign_created_offer_prompt'))
    {{-- Per explicit request, campaign creation's success message shows as
         the "Success Box" action-sheet (#menu-success, see
         components/action-sheets.blade.php) instead of the usual
         app_success toast — same open mechanism as the OTP-sheet-reopen
         script in layouts/app.blade.php (toggle .menu-active on both the
         sheet and .menu-hider). --}}
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const menu = document.getElementById('menu-success');
            const hider = document.querySelector('.menu-hider');

            if (!menu || !hider) {
                return;
            }

            document.getElementById('menu-success-title').textContent = 'Campaign Created!';
            document.getElementById('menu-success-body').textContent = 'Your campaign has been created! Now add an offer to make it bookable.';

            document.querySelectorAll('.menu-active').forEach(function (element) {
                element.classList.remove('menu-active');
            });

            menu.classList.add('menu-active');
            hider.classList.add('menu-active');
        });
    </script>
@endif

@endsection
