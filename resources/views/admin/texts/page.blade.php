@extends('admin.layouts.admin')

@php($english = $language->code === 'en')
@php($rest = implode(', ', \App\Domain\Words\Numbers::rest($language->code)).'…')
@section('title', $title)
@section('back', route('admin.texts.index', ['language' => $english ? null : $language->code]))
@section('page_title', $title)
@section('page_sub', $english ? 'Words in {braces} are filled in. An empty field gets the original back.' : 'Words in {braces} are filled in. An empty field is shown in English.')
@section('page_actions')@if ($path)<a href="{{ url($path) }}" class="btn btn--ghost" target="_blank" rel="noopener noreferrer"><i class="ti ti-external-link" aria-hidden="true"></i>See the page</a>@endif @endsection

@section('content')

    <div class="card">
    <form method="GET" class="toolbar" style="margin: 0">
        <div class="input-icon">
            <input type="text" name="q" value="{{ $q }}" class="input" placeholder="Search {{ $part ? 'here' : 'every text' }}&hellip;" aria-label="Search">
            <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
        </div>
        @if ($languages->count() > 1)
            <select name="language" class="select" aria-label="Language" onchange="this.form.submit()">
                @foreach ($languages as $l)<option value="{{ $l->code }}" @selected($l->code === $language->code)>{{ $l->name }}</option>@endforeach
            </select>
        @endif
        <select name="show" class="select" aria-label="Which texts" onchange="this.form.submit()">
            @foreach (['all' => 'All texts', 'changed' => $english ? 'Changed here' : 'Written', 'missing' => $english ? 'As they came' : 'Not written yet'] + ($english || ! $forms ? [] : ['numbers' => 'Forms for numbers missing']) as $value => $words)<option value="{{ $value }}" @selected($show === $value)>{{ $words }}</option>@endforeach
        </select>
        <button type="submit" class="btn">Search</button>
    </form>
    </div>

    <div class="row">
        <div class="{{ $email || $texts->isNotEmpty() ? 'l7' : 'c12' }}">
            <form method="POST" action="{{ route('admin.texts.publish') }}" class="card" id="texts" data-translate="{{ route('admin.texts.translate') }}">
                @csrf
                <input type="hidden" name="language" value="{{ $language->code }}">
                <div class="card-body vstack">
                    @forelse ($texts as $t)
                        @php($own = old('texts.'.$t['field'], $t['text']))
                        <div @unless ($email) data-text="{{ json_encode($t['seen']) }}" @endunless>
                            <div class="flex between text-about">
                                <span class="{{ $english ? 'muted small' : '' }}" style="white-space: pre-line">{{ $english ? $t['where'] : $t['english'] }}</span>
                                @unless ($english)<span class="muted small">{{ $t['where'] }}</span>@endunless
                            </div>
                            <div class="text-field">
                            <textarea id="t-{{ $t['field'] }}" name="texts[{{ $t['field'] }}]" rows="{{ max(1, (int) ceil(mb_strlen($t['english']) / 90), substr_count($t['english'], "\n") + 1) }}" maxlength="4000" aria-label="{{ $t['english'] }}" @unless ($english) lang="{{ $language->code }}" @endunless class="textarea text-own @error('texts.'.$t['field']) is-invalid @enderror">{{ $own }}</textarea>
                            @include('admin.texts.google', ['field' => $t['field'], 'page' => $t['google']])
                            </div>
                            @error('texts.'.$t['field'])<div class="field-error">{{ $message }}</div>@enderror
                            @if ($t['original'] !== null)<div class="field-help">Came as: {{ $t['original'] }}</div>@endif
                            @if ($t['forms'])
                                <div class="text-forms">
                                    <div class="muted small">The field above is for {{ $rest }} If the words change with other numbers, write those here:</div>
                                    @foreach ($t['forms'] as $f)
                                        <label class="text-form"><span class="muted small">With {{ $f['numbers'] }}</span>
                                            <span class="text-field"><input id="t-{{ $f['field'] }}" type="text" name="texts[{{ $f['field'] }}]" value="{{ old('texts.'.$f['field'], $f['text']) }}" maxlength="4000" placeholder="As above" lang="{{ $language->code }}" class="input @error('texts.'.$f['field']) is-invalid @enderror">@include('admin.texts.google', ['field' => $f['field'], 'page' => $t['google']])</span></label>
                                        @error('texts.'.$f['field'])<div class="field-error">{{ $message }}</div>@enderror
                                    @endforeach
                                </div>
                            @endif
                            @if ($t['places'])
                                <details class="text-places" @if (collect($t['places'])->contains(fn ($p) => $p['text'] !== '')) open @endif>
                                    <summary class="muted small">Say something else in one place</summary>
                                    <div class="vstack mt-2" style="gap: 8px">
                                        @foreach ($t['places'] as $p)
                                            <label class="field"><span class="muted small">{{ \App\Domain\Words\Catalogue::place($p['name']) }} <code>{{ $p['name'] }}</code></span>
                                                <span class="text-field"><input id="t-{{ $p['field'] }}" type="text" name="texts[{{ $p['field'] }}]" value="{{ old('texts.'.$p['field'], $p['text']) }}" maxlength="4000" placeholder="As above" class="input @error('texts.'.$p['field']) is-invalid @enderror">@include('admin.texts.google', ['field' => $p['field'], 'page' => $t['google']])</span></label>
                                            @error('texts.'.$p['field'])<div class="field-error">{{ $message }}</div>@enderror
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </div>
                    @empty
                        <p class="muted" style="margin: 0">No texts found.</p>
                    @endforelse
                </div>
                @if ($texts->isNotEmpty())
                    <div class="card-foot flex between text-foot">
                        <span class="muted small">{{ $texts->total() }} {{ $texts->total() === 1 ? 'text' : 'texts' }}</span>
                        <button class="btn btn--primary" type="submit">Save and publish</button>
                    </div>
                @endif
            </form>
            @if ($texts->hasPages()){{ $texts->links('admin.partials.pager') }}@endif
        </div>
        @if ($email)
            <div class="l5">
                <div class="card text-email">
                    <div class="card-head"><h2 class="card-title">How it looks</h2></div>
                    <p class="muted small" style="margin: 0 0 12px">{{ \App\Domain\Words\Samples::NAMES[$email][1] }} The people are made up.</p>
                    <iframe src="{{ route('admin.texts.email', [$email, 'language' => $language->code]) }}" title="{{ $title }}" sandbox loading="lazy"></iframe>
                    <form method="POST" action="{{ route('admin.texts.email.send', $email) }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="language" value="{{ $language->code }}">
                        <button type="submit" class="btn btn--ghost"><i class="ti ti-send" aria-hidden="true"></i>Send it to me</button>
                    </form>
                </div>
            </div>
        @elseif ($texts->isNotEmpty())
            <div class="l5">
                <aside class="card text-seen" data-text-seen aria-live="polite" data-views="{{ json_encode(\App\Domain\Words\Places::VIEWS) }}">
                    <div class="card-head"><h2 class="card-title">Where it appears</h2><a class="btn btn--ghost btn--sm ms-auto" data-seen-open target="_blank" rel="noopener" hidden><i class="ti ti-external-link" aria-hidden="true"></i>Whole picture</a></div>
                    <div class="tabs" data-seen-views hidden></div>
                    <p class="muted small" data-seen-caption>Choose a text to see it in the app and on the website.</p>
                    <div class="text-frame" data-seen-frame hidden><div data-seen-page><img alt="" data-seen-picture><span data-seen-box></span></div></div>
                    <iframe data-seen-email title="The email" sandbox hidden></iframe>
                    <p class="muted small mt-2" style="margin-bottom: 0">Pictures show the original English and made-up people.</p>
                    <div class="flex between mt-2" data-seen-more hidden>
                        <button type="button" class="btn btn--ghost btn--sm" data-seen-step="-1" aria-label="The place before"><i class="ti ti-chevron-left" aria-hidden="true"></i></button>
                        <span class="muted small" data-seen-count></span>
                        <button type="button" class="btn btn--ghost btn--sm" data-seen-step="1" aria-label="The next place"><i class="ti ti-chevron-right" aria-hidden="true"></i></button>
                    </div>
                </aside>
            </div>
        @endif
    </div>

@endsection
