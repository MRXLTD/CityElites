@extends('admin.layouts.admin')

@section('title', $editedUser->name)
@section('page_title', 'Edit User')

@php
    $isSelf = $editedUser->id === auth()->id();
@endphp

@section('content')

    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        {{ $editedUser->name }}
                        <span class="badge bg-{{ match($editedUser->account_type) { 'admin' => 'purple', 'brand' => 'blue', default => 'teal' } }}-lt ms-2">
                            {{ ucfirst($editedUser->account_type) }}
                        </span>
                        @if ($editedUser->isSuspended())
                            <span class="badge bg-red-lt ms-1">Suspended</span>
                        @endif
                    </h3>
                </div>

                <form method="POST" action="{{ route('admin.users.update', $editedUser) }}">
                    @csrf
                    @method('PATCH')

                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Name</label>
                                <input type="text" name="name" class="form-control" value="{{ old('name', $editedUser->name) }}" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="username" class="form-control" value="{{ old('username', $editedUser->username) }}" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="{{ old('email', $editedUser->email) }}" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Leave blank to keep the current password">
                        </div>

                        @if ($editedUser->account_type === 'brand')
                            <hr>
                            <h4 class="mb-3">Business Details</h4>

                            <div class="mb-3">
                                <label class="form-label">Business Name</label>
                                <input type="text" name="business_name" class="form-control" value="{{ old('business_name', $editedUser->brandProfile?->business_name) }}" required>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Contact Name</label>
                                    <input type="text" name="contact_name" class="form-control" value="{{ old('contact_name', $editedUser->brandProfile?->contact_name) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Contact Phone</label>
                                    <input type="text" name="contact_phone" class="form-control" value="{{ old('contact_phone', $editedUser->brandProfile?->contact_phone) }}">
                                </div>
                            </div>
                        @endif

                        @if ($editedUser->account_type === 'influencer')
                            <hr>
                            <h4 class="mb-3">Profile Details</h4>

                            <div class="mb-3">
                                <label class="form-label">Known As</label>
                                <input type="text" name="known_as" class="form-control" value="{{ old('known_as', $editedUser->influencerProfile?->known_as) }}">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="{{ old('phone', $editedUser->influencerProfile?->phone) }}">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Bio</label>
                                <textarea name="bio" class="form-control" rows="3">{{ old('bio', $editedUser->influencerProfile?->bio) }}</textarea>
                            </div>
                        @endif
                    </div>

                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Danger Zone</h3>
                </div>
                <div class="card-body">
                    @if ($isSelf)
                        <p class="text-secondary mb-0">
                            You can't suspend or delete your own account.
                        </p>
                    @else
                        <form method="POST" action="{{ route('admin.users.suspend', $editedUser) }}" class="mb-3">
                            @csrf
                            @if ($editedUser->isSuspended())
                                <button type="submit" class="btn btn-outline-success w-100">
                                    <i class="ti ti-lock-open me-1"></i> Unsuspend Account
                                </button>
                            @else
                                <button type="submit" class="btn btn-outline-warning w-100">
                                    <i class="ti ti-lock me-1"></i> Suspend Account
                                </button>
                            @endif
                        </form>

                        <form method="POST" action="{{ route('admin.users.destroy', $editedUser) }}"
                              onsubmit="return confirm('Permanently delete this account and everything tied to it? This can\'t be undone.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="ti ti-trash me-1"></i> Delete Account
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

@endsection
