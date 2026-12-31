@extends('admin.layouts.admin')

@section('title', 'Texts')
@section('page_title', 'Texts')
@section('page_sub', 'Every text of the website, the apps, the emails and the notices. What you publish is there at once, without an app update.')
@section('page_actions')<button type="button" class="btn" data-dialog="add-language"><i class="ti ti-plus" aria-hidden="true"></i>Add language</button>@endsection

@section('content')

    <div class="card">
    <form method="GET" action="{{ route('admin.texts.search') }}" class="toolbar" style="margin: 0">
        <div class="input-icon">
            <input type="text" name="q" class="input" placeholder="Search every text&hellip;" aria-label="Search every text">
            <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
        </div>
        @if ($languages->count() > 1)
            <select name="language" class="select" aria-label="Language" onchange="location = '{{ route('admin.texts.index') }}?language=' + this.value">
                @foreach ($languages as $l)<option value="{{ $l->code }}" @selected($l->code === $language->code)>{{ $l->name }}</option>@endforeach
            </select>
        @endif
        <button type="submit" class="btn">Search</button>
    </form>
    </div>

    <div class="row">
        <div class="l8 stack">
            @foreach ($parts as $part => $title)
                <div class="card">
                    <div class="card-head"><h2 class="card-title">{{ $title }}</h2></div>
                    <div class="list text-groups">
                        @foreach ($groups[$part] as $key => $group)
                            <a class="list-item flex" href="{{ route('admin.texts.page', [$part, $key, 'language' => $language->code === 'en' ? null : $language->code]) }}">
                                <span class="grow">{{ $group['title'] }}</span>
                                @if ($language->code !== 'en')
                                    {{-- Rounded down: 100% is only said once nothing is missing. --}}
                                    <span class="small {{ $group['written'] === $group['all'] ? 'text-success' : 'muted' }}">{{ $group['all'] ? intdiv(100 * $group['written'], $group['all']) : 100 }}%</span>
                                    <span class="badge {{ $group['written'] === $group['all'] ? 'success' : '' }}">{{ $group['written'] }} of {{ $group['all'] }}</span>
                                @elseif ($group['written'])
                                    <span class="badge info">{{ $group['written'] }} changed</span>
                                @endif
                                <i class="ti ti-chevron-right muted" aria-hidden="true"></i>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <div class="l4 stack">
            <div class="card">
                <div class="card-head"><h2 class="card-title">Languages</h2></div>
                <div class="card-body vstack">
                    @foreach ($languages as $l)
                        <form method="POST" action="{{ route('admin.texts.languages.update', $l->code) }}" class="vstack" style="gap: 8px">
                            @csrf
                            <div class="flex">
                                <input type="text" name="name" value="{{ $l->name }}" maxlength="60" required class="input grow" aria-label="{{ \App\Domain\Identity\Languages::NAMES[$l->code] ?? $l->code }}: as members read it">
                                <button class="btn btn--ghost" type="submit">Save</button>
                            </div>
                            @if ($l->code === 'en')
                                <span class="muted small">Always there. A text missing in another language is shown in English.</span>
                            @else
                                <label class="check"><input type="checkbox" class="tick" name="is_active" value="1" @checked($l->is_active)> <span>Members can choose it</span></label>
                                <span class="muted small">{{ $done[$l->code] }}% written. <a href="{{ route('admin.texts.index', ['language' => $l->code]) }}">Write its texts</a> · <button type="button" class="btn--link small" data-dialog="more-{{ $l->code }}">Spreadsheet, remove</button></span>
                            @endif
                        </form>
                    @endforeach
                    @if ($languages->count() === 1)<p class="muted small" style="margin: 0">With a second language switched on, members find the choice in App settings, and the website has a round button beside Log in.</p>@endif
                </div>
            </div>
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

    <dialog class="modal" id="add-language" aria-labelledby="add-language-title">
        <form method="POST" action="{{ route('admin.texts.languages.store') }}">
            @csrf
            <div class="modal-head"><h2 class="modal-title" id="add-language-title">Add language</h2></div>
            <div class="modal-body field">
                <label class="field-label" for="code">Language</label>
                <select id="code" name="code" class="select">@foreach ($offered as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</select>
                <p class="field-help">Nobody sees it until you switch it on. Until a text is written in it, members read the English one.</p>
            </div>
            <div class="modal-foot"><button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="submit" class="btn btn--primary">Add</button></div>
        </form>
    </dialog>
    @foreach ($languages->where('code', '!=', 'en') as $l)
        <dialog class="modal" id="more-{{ $l->code }}" aria-labelledby="more-{{ $l->code }}-title">
            <div class="modal-head"><h2 class="modal-title" id="more-{{ $l->code }}-title">{{ $l->name }}</h2></div>
            <div class="modal-body vstack">
                <div><a class="btn" href="{{ route('admin.texts.export', $l->code) }}"><i class="ti ti-download" aria-hidden="true"></i>Every text as a spreadsheet</a>
                    <p class="field-help">For a translator: the English stands beside each text. Words in {braces} are filled in and stay as they are.</p></div>
                <form method="POST" action="{{ route('admin.texts.import', $l->code) }}" enctype="multipart/form-data" class="field">
                    @csrf
                    <label class="field-label" for="file-{{ $l->code }}">Bring it back</label>
                    <div class="flex"><input type="file" id="file-{{ $l->code }}" name="file" accept=".csv,text/csv" required class="input grow"><button type="submit" class="btn btn--primary">Save and publish</button></div>
                    <p class="field-help">A CSV file with the columns Key and Text. Empty cells change nothing.</p>
                </form>
                <form method="POST" action="{{ route('admin.texts.languages.destroy', $l->code) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn--danger" data-confirm="Remove {{ $l->name }} with all its texts? To hide it for a while, switch it off instead.">Remove {{ $l->name }}</button>
                </form>
            </div>
            <div class="modal-foot"><button type="button" class="btn btn--ghost" data-close>Close</button></div>
        </dialog>
    @endforeach

@endsection
