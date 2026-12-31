<!DOCTYPE html>
@php
    $app = (string) config('app.name');
    preg_match('/^(.*[\s]|.+(?=\p{Lu}))(.+)$/u', $app, $name);
    $sent = session('code_sent');
@endphp
<html lang="en" data-theme="dark" data-mode="dark" data-density="compact">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=crown5" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon.svg') }}?v=crown5" type="image/svg+xml">
    <title>Log in · {{ $app }} Admin</title>
    <link rel="stylesheet" href="{{ asset_v('vendor/adminator/adminator.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/tabler/icons/tabler-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset_v('gfx/admin/admin.css') }}">
</head>
<body class="admin-door">
<main>
    <div class="brand">
        <svg viewBox="0 0 653 436" aria-hidden="true"><path fill="var(--primary)" d="M326.5 0L467 196L653 73L574.5 354L78.5 354L0 73L186 196Z M326.5 93L200.5 268L87 192L121.5 302L531.5 302L566 192L452.5 268Z"/><path fill="currentColor" d="M82.5 390L570.5 390L570.5 436L82.5 436Z"/></svg>
        <span class="brand-text"><span class="brand-name">{{ $name[1] ?? $app }}@isset($name[2])<b>{{ $name[2] }}</b>@endisset</span><span class="brand-tag eyebrow">Admin</span></span>
    </div>

    <div class="card">
        @if ($sent)
            <form method="POST" action="{{ route('admin.login.verify') }}" class="vstack">
                @csrf
                <input type="hidden" name="email" value="{{ $sent }}">
                <p style="margin: 0">If {{ $sent }} belongs to an admin, a code is on its way. It works for {{ \App\Domain\Identity\LoginCodes::MINUTES }} minutes.</p>
                <div class="field">
                    <label class="field-label" for="code">Code</label>
                    <input id="code" name="code" class="input @error('code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required autofocus>
                    @error('code')<div class="field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn--primary" type="submit">Log in</button>
            </form>
            <a class="btn btn--link" href="{{ route('admin.dashboard') }}">Use your password</a>
        @else
            <form method="POST" action="{{ route('admin.login') }}" class="vstack">
                @csrf
                <div class="field">
                    <label class="field-label" for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') is-invalid @enderror" autocomplete="username" maxlength="255" required autofocus>
                    @error('email')<div class="field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label class="field-label" for="password">Password</label>
                    <input id="password" type="password" name="password" class="input @error('password') is-invalid @enderror" autocomplete="current-password" maxlength="255" required>
                    @error('password')<div class="field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn--primary" type="submit">Log in</button>
                <button class="btn btn--link" type="submit" formaction="{{ route('admin.login.code') }}" formnovalidate>Email me a code instead</button>
            </form>
        @endif
    </div>
    <a class="muted small" href="{{ url('/') }}">To the website</a>
</main>
</body>
</html>
