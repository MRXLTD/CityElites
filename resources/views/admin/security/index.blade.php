@extends('admin.layouts.admin')

@section('title', 'Your account')
@section('page_title', 'Your account')

@section('content')

    <div class="row">
        <div class="l7">
            @if ($codes)
                <div class="card">
                    <div class="card-head"><h2 class="card-title">Recovery codes</h2></div>
                    <div class="card-body">
                        <p>Keep these somewhere safe. Each lets you in once if you lose your phone. They are shown only now.</p>
                        <pre>{{ implode("\n", $codes) }}</pre>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Two-factor sign-in</h2>
                    <div class="ms-auto"><span class="badge {{ $admin->hasTwoFactor() ? 'success' : '' }}">{{ $admin->hasTwoFactor() ? 'On' : 'Off' }}</span></div>
                </div>
                <div class="card-body vstack">
                    @if ($admin->hasTwoFactor())
                        <p>On since @include('admin.partials.when', ['at' => $admin->two_factor_confirmed_at]). {{ count($admin->two_factor_recovery_codes ?? []) }} recovery codes left.</p>
                        <form method="POST" action="{{ route('admin.security.codes') }}" class="vstack">
                            @csrf
                            <label class="field-label" for="codes-password">New recovery codes</label>
                            <input id="codes-password" type="password" name="password" class="input" placeholder="Your password" autocomplete="current-password" required>
                            <button class="btn btn--ghost" type="submit">Make new codes</button>
                        </form>
                        <form method="POST" action="{{ route('admin.security.disable') }}" class="vstack">
                            @csrf
                            <label class="field-label" for="off-password">Turn it off</label>
                            <input id="off-password" type="password" name="password" class="input" placeholder="Your password" autocomplete="current-password" required>
                            <button class="btn btn--outline-danger" type="submit">Turn off</button>
                        </form>
                    @elseif ($secret)
                        <div>
                            <p>Scan this with an authenticator app, then type the six digits it shows.</p>
                            <div class="mb-3" style="background: #fff; padding: 12px; border-radius: 12px; width: fit-content" role="img" aria-label="QR code for your authenticator app">{!! $qr !!}</div>
                            <p class="muted">Cannot scan? Enter this key: <code>{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>
                        </div>
                        <form method="POST" action="{{ route('admin.security.confirm') }}" class="vstack">
                            @csrf
                            <label class="field-label" for="code">Code</label>
                            <input id="code" name="code" class="input" inputmode="numeric" autocomplete="one-time-code" required>
                            <button class="btn btn--primary" type="submit">Turn on</button>
                        </form>
                    @else
                        <p>After your password, signing in also asks for a code from an authenticator app on your phone. Worth it: this panel holds every secret of the site.</p>
                        <form method="POST" action="{{ route('admin.security.enable') }}">@csrf<button class="btn btn--primary" type="submit">Set up</button></form>
                    @endif
                </div>
            </div>

            <div class="card" id="emails">
                <div class="card-head"><h2 class="card-title">Emails to you</h2></div>
                <div class="card-body">
                    <p>Sent to <strong>{{ $admin->email }}</strong>, one for each new thing, with a link to it in the admin.</p>
                    <form method="POST" action="{{ route('admin.security.emails') }}" class="vstack">
                        @csrf
                        @foreach ($emails as $row)
                            <label class="check">
                                <input type="checkbox" class="tick" name="on[]" value="{{ $row['kind'] }}" @checked($row['on'])>
                                <span>{{ $row['label'] }}</span>
                            </label>
                        @endforeach
                        <button class="btn btn--primary mt-2" type="submit">Save</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="l5">
            <div class="card">
                <div class="card-head"><h2 class="card-title">Email</h2></div>
                <div class="card-body vstack">
                    <p>You sign in with <strong>{{ $admin->email }}</strong>.</p>
                    @if ($admin->pending_email)
                        <form method="POST" action="{{ route('admin.security.email.confirm') }}" class="vstack">
                            @csrf
                            <label class="field-label" for="email-code">Code sent to {{ $admin->pending_email }}</label>
                            <input id="email-code" name="code" class="input @error('code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" required>
                            @error('code')<div class="field-error">{{ $message }}</div>@enderror
                            <button class="btn btn--primary" type="submit">Change email</button>
                        </form>
                        <form method="POST" action="{{ route('admin.security.email.cancel') }}">@csrf<button class="btn btn--link" type="submit">Cancel the change</button></form>
                    @else
                        <form method="POST" action="{{ route('admin.security.email') }}" class="vstack">
                            @csrf
                            <input type="hidden" name="current_email" value="{{ $admin->email }}">
                            <label class="field-label" for="new-email">New email</label>
                            <input id="new-email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') is-invalid @enderror" autocomplete="email" required>
                            @error('email')<div class="field-error">{{ $message }}</div>@enderror
                            <input type="password" name="current_password" class="input @error('current_password') is-invalid @enderror" placeholder="Your password" autocomplete="current-password" required>
                            @error('current_password')<div class="field-error">{{ $message }}</div>@enderror
                            <button class="btn btn--ghost" type="submit">Send a code to the new email</button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h2 class="card-title">Password</h2></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.security.password') }}" class="vstack">
                        @csrf
                        <input type="password" name="current_password" class="input @error('current_password', 'password') is-invalid @enderror" placeholder="Current password" autocomplete="current-password" required>
                        @error('current_password', 'password')<div class="field-error">{{ $message }}</div>@enderror
                        <input type="password" name="password" class="input @error('password', 'password') is-invalid @enderror" placeholder="New password (12 characters or more)" autocomplete="new-password" minlength="12" required>
                        @error('password', 'password')<div class="field-error">{{ $message }}</div>@enderror
                        <input type="password" name="password_confirmation" class="input" placeholder="New password again" autocomplete="new-password" required>
                        <button class="btn btn--ghost" type="submit">Change password</button>
                        <p class="muted small">Every other device you are signed in on is signed out.</p>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h2 class="card-title">Your role</h2></div>
                <div class="card-body"><strong>{{ \App\Support\AdminRoles::LABELS[$admin->adminRole()] }}</strong><p class="muted">{{ \App\Support\AdminRoles::HELP[$admin->adminRole()] }}</p></div>
            </div>
        </div>
    </div>

@endsection
