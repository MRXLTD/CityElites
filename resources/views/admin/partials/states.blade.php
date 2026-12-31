{{-- Where a list is narrowed down: what stands in the address as ?state=, with how many there are. --}}
<nav class="tabs pills mb-3" aria-label="Show">
    @foreach ($states as $key => $words)
        <a class="tab {{ $state === $key ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['state' => $key === 'all' ? null : $key, 'page' => null]) }}" @if ($state === $key) aria-current="true" @endif>{{ $words }}@isset($counts[$key])<span class="muted">{{ $counts[$key] }}</span>@endisset</a>
    @endforeach
</nav>
