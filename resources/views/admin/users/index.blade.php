@extends('admin.layouts.admin')

@section('title', 'Members')
@section('page_title', 'Members')

@section('content')

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.users.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, email, username, handle or code&hellip;">
                    <span class="input-icon-addon">
                        <i class="ti ti-search"></i>
                    </span>
                </div>

                <select name="type" class="form-select" style="max-width: 180px;" aria-label="Type" onchange="this.form.submit()">
                    @foreach (['all' => 'All types', 'brand' => 'Brands', 'influencer' => 'Creators', 'team' => 'Team members', 'admin' => 'Admins'] as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <select name="state" class="form-select" style="max-width: 200px;" aria-label="State" onchange="this.form.submit()">
                    @foreach ($states as $value => $label)
                        <option value="{{ $value }}" {{ $state === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <button type="submit" class="btn btn-primary">Filter</button>

               <span class="ms-auto"></span>
                @if (\App\Domain\Collaboration\BrandLevel::shown() && \App\Support\AdminRoles::allows(auth()->user(), 'admin.brand-levels.index'))
                <a href="{{ route('admin.brand-levels.index') }}" class="btn btn-outline-primary">
                    <i class="ti ti-list-numbers me-1"></i> Brand levels
                </a>
                @endif
                @if (\App\Support\AdminRoles::allows(auth()->user(), 'admin.users.store', false))
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#add-admin-modal">
                    <i class="ti ti-plus me-1"></i> Add Admin
                </button>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Username</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td><code>{{ $user->code }}</code></td>
                            <td>{{ $user->displayName() }}@if ($user->account_type === 'team')<div class="text-secondary small">{{ $user->seats->map(fn ($s) => $s->brand->business_name)->implode(', ') }}</div>@endif</td>
                            <td class="text-secondary">{{ $user->email ?? 'With '.$user->mailbox()?->email }}</td>
                            <td class="text-secondary">{{ $user->username }}</td>
                            <td>
                                <span class="badge bg-{{ match($user->account_type) { 'admin' => 'purple', 'brand' => 'blue', 'team' => 'azure', default => 'teal' } }}-lt">
                                    {{ $user->typeLabel() }}
                                </span>
                            </td>
                            <td>
                                @if ($user->isSuspended())
                                    <span class="badge bg-red-lt">Suspended</span>
                                @elseif ($user->account_type === 'admin')
                                    <span class="badge bg-green-lt">{{ \App\Support\AdminRoles::LABELS[$user->adminRole()] }}</span>
                                @else
                                    <span class="badge bg-{{ match ((int) $user->account_status) { 2 => 'green', 1 => 'yellow', default => 'secondary' } }}-lt">{{ match ((int) $user->account_status) { 2 => 'Approved', 1 => 'Not approved', default => 'Email not verified' } }}</span>
                                    @if ($user->account_type !== 'team' && $user->setup_completed_at === null)<span class="badge bg-orange-lt">Still setting up</span>@elseif ($user->brandProfile && ! $user->brandProfile->isApproved())<span class="badge bg-orange-lt">{{ $user->brandProfile->declined_at ? 'Declined' : 'Waiting for approval' }}</span>@endif
                                @endif
                            </td>
                            <td class="text-secondary">@include('admin.partials.when', ['at' => $user->created_at, 'day' => true])</td>
                            <td>
                                <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="ti ti-edit"></i> Edit
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-secondary py-4">No members match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex align-items-center">
            {{ $users->links('pagination::bootstrap-5') }}
        </div>
    </div>

    {{-- Add Admin modal — the only account type this creates, per
         Admin\UserController::store()'s own docblock. --}}
    <div class="modal modal-blur fade" id="add-admin-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form method="POST" action="{{ route('admin.users.store') }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Add Admin</h5>
                    <a href="#" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></a>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="{{ old('email') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" value="{{ old('username') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" autocomplete="new-password" minlength="8" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select name="admin_role" class="form-select">
                            @foreach (\App\Support\AdminRoles::HELP as $value => $help)<option value="{{ $value }}" {{ old('admin_role', 'manager') === $value ? 'selected' : '' }}>{{ \App\Support\AdminRoles::LABELS[$value] }}: {{ $help }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="#" class="btn btn-link link-secondary" data-bs-dismiss="modal">Cancel</a>
                    <button type="submit" class="btn btn-primary ms-auto">Create Admin</button>
                </div>
            </form>
        </div>
    </div>

@endsection
