{{-- A moment, shown in the admin's own time zone (UTC until the script localises it). --}}
@if ($at)<time data-local @if (! empty($day)) data-day @endif datetime="{{ $at->toIso8601String() }}">{{ $at->format(! empty($day) ? 'M j, Y' : 'M j, Y H:i') }}{{ ! empty($day) ? '' : ' UTC' }}</time>@else&mdash;@endif
