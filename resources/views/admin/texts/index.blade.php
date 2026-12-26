@extends('admin.layouts.admin')

@section('title', 'Texts')
@section('page_title', 'Texts')

@section('content')

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">The website</h3></div>
        <div class="list-group list-group-flush">
            @foreach ($website as $key => $page)
                <a class="list-group-item list-group-item-action d-flex align-items-center gap-3" href="{{ route('admin.texts.page', $key) }}">
                    <span class="flex-fill">{{ $page['title'] }}</span>
                    @if ($page['changed'])<span class="badge bg-blue-lt">{{ $page['changed'] }} changed here</span>@endif
                    <i class="ti ti-chevron-right text-secondary"></i>
                </a>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Legal pages</h3></div>
        <div class="list-group list-group-flush">
            @foreach ($pages as $key => $page)
                <a class="list-group-item list-group-item-action d-flex align-items-center gap-3" href="{{ route('admin.texts.edit', $key) }}">
                    <span class="flex-fill">{{ $page['title'] }} <span class="text-secondary">of {{ \Illuminate\Support\Carbon::parse($page['version'])->format('j F Y') }}</span></span>
                    @if ($page['changed'])<span class="badge bg-blue-lt">Changed here</span>@endif
                    <i class="ti ti-chevron-right text-secondary"></i>
                </a>
            @endforeach
        </div>
    </div>

@endsection
