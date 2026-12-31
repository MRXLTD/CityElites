@extends('admin.layouts.admin')

@section('title', $title)
@section('back', route('admin.texts.index'))
@section('page_title', $title)
@section('page_sub', 'The page’s texts from top to bottom. {app} is filled in with the name. An empty field gets the original back.')
@section('page_actions')<a href="{{ url($path) }}" class="btn btn--ghost" target="_blank" rel="noopener noreferrer"><i class="ti ti-external-link" aria-hidden="true"></i>See the page</a>@endsection

@section('content')

    <form method="POST" action="{{ route('admin.texts.page.update', $page) }}" class="card">
        @csrf
        <div class="card-body vstack">
            @foreach ($texts as $name => $original)
                @php($i = $loop->index)
                <div>
                    <textarea name="texts[{{ $i }}]" rows="{{ max(1, (int) ceil(mb_strlen($original) / 95)) }}" maxlength="1000" aria-label="{{ $original }}" class="textarea @error("texts.$i") is-invalid @enderror">{{ old("texts.$i", $changed[$name] ?? $original) }}</textarea>
                    @error("texts.$i")<div class="field-error">{{ $message }}</div>@enderror
                    @isset($changed[$name])<div class="field-help">Before: {{ $original }}</div>@endisset
                </div>
            @endforeach
        </div>
        <div class="card-foot end" style="position: sticky; bottom: 0; background: var(--bg-card); padding-bottom: 14px; margin-bottom: -14px">
            <button class="btn btn--primary" type="submit">Save</button>
        </div>
    </form>

@endsection
