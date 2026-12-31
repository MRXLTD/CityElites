@extends('admin.layouts.admin')

@section('title', 'Members')
@section('page_title', 'Members')
@section('page_actions')@if (\App\Support\AdminRoles::allows(auth()->user(), 'admin.users.store', false))<button type="button" class="btn" data-dialog="add-admin"><i class="ti ti-plus" aria-hidden="true"></i>Add admin</button>@endif @endsection

@section('content')

    <div class="card">
        <form method="GET" action="{{ route('admin.users.index') }}" class="toolbar">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search name, email, username, handle or code&hellip;">
                    <span class="ico">
                        <i class="ti ti-search" aria-hidden="true"></i>
                    </span>
                </div>

                <select name="type" class="select" aria-label="Type" onchange="this.form.submit()">
                    @foreach (['all' => 'All types', 'brand' => 'Brands', 'influencer' => 'Creators', 'team' => 'Team members', 'admin' => 'Admins'] as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <select name="state" class="select" aria-label="State" onchange="this.form.submit()">
                    @foreach ($states as $value => $label)
                        <option value="{{ $value }}" {{ $state === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <button type="submit" class="btn">Search</button>
            </form>

        <div class="table-scroll">
            <table class="table nowrap">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Email</th>
                        <th>Code</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th class="fit"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr data-href="{{ route('admin.users.edit', $user) }}">
                            <td><div class="who"><span class="face">@if ($user->profileImageUrl())<img src="{{ $user->profileImageUrl() }}" alt="" loading="lazy">@else{{ mb_strtoupper(mb_substr($user->displayName(), 0, 1)) }}@endif</span><div><div>{{ $user->displayName() }}</div><div class="muted small">{{ $user->account_type === 'team' ? $user->seats->map(fn ($s) => $s->brand->business_name)->implode(', ') : ($user->username ? '@'.$user->username : '') }}</div></div></div></td>
                            <td class="muted">{{ $user->email ?? 'With '.$user->mailbox()?->email }}</td>
                            <td><code>{{ $user->code }}</code></td>
                            <td>
                                <span class="badge {{ match($user->account_type) { 'admin' => 'purple', 'brand' => 'info', 'team' => 'info', default => 'primary' } }}">
                                    {{ $user->typeLabel() }}
                                </span>
                            </td>
                            <td>
                                @if ($user->isSuspended())
                                    <span class="badge danger">Suspended</span>
                                @elseif ($user->account_type === 'admin')
                                    <span class="badge success">{{ \App\Support\AdminRoles::LABELS[$user->adminRole()] }}</span>
                                @else
                                    <span class="badge {{ match ((int) $user->account_status) { 2 => 'success', 1 => 'warning', default => '' } }}">{{ match ((int) $user->account_status) { 2 => 'Approved', 1 => 'Not approved', default => 'Email not verified' } }}</span>
                                    @if ($user->account_type !== 'team' && $user->setup_completed_at === null)<span class="badge warning">Still setting up</span>@elseif ($user->brandProfile && ! $user->brandProfile->isApproved())<span class="badge warning">{{ $user->brandProfile->declined_at ? 'Declined' : 'Waiting for approval' }}</span>@endif
                                @endif
                            </td>
                            <td class="muted">@include('admin.partials.when', ['at' => $user->created_at, 'day' => true])</td>
                            <td>
                                <a href="{{ route('admin.users.edit', $user) }}" class="btn btn--sm btn--ghost btn--icon" aria-label="Edit"><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="center muted empty">No members match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $users->links('admin.partials.pager') }}
    </div>

    @if (\App\Support\AdminRoles::allows(auth()->user(), 'admin.users.store', false))
        <dialog class="modal" id="add-admin" aria-labelledby="add-admin-title">
            <form method="POST" action="{{ route('admin.users.store') }}">
                @csrf
                <div class="modal-head"><h2 class="modal-title" id="add-admin-title">Add an admin</h2></div>
                <div class="modal-body">
                    @foreach (['name' => ['Name', 'text'], 'email' => ['Email', 'email'], 'username' => ['Username', 'text'], 'password' => ['Password', 'password']] as $field => [$words, $kind])
                        <div class="mb-3"><label class="field-label" for="admin-{{ $field }}">{{ $words }}</label><input id="admin-{{ $field }}" type="{{ $kind }}" name="{{ $field }}" class="input" value="{{ $kind === 'password' ? '' : old($field) }}" @if ($kind === 'password') autocomplete="new-password" minlength="8" @endif required></div>
                    @endforeach
                    <div class="field-label">Role</div>
                    <div class="checks col">
                        @foreach (\App\Support\AdminRoles::HELP as $value => $help)
                            <label class="check"><input type="radio" class="tick" name="admin_role" value="{{ $value }}" @checked(old('admin_role', 'manager') === $value)><span>{{ \App\Support\AdminRoles::LABELS[$value] }}<span class="field-help" style="display:block">{{ $help }}</span></span></label>
                        @endforeach
                    </div>
                </div>
                <div class="modal-foot"><button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="submit" class="btn btn--primary">Add admin</button></div>
            </form>
        </dialog>
    @endif

@endsection
