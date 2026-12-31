{{-- A member's handles, all of them counted by the crawler. --}}
<div class="card">
    <div class="card-head">
        <h2 class="card-title">Social media profiles</h2>
        <form method="POST" action="{{ route('admin.users.crawl', $editedUser) }}" class="ms-auto">@csrf<button class="btn btn--sm btn--ghost" type="submit"><i class="ti ti-refresh" aria-hidden="true"></i>Count now</button></form>
    </div>
    @if ($counted = \App\Http\Controllers\Admin\UserController::counted('user:'.$editedUser->id))<p class="muted small">{{ $counted }}</p>@endif
    <form method="POST" action="{{ route('admin.users.socials.update', $editedUser) }}">
        @csrf
        <div data-rows="{{ count($socials) }}">
            @foreach ($socials as $index => $social)
<div class="row form mb-2" data-row>
    <div class="c3"><select name="socials[{{ $index }}][platform]" class="select" aria-label="Platform">@foreach (\App\Models\InfluencerSocial::PLATFORM_LABELS as $platform => $name)<option value="{{ $platform }}" @selected($social['platform'] === $platform)>{{ $name }}</option>@endforeach</select></div>
    <div class="c5"><div class="input-group"><span class="addon">@</span><input type="text" name="socials[{{ $index }}][username]" class="input" value="{{ $social['username'] }}" placeholder="username" aria-label="Username"></div></div>
    <div class="c4 flex between"><span class="small muted">{{ $social['following_count'] === null ? 'Not counted yet' : number_format($social['following_count']).' followers' }}@if ($social instanceof \App\Models\InfluencerSocial)<br>{{ $social->crawlStatus() }}@endif</span><button type="button" class="btn btn--sm btn--ghost btn--icon" data-remove-row aria-label="Remove"><i class="ti ti-trash" aria-hidden="true"></i></button></div>
</div>
            @endforeach
        </div>
        <template>
<div class="row form mb-2" data-row>
    <div class="c3"><select name="socials[__][platform]" class="select" aria-label="Platform">@foreach (\App\Models\InfluencerSocial::PLATFORM_LABELS as $platform => $name)<option value="{{ $platform }}" >{{ $name }}</option>@endforeach</select></div>
    <div class="c5"><div class="input-group"><span class="addon">@</span><input type="text" name="socials[__][username]" class="input" value="" placeholder="username" aria-label="Username"></div></div>
    <div class="c4 flex between"><span class="small muted">Counted after saving</span><button type="button" class="btn btn--sm btn--ghost btn--icon" data-remove-row aria-label="Remove"><i class="ti ti-trash" aria-hidden="true"></i></button></div>
</div>
        </template>
        <div class="card-foot"><button type="button" class="btn btn--ghost" data-add-row><i class="ti ti-plus" aria-hidden="true"></i>Add a platform</button><button type="submit" class="btn btn--primary ms-auto">Save</button></div>
    </form>
</div>
