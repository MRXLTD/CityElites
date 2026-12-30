{{-- A member's handles, all of them counted by the crawler. --}}
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Social media profiles</h3>
        <form method="POST" action="{{ route('admin.users.crawl', $editedUser) }}" class="card-actions">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Count now</button></form>
    </div>
    <form method="POST" action="{{ route('admin.users.socials.update', $editedUser) }}">
        @csrf
        <div class="card-body">
            <div id="socials-rows" data-counted="1">
                @foreach ($socials as $index => $social)
                    <div class="row g-2 mb-2 social-row">
                        <div class="col-md-3">
                            <select name="socials[{{ $index }}][platform]" class="form-select">
                                @foreach (array_keys(\App\Models\InfluencerSocial::PLATFORM_LABELS) as $platform)
                                    <option value="{{ $platform }}" {{ $social['platform'] === $platform ? 'selected' : '' }}>{{ \App\Models\InfluencerSocial::PLATFORM_LABELS[$platform] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="input-icon">
                                <input type="text" name="socials[{{ $index }}][username]" class="form-control" value="{{ $social['username'] }}" placeholder="username">
                                <span class="input-icon-addon"><i class="ti ti-at"></i></span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-control-plaintext" title="Crawled, not editable">{{ $social['following_count'] === null ? 'Not counted yet' : number_format($social['following_count']).' followers' }}</div>
                        </div>
                        <div class="col-md-2">
                            <button type="button" class="btn btn-outline-danger remove-row"><i class="ti ti-trash"></i></button>
                        </div>
                        @if ($social instanceof \App\Models\InfluencerSocial)<div class="col-12 small text-secondary">{{ $social->crawlStatus() }}.</div>@endif
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm mt-2" id="add-social-row">
                <i class="ti ti-plus me-1"></i> Add Platform
            </button>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
</div>
