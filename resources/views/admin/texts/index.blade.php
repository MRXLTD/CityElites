@extends('admin.layouts.admin')

@section('title', 'Texts')
@section('page_title', 'Texts')

@section('content')

    <div class="card">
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
