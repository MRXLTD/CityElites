@extends('admin.layouts.admin', ['bare' => true])

@section('title', 'One more step')
@section('page_title', 'One more step')

@section('content')

    <div class="card" style="max-width: 420px;">
        <form method="POST" action="{{ route('admin.two-factor.verify') }}" class="card-body vstack">
            @csrf
            <label class="field-label" for="code">Code from your authenticator app, or a recovery code</label>
            <input id="code" name="code" class="input" autocomplete="one-time-code" autofocus required>
            <button class="btn btn--primary" type="submit">Continue</button>
        </form>
    </div>

@endsection
