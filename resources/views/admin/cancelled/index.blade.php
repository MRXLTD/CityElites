@extends('admin.layouts.admin')

@section('title', 'Cancelled cards')
@section('page_title', 'Cancelled cards')
@section('page_sub')Members who left or were removed. Kept so a new application from them can be reviewed; these card numbers are never issued again.@endsection

@section('content')


    <div class="card">
        <div class="card-head">
            <form method="GET" action="{{ route('admin.cancelled.index') }}" class="flex full">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search name, email, handle or card number&hellip;">
                    <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
                </div>
            </form>
        </div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Holder</th><th>Card number</th><th>Status</th><th>How</th><th>Reason</th><th>Member since</th><th>Cancelled</th></tr></thead>
                <tbody>
                @forelse ($cards as $c)
                    <tr>
                        <td>
                            <div>{{ $c->name }} <span class="badge ms-1">{{ $c->account_type === 'brand' ? 'Brand' : 'Creator' }}</span></div>
                            <div class="muted small">{{ $c->email }}@if ($c->username) · {{ '@'.$c->username }}@endif @if ($c->code) · {{ $c->code }}@endif</div>
                        </td>
                        <td class="code">{{ $c->card_number ? substr($c->card_number, 0, 4).' '.substr($c->card_number, 4) : '—' }}</td>
                        <td>{{ $c->status ? \Illuminate\Support\Str::headline($c->status) : '—' }}</td>
                        <td>{{ \App\Models\CancelledCard::HOW[$c->how] ?? $c->how }}</td>
                        <td class="muted" style="max-width: 280px; white-space: pre-line;">{{ $c->reason ?: '—' }}</td>
                        <td class="muted">{{ $c->joined_at?->format('d.m.Y') ?? '—' }}</td>
                        <td><time data-local datetime="{{ $c->cancelled_at->toIso8601String() }}">{{ $c->cancelled_at->format('d.m.Y') }}</time></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted center empty">No cancelled cards.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($cards->hasPages())
            {{ $cards->links('admin.partials.pager') }}
        @endif
    </div>

@endsection
