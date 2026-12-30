<!DOCTYPE html>
{{-- data-bs-theme="light" pins Tabler's own light CSS variables
     explicitly (this layout never opts into its dark variant on
     purpose — only the top navbar below is deliberately dark) and the
     color-scheme meta tag stops the BROWSER's own auto-dark-mode
     feature from algorithmically re-coloring the page: without either,
     a browser with that feature enabled was recoloring the whole
     unstyled page dark, not just the header this app actually styled
     that way. --}}
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" href="{{ asset('favicon.ico') }}?v=crown5" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon.svg') }}?v=crown5" type="image/svg+xml">
    <title>@yield('title', 'Admin') · {{ config('app.name') }} Admin</title>

    {{-- Tabler from our own server (public/vendor/tabler): nothing is loaded from elsewhere. --}}
    <link rel="stylesheet" href="{{ asset('vendor/tabler/css/tabler.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/tabler/icons/tabler-icons.min.css') }}">
</head>
<body>
    <div class="page">

        {{-- Tabler's horizontal (top menu bar) layout — two stacked bars:
             the brand/toggle/user-menu row, then the actual nav links
             row below it, collapsing together into the mobile menu.
             `navbar-dark` sets the text/link colors to white for use
             against a dark background, but Tabler's own `.navbar` has no
             background color of its own (it defaults to a light
             `--tblr-bg-surface`) — without an explicit dark background
             class here too, this was white text on a near-white
             background, unreadable. `bg-dark` supplies that background. --}}
        <header class="navbar navbar-expand-md navbar-dark bg-dark d-print-none">
            <div class="container-xl">
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#admin-navbar-menu">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <h1 class="navbar-brand pe-0 pe-md-3">
                    <a href="{{ route('admin.dashboard') }}">{{ config('app.name') }} Admin</a>
                </h1>

                <div class="navbar-nav flex-row d-none d-md-flex">
                    <div class="nav-item d-flex align-items-center me-3">
                        <a href="{{ route('admin.security.index') }}" class="text-white-50" title="Your security">{{ auth()->user()->name }}</a>
                    </div>
                    <div class="nav-item">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-light btn-sm">
                                <i class="ti ti-logout me-1"></i> Log Out
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <div class="navbar-expand-md">
            <div class="collapse navbar-collapse" id="admin-navbar-menu">
                <div class="navbar navbar-light">
                    <div class="container-xl">
                        @php
                            $pendingRequests = \App\Domain\Membership\MembershipRequest::query()->where('status', 'pending')->count();
                            $openErrors = \App\Domain\Ops\ErrorReport::query()->whereNull('resolved_at')->count();
                            $inbox = \App\Domain\SupportDesk\AdminInbox::waiting();
                            $nav = [
                                ['admin.dashboard', ['admin.dashboard'], 'dashboard', 'Dashboard', 0],
                                ['admin.statistics.index', ['admin.statistics.*'], 'chart-bar', 'Statistics', 0],
                                ['admin.membership.index', ['admin.membership.*'], 'user-check', 'Requests', $pendingRequests],
                                ['admin.users.index', ['admin.users.*'], 'users', 'Members', 0],
                                ['admin.invitations.index', ['admin.invitations.*'], 'sparkles', 'Invitations', 0],
                                ['admin.collaborations.index', ['admin.collaborations.*'], 'ticket', 'Bookings', 0],
                                ['admin.plans.index', ['admin.plans.*'], 'credit-card', 'Plans', 0],
                                ['admin.inbox.index', ['admin.inbox.*', 'admin.support.*', 'admin.contact.*'], 'inbox', 'Inbox', $inbox],
                                ['admin.reports.index', ['admin.reports.*'], 'flag', 'Reports', \App\Domain\Trust\Reports::openCount()],
                                ['admin.announcements.index', ['admin.announcements.*'], 'speakerphone', 'Announcements', 0],
                                ['admin.cancelled.index', ['admin.cancelled.*'], 'id-badge-off', 'Cancelled cards', 0],
                                ['admin.settings.index', ['admin.settings.*'], 'settings', 'Settings', 0],
                                ['admin.texts.index', ['admin.texts.*'], 'file-text', 'Texts', 0],
                                ['admin.health.index', ['admin.health.*'], 'heartbeat', 'Health', 0],
                                ['admin.errors.index', ['admin.errors.*'], 'bug', 'Errors', $openErrors],
                                ['admin.log.index', ['admin.log.*'], 'history', 'Log', 0],
                            ];
                            // Only what this admin's role opens.
                            $nav = array_filter($nav, fn ($row) => \App\Support\AdminRoles::allows(auth()->user(), $row[0]) && empty($bare));
                        @endphp
                        {{-- Wraps to a second line rather than making the page scroll sideways. --}}
                        <ul class="navbar-nav flex-wrap">
                            @foreach ($nav as [$route, $patterns, $icon, $title, $badge])
                                <li class="nav-item {{ request()->routeIs(...$patterns) ? 'active' : '' }}">
                                    <a class="nav-link" href="{{ route($route) }}">
                                        <span class="nav-link-icon"><i class="ti ti-{{ $icon }}"></i></span>
                                        <span class="nav-link-title">{{ $title }}</span>
                                        @if ($badge > 0)<span class="badge bg-red text-red-fg ms-2">{{ $badge }}</span>@endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>

                        {{-- Mirrors the top bar's own name/logout for
                             mobile, where the top bar's own copy is
                             hidden (d-none d-md-flex above) until this
                             collapsed menu is open instead. --}}
                        <div class="navbar-nav flex-row d-md-none">
                            <div class="nav-item d-flex align-items-center me-3">
                                <a href="{{ route('admin.security.index') }}" class="text-secondary">{{ auth()->user()->name }}</a>
                            </div>
                            <div class="nav-item">
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">
                                        <i class="ti ti-logout me-1"></i> Log Out
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="page-wrapper">
            <div class="page-header d-print-none">
                <div class="container-xl">
                    <div class="row align-items-center">
                        <div class="col">
                            <h2 class="page-title">@yield('page_title')</h2>
                        </div>
                    </div>
                </div>
            </div>

            <div class="page-body">
                <div class="container-xl">

                    @if (session('admin_success'))
                        <div class="alert alert-success alert-dismissible" role="alert">
                            {{ session('admin_success') }}
                            <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
                        </div>
                    @endif

                    @if (session('admin_error'))
                        <div class="alert alert-danger alert-dismissible" role="alert">
                            {{ session('admin_error') }}
                            <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="alert alert-danger alert-dismissible" role="alert">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
                        </div>
                    @endif

                    @yield('content')

                </div>
            </div>

            {{-- The same version as the iPhone app and the website (VERSION, CHANGELOG.md). --}}
            <footer class="footer footer-transparent d-print-none py-3">
                <div class="container-xl text-secondary">Version {{ config('app.version') }}</div>
            </footer>
        </div>
    </div>

    <script src="{{ asset('vendor/tabler/js/tabler.min.js') }}"></script>
    <script>
        // Times are stored in UTC: show them in the admin's own time zone, and send that zone with forms that take a time.
        (function () {
            var fmt = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
            var dayFmt = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric' });
            document.querySelectorAll('[data-local][datetime]').forEach(function (el) {
                var d = new Date(el.getAttribute('datetime'));
                if (!isNaN(d)) el.textContent = (el.hasAttribute('data-day') ? dayFmt : fmt).format(d).replace(',', '').replace(/\//g, '.');
            });
            // A date field is typed as dd.mm.yyyy, whatever the computer's own way; the browser's field stays behind it, for its calendar.
            document.querySelectorAll('input[type="date"]').forEach(function (iso) {
                var typed = document.createElement('input'), group = document.createElement('div'), open = document.createElement('button');
                var shown = function (v) { return v ? v.split('-').reverse().join('.') : ''; };
                var read = function (v) {
                    var m = /^(\d{1,2})\D(\d{1,2})\D(\d{4})$/.exec(v.trim()); if (!m) return '';
                    var day = m[3] + '-' + m[2].padStart(2, '0') + '-' + m[1].padStart(2, '0'), d = new Date(day + 'T00:00:00Z');
                    return !isNaN(d) && d.toISOString().slice(0, 10) === day ? day : '';
                };
                typed.type = 'text'; typed.inputMode = 'numeric'; typed.placeholder = 'dd.mm.yyyy'; typed.className = iso.className; typed.required = iso.required;
                typed.id = iso.id; iso.removeAttribute('id'); typed.value = shown(iso.value);
                open.type = 'button'; open.className = 'btn btn-icon'; open.setAttribute('aria-label', 'Open the calendar'); open.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 5h14v15H5zM5 10h14M8 3v4M16 3v4"/></svg>';
                group.className = 'input-group position-relative'; iso.parentNode.insertBefore(group, iso); group.append(typed, open, iso);
                iso.required = false; iso.tabIndex = -1; iso.setAttribute('aria-hidden', 'true'); iso.className = 'position-absolute bottom-0 end-0 opacity-0 pe-none'; iso.style.width = '1px';
                typed.addEventListener('input', function () { iso.value = read(typed.value); typed.setCustomValidity(typed.value && !iso.value ? 'Please enter a date as dd.mm.yyyy.' : ''); });
                iso.addEventListener('change', function () { typed.value = shown(iso.value); typed.setCustomValidity(''); });
                // A click anywhere in the field opens the calendar, so nobody has to type.
                [open, typed].forEach(function (el) { el.addEventListener('click', function () { try { iso.showPicker(); } catch (e) { typed.focus(); } }); });
            });
            document.querySelectorAll('input[type="time"]').forEach(function (el) { el.addEventListener('click', function () { try { el.showPicker(); } catch (e) { /* It is typed there. */ } }); });
            var zone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
            document.querySelectorAll('[data-local-time-form] input[name="tz"]').forEach(function (el) { el.value = zone; });
        })();
    </script>
    <script src="{{ asset_v('gfx/scripts/admin-photo-framer.js') }}"></script>
    <script src="{{ asset_v('gfx/scripts/admin-counts.js') }}"></script>
    @stack('scripts')
</body>
</html>
