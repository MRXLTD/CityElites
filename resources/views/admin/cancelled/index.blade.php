@extends('admin.layouts.admin')

@section('title', 'Cancelled cards')
@section('page_title', 'Cancelled cards')

@section('content')

    <p class="text-secondary">Members who left or were removed. Kept so a new application from them can be reviewed; these card numbers are never issued again.</p>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.cancelled.index') }}" class="d-flex gap-2 w-100">
                <div class="input-icon flex-grow-1" style="max-width: 360px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, email, handle or card number&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead><tr><th>Holder</th><th>Card number</th><th>Status</th><th>How</th><th>Reason</th><th>Member since</th><th>Cancelled</th></tr></thead>
                <tbody>
                @forelse ($cards as $c)
                    <tr>
                        <td>
                            <div>{{ $c->name }} <span class="badge bg-secondary-lt ms-1">{{ $c->account_type === 'brand' ? 'Brand' : 'Creator' }}</span></div>
                            <div class="text-secondary small">{{ $c->email }}@if ($c->username) · {{ '@'.$c->username }}@endif @if ($c->code) · {{ $c->code }}@endif</div>
                        </td>
                        <td class="font-monospace">{{ $c->card_number ? substr($c->card_number, 0, 4).' '.substr($c->card_number, 4) : '—' }}</td>
                        <td>{{ $c->status ? \Illuminate\Support\Str::headline($c->status) : '—' }}</td>
                        <td>{{ \App\Models\CancelledCard::HOW[$c->how] ?? $c->how }}</td>
                        <td class="text-secondary" style="max-width: 280px; white-space: pre-line;">{{ $c->reason ?: '—' }}</td>
                        <td class="text-secondary">{{ $c->joined_at?->format('M j, Y') ?? '—' }}</td>
                        <td><time data-local datetime="{{ $c->cancelled_at->toIso8601String() }}">{{ $c->cancelled_at->format('M j, Y') }}</time></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-secondary text-center py-4">No cancelled cards.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($cards->hasPages())
            <div class="card-footer">{{ $cards->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>

@endsection
