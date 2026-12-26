@extends('admin.layouts.admin')

@section('title', 'Announcements')
@section('page_title', 'Announcements')

@section('content')

    <div class="row row-cards">
        <div class="col-lg-7">
            <form method="POST" action="{{ route('admin.announcements.store') }}" class="card">
                @csrf
                <div class="card-header"><h3 class="card-title">Tell members something</h3></div>
                <div class="card-body d-flex flex-column gap-3">
                    <div>
                        <label class="form-label" for="title">Title</label>
                        <input id="title" name="title" class="form-control @error('title') is-invalid @enderror" maxlength="120" required value="{{ old('title') }}">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label" for="body">Text</label>
                        <textarea id="body" name="body" class="form-control @error('body') is-invalid @enderror" rows="5" maxlength="2000" required>{{ old('body') }}</textarea>
                        @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label" for="url">A tap opens <span class="text-secondary fw-normal">(optional)</span></label>
                        <input id="url" name="url" class="form-control @error('url') is-invalid @enderror" maxlength="200" placeholder="/discover" value="{{ old('url') }}">
                        @error('url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <div class="form-label">Who</div>
                        @foreach (\App\Domain\Notices\Announcement::AUDIENCES as $value => $label)
                            <label class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="audience" value="{{ $value }}" @checked(old('audience', 'all') === $value)>
                                <span class="form-check-label">{{ $label }} <span class="text-secondary">({{ $people[$value] }})</span></span>
                            </label>
                        @endforeach
                    </div>
                    <div>
                        <div class="form-label">How</div>
                        @foreach (['as_update' => 'In the Inbox, under Updates', 'as_push' => 'Push notification', 'as_email' => 'Email'] as $name => $label)
                            <label class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="{{ $name }}" value="1" @checked(old('title') !== null ? old($name) : $name === 'as_update')>
                                <span class="form-check-label">{{ $label }}</span>
                            </label>
                        @endforeach
                        @error('ways')<div class="text-danger small">{{ $message }}</div>@enderror
                        <p class="form-hint mb-0">Members can switch off “News” by push or email in App settings. The update in the Inbox reaches everyone.</p>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between flex-wrap gap-2">
                    <button class="btn btn-outline-secondary" type="submit" name="test" value="1">Email it to me first</button>
                    <button class="btn btn-primary" type="submit" onclick="return confirm('Send this to '+document.querySelector('input[name=audience]:checked').parentElement.innerText.trim()+' now?')"><i class="ti ti-send"></i> Send</button>
                </div>
            </form>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Sent before</h3></div>
                <div class="list-group list-group-flush">
                    @forelse ($sent as $a)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-2">
                                <strong>{{ $a->title }}</strong>
                                <span class="badge {{ ['Sent' => 'bg-green-lt', 'Stopped' => 'bg-red-lt', 'Being sent' => 'bg-blue-lt'][$a->state()] }}">{{ $a->state() }}</span>
                            </div>
                            <div class="text-secondary" style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($a->body, 200) }}</div>
                            <div class="text-secondary small mt-1">
                                {{ \App\Domain\Notices\Announcement::AUDIENCES[$a->audience] }}, {{ $a->recipients }} {{ $a->recipients === 1 ? 'person' : 'people' }} · {{ implode(', ', array_keys(array_filter(['Inbox' => $a->as_update, 'push' => $a->as_push, 'email' => $a->as_email]))) }}
                                · @include('admin.partials.when', ['at' => $a->created_at]) @if ($a->author) · {{ $a->author->name }} @endif
                            </div>
                            @if ($a->state() === 'Being sent')
                                <form method="POST" action="{{ route('admin.announcements.stop', $a) }}" class="mt-2">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Stop</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">Nothing yet.</div>
                    @endforelse
                </div>
                @if ($sent->hasPages())<div class="card-footer">{{ $sent->links('pagination::bootstrap-5') }}</div>@endif
            </div>
        </div>
    </div>

@endsection
