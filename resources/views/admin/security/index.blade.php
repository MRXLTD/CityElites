@extends('admin.layouts.admin')

@section('title', 'Your security')
@section('page_title', 'Your security')

@section('content')

    <div class="row">
        <div class="col-lg-7">
            @if ($codes)
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Recovery codes</h3></div>
                    <div class="card-body">
                        <p>Keep these somewhere safe. Each lets you in once if you lose your phone. They are shown only now.</p>
                        <pre class="mb-0">{{ implode("\n", $codes) }}</pre>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Two-factor sign-in</h3>
                    <div class="card-actions"><span class="badge bg-{{ $admin->hasTwoFactor() ? 'green' : 'secondary' }}-lt">{{ $admin->hasTwoFactor() ? 'On' : 'Off' }}</span></div>
                </div>
                <div class="card-body d-flex flex-column gap-4">
                    @if ($admin->hasTwoFactor())
                        <p class="mb-0">On since @include('admin.partials.when', ['at' => $admin->two_factor_confirmed_at]). {{ count($admin->two_factor_recovery_codes ?? []) }} recovery codes left.</p>
                        <form method="POST" action="{{ route('admin.security.codes') }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-label mb-0" for="codes-password">New recovery codes</label>
                            <input id="codes-password" type="password" name="password" class="form-control" placeholder="Your password" autocomplete="current-password" required>
                            <button class="btn btn-outline-primary" type="submit">Make new codes</button>
                        </form>
                        <form method="POST" action="{{ route('admin.security.disable') }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-label mb-0" for="off-password">Turn it off</label>
                            <input id="off-password" type="password" name="password" class="form-control" placeholder="Your password" autocomplete="current-password" required>
                            <button class="btn btn-outline-danger" type="submit">Turn off</button>
                        </form>
                    @elseif ($secret)
                        <div>
                            <p>Scan this with an authenticator app, then type the six digits it shows.</p>
                            <div class="mb-3 bg-white p-2 d-inline-block" role="img" aria-label="QR code for your authenticator app">{!! $qr !!}</div>
                            <p class="text-secondary">Cannot scan? Enter this key: <code>{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>
                        </div>
                        <form method="POST" action="{{ route('admin.security.confirm') }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-label mb-0" for="code">Code</label>
                            <input id="code" name="code" class="form-control" inputmode="numeric" autocomplete="one-time-code" required>
                            <button class="btn btn-primary" type="submit">Turn on</button>
                        </form>
                    @else
                        <p class="mb-0">After your password, signing in also asks for a code from an authenticator app on your phone. Worth it: this panel holds every secret of the site.</p>
                        <form method="POST" action="{{ route('admin.security.enable') }}">@csrf<button class="btn btn-primary" type="submit">Set up</button></form>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5 mt-3 mt-lg-0">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Your role</h3></div>
                <div class="card-body"><strong>{{ \App\Support\AdminRoles::LABELS[$admin->adminRole()] }}</strong><p class="text-secondary mb-0">{{ \App\Support\AdminRoles::HELP[$admin->adminRole()] }}</p></div>
            </div>
        </div>
    </div>

@endsection
