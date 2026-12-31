@extends('admin.layouts.admin')

@section('title', 'Announcements')
@section('page_title', 'Announcements')

@section('content')

    <div class="row">
        <div class="l7">
            <form method="POST" action="{{ route('admin.announcements.store') }}" class="card">
                @csrf
                <div class="card-head"><h2 class="card-title">Tell members something</h2></div>
                <div class="card-body vstack">
                    <div>
                        <label class="field-label" for="title">Title</label>
                        <input id="title" name="title" class="input @error('title') is-invalid @enderror" maxlength="120" required value="{{ old('title') }}">
                        @error('title')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="field-label" for="body">Text</label>
                        <textarea id="body" name="body" class="textarea @error('body') is-invalid @enderror" rows="5" maxlength="2000" required>{{ old('body') }}</textarea>
                        @error('body')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="field-label" for="url">A tap opens <span class="muted">(optional)</span></label>
                        <input id="url" name="url" class="input @error('url') is-invalid @enderror" maxlength="200" placeholder="/discover" value="{{ old('url') }}">
                        @error('url')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <div class="field-label">Who</div>
                        <div class="checks">
                        @foreach (\App\Domain\Notices\Announcement::AUDIENCES as $value => $label)
                            <label class="check">
                                <input class="tick" type="radio" name="audience" value="{{ $value }}" @checked(old('audience', 'all') === $value)>
                                <span>{{ $label }} <span class="muted">({{ $people[$value] }})</span></span>
                            </label>
                        @endforeach
                        </div>
                    </div>
                    <div>
                        <div class="field-label">How</div>
                        <div class="checks">
                        @foreach (['as_update' => 'In the Inbox, under Updates', 'as_push' => 'Push notification', 'as_email' => 'Email'] as $name => $label)
                            <label class="check">
                                <input class="tick" type="checkbox" name="{{ $name }}" value="1" @checked(old('title') !== null ? old($name) : $name === 'as_update')>
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                        </div>
                        @error('ways')<div class="bad small">{{ $message }}</div>@enderror
                        <p class="field-help">Members can switch off “News” by push or email in App settings. The update in the Inbox reaches everyone.</p>
                    </div>
                </div>
                <div class="card-foot flex between wrap">
                    <button class="btn btn--ghost" type="submit" name="test" value="1">Email it to me first</button>
                    <button class="btn btn--primary" type="submit" onclick="return confirm('Send this to '+document.querySelector('input[name=audience]:checked').parentElement.innerText.trim()+' now?')"><i class="ti ti-send" aria-hidden="true"></i> Send</button>
                </div>
            </form>
        </div>
        <div class="l5">
            <div class="card">
                <div class="card-head"><h2 class="card-title">Sent before</h2></div>
                <div class="list">
                    @forelse ($sent as $a)
                        <div class="list-item">
                            <div class="flex between">
                                <strong>{{ $a->title }}</strong>
                                <span class="badge {{ ['Sent' => 'success', 'Stopped' => 'danger', 'Being sent' => 'info'][$a->state()] }}">{{ $a->state() }}</span>
                            </div>
                            <div class="muted pre">{{ \Illuminate\Support\Str::limit($a->body, 200) }}</div>
                            <div class="muted small mt-1">
                                {{ \App\Domain\Notices\Announcement::AUDIENCES[$a->audience] }}, {{ $a->recipients }} {{ $a->recipients === 1 ? 'person' : 'people' }} · {{ implode(', ', array_keys(array_filter(['Inbox' => $a->as_update, 'push' => $a->as_push, 'email' => $a->as_email]))) }}
                                · @include('admin.partials.when', ['at' => $a->created_at]) @if ($a->author) · {{ $a->author->name }} @endif
                            </div>
                            @if ($a->state() === 'Being sent')
                                <form method="POST" action="{{ route('admin.announcements.stop', $a) }}" class="mt-2">
                                    @csrf
                                    <button class="btn btn--sm btn--outline-danger" type="submit">Stop</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="list-item muted">Nothing yet.</div>
                    @endforelse
                </div>
                @if ($sent->hasPages()){{ $sent->links('admin.partials.pager') }}@endif
            </div>
        </div>
    </div>

@endsection
