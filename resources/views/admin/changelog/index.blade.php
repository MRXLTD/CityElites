@extends('admin.layouts.admin')

@section('title', 'Changelog')
@section('page_title', 'Changelog')
@section('page_sub')What changed with every version of the website, the iPhone app and this panel. The newest stands first.@endsection

@section('content')

    <form method="GET" action="{{ route('admin.changelog.index') }}" class="toolbar">
        <div class="input-icon">
            <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search the changes&hellip;" aria-label="Search the changes">
            <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
        </div>
        <select name="kind" class="select" aria-label="Kind of change" onchange="this.form.submit()">
            <option value="">Every kind ({{ array_sum($totals) }})</option>
            @foreach (array_keys(\App\Support\Changelog::KINDS) as $k)<option value="{{ $k }}" {{ $kind === $k ? 'selected' : '' }}>{{ $k }} ({{ $totals[$k] }})</option>@endforeach
        </select>
        <button type="submit" class="btn">Search</button>
    </form>

    <div class="card versions">
        @forelse ($versions as $v)
            @php($id = $v['version'] === null ? 'next' : 'v'.$v['version'])
            {{-- One name for all: the browser closes the one that was open (user decision 2026-12-31). --}}
            <details name="version" id="{{ $id }}" {{ $loop->first ? 'open' : '' }}>
                <summary>
                    <code>{{ $v['version'] === null ? 'Next' : 'v'.$v['version'] }}</code>
                    <span class="what">{{ $v['title'] ?: 'On the website already, in the app with its next version' }}@if ($v['version'] === config('app.version')) <span class="badge primary">Current</span>@endif</span>
                    <span class="counts">@foreach (\App\Support\Changelog::KINDS as $k => $colour)@if (! empty($v['kinds'][$k]))<span class="badge {{ $colour }}">{{ $k }} {{ count($v['kinds'][$k]) }}</span>@endif @endforeach</span>
                    <span class="muted small date">{{ $v['date'] }}</span>
                    <i class="ti ti-chevron-down" aria-hidden="true"></i>
                </summary>
                <div class="changes">
                    @if ($v['about'] !== '')<p>{{ $v['about'] }}</p>@endif
                    <p class="small"><a class="muted" href="#{{ $id }}"><i class="ti ti-link" aria-hidden="true"></i> Link to this version</a></p>
                    @foreach (\App\Support\Changelog::KINDS as $k => $colour)
                        @if (! empty($v['kinds'][$k]))
                            <h3><span class="badge {{ $colour }}">{{ $k }}</span></h3>
                            <ul>@foreach ($v['kinds'][$k] as $line)<li>{!! preg_replace(['/\*\*(.+?)\*\*/', '/`(.+?)`/'], ['<strong>$1</strong>', '<code>$1</code>'], e($line)) !!}</li>@endforeach</ul>
                        @endif
                    @endforeach
                </div>
            </details>
        @empty
            <p class="center muted empty">Nothing found.</p>
        @endforelse
    </div>

@endsection
