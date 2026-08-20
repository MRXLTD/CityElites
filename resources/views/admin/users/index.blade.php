@extends('admin.layouts.admin')

@section('title', 'Users')
@section('page_title', 'Users')

@section('content')

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.users.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, email, or username&hellip;">
                    <span class="input-icon-addon">
                        <i class="ti ti-search"></i>
                    </span>
                </div>

                <select name="type" class="form-select" style="max-width: 180px;" onchange="this.form.submit()">
                    @foreach (['all' => 'All types', 'brand' => 'Brands', 'influencer' => 'Influencers', 'admin' => 'Admins'] as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <button type="submit" class="btn btn-primary">Filter</button>

                <button type="button" class="btn btn-outline-primary ms-auto" data-bs-toggle="modal" data-bs-target="#add-admin-modal">
                    <i class="ti ti-plus me-1"></i> Add Admin
                </button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr>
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
                            <td>{{ $user->name }}</td>
                            <td class="text-secondary">{{ $user->email }}</td>
                            <td class="text-secondary">{{ $user->username }}</td>
                            <td>
                                <span class="badge bg-{{ match($user->account_type) { 'admin' => 'purple', 'brand' => 'blue', default => 'teal' } }}-lt">
                                    {{ ucfirst($user->account_type) }}
                                </span>
                            </td>
                            <td>
                                @if ($user->isSuspended())
                                    <span class="badge bg-red-lt">Suspended</span>
                                @else
                                    <span class="badge bg-green-lt">Active</span>
                                @endif
                            </td>
                            <td class="text-secondary">{{ $user->created_at->format('M j, Y') }}</td>
                            <td>
                                <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="ti ti-edit"></i> Edit
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-secondary py-4">No users match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex align-items-center">
            {{-- Laravel's global pagination default is Tailwind markup,
                 which this Bootstrap-based Tabler build has no CSS for —
                 forced to bootstrap-5 explicitly here rather than
                 changing the app-wide default (unrelated to anything
                 else in this codebase, which doesn't paginate anywhere
                 else yet). --}}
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
                        <input type="password" name="password" class="form-control" autocomplete="new-password" required>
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
