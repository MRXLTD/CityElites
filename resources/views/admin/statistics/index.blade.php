@extends('admin.layouts.admin')

@section('title', 'Statistics')
@section('page_title', 'Statistics')
@section('page_sub', 'Counted on our own server, without cookies. Bookings of members who have left are no longer in it.')

@section('content')

    {{-- One hue for every chart here: each shows one thing, named by its title. --}}
    <div class="flex wrap mb-3">
        <div class="tabs pills" role="group" aria-label="Period" style="margin: 0">
            @foreach (\App\Domain\Stats\Statistics::PERIODS as $value => $label)
                <a href="{{ route('admin.statistics.index', ['days' => $value]) }}" class="tab {{ $days === $value ? 'is-active' : '' }}" @if ($days === $value) aria-current="true" @endif>Last {{ $label }}</a>
            @endforeach
        </div>
    </div>

    <div class="row mb-3 stat">
        @foreach ($figures as $f)
            @php
                $values = $series['rows'][$f['key']];
                $top = max(1, ...$values);
                $more = $f['now'] - $f['before'];
            @endphp
            <div class="c6 l4">
                <div class="card">
                    <div class="card-body">
                        <div class="muted">{{ $f['label'] }}</div>
                        <div class="big">{{ number_format($f['now']) }}</div>
                        <div class="mb-3 {{ $more === 0 ? 'muted' : ($more > 0 ? 'good' : 'bad') }}">
                            @if ($more === 0)As many as in the {{ \App\Domain\Stats\Statistics::PERIODS[$days] }} before
                            @else<i class="ti ti-{{ $more > 0 ? 'arrow-up' : 'arrow-down' }}" aria-hidden="true"></i> {{ number_format(abs($more)) }} {{ $more > 0 ? 'more' : 'fewer' }} than in the {{ \App\Domain\Stats\Statistics::PERIODS[$days] }} before
                            @endif
                        </div>
                        <div class="stat-columns" role="group" aria-label="{{ $f['label'] }} over time">
                            @foreach ($values as $i => $n)
                                <div class="stat-column" tabindex="0" role="img" aria-label="{{ $series['columns'][$i]['title'] }}: {{ number_format($n) }}" data-bs-toggle="tooltip" title="{{ number_format($n) }} · {{ $series['columns'][$i]['title'] }}"><i style="height: {{ $n === 0 ? 0 : max(3, round($n / $top * 100, 1)) }}%"></i></div>
                            @endforeach
                        </div>
                        <div class="stat-ends small muted mt-1"><span>{{ $series['columns'][0]['label'] }}</span><span>Most: {{ number_format($top === 1 && max($values) === 0 ? 0 : $top) }}</span><span>{{ $series['columns'][count($series['columns']) - 1]['label'] }}</span></div>
                        <div class="small muted mt-2">{{ $f['help'] }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row mb-3 stat">
        @foreach ($paths as $who => $steps)
            <div class="l6">
                <div class="card">
                    <div class="card-head"><div><h2 class="card-title">{{ $who }} who {{ $who === 'Brands' ? 'registered' : 'applied' }} in this time</h2><div class="muted">How far they have come until today</div></div></div>
                    <div class="card-body">
                        @foreach ($steps as $step)
                            <div class="stat-row">
                                <span>{{ $step['label'] }}</span>
                                <span class="stat-bar" aria-hidden="true"><i style="width: {{ $steps[0]['count'] > 0 ? round($step['count'] / $steps[0]['count'] * 100, 1) : 0 }}%"></i></span>
                                <strong>{{ number_format($step['count']) }}</strong>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row mb-3 stat">
        <div class="l6">
            <div class="card">
                <div class="card-head"><div><h2 class="card-title">Members who come back</h2><div class="muted">Of those who used the app in the {{ \App\Domain\Stats\Statistics::PERIODS[$days] }} before</div></div></div>
                <div class="card-body">
                    @if ($returning['before'] === 0)
                        <p class="muted">Nobody to compare with yet: days of use are counted since 0.16.0.</p>
                    @else
                        <div class="big mb-2">{{ number_format($returning['again']) }} of {{ number_format($returning['before']) }}</div>
                        <div class="stat-bar" style="height: 8px; border-radius: 4px;" aria-hidden="true"><i style="width: {{ round($returning['again'] / $returning['before'] * 100, 1) }}%; border-radius: 4px;"></i></div>
                    @endif
                </div>
            </div>
        </div>
        <div class="l6">
            <div class="card">
                <div class="card-head"><div><h2 class="card-title">Where website visits begin</h2><div class="muted">The first page somebody opens</div></div></div>
                <div class="card-body">
                    @php $busiest = max(1, $places[0]['count']); @endphp
                    @foreach ($places as $place)
                        <div class="stat-row">
                            <span>{{ $place['label'] }}</span>
                            <span class="stat-bar" aria-hidden="true"><i style="width: {{ round($place['count'] / $busiest * 100, 1) }}%"></i></span>
                            <strong>{{ number_format($place['count']) }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <details class="card">
        <summary class="card-head" style="cursor: pointer;"><h2 class="card-title">As a table</h2></summary>
        <div class="table-scroll">
            <table class="table sm" style="font-variant-numeric: tabular-nums;">
                <thead><tr><th>{{ $days === 30 ? 'Day' : ($days === 90 ? 'Week' : 'Month') }}</th>@foreach ($figures as $f)<th class="right">{{ $f['label'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach (array_reverse($series['columns'], true) as $i => $column)
                        <tr><td>{{ $column['title'] }}</td>@foreach ($figures as $f)<td class="right">{{ number_format($series['rows'][$f['key']][$i]) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endsection
