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
                        <span class="badge bg-{{ match($displayStatus) { 'completed' => 'green', 'scheduled' => 'teal', 'proposed' => 'blue', 'no_show' => 'orange', 'rejected' => 'red', 'expired' => 'secondary', default => 'yellow' } }}-lt ms-2">
                            {{ \App\Models\Application::displayStatusLabel($displayStatus) }}
                        </span>
                    </h3>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="text-secondary small">Influencer</div>
                            <div>
                                @if ($application->influencerProfile?->user)
                                    <a href="{{ route('admin.users.edit', $application->influencerProfile->user) }}">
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
                        <div class="col-md-4">
                            <div class="text-secondary small">Visit Window</div>
                            <div>
                                {{ $application->offer?->visit_window_start?->format('M j, Y') }}
                                &ndash;
                                {{ $application->offer?->visit_window_end?->format('M j, Y') }}
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Proposed Visit Date</div>
                            <div>{{ $application->proposed_visit_date?->format('M j, Y') ?? '—' }}</div>
                        </div>
                        <div class="col-md-4">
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
                </div>
            </div>

            @if ($application->visit)
                <div class="card mt-4">
                    <div class="card-header">
                        <h3 class="card-title">Visit</h3>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <div class="text-secondary small">Proposed Date</div>
                                <div>{{ $application->visit->proposed_date?->format('M j, Y') ?? '—' }}</div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-secondary small">Scheduled Date</div>
                                <div>{{ $application->visit->scheduled_date?->format('M j, Y') ?? '—' }}</div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-secondary small">Completed At</div>
                                <div>{{ $application->visit->completed_at?->format('M j, Y g:ia') ?? '—' }}</div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="text-secondary small">Brand's Rating of Influencer</div>
                                <div>
                                    @if ($application->visit->brand_rated_influencer_at === null)
                                        Not rated yet
                                    @else
                                        {{ $application->visit->brand_rated_influencer ? 'Recommended' : 'Not recommended' }}
                                    @endif
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-secondary small">Influencer's Rating of Brand</div>
                                <div>
                                    @if ($application->visit->influencer_rated_brand_at === null)
                                        Not rated yet
                                    @else
                                        {{ $application->visit->influencer_rated_brand ? 'Recommended' : 'Not recommended' }}
                                    @endif
                                </div>
                            </div>
                        </div>
                        @if ($application->offer?->collaboration_type === 'advertisement' || $application->visit->content_status)
                            <hr>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="text-secondary small">Content Status</div>
                                    <div>{{ $application->visit->content_status ? ucfirst(str_replace('_', ' ', $application->visit->content_status)) : 'Not submitted yet' }}</div>
                                </div>
                                <div class="col-md-8">
                                    <div class="text-secondary small">Content Link</div>
                                    <div>
                                        @if ($application->visit->content_url)
                                            <a href="{{ $application->visit->content_url }}" target="_blank" rel="noopener">{{ $application->visit->content_url }}</a>
                                        @else
                                            —
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @if ($application->visit->content_note)
                                <div class="mt-2">
                                    <div class="text-secondary small">Influencer's Note</div>
                                    <div>{{ $application->visit->content_note }}</div>
                                </div>
                            @endif
                            @if ($application->visit->content_review_note)
                                <div class="mt-2">
                                    <div class="text-secondary small">Brand's Review Feedback</div>
                                    <div>{{ $application->visit->content_review_note }}</div>
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h3 class="card-title">{{ config('app.legacy_ui') ? 'Status Override' : 'Record' }}</h3>
                </div>
                <div class="card-body">
                    @unless (config('app.legacy_ui'))
                        <p class="text-secondary">From the retired app. Members cannot see it any more, so its status is final; only its visit's ratings still count towards standing.</p>
                    @endunless
                    @if (config('app.legacy_ui'))
                    <form method="POST" action="{{ route('admin.applications.status', $application) }}" class="mb-3">
                        @csrf
                        <select name="status" class="form-select mb-2">
                            <option value="pending" {{ $application->status === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="accepted" {{ $application->status === 'accepted' ? 'selected' : '' }}>Accepted</option>
                            <option value="rejected" {{ $application->status === 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                        <button type="submit" class="btn btn-outline-primary w-100">Update Status</button>
                    </form>
                    @endif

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

            {{-- A straight override, not routed through the QR/PIN flow
                 real users go through — see Admin\ApplicationController::
                 updateVisit()'s own docblock. --}}
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Visit Override</h3>
                </div>
                <form method="POST" action="{{ route('admin.applications.visit', $application) }}">
                    @csrf
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Visit Status</label>
                            @php $visitStatus = $application->visit?->status ?? 'none'; @endphp
                            <select name="visit_status" class="form-select">
                                <option value="none" {{ $visitStatus === 'none' ? 'selected' : '' }}>No visit</option>
                                <option value="proposed" {{ $visitStatus === 'proposed' ? 'selected' : '' }}>Proposed</option>
                                <option value="scheduled" {{ $visitStatus === 'scheduled' ? 'selected' : '' }}>Scheduled</option>
                                <option value="completed" {{ $visitStatus === 'completed' ? 'selected' : '' }}>Completed</option>
                                <option value="no_show" {{ $visitStatus === 'no_show' ? 'selected' : '' }}>No-Show</option>
                                <option value="cancelled" {{ $visitStatus === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Scheduled Date</label>
                            <input type="date" name="scheduled_date" class="form-control" value="{{ $application->visit?->scheduled_date?->format('Y-m-d') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Completed At</label>
                            <input type="date" name="completed_at" class="form-control" value="{{ $application->visit?->completed_at?->format('Y-m-d') }}">
                            <small class="form-hint">Defaults to today if left blank while Visit Status is "Completed" — this is what completion stats/scores actually key off, not the status dropdown alone.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Brand's Rating of Influencer</label>
                            @php $brandRated = $application->visit?->brand_rated_influencer_at !== null ? ($application->visit->brand_rated_influencer ? '1' : '0') : ''; @endphp
                            <select name="brand_rated_influencer" class="form-select">
                                <option value="" {{ $brandRated === '' ? 'selected' : '' }}>Not rated</option>
                                <option value="1" {{ $brandRated === '1' ? 'selected' : '' }}>Recommended</option>
                                <option value="0" {{ $brandRated === '0' ? 'selected' : '' }}>Not recommended</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Influencer's Rating of Brand</label>
                            @php $influencerRated = $application->visit?->influencer_rated_brand_at !== null ? ($application->visit->influencer_rated_brand ? '1' : '0') : ''; @endphp
                            <select name="influencer_rated_brand" class="form-select">
                                <option value="" {{ $influencerRated === '' ? 'selected' : '' }}>Not rated</option>
                                <option value="1" {{ $influencerRated === '1' ? 'selected' : '' }}>Recommended</option>
                                <option value="0" {{ $influencerRated === '0' ? 'selected' : '' }}>Not recommended</option>
                            </select>
                        </div>
                        @if ($application->offer?->collaboration_type === 'advertisement' || $application->visit?->content_status)
                            <hr>
                            <div class="mb-3">
                                <label class="form-label">Content Status</label>
                                @php $contentStatus = $application->visit?->content_status ?? ''; @endphp
                                <select name="content_status" class="form-select">
                                    <option value="" {{ $contentStatus === '' ? 'selected' : '' }}>Not submitted</option>
                                    <option value="pending" {{ $contentStatus === 'pending' ? 'selected' : '' }}>Pending review</option>
                                    <option value="approved" {{ $contentStatus === 'approved' ? 'selected' : '' }}>Approved</option>
                                    <option value="changes_requested" {{ $contentStatus === 'changes_requested' ? 'selected' : '' }}>Changes requested</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Content Link</label>
                                <input type="url" name="content_url" class="form-control" value="{{ $application->visit?->content_url }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Influencer's Note</label>
                                <textarea name="content_note" class="form-control" rows="2">{{ $application->visit?->content_note }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Brand's Review Feedback</label>
                                <textarea name="content_review_note" class="form-control" rows="2">{{ $application->visit?->content_review_note }}</textarea>
                            </div>
                        @endif
                    </div>
                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary">Save Visit</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection
