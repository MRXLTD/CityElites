<div class="row">
    <div class="l7">
<div class="card">
            <div class="card-head">
                <h2 class="card-title">{{ $editedUser->account_type === 'influencer' ? 'Niches and languages' : 'Niches' }}</h2>
            </div>
            <form method="POST" action="{{ route('admin.users.content.update', $editedUser) }}">
                @csrf
                <div class="card-body">
                    <label class="field-label">Niches (up to {{ \App\Models\InfluencerProfile::MAX_NICHES }})</label>
                    <div class="checks mb-4">
                        @foreach ($niches as $niche)
                            <label class="check">
                                <input type="checkbox" name="niches[]" value="{{ $niche->id }}" class="tick"
                                       {{ in_array($niche->id, old('niches', $selectedNicheIds)) ? 'checked' : '' }}>
                                <span>{{ $niche->name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if ($editedUser->account_type === 'influencer')
                        @php $spoken = old('languages', \App\Domain\Identity\Languages::of($editedUser->influencerProfile)); @endphp
                        <div class="field-label">Languages (up to {{ \App\Domain\Identity\Languages::MAX }})</div>
                        <div style="columns: 9rem">
                            @foreach (\App\Domain\Identity\Languages::NAMES as $code => $name)
                                <label class="check mb-1">
                                    <input type="checkbox" class="tick" name="languages[]" value="{{ $code }}" @checked(in_array($code, $spoken, true))>
                                    <span>{{ $name }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="field-help">{{ $spoken === [] ? 'None chosen yet: they count for every language until then.' : 'Now: '.\App\Domain\Identity\Languages::words($editedUser->influencerProfile) }}</div>
                    @endif

                </div>
                <div class="card-foot end">
                    <button type="submit" class="btn btn--primary">Save</button>
                </div>
            </form>
        </div>
@if ($type === 'influencer')
<div class="card">
            <div class="card-head">
                <h2 class="card-title">City</h2>
            </div>
            <div class="table-scroll">
                <table class="table">
                    <tbody>
                        @forelse ($editedUser->influencerProfile?->locations->sortBy('sort_order') ?? [] as $location)
                            <tr>
                                <td>{{ $location->location?->name }}, {{ $location->location?->country }}</td>
                                <td class="fit">
                                    <form method="POST" action="{{ route('admin.users.influencer-locations.destroy', [$editedUser, $location]) }}"
                                          onsubmit="return confirm('Remove this location?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn--sm btn--outline-danger"><i class="ti ti-trash" aria-hidden="true"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="muted">No city yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-body ruled">
                <form method="POST" action="{{ route('admin.users.influencer-locations.store', $editedUser) }}" id="influencer-location-form">
                    @csrf
                    <div class="flex wrap">
    <div class="dd-wrap grow" data-city-search="{{ route('admin.locations.search') }}" style="min-width: 200px">
<div class="input-icon"><span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span><input type="text" class="input" placeholder="Search for a city" autocomplete="off" aria-label="City"></div>
<input type="hidden" name="location_id">
<div class="dd-menu"></div>
    </div>
    <button type="submit" class="btn" data-needs-city disabled>Change</button>
</div>
                </form>
            </div>
        </div>
    @include('admin.users.socials', ['socials' => $profile->socials ?? collect()])
@else
    @include('admin.users.socials', ['socials' => array_map(fn (array $s) => $s + ['following_count' => $s['followers']], \App\Domain\Social\FollowerSync::counts($editedUser->brandProfile->socials ?? []))])
@endif
    </div>
    <div class="l5">
@php
            $photos = $profile->photos();
            $written = \App\Domain\Identity\About::of($editedUser);
            $about = \App\Domain\Identity\About::shown($editedUser, $written);
        @endphp
        <div class="card">
            <div class="card-head">
                <h2 class="card-title">Photos</h2>
                <div class="ms-auto muted small">{{ $photos->count() }} of {{ \App\Domain\Identity\ProfilePhotos::MAX }}</div>
            </div>
            <div class="card-body">
                @forelse ($photos as $photo)
                    <div class="flex mb-3">
                        <a href="{{ $photo->largeUrl() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Photo {{ $loop->iteration }}"  class="thumb"></a>
                        <div class="grow">
                            @if ($loop->first)
                                <span class="badge primary">Main photo</span>
                            @else
                                <form method="POST" action="{{ route('admin.users.photos.main', [$editedUser, $photo]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn--sm btn--ghost">Make main photo</button>
                                </form>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('admin.users.photos.destroy', [$editedUser, $photo]) }}" onsubmit="return confirm('Remove this photo?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn--sm btn--outline-danger">Remove</button>
                        </form>
                    </div>
                @empty
                    <p class="muted">No photo yet.</p>
                @endforelse

                <form method="POST" action="{{ route('admin.users.avatar', $editedUser) }}" enctype="multipart/form-data">
                    @csrf
                    <input type="file" name="avatar" class="input mb-2" accept="image/*" data-frame="1200x1200" data-square aria-label="New photo" required>
                    <div class="flex">
                        <button type="submit" class="btn btn--ghost grow">{{ $photos->isEmpty() ? 'Upload' : 'Replace the main photo' }}</button>
                        @if ($photos->isNotEmpty() && $photos->count() < \App\Domain\Identity\ProfilePhotos::MAX)
                            <button type="submit" name="add" value="1" class="btn btn--ghost grow">Add</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
@if ($written->intro || $about)
            <div class="card">
                <div class="card-head"><h2 class="card-title">In their own words</h2></div>
                <div class="list">
                    @foreach (array_filter([
                        'intro' => $written->intro ? ['Intro line', [$written->intro]] : null,
                        'answers' => ! empty($about['answers']) ? ['Questions', array_map(fn ($a) => $a['question'].': '.$a['answer'], $about['answers'])] : null,
                        'details' => ! empty($about['details']) ? ['Good to know', array_map(fn ($d) => $d['label'].': '.$d['value'], $about['details'])] : null,
                        'hours' => ! empty($about['hours']) ? ['Opening hours', array_map(fn ($h) => $h['days'].': '.$h['time'], $about['hours'])] : null,
                        'links' => ! empty($about['links']) ? ['Links', array_map(fn ($l) => $l['name'].' ('.$l['url'].')', $about['links'])] : null,
                        'more' => ! empty($about['more']) ? ['Anything else', [$about['more']]] : null,
                    ]) as $part => [$title, $lines])
                        <div class="list-item flex">
                            <div class="grow">
                                <div class="muted small">{{ $title }}</div>
                                @foreach ($lines as $line)<div>{{ $line }}</div>@endforeach
                            </div>
                            <form method="POST" action="{{ route('admin.users.about.destroy', $editedUser) }}" onsubmit="return confirm('Remove this from the profile?');">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="part" value="{{ $part }}">
                                <button type="submit" class="btn btn--sm btn--outline-danger">Remove</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
