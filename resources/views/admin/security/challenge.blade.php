@extends('admin.layouts.admin', ['bare' => true])

@section('title', 'One more step')
@section('page_title', 'One more step')

@section('content')

    <div class="card" style="max-width: 420px;">
        <form method="POST" action="{{ route('admin.two-factor.verify') }}" class="card-body d-flex flex-column gap-2">
            @csrf
            <label class="form-label mb-0" for="code">Code from your authenticator app, or a recovery code</label>
            <input id="code" name="code" class="form-control" autocomplete="one-time-code" autofocus required>
            <button class="btn btn-primary" type="submit">Continue</button>
        </form>
    </div>

@endsection
