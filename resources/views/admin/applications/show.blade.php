@extends('admin.layouts.admin')

@section('title', 'Application')
@section('page_title', 'Application Detail')

@section('content')

    <div class="mb-3">
        <a href="{{ route('admin.applications.index') }}" class="btn btn-link ps-0">
            <i class="ti ti-arrow-left me-1"></i> Back to Applications
        </a>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        {{ $application->campaign?->name }}
                        <span class="badge bg-{{ match($displayStatus) { 'completed' => 'green', 'confirmed' => 'blue', 'rejected' => 'red', default => 'yellow' } }}-lt ms-2">
                            {{ ucfirst($displayStatus) }}
                        </span>
                    </h3>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="text-secondary small">Influencer</div>
                            <div>
                                @if ($application->influencerProfile?->user)
                                    <a href="{{ route('profiles.show', $application->influencerProfile->user->username) }}" target="_blank">
                                        {{ $application->influencerProfile->user->name }}
                                    </a>
                                @endif
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-secondary small">Brand</div>
                            <div>{{ $application->campaign?->brandProfile?->business_name }}</div>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="text-secondary small">Initiated By</div>
                            <div class="text-capitalize">{{ $application->initiated_by }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-secondary small">Visit Location</div>
                            <div>{{ $application->offerLocation?->displayLabel() ?? '—' }}</div>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="text-secondary small">Visit Window</div>
                            <div>
                                {{ $application->offer?->visit_window_start?->format('M j, Y') }}
                                &ndash;
                                {{ $application->offer?->visit_window_end?->format('M j, Y') }}
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-secondary small">Applied</div>
                            <div>{{ $application->created_at->format('M j, Y g:ia') }}</div>
                        </div>
                    </div>

                    @if ($application->message)
                        <div class="mb-3">
                            <div class="text-secondary small">Message</div>
                            <div>{{ $application->message }}</div>
                        </div>
                    @endif

                    @if ($application->recommended !== null)
                        <div class="mb-3">
                            <div class="text-secondary small">Brand Recommendation</div>
                            <div>{{ $application->recommended ? 'Recommended' : 'Not recommended' }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Status Override</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.applications.status', $application) }}" class="mb-3">
                        @csrf
                        <select name="status" class="form-select mb-2">
                            <option value="pending" {{ $application->status === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="accepted" {{ $application->status === 'accepted' ? 'selected' : '' }}>Accepted</option>
                            <option value="rejected" {{ $application->status === 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                        <button type="submit" class="btn btn-outline-primary w-100">Update Status</button>
                    </form>

                    <form method="POST" action="{{ route('admin.applications.destroy', $application) }}"
                          onsubmit="return confirm('Permanently delete this application? This can\'t be undone.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="ti ti-trash me-1"></i> Delete Application
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

@endsection
