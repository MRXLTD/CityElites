{{-- Every page of the server's own that says something went wrong (user decision 2026-12-30), in the
     look of the pages that stand alone: black, in the middle, its words on the left. It asks nothing
     of the database, the session or the web app's build: any of them may be what is broken. --}}
@php
    $app = (string) config('app.name');
    // As everywhere: split at its last space or capital, the second half in the accent.
    preg_match('/^(.*[\s]|.+(?=\p{Lu}))(.+)$/u', $app, $name);
    $admin = request()->is('admin', 'admin/*');
    $home = $admin ? '/admin' : '/';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#000000">
@isset($refresh)<meta http-equiv="refresh" content="{{ $refresh }}">@endisset
<title>{{ $title }} · {{ $app }}</title>
<link rel="icon" href="/favicon.ico">
<style>
@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;font-display:swap;src:url('/mail-font.woff2') format('woff2')}
@font-face{font-family:Inter;font-weight:100 900;font-display:swap;src:url('/gfx/fonts/inter-latin-ext.woff2') format('woff2');unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1E00-1E9F,U+20A0-20AB,U+20AD-20C0}
@font-face{font-family:Inter;font-weight:100 900;font-display:swap;src:url('/gfx/fonts/inter-latin.woff2') format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212}
*{box-sizing:border-box;margin:0}
html{background:#000;color:#fff;-webkit-text-size-adjust:100%}
body{min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;padding:32px 24px;font:400 17px/1.55 Inter,system-ui,-apple-system,'Segoe UI',sans-serif;background:radial-gradient(70% 38% at 80% 0%,rgba(255,255,255,.08),transparent 70%),radial-gradient(85% 42% at 0% 100%,rgba(231,244,0,.06),transparent 70%),#000;-webkit-font-smoothing:antialiased}
a{color:inherit;text-decoration:none}
a:focus-visible{outline:2px solid #e7f400;outline-offset:4px}
.name{display:inline-flex;align-items:baseline;gap:6px;align-self:flex-start;font:800 22px/1 'Plus Jakarta Sans',system-ui,sans-serif;letter-spacing:-.02em;text-transform:uppercase;border-radius:6px}
.name svg{height:.745em;width:auto;fill:#e7f400}.name svg .bar{fill:#fff}.name b{font-weight:800;color:#e7f400}
main{flex:1;display:flex;flex-direction:column;justify-content:center;width:100%;max-width:448px;margin:0 auto;padding:48px 0}
.code{font:500 12px/1 'Plus Jakarta Sans',system-ui,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#e7f400}
h1{margin-top:16px;font:700 44px/1.08 'Plus Jakarta Sans',system-ui,sans-serif;letter-spacing:-.01em;text-wrap:balance}
main p{margin-top:16px;color:#a8a8a8}
.go{display:flex;flex-wrap:wrap;gap:12px;margin-top:32px}
.go a{display:inline-flex;align-items:center;justify-content:center;min-height:50px;padding:0 28px;border-radius:99px;background:#e7f400;color:#000;font:500 16px/1 'Plus Jakarta Sans',system-ui,sans-serif}
.go a+a{background:rgba(255,255,255,.1);color:#fff}
@media (max-width:480px){h1{font-size:36px}.go a{flex:1 1 auto}}
</style>
</head>
<body>
<a class="name" href="{{ $home }}" aria-label="{{ $app }}"><svg viewBox="0 0 653 436" aria-hidden="true"><path d="M326.5 0L467 196L653 73L574.5 354L78.5 354L0 73L186 196Z M326.5 93L200.5 268L87 192L121.5 302L531.5 302L566 192L452.5 268Z"/><path class="bar" d="M82.5 390L570.5 390L570.5 436L82.5 436Z"/></svg><span>{{ $name[1] ?? $app }}@isset($name[2])<b>{{ $name[2] }}</b>@endisset</span></a>
<main>
    <span class="code">{{ $eyebrow }}</span>
    <h1>{{ $title }}</h1>
    <p>{{ $body }}</p>
    <div class="go">
        @isset($again)
            {{-- Only what was asked for can be asked for again: a form that was sent goes back to its page. --}}
            <a href="{{ request()->isMethod('GET') ? request()->fullUrl() : url()->previous($home) }}">Try again</a>
        @endisset
        <a href="{{ $home }}">{{ $admin ? 'To the dashboard' : 'To the home page' }}</a>
    </div>
</main>
</body>
</html>
