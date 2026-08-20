{{-- Notification history — theme-source/component-card-content.html's
     "The Awesome / Classic Card" pattern (eyebrow + large heading + body,
     `card card-style` with a colored bg-*-dark variant for the colored
     copies further down that same file). Always shows the 20 most
     recent regardless of read state or this account's own banner/sound
     preference toggles (NotificationController::index()) — those only
     gate the LIVE poll, not this history. --}}
@extends('layouts.app')

@section('title', 'Notifications')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Notifications</h1>
</div>

<div class="page-title-clear"></div>

@if($notifications->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <h4>No notifications yet</h4>
            <p class="color-theme opacity-60 mb-0">
                New messages, offers, and application updates will show up here.
            </p>
        </div>
    </div>

@else

    @foreach($notifications as $notification)
        @php
            $colorClass = match ($notification->historyColor()) {
                'red' => 'bg-red-dark',
                'green' => 'bg-green-dark',
                'blue' => 'bg-blue-dark',
                default => '',
            };
            $isColored = $notification->historyColor() !== 'white';
            $clickable = $notification->isHistoryClickable() && $notification->url;
        @endphp

        <{{ $clickable ? 'a' : 'div' }}
            @if($clickable) href="{{ $notification->url }}" @endif
            class="card card-style {{ $colorClass }}"
            style="{{ $clickable ? 'text-decoration:none;' : '' }}"
        >
            <div class="content">
                <p class="mb-n1 font-600 {{ $isColored ? 'color-white opacity-70' : 'color-highlight' }}">
                    {{ $notification->category() }}
                </p>
                <h1 class="{{ $isColored ? 'color-white' : '' }}">{{ $notification->title }}</h1>
                @if($notification->body)
                    <p class="{{ $isColored ? 'color-white opacity-80' : '' }} mb-1">
                        {{ $notification->body }}
                    </p>
                @endif
                <p class="font-11 mb-0 {{ $isColored ? 'color-white opacity-60' : 'opacity-60' }}">
                    {{ $notification->created_at->diffForHumans() }}
                </p>
            </div>
        </{{ $clickable ? 'a' : 'div' }}>

        <div class="divider divider-margins"></div>
    @endforeach

@endif

@endsection
