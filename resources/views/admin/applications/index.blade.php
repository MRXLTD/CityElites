@extends('admin.layouts.admin')

@section('title', 'Legacy applications')
@section('page_title', 'Legacy applications')

@section('content')

    <p class="text-secondary">The retired app's applications and visits, kept for reference. Requests and bookings made in the app are under <a href="{{ route('admin.collaborations.index') }}">Bookings</a>.</p>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.applications.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search influencer, campaign, or brand&hellip;">
                    <span class="input-icon-addon">
                        <i class="ti ti-search"></i>
                    </span>
                </div>

                <select name="status" class="form-select" style="max-width: 180px;" onchange="this.form.submit()">
                    @foreach (['all' => 'All statuses', 'pending' => 'Pending', 'accepted' => 'Accepted', 'proposed' => 'Proposed', 'scheduled' => 'Scheduled', 'completed' => 'Completed', 'no_show' => 'No-Show', 'rejected' => 'Rejected', 'expired' => 'Expired'] as $value => $label)
                        <option value="{{ $value }}" {{ $status === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr>
                        <th>Influencer</th>
                        <th>Campaign</th>
                        <th>Brand</th>
                        <th>Status</th>
                        <th>Applied</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($applications as $application)
                        <tr>
                            <td>{{ $application->influencerProfile?->user?->name }}</td>
                            <td class="text-secondary">{{ $application->campaign?->name }}</td>
                            <td class="text-secondary">{{ $application->campaign?->brandProfile?->business_name }}</td>
                            <td>
                                <span class="badge bg-{{ match($application->display_status) { 'completed' => 'green', 'scheduled' => 'teal', 'proposed' => 'blue', 'no_show' => 'orange', 'rejected' => 'red', 'expired' => 'secondary', default => 'yellow' } }}-lt">
                                    {{ \App\Models\Application::displayStatusLabel($application->display_status) }}
                                </span>
                            </td>
                            <td class="text-secondary">{{ $application->created_at->format('M j, Y') }}</td>
                            <td>
                                <a href="{{ route('admin.applications.show', $application) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="ti ti-eye"></i> View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-secondary py-4">No applications match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex align-items-center">
            {{ $applications->links('pagination::bootstrap-5') }}
        </div>
    </div>

@endsection
