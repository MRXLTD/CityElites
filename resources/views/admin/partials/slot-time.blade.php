{{-- A booking date: its calendar day for an any-time slot, else the moment in the viewer's time zone (UTC until the script localises it). --}}
@if ($slot)
    @if ($slot->any_time)
        {{ $slot->starts_at->format('d.m.Y') }} &middot; {{ ucfirst($slot->anyTimeWords()) }}
    @else
        <time data-local datetime="{{ $slot->starts_at->toIso8601String() }}">{{ $slot->starts_at->format('d.m.Y H:i') }} UTC</time>
    @endif
@else
    &mdash;
@endif
