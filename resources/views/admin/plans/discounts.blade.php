@extends('admin.layouts.admin')

@section('title', 'Discounts')
@section('page_title', 'Discounts')
@section('page_sub', 'Something off a plan, for as long as you like. The price list shows the new price, with the old one struck through.')
@section('page_actions')<button type="button" class="btn btn--primary" data-toggle="new-discount" aria-expanded="false">New discount</button>@endsection

@php
    use App\Domain\Billing\Plan;
    $paidPlans = $plans->reject(fn ($p) => $p->isFree());
    $who = ['new' => 'Brands that join while it runs. The price list on the website shows it.', 'first' => 'Brands that are here already and never paid for a plan.', 'existing' => 'Brands that pay, or have paid. It goes onto running subscriptions at Stripe, from the next payment, and they are told.'];
    $labels = \App\Http\Controllers\Admin\DiscountController::WHO;
    $open = $errors->hasAny(['name', 'off', 'unit', 'months', 'until', 'who', 'plans']) && old('unit') || (session('admin_error') && old('unit'));
@endphp

@section('content')

    <form method="POST" action="{{ route('admin.plans.discounts.store') }}" id="new-discount" class="card" @if (! $open) hidden @endif>
        @csrf
        <div class="card-head"><h2 class="card-title">New discount</h2></div>
        <div class="card-body">
            <div class="row form">
                <div class="c4"><label class="field-label" for="d-name">Name</label><input id="d-name" type="text" name="name" value="{{ old('unit') ? old('name') : '' }}" maxlength="40" required placeholder="Opening offer" class="input"><div class="field-help">Brands read it when they pay and on their invoices.</div></div>
                <div class="c3"><label class="field-label" for="d-off">Off, each month</label><div class="input-group"><input id="d-off" type="number" name="off" value="{{ old('off', 20) }}" step="0.01" min="1" required class="input"><select name="unit" class="select" aria-label="Percent or euros"><option value="percent">%</option><option value="euro" @selected(old('unit') === 'euro')>€</option></select></div>@if ($pounds)<div class="input-group mt-2" id="d-gbp" hidden><span class="addon">£</span><input type="number" name="off_gbp" value="{{ old('off_gbp') }}" step="0.01" min="1" class="input" aria-label="The same in pounds"></div>@endif</div>
                <div class="c2"><label class="field-label" for="d-months">For how long</label><select id="d-months" name="months" class="select">@foreach ([1, 2, 3, 6, 9, 12, 24] as $m)<option value="{{ $m }}" @selected((int) old('months', 3) === $m)>{{ $m === 1 ? '1 payment' : "{$m} payments" }}</option>@endforeach<option value="" @selected(old('unit') && old('months') === null)>Every payment</option></select></div>
                <div class="c3"><label class="field-label" for="d-until">Offered until</label><input id="d-until" type="date" name="until" value="{{ old('until') }}" min="{{ now()->format('Y-m-d') }}" class="input"><div class="field-help">Empty: until you end it.</div></div>
                <div class="c6">
                    <div class="field-label">For whom</div>
                    @foreach ($who as $key => $hint)
                        <label class="check mb-2"><input type="checkbox" class="tick" name="who[]" value="{{ $key }}" @checked(in_array($key, old('unit') ? (array) old('who', []) : ['new', 'first'], true))><span>{{ $labels[$key] }}<span class="field-help" style="display:block">{{ $hint }}</span></span></label>
                    @endforeach
                </div>
                <div class="c6">
                    <div class="field-label">Plans</div>
                    @foreach ($paidPlans as $plan)
                        <label class="check mb-2"><input type="checkbox" class="tick" name="plans[]" value="{{ $plan->id }}" @checked(! old('unit') || in_array((string) $plan->id, array_map('strval', (array) old('plans', [])), true))><span>{{ $plan->name }}</span><span class="muted small" data-cents="{{ $plan->price_cents }}" @if ($pounds) data-gbp="{{ $plan->price_gbp_cents }}" @endif>{{ Plan::money($plan->price_cents) }}</span></label>
                    @endforeach
                </div>
            </div>
            <div class="muted small mt-3">Free months a brand has come first and don’t use it up. Every brand can have each discount once.</div>
        </div>
        <div class="card-foot"><button type="submit" class="btn btn--primary">Start discount</button></div>
    </form>

<div class="card">
    @if ($discounts->isNotEmpty())
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Name</th><th>Off</th><th>Plans</th><th>For whom</th><th>Runs</th><th>Used by</th><th class="fit"></th></tr></thead>
                <tbody>
                    @foreach ($discounts as $d)
                        <tr class="{{ $d->isOpen() ? '' : 'muted' }}">
                            <td>{{ $d->name }}</td>
                            <td>{{ $d->off() }}{{ $d->amount_gbp_cents === null ? '' : ' or '.$d->off(\App\Domain\Billing\Currency::Gbp) }} {{ $d->months === null ? 'every month' : ($d->months === 1 ? 'for 1 payment' : "for {$d->months} payments") }}</td>
                            <td>{{ $plans->whereIn('id', $d->plan_ids)->pluck('name')->implode(', ') }}</td>
                            <td>{{ collect($labels)->filter(fn ($l, $k) => $d->{"for_{$k}"})->implode(', ') }}</td>
                            <td>@if ($d->ends_at){{ $d->isOpen() ? 'until' : 'ended' }} @include('admin.partials.when', ['at' => $d->ends_at, 'day' => true])@else until you end it @endif</td>
                            <td>{{ $usedBy[$d->id] ?? 0 }} {{ ($usedBy[$d->id] ?? 0) === 1 ? 'brand' : 'brands' }}</td>
                            <td>
                                @if ($d->isOpen())
                                    <form method="POST" action="{{ route('admin.plans.discounts.end', $d) }}" onsubmit="return confirm(@js('End '.$d->name.' now? Nobody new gets it. Brands that have it keep it.'));">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn--sm btn--outline-danger">End</button>
                                    </form>
                                @else
                                    <span class="badge">Over</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty">No plan has a discount yet.</div>
    @endif
</div>
<script>
    (() => {
        const form = document.getElementById('new-discount');
        const money = (c, sign) => sign + (c % 100 === 0 ? c / 100 : (c / 100).toFixed(2));
        const show = () => {
            const percent = form.unit.value === 'percent';
            const line = (was, field, sign) => {
                const off = parseFloat(field.value) || 0;
                return money(was, sign) + ' → ' + money(Math.max(0, percent ? was - Math.round(was * off / 100) : was - Math.round(off * 100)), sign);
            };
            const pounds = document.getElementById('d-gbp');
            if (pounds) {
                pounds.hidden = percent;
                form.off_gbp.disabled = percent;
                form.off_gbp.required = !percent;
            }
            form.querySelectorAll('[data-cents]').forEach((el) => {
                el.textContent = line(Number(el.dataset.cents), form.off, '€') + (el.dataset.gbp ? ', ' + line(Number(el.dataset.gbp), percent ? form.off : form.off_gbp, '£') : '');
            });
        };
        form.addEventListener('input', show);
        show();
    })();
</script>

@endsection
