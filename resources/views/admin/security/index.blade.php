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

            <div class="card mt-3" id="emails">
                <div class="card-header"><h3 class="card-title">Emails to you</h3></div>
                <div class="card-body">
                    <p>Sent to <strong>{{ $admin->email }}</strong>, one for each new thing, with a link to it in the admin.</p>
                    <form method="POST" action="{{ route('admin.security.emails') }}" class="d-flex flex-column gap-2">
                        @csrf
                        @foreach ($emails as $row)
                            <label class="form-check form-switch mb-0">
                                <input type="checkbox" class="form-check-input" name="on[]" value="{{ $row['kind'] }}" @checked($row['on'])>
                                <span class="form-check-label">{{ $row['label'] }}</span>
                            </label>
                        @endforeach
                        <button class="btn btn-primary align-self-start mt-2" type="submit">Save</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5 mt-3 mt-lg-0">
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Email</h3></div>
                <div class="card-body d-flex flex-column gap-3">
                    <p class="mb-0">You sign in with <strong>{{ $admin->email }}</strong>.</p>
                    @if ($admin->pending_email)
                        <form method="POST" action="{{ route('admin.security.email.confirm') }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-label mb-0" for="email-code">Code sent to {{ $admin->pending_email }}</label>
                            <input id="email-code" name="code" class="form-control @error('code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" required>
                            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            <button class="btn btn-primary" type="submit">Change email</button>
                        </form>
                        <form method="POST" action="{{ route('admin.security.email.cancel') }}">@csrf<button class="btn btn-link px-0" type="submit">Cancel the change</button></form>
                    @else
                        <form method="POST" action="{{ route('admin.security.email') }}" class="d-flex flex-column gap-2">
                            @csrf
                            <input type="hidden" name="current_email" value="{{ $admin->email }}">
                            <label class="form-label mb-0" for="new-email">New email</label>
                            <input id="new-email" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" autocomplete="email" required>
                            @error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            <input type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" placeholder="Your password" autocomplete="current-password" required>
                            @error('current_password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            <button class="btn btn-outline-primary" type="submit">Send a code to the new email</button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Password</h3></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.security.password') }}" class="d-flex flex-column gap-2">
                        @csrf
                        <input type="password" name="current_password" class="form-control @error('current_password', 'password') is-invalid @enderror" placeholder="Current password" autocomplete="current-password" required>
                        @error('current_password', 'password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <input type="password" name="password" class="form-control @error('password', 'password') is-invalid @enderror" placeholder="New password (12 characters or more)" autocomplete="new-password" minlength="12" required>
                        @error('password', 'password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <input type="password" name="password_confirmation" class="form-control" placeholder="New password again" autocomplete="new-password" required>
                        <button class="btn btn-outline-primary" type="submit">Change password</button>
                        <p class="text-secondary small mb-0">Every other device you are signed in on is signed out.</p>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h3 class="card-title">Your role</h3></div>
                <div class="card-body"><strong>{{ \App\Support\AdminRoles::LABELS[$admin->adminRole()] }}</strong><p class="text-secondary mb-0">{{ \App\Support\AdminRoles::HELP[$admin->adminRole()] }}</p></div>
            </div>
        </div>
    </div>

@endsection
