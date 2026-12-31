@extends('admin.layouts.admin')

@php
    $isSelf = $editedUser->id === auth()->id();
    $type = $editedUser->account_type;
    $profile = match ($type) { 'brand' => $editedUser->brandProfile, 'influencer' => $editedUser->influencerProfile, default => null };
    $tabs = array_filter([
        'account' => 'Account',
        'profile' => $profile ? 'Profile' : null,
        'card' => $type === 'influencer' ? 'Status and card' : null,
        'places' => $type === 'brand' ? 'Locations' : null,
        'team' => $editedUser->brandProfile || $worksFor->isNotEmpty() ? 'Team' : null,
        'plan' => $editedUser->brandProfile ? 'Plan' : null,
        'activity' => 'Notifications',
    ]);
@endphp

@section('title', $editedUser->displayName())
@section('back', route('admin.users.index'))
@section('page_title')<span class="flex"><span class="face lg">@if ($editedUser->profileImageUrl())<img src="{{ $editedUser->profileImageUrl() }}" alt="">@else{{ mb_strtoupper(mb_substr($editedUser->displayName(), 0, 1)) }}@endif</span><span>{{ $editedUser->displayName() }}</span></span>@endsection
@section('page_sub')<span class="badge {{ match ($type) { 'admin' => 'purple', 'brand', 'team' => 'info', default => 'primary' } }}">{{ $editedUser->typeLabel() }}</span> @if ($editedUser->isSuspended())<span class="badge danger">Suspended</span> @endif{{ collect([$editedUser->username ? '@'.$editedUser->username : null, $editedUser->email])->filter()->implode(' · ') }}@endsection
@section('page_actions')
    @if ($profile && $editedUser->username)<a class="btn btn--ghost" href="{{ url('/'.$editedUser->username) }}" target="_blank" rel="noreferrer"><i class="ti ti-external-link" aria-hidden="true"></i>See profile</a>@endif
    <a class="btn btn--ghost" href="{{ route('admin.log.index', ['q' => $editedUser->code]) }}"><i class="ti ti-history" aria-hidden="true"></i>What admins did here</a>
@endsection

@section('content')

    @if ($missing)
        <div class="alert warning" role="alert"><span class="ico"><i class="ti ti-alert-triangle" aria-hidden="true"></i></span><div class="body">@foreach ($missing as $line)<div>{{ $line }}</div>@endforeach</div></div>
    @endif

    <div class="tabs" role="tablist" data-tabs aria-label="{{ $editedUser->displayName() }}">
        @foreach ($tabs as $key => $words)<button type="button" class="tab {{ $loop->first ? 'is-active' : '' }}" role="tab" data-tab="{{ $key }}" aria-controls="tab-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $words }}</button>@endforeach
    </div>

    @foreach ($tabs as $key => $words)
        <div class="tab-panel {{ $loop->first ? 'is-active' : '' }}" id="tab-{{ $key }}" role="tabpanel">@include("admin.users.edit.{$key}")</div>
    @endforeach

@endsection
