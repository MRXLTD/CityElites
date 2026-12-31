@extends('admin.layouts.admin')

@section('title', 'Settings')
@section('page_title', 'Settings')

@php $tabs = \App\Support\AppSettings::TABS + ['server' => ['title' => 'Server'], 'backups' => ['title' => 'Backups']]; @endphp

@section('content')

    <div class="tabs" role="tablist" data-tabs aria-label="Settings">
        @foreach ($tabs as $key => $tab)<button type="button" class="tab {{ $loop->first ? 'is-active' : '' }}" role="tab" data-tab="{{ $key }}" aria-controls="tab-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $tab['title'] }}</button>@endforeach
    </div>

    @foreach (\App\Support\AppSettings::TABS as $key => $tab)
        <div class="tab-panel {{ $loop->first ? 'is-active' : '' }}" id="tab-{{ $key }}" role="tabpanel">
            @if ($key === 'app')
                <form method="POST" action="{{ route('admin.settings.closed') }}" class="card" data-confirm="{{ $closedSince ? 'Open the club again?' : 'Close the club? Members and visitors see “We’ll be right back” until you open it again.' }}">
                    @csrf
                    <input type="hidden" name="closed" value="{{ $closedSince ? 0 : 1 }}">
                    <div class="flex between wrap">
                        <div class="grow" style="min-width: 220px">
                            <h2 class="card-title">{{ $closedSince ? 'The club is closed' : 'The club is open' }}</h2>
                            <div class="card-sub">@if ($closedSince)Since @include('admin.partials.when', ['at' => $closedSince]). Members and visitors see “We’ll be right back” on the website and in the app.@else Closing it shows “We’ll be right back” to members and visitors, on the website and in the app. Admins still get in, and nothing is lost.@endif</div>
                        </div>
                        <button class="btn {{ $closedSince ? 'btn--primary' : 'btn--outline-danger' }}">{{ $closedSince ? 'Open again' : 'Close the club' }}</button>
                    </div>
                </form>
            @endif
            <form method="POST" action="{{ route('admin.settings.update') }}" class="card">
                @csrf
                <div class="card-head"><div><h2 class="card-title">{{ $tab['title'] }}</h2><div class="card-sub">{{ $tab['about'] }}</div></div></div>
                @foreach ($tab['keys'] as $name)@include('admin.settings.setting', ['key' => $name])@endforeach
                <div class="card-foot end">
                    @if ($key === 'services')<a class="btn btn--ghost" href="{{ route('admin.plans.stripe') }}">Connect Stripe</a>@endif
                    @if ($key === 'email')<a class="btn btn--ghost" href="{{ route('admin.health.index') }}">Send a test</a>@endif
                    <button class="btn btn--primary">Save</button>
                </div>
            </form>
        </div>
    @endforeach

    <div class="tab-panel" id="tab-server" role="tabpanel">
        <div class="alert warning"><span class="ico"><i class="ti ti-alert-triangle" aria-hidden="true"></i></span><div class="body"><span class="title">This is the live <code>.env</code> file.</span> A wrong value here, of the database or <code>APP_KEY</code> above all, can break the site at once, this page included. The file is copied to <code>storage/app/env-backups</code> before every save.</div></div>
        <form method="POST" action="{{ route('admin.settings.update') }}" class="card" data-confirm="Save changes to the live .env file? A backup is written first, but a wrong value can break the site at once.">
            @csrf
            <div class="toolbar"><div class="input-icon"><span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span><input type="search" id="env-filter" class="input" placeholder="Find a key" aria-label="Find a key"></div></div>
            @foreach ($groups as $group)
                <section class="env-group">
                    <div class="eyebrow muted mt-3 mb-2">{{ $group['title'] }}</div>
                    @if ($group['description'])<p class="muted small mb-2">{{ $group['description'] }}</p>@endif
                    @foreach ($group['pairs'] as $pair)@include('admin.settings.setting', ['key' => $pair['key']])@endforeach
                </section>
            @endforeach
            <div class="card-foot end"><button class="btn btn--primary">Save</button></div>
        </form>
    </div>

    <div class="tab-panel" id="tab-backups" role="tabpanel">
        <div class="card">
            <div class="card-head"><div><h2 class="card-title">Backups</h2><div class="card-sub">The settings as they were before each save{{ $backupCount > count($backups) ? '. The newest '.count($backups).' of '.$backupCount : '' }}.</div></div></div>
            <div class="table-scroll">
                <table class="table">
                    <tbody>
                        @forelse ($backups as $backup)
                            <tr>
                                <td class="nowrap">@include('admin.partials.when', ['at' => $backup['created_at']])</td>
                                <td class="muted"><code>{{ $backup['name'] }}</code></td>
                                <td class="fit"><form method="POST" action="{{ route('admin.settings.restore') }}" data-confirm="Put these settings back? The present ones are copied first.">@csrf<input type="hidden" name="backup" value="{{ $backup['name'] }}"><button class="btn btn--sm btn--ghost">Put back</button></form></td>
                            </tr>
                        @empty
                            <tr><td class="empty">No backup yet. One is written the first time you save.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
<script>
    document.getElementById('env-filter').addEventListener('input', (e) => {
        const wanted = e.target.value.trim().toLowerCase();
        document.querySelectorAll('.env-group').forEach((group) => {
            let any = false;
            group.querySelectorAll('.setting').forEach((s) => { s.hidden = !s.dataset.key.includes(wanted); any ||= !s.hidden; });
            group.hidden = !any;
        });
    });
</script>
@endpush
