@extends('admin.layouts.admin')

@section('title', $title)
@section('page_title', $title)

@section('content')

    <div class="mb-3 d-flex justify-content-between">
        <a href="{{ route('admin.texts.index') }}" class="btn btn-link ps-0"><i class="ti ti-arrow-left me-1"></i> Back to texts</a>
        <a href="{{ url($path) }}" class="btn btn-outline-secondary" target="_blank" rel="noopener noreferrer">See the page</a>
    </div>

    <form method="POST" action="{{ route('admin.texts.page.update', $page) }}" class="card">
        @csrf
        <div class="card-body d-flex flex-column gap-3">
            <p class="text-secondary mb-0">The page’s texts from top to bottom. {app} is filled in with the name. An empty field gets the original back.</p>
            @foreach ($texts as $name => $original)
                @php($i = $loop->index)
                <div>
                    <textarea name="texts[{{ $i }}]" rows="{{ max(1, (int) ceil(mb_strlen($original) / 95)) }}" maxlength="1000" aria-label="{{ $original }}" class="form-control @error("texts.$i") is-invalid @enderror">{{ old("texts.$i", $changed[$name] ?? $original) }}</textarea>
                    @error("texts.$i")<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @isset($changed[$name])<div class="form-hint">Before: {{ $original }}</div>@endisset
                </div>
            @endforeach
        </div>
        <div class="card-footer text-end sticky-bottom bg-body">
            <button class="btn btn-primary" type="submit">Save</button>
        </div>
    </form>

@endsection
