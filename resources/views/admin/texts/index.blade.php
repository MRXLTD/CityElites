@extends('admin.layouts.admin')

@section('title', 'Texts')
@section('page_title', 'Texts')

@section('content')

    <div class="row">
        <div class="l6">
    <div class="card">
        <div class="card-head"><h2 class="card-title">The website</h2></div>
        <div class="list">
            @foreach ($website as $key => $page)
                <a class="list-item flex" href="{{ route('admin.texts.page', $key) }}">
                    <span class="grow">{{ $page['title'] }}</span>
                    @if ($page['changed'])<span class="badge info">{{ $page['changed'] }} changed here</span>@endif
                    <i class="ti ti-chevron-right muted" aria-hidden="true"></i>
                </a>
            @endforeach
        </div>
    </div>

        </div>
        <div class="l6">
    <div class="card">
        <div class="card-head"><h2 class="card-title">Legal pages</h2></div>
        <div class="list">
            @foreach ($pages as $key => $page)
                <a class="list-item flex" href="{{ route('admin.texts.edit', $key) }}">
                    <span class="grow">{{ $page['title'] }} <span class="muted">of {{ \Illuminate\Support\Carbon::parse($page['version'])->format('d.m.Y') }}</span></span>
                    @if ($page['changed'])<span class="badge info">Changed here</span>@endif
                    <i class="ti ti-chevron-right muted" aria-hidden="true"></i>
                </a>
            @endforeach
        </div>
    </div>
        </div>
    </div>

@endsection
