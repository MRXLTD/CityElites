<!DOCTYPE html>
@php
    $me = auth()->user();
    $mode = in_array($me->theme_mode, ['dark', 'light', 'auto'], true) ? $me->theme_mode : 'dark';
    // Before the second sign-in step there is nothing to choose from yet.
    $menu = empty($bare) ? \App\Support\AdminMenu::for($me, request()) : [];
    $here = collect($menu)->flatten(1)->firstWhere('active', true);
    $tab = $here ? collect($here['tabs'])->firstWhere('active', true) : null;
    $waiting = empty($bare) ? \App\Support\AdminMenu::waiting(\App\Support\AdminMenu::counts($me)) : [];
    $app = (string) config('app.name');
    preg_match('/^(.*[\s]|.+(?=\p{Lu}))(.+)$/u', $app, $name);
    $title = trim($__env->yieldContent('page_title')) ?: trim($__env->yieldContent('title'));
    $plain = trim($__env->yieldContent('title')) ?: strip_tags($title);
    $closed = \App\Domain\Site\Maintenance::isOn();
@endphp
<html lang="en" data-theme="{{ $mode === 'light' ? 'light' : 'dark' }}" data-mode="{{ $mode }}" data-sidebar="classic" data-density="compact">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($mode === 'auto')<script>document.documentElement.dataset.theme = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'</script>@endif
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=crown5" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon.svg') }}?v=crown5" type="image/svg+xml">
    <title>@yield('title', 'Admin') · {{ $app }} Admin</title>
    {{-- Adminator, with our colours, type and density over it. Nothing is loaded from elsewhere. --}}
    <link rel="stylesheet" href="{{ asset_v('vendor/adminator/adminator.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/tabler/icons/tabler-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset_v('gfx/admin/admin.css') }}">
</head>
<body>
<div class="{{ empty($bare) ? 'shell' : '' }}">
    @if (empty($bare))
        <aside class="d-sidebar" aria-label="Menu">
            <a class="brand" href="{{ route('admin.dashboard') }}" aria-label="{{ $app }} Admin">
                <svg viewBox="0 0 653 436" aria-hidden="true"><path fill="var(--primary)" d="M326.5 0L467 196L653 73L574.5 354L78.5 354L0 73L186 196Z M326.5 93L200.5 268L87 192L121.5 302L531.5 302L566 192L452.5 268Z"/><path fill="currentColor" d="M82.5 390L570.5 390L570.5 436L82.5 436Z"/></svg>
                <span class="brand-text"><span class="brand-name">{{ $name[1] ?? $app }}@isset($name[2])<b>{{ $name[2] }}</b>@endisset</span><span class="brand-tag eyebrow">Admin</span></span>
            </a>
            @foreach ($menu as $heading => $entries)
                <nav class="nav-section" aria-label="{{ $heading }}">
                    <span class="nav-label">{{ $heading }}</span>
                    @foreach ($entries as $e)
                        <a class="nav-link {{ $e['active'] ? 'is-active' : '' }}" href="{{ $e['url'] }}" title="{{ $e['title'] }}" @if ($e['active']) aria-current="page" @endif><i class="ti ti-{{ $e['icon'] }}" aria-hidden="true"></i><span>{{ $e['title'] }}</span>@if ($e['count'])<span class="nav-badge">{{ $e['count'] }}</span>@endif</a>
                    @endforeach
                </nav>
            @endforeach
            <div class="sidebar-footer">
                <a class="workspace" href="{{ route('admin.security.index') }}" title="Your account">
                    <span class="face">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</span>
                    <span class="workspace-text"><span class="workspace-name" style="display:block">{{ $me->name }}</span><span class="workspace-role">{{ \App\Support\AdminRoles::LABELS[$me->adminRole()] }}</span></span>
                </a>
            </div>
        </aside>
        <div class="drawer-backdrop"></div>
    @endif

    <div class="main">
        <header class="d-topbar">
            <div class="crumbs">
                @if (empty($bare))<button type="button" class="hamburger" data-drawer aria-label="Menu"><i class="ti ti-menu-2" style="font-size:20px"></i></button>@endif
                @if ($here && $here['title'] !== $title)<a href="{{ $here['url'] }}"><span>{{ $here['title'] }}</span></a><span class="sep">/</span>@elseif (! $here && empty($bare))<a href="{{ route('admin.dashboard') }}"><span>Admin</span></a><span class="sep">/</span>@endif
                <span class="current">{!! str_contains($title, '<') ? $plain : $title !!}</span>
            </div>
            <div class="topbar-actions">
                @if (empty($bare))
                    <button type="button" class="cmd" data-palette aria-label="Search"><i class="ti ti-search" aria-hidden="true"></i><span>Search</span><kbd class="kbd">Ctrl K</kbd></button>
                    <div class="dd-wrap">
                        <button type="button" class="icon-btn" data-menu aria-expanded="false" aria-label="What waits for you"><i class="ti ti-bell" aria-hidden="true"></i>@if ($waiting)<span class="count">{{ array_sum(array_column($waiting, 'n')) }}</span>@endif</button>
                        <div class="dd-menu" style="min-width: 280px">
                            <div class="dd-head">Waiting for you</div>
                            @forelse ($waiting as $w)
                                <a class="dd-menu-item" href="{{ $w['url'] }}"><i class="ti ti-{{ $w['icon'] }}" aria-hidden="true"></i>{{ $w['n'] }} {{ $w['words'] }}</a>
                            @empty
                                <div class="empty">Nothing is waiting.</div>
                            @endforelse
                        </div>
                    </div>
                @endif
                <div class="dd-wrap">
                    <button type="button" class="avatar" data-menu aria-expanded="false" aria-label="Your account">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</button>
                    <div class="dd-menu dd-profile">
                        <div class="dd-profile-head"><div class="dd-profile-name">{{ $me->name }}</div><div class="dd-profile-email" style="font-family:inherit">{{ $me->email }}</div></div>
                        @if (empty($bare))
                            <a class="dd-menu-item" href="{{ route('admin.security.index') }}"><i class="ti ti-shield-lock" aria-hidden="true"></i>Your account</a>
                            <a class="dd-menu-item" href="{{ route('admin.log.index', ['admin' => $me->id]) }}"><i class="ti ti-history" aria-hidden="true"></i>What you did</a>
                            <div class="dd-divider"></div>
                            <form method="POST" action="{{ route('admin.security.appearance') }}" class="theme-row" aria-label="Appearance">
                                @csrf
                                @foreach (['dark' => 'Dark', 'light' => 'Light', 'auto' => 'Auto'] as $value => $words)<button name="mode" value="{{ $value }}" class="btn btn--sm {{ $mode === $value ? 'btn--primary' : 'btn--ghost' }}">{{ $words }}</button>@endforeach
                            </form>
                            <div class="dd-divider"></div>
                        @endif
                        <form method="POST" action="{{ route('admin.logout') }}">@csrf<button type="submit" class="dd-menu-item"><i class="ti ti-logout" aria-hidden="true"></i>Log out</button></form>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            <div class="hero">
                <div class="hero-text">
                    @hasSection('back')<a class="btn btn--link btn--sm mb-1" href="{{ trim($__env->yieldContent('back')) }}"><i class="ti ti-chevron-left" aria-hidden="true"></i>Back</a>@endif
                    <h1 class="hero-title">{!! $title !!}</h1>
                    @hasSection('page_sub')<div class="hero-sub">@yield('page_sub')</div>@endif
                </div>
                @hasSection('page_actions')<div class="hero-actions">@yield('page_actions')</div>@endif
            </div>

            @if ($closed && empty($bare))
                <div class="alert warning"><span class="ico"><i class="ti ti-barrier-block" aria-hidden="true"></i></span><div class="body"><span class="title">The club is closed.</span> Members and visitors see “We’ll be right back”.</div>@if (\App\Support\AdminRoles::allows($me, 'admin.settings.index'))<a class="btn btn--ghost btn--sm" href="{{ route('admin.settings.index') }}">Open again</a>@endif</div>
            @endif
            @if (session('admin_success'))
                <div class="alert success" role="status" data-flash><span class="ico"><i class="ti ti-check" aria-hidden="true"></i></span><div class="body">{{ session('admin_success') }}</div><button type="button" class="close" data-dismiss aria-label="Close"><i class="ti ti-x" aria-hidden="true"></i></button></div>
            @endif
            @if (session('admin_error') || $errors->any())
                <div class="alert danger" role="alert" data-flash><span class="ico"><i class="ti ti-alert-circle" aria-hidden="true"></i></span><div class="body">@if (session('admin_error'))<div>{{ session('admin_error') }}</div>@endif @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div><button type="button" class="close" data-dismiss aria-label="Close"><i class="ti ti-x" aria-hidden="true"></i></button></div>
            @endif

            {{-- The parts of one place in the menu; a page opened from one of them (a member, an error) has its own way back. --}}
            @if ($here && count($here['tabs']) > 1 && ! $__env->hasSection('back'))
                <nav class="tabs" aria-label="{{ $here['title'] }}">
                    @foreach ($here['tabs'] as $t)<a class="tab {{ $t['active'] ? 'is-active' : '' }}" href="{{ $t['url'] }}" @if ($t['active']) aria-current="page" @endif>{{ $t['title'] }}@if ($t['count'])<span class="badge count">{{ $t['count'] }}</span>@endif</a>@endforeach
                </nav>
            @endif

            @yield('content')
        </main>

        {{-- The same version as the iPhone app and the website (VERSION, CHANGELOG.md). --}}
        <footer class="d-footer"><span>Version {{ config('app.version') }}</span><a href="{{ config('app.url') }}" target="_blank" rel="noopener">{{ parse_url((string) config('app.url'), PHP_URL_HOST) }}</a></footer>
    </div>
</div>

@if (empty($bare))
    <div class="palette-backdrop" id="palette" data-search="{{ route('admin.search') }}">
        <div class="palette-modal" role="dialog" aria-modal="true" aria-label="Search">
            <div class="palette-input-row"><i class="ti ti-search palette-icon" aria-hidden="true"></i><input class="palette-input" type="text" placeholder="A member, invitation, booking, page or setting" aria-label="Search" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="palette-results"><button type="button" class="palette-esc">esc</button></div>
            <div class="palette-results" id="palette-results" role="listbox"></div>
            <p class="palette-empty" hidden>Nothing found.</p>
            <div class="palette-foot"><span><kbd>↑</kbd><kbd>↓</kbd>choose</span><span><kbd>↵</kbd>open</span></div>
        </div>
    </div>
    <script type="application/json" id="palette-pages">@json(\App\Http\Controllers\Admin\SearchController::pages($menu, $me))</script>
@endif

<script src="{{ asset_v('gfx/admin/admin.js') }}"></script>
<script src="{{ asset_v('gfx/admin/photo-framer.js') }}"></script>
<script src="{{ asset_v('gfx/admin/counts.js') }}"></script>
@stack('scripts')
</body>
</html>
