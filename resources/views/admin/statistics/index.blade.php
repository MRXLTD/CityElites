@extends('admin.layouts.admin')

@section('title', 'Statistics')
@section('page_title', 'Statistics')

@section('content')

    {{-- One hue for every chart here: each shows one thing, named by its title. --}}
    <style>
        .stat { --stat-mark: #257de0; --stat-track: #e3eefb; }
        .stat-columns { display: flex; align-items: flex-end; gap: 2px; height: 96px; border-bottom: 1px solid var(--tblr-border-color); }
        .stat-column { flex: 1 1 0; min-width: 0; height: 100%; display: flex; align-items: flex-end; justify-content: center; outline: none; }
        .stat-column i { display: block; width: 100%; max-width: 24px; background: var(--stat-mark); border-radius: 4px 4px 0 0; }
        .stat-column:hover i, .stat-column:focus-visible i { background: #1a5fb0; }
        .stat-column:focus-visible { box-shadow: 0 0 0 2px var(--stat-mark); border-radius: 4px; }
        .stat-ends { display: flex; justify-content: space-between; font-variant-numeric: tabular-nums; }
        .stat-row { display: grid; grid-template-columns: minmax(0, 11rem) 1fr 2.5rem; align-items: center; gap: .75rem; padding: .3rem 0; }
        .stat-bar { height: 16px; background: var(--stat-track); border-radius: 0 4px 4px 0; }
        .stat-bar i { display: block; height: 100%; background: var(--stat-mark); border-radius: 0 4px 4px 0; }
        .stat-row strong { text-align: right; font-variant-numeric: tabular-nums; }
        @media (max-width: 575px) { .stat-row { grid-template-columns: 1fr 2.5rem; } .stat-row .stat-bar { grid-column: 1 / -1; grid-row: 2; } }
    </style>

    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
        <div class="btn-group" role="group" aria-label="Period">
            @foreach (\App\Domain\Stats\Statistics::PERIODS as $value => $label)
                <a href="{{ route('admin.statistics.index', ['days' => $value]) }}" class="btn {{ $days === $value ? 'btn-primary' : 'btn-outline-primary' }}" @if ($days === $value) aria-current="true" @endif>Last {{ $label }}</a>
            @endforeach
        </div>
        <span class="text-secondary">Counted on our own server, without cookies. Bookings of members who have left are no longer in it.</span>
    </div>

    <div class="row row-deck row-cards mb-3 stat">
        @foreach ($figures as $f)
            @php
                $values = $series['rows'][$f['key']];
                $top = max(1, ...$values);
                $more = $f['now'] - $f['before'];
            @endphp
            <div class="col-sm-6 col-lg-4">
                <div class="card">
                    <div class="card-body">
                        <div class="text-secondary">{{ $f['label'] }}</div>
                        <div class="h1 mb-0">{{ number_format($f['now']) }}</div>
                        <div class="mb-3 {{ $more === 0 ? 'text-secondary' : ($more > 0 ? 'text-green' : 'text-red') }}">
                            @if ($more === 0)As many as in the {{ \App\Domain\Stats\Statistics::PERIODS[$days] }} before
                            @else<i class="ti ti-{{ $more > 0 ? 'arrow-up' : 'arrow-down' }}"></i> {{ number_format(abs($more)) }} {{ $more > 0 ? 'more' : 'fewer' }} than in the {{ \App\Domain\Stats\Statistics::PERIODS[$days] }} before
                            @endif
                        </div>
                        <div class="stat-columns" role="group" aria-label="{{ $f['label'] }} over time">
                            @foreach ($values as $i => $n)
                                <div class="stat-column" tabindex="0" role="img" aria-label="{{ $series['columns'][$i]['title'] }}: {{ number_format($n) }}" data-bs-toggle="tooltip" title="{{ number_format($n) }} · {{ $series['columns'][$i]['title'] }}"><i style="height: {{ $n === 0 ? 0 : max(3, round($n / $top * 100, 1)) }}%"></i></div>
                            @endforeach
                        </div>
                        <div class="stat-ends small text-secondary mt-1"><span>{{ $series['columns'][0]['label'] }}</span><span>Most: {{ number_format($top === 1 && max($values) === 0 ? 0 : $top) }}</span><span>{{ $series['columns'][count($series['columns']) - 1]['label'] }}</span></div>
                        <div class="small text-secondary mt-2">{{ $f['help'] }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row row-cards mb-3 stat">
        @foreach ($paths as $who => $steps)
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header"><div><h3 class="card-title">{{ $who }} who {{ $who === 'Brands' ? 'registered' : 'applied' }} in this time</h3><div class="text-secondary">How far they have come until today</div></div></div>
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

    <div class="row row-cards mb-3 stat">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><div><h3 class="card-title">Members who come back</h3><div class="text-secondary">Of those who used the app in the {{ \App\Domain\Stats\Statistics::PERIODS[$days] }} before</div></div></div>
                <div class="card-body">
                    @if ($returning['before'] === 0)
                        <p class="text-secondary mb-0">Nobody to compare with yet: days of use are counted since 0.16.0.</p>
                    @else
                        <div class="h1 mb-2">{{ number_format($returning['again']) }} of {{ number_format($returning['before']) }}</div>
                        <div class="stat-bar" style="height: 8px; border-radius: 4px;" aria-hidden="true"><i style="width: {{ round($returning['again'] / $returning['before'] * 100, 1) }}%; border-radius: 4px;"></i></div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><div><h3 class="card-title">Where website visits begin</h3><div class="text-secondary">The first page somebody opens</div></div></div>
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
        <summary class="card-header" style="cursor: pointer;"><h3 class="card-title">As a table</h3></summary>
        <div class="table-responsive">
            <table class="table card-table table-sm" style="font-variant-numeric: tabular-nums;">
                <thead><tr><th>{{ $days === 30 ? 'Day' : ($days === 90 ? 'Week' : 'Month') }}</th>@foreach ($figures as $f)<th class="text-end">{{ $f['label'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach (array_reverse($series['columns'], true) as $i => $column)
                        <tr><td>{{ $column['title'] }}</td>@foreach ($figures as $f)<td class="text-end">{{ number_format($series['rows'][$f['key']][$i]) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endsection
