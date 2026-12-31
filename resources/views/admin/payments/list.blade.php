{{-- Invoices with what can be done about each. `named`: with the brand. --}}
@php $mayPay = \App\Support\AdminRoles::allows(auth()->user(), 'admin.payments.refund', false); @endphp
<div class="table-scroll">
    <table class="table">
        <thead><tr><th>Invoice</th>@if ($named)<th>Brand</th>@endif<th>Date</th><th class="num">Amount</th><th></th><th class="fit"></th></tr></thead>
        <tbody>
            @forelse ($invoices as $invoice)
                <tr>
                    <td class="nowrap">@if ($invoice->page_url)<a href="{{ $invoice->page_url }}" target="_blank" rel="noreferrer">{{ $invoice->number ?? 'Invoice' }}</a>@else{{ $invoice->number ?? 'Invoice' }}@endif</td>
                    @if ($named)<td><a href="{{ route('admin.subscriptions.show', $invoice->brand->user) }}">{{ $invoice->brand->business_name }}</a></td>@endif
                    <td class="nowrap">@include('admin.partials.when', ['at' => $invoice->issued_at, 'day' => true])</td>
                    <td class="num nowrap">{{ $invoice->money($invoice->total_cents) }}@if ($invoice->refunded_cents)<div class="muted small">{{ $invoice->money($invoice->refunded_cents) }} went back</div>@endif</td>
                    <td><span class="badge {{ $invoice->state()[1] }}">{{ $invoice->state()[0] }}</span>@if (in_array($invoice->brand_profile_id, $tests, true)) <span class="badge">Test</span>@endif</td>
                    <td>
                        <div class="flex end">
                            @if ($mayPay && $invoice->left() > 0)<button type="button" class="btn btn--sm btn--ghost" data-dialog="refund-{{ $invoice->id }}">Refund</button>@endif
                            @if ($mayPay && in_array($invoice->status, ['open', 'uncollectible'], true))
                                <form method="POST" action="{{ route('admin.payments.retry', $invoice) }}">@csrf<button class="btn btn--sm">Try the card again</button></form>
                                <form method="POST" action="{{ route('admin.payments.void', $invoice) }}" data-confirm="Cancel {{ $invoice->number }}? Nobody has to pay it, and it can’t be undone.">@csrf<button class="btn btn--sm btn--ghost">Cancel it</button></form>
                            @endif
                            @if ($invoice->pdf_url)<a class="btn btn--sm btn--ghost btn--icon" href="{{ $invoice->pdf_url }}" target="_blank" rel="noreferrer" aria-label="{{ $invoice->number }} as a PDF"><i class="ti ti-download" aria-hidden="true"></i></a>@endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $named ? 6 : 5 }}" class="empty">No invoice yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($mayPay)
    @foreach ($invoices as $invoice)
        @continue($invoice->left() === 0)
        <dialog class="modal" id="refund-{{ $invoice->id }}" aria-labelledby="refund-title-{{ $invoice->id }}">
            <form method="POST" action="{{ route('admin.payments.refund', $invoice) }}">
                @csrf
                <div class="modal-head"><h2 class="modal-title" id="refund-title-{{ $invoice->id }}">Money back for {{ $invoice->number }}</h2></div>
                <div class="modal-body">
                    <p class="mb-3">It goes back to the card {{ $invoice->brand->business_name }} paid with, in five to ten days. They are told. The subscription goes on.</p>
                    <label class="field-label" for="refund-amount-{{ $invoice->id }}">Amount</label>
                    <div class="input-group"><span class="addon">{{ \App\Domain\Billing\Currency::of($invoice->currency)->sign() }}</span><input id="refund-amount-{{ $invoice->id }}" type="number" name="amount" step="0.01" min="0.01" max="{{ number_format($invoice->left() / 100, 2, '.', '') }}" value="{{ number_format($invoice->left() / 100, 2, '.', '') }}" required class="input"></div>
                </div>
                <div class="modal-foot"><button type="button" class="btn btn--ghost" data-close>Keep it</button><button class="btn btn--primary">Give it back</button></div>
            </form>
        </dialog>
    @endforeach
@endif
