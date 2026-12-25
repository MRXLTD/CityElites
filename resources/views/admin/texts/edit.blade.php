@extends('admin.layouts.admin')

@section('title', $title)
@section('page_title', $title)

@section('content')

    <div class="mb-3 d-flex justify-content-between">
        <a href="{{ route('admin.texts.index') }}" class="btn btn-link ps-0"><i class="ti ti-arrow-left me-1"></i> Back to texts</a>
        <a href="{{ url('/'.$page) }}" class="btn btn-outline-secondary" target="_blank" rel="noopener noreferrer">See the page</a>
    </div>

    <form method="POST" action="{{ route('admin.texts.update', $page) }}" class="card">
        @csrf
        <div class="card-body">
            <label class="form-label" for="body">Text</label>
            <textarea id="body" name="body" class="form-control font-monospace" rows="32" maxlength="200000">{{ old('body', $body) }}</textarea>
            <p class="form-hint mt-2">A line that begins with ## is a heading, one that begins with - is part of a list, and an empty line begins a new paragraph. **Two stars** make words bold, and a link is written [words](https://…). {app}, {support} and {url} are filled in with the name, the support address and the site’s address. Members accept the terms with the date of the last change.</p>
        </div>
        <div class="card-footer d-flex justify-content-between">
            @if ($changed)<button class="btn btn-outline-secondary" type="submit" name="original" value="1" onclick="return confirm('Go back to the text that came with the app? What was written here is gone.')">Back to the original</button>@else<span></span>@endif
            <button class="btn btn-primary" type="submit">Save</button>
        </div>
    </form>

@endsection
