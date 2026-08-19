@extends('layouts.app')

@section('title', 'Chats')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Chats</h1>
</div>

<div class="page-title-clear"></div>

@if($conversations->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <h4>No conversations yet</h4>
            <p class="color-theme opacity-60 mb-0">
                @if($accountType === 'brand')
                    Accepting an application or messaging an influencer from their profile starts a conversation here.
                @else
                    When a brand accepts your application or reaches out, you'll see the conversation here.
                @endif
            </p>
        </div>
    </div>

@else

    {{-- theme-source/page-chat-list.html's own list pattern — shows the
         other party's own uploaded photo when they have one (brand or
         influencer, via otherPartyImageUrl — see ChatController::
         index()), falling back to a themed icon badge otherwise. --}}
    <div class="card card-style">
        <div class="content mb-0">
            @foreach($conversations as $conversation)
                @php
                    $otherUser = $accountType === 'brand'
                        ? $conversation->influencerProfile->user
                        : $conversation->brandProfile->user;
                    $otherName = $accountType === 'brand'
                        ? $otherUser->name
                        : $conversation->brandProfile->business_name;
                    $hasUnread = $conversation->hasUnreadFor(auth()->id());
                @endphp

                <a href="{{ route('chats.show', $otherUser->username) }}" class="d-flex mb-3" data-conversation-id="{{ $conversation->id }}">
                    <div class="position-relative">
                        <div class="rounded-xl overflow-hidden me-3 gradient-highlight d-flex align-items-center justify-content-center" style="width:60px; height:60px;">
                            @if($conversation->otherPartyImageUrl)
                                <img src="{{ $conversation->otherPartyImageUrl }}" style="width:100%; height:100%; object-fit:cover;">
                            @else
                                <ion-icon name="{{ $accountType === 'brand' ? 'person' : 'briefcase' }}" class="color-white" style="width:26px; height:26px;"></ion-icon>
                            @endif
                        </div>
                        <span class="chat-unread-dot bg-red-dark" id="chat-unread-dot-{{ $conversation->id }}" style="{{ $hasUnread ? '' : 'display:none;' }}"></span>
                    </div>
                    <div class="flex-grow-1" style="min-width:0;">
                        <h5 class="font-16 font-600 mb-0 text-truncate">{{ $otherName }}</h5>
                        <p class="line-height-s mt-1 text-truncate mb-0 {{ $hasUnread ? '' : 'opacity-70' }}" id="chat-preview-{{ $conversation->id }}">
                            {{ $conversation->preview ?? 'No messages yet.' }}
                        </p>
                    </div>
                    <div class="align-self-center ps-3">
                        <ion-icon name="chevron-forward" class="opacity-20"></ion-icon>
                    </div>
                </a>

                @if(!$loop->last)
                    <div class="divider mb-3"></div>
                @endif
            @endforeach
        </div>
    </div>

@endif

<script>
document.addEventListener('DOMContentLoaded', function () {

    if (!document.querySelector('[data-conversation-id]')) {
        return;
    }

    // Live-updates each row's preview text and unread dot every 3s —
    // same cadence as the footer-bar icon poll (app-theme.js) and the
    // open-conversation poll (chat/show.blade.php). Deliberately only
    // updates content in place, not row order, so the list doesn't
    // reshuffle under a user who's actively looking at it.
    //
    // The interval is cleared on turbo:before-render — the exact leak
    // chat/show.blade.php's own poll had before this same fix was
    // applied there: a page-specific setInterval is never cleaned up on
    // its own just because Turbo swapped the body out from under it, so
    // without this it would keep firing (and re-registering yet another
    // copy on every future visit back to this page) for the rest of the
    // session regardless of which page is actually on screen.
    const pollIntervalId = setInterval(function () {
        if (document.hidden) {
            return;
        }

        fetch('/chats/list-updates', { headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (data) {
                if (!data) {
                    return;
                }

                (data.conversations || []).forEach(function (conversation) {
                    const previewEl = document.getElementById('chat-preview-' + conversation.id);
                    const dotEl = document.getElementById('chat-unread-dot-' + conversation.id);

                    if (previewEl && conversation.preview !== null) {
                        previewEl.textContent = conversation.preview;
                    }

                    if (previewEl) {
                        previewEl.classList.toggle('opacity-70', !conversation.has_unread);
                    }

                    if (dotEl) {
                        dotEl.style.display = conversation.has_unread ? '' : 'none';
                    }
                });
            })
            .catch(function () { /* best-effort — a missed poll just retries next interval */ });
    }, 3000);

    document.addEventListener('turbo:before-render', function () {
        clearInterval(pollIntervalId);
    }, { once: true });

});
</script>

@endsection
