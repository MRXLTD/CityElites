@extends('admin.layouts.admin')

@section('title', $title)
@section('page_title', $title)

@section('content')

    <div class="mb-3 flex between">
        <a href="{{ route('admin.texts.index') }}" class="btn btn--link"><i class="ti ti-arrow-left" aria-hidden="true"></i> Back to texts</a>
        <a href="{{ url('/'.$page) }}" class="btn btn--ghost" target="_blank" rel="noopener noreferrer">See the page</a>
    </div>

    <form method="POST" action="{{ route('admin.texts.update', $page) }}" class="card">
        @csrf
        <div class="card-body">
            <label class="field-label" for="body">Text</label>
            <textarea id="body" name="body" class="textarea code" rows="32" maxlength="200000">{{ old('body', $body) }}</textarea>
            <p class="field-help mt-2">A line that begins with ## is a heading, one that begins with - is part of a list, and an empty line begins a new paragraph. **Two stars** make words bold, and a link is written [words](https://…). {app}, {support} and {url} are filled in with the name, the support address and the site’s address. Members accept the terms with the date of the last change.</p>
        </div>
        <div class="card-foot flex between">
            @if ($changed)<button class="btn btn--ghost" type="submit" name="original" value="1" onclick="return confirm('Go back to the text that came with the app? What was written here is gone.')">Back to the original</button>@else<span></span>@endif
            <button class="btn btn--primary" type="submit">Save</button>
        </div>
    </form>

@endsection
