@extends('admin.layouts.admin')

@section('title', 'Plans')
@section('page_title', 'Plans')
@section('page_sub', 'What they are called, cost and include. It counts for every brand at once.')

@section('content')

    <form method="POST" action="{{ route('admin.plans.update') }}" class="card">
        @csrf
        <div class="card-head"><h2 class="card-title">What they are called, cost and include</h2></div>
        <div class="table-scroll">
            <table class="table top plans">
                <tbody>
                    <tr>
                        <th style="min-width: 230px;">Name</th>
                        @foreach ($plans as $plan)
                            <td style="min-width: 210px;"><input type="text" name="plans[{{ $plan->id }}][name]" value="{{ old("plans.{$plan->id}.name", $plan->name) }}" maxlength="40" required class="input" aria-label="Name"></td>
                        @endforeach
                    </tr>
                    <tr>
                        <th>Line below the name</th>
                        @foreach ($plans as $plan)
                            <td><textarea name="plans[{{ $plan->id }}][tagline]" maxlength="160" rows="2" class="input" aria-label="{{ $plan->name }}: line below the name">{{ old("plans.{$plan->id}.tagline", $plan->tagline) }}</textarea></td>
                        @endforeach
                    </tr>
                    <tr>
                        <th>Price a month<div class="muted small">VAT included. A new price is for those who choose the plan from now on. One plan can cost nothing.<div class="mt-1">{{ $pounds ? 'Brands choose Euro or British Pound with their first paid plan and stay with it.' : 'Once every plan on offer has a price in pounds, brands can choose between Euro and British Pound.' }}</div></div></th>
                        @foreach ($plans as $plan)
                            <td>
                                    <div class="input-group"><span class="addon">€</span><input type="number" step="0.01" min="0" max="10000" name="plans[{{ $plan->id }}][price]" value="{{ old("plans.{$plan->id}.price", rtrim(rtrim(number_format($plan->price_cents / 100, 2, '.', ''), '0'), '.')) }}" required class="input" aria-label="{{ $plan->name }}: price a month"></div>
                                    <div class="input-group mt-2"><span class="addon">£</span><input type="number" step="0.01" min="1" max="10000" name="plans[{{ $plan->id }}][price_gbp]" value="{{ old("plans.{$plan->id}.price_gbp", $plan->price_gbp_cents === null ? '' : rtrim(rtrim(number_format($plan->price_gbp_cents / 100, 2, '.', ''), '0'), '.')) }}" placeholder="{{ $plan->isFree() ? '0' : 'No price yet' }}" class="input" aria-label="{{ $plan->name }}: price a month in pounds"></div>
                                    @if ($oldPrices[$plan->id] ?? 0)<div class="muted small mt-1">{{ $oldPrices[$plan->id] }} {{ $oldPrices[$plan->id] === 1 ? 'brand pays' : 'brands pay' }} an earlier price.</div>@endif
                                    @if ($plan->isFree())<div class="muted small mt-1">With a price, no plan is free any more: brands on it keep it for another month, then they have to choose one. Everything they have stays.</div>@endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th>VAT in the price<div class="muted small">For the smaller price without VAT, below the large one. 0 leaves that line out.</div></th>
                        <td colspan="{{ $plans->count() }}">
                            <div class="flex">
                                @foreach (\App\Domain\Billing\Currency::cases() as $in)
                                    <div class="input-group" style="width: 150px;"><span class="addon">{{ $in->sign() }}</span><input type="number" step="0.1" min="0" max="40" name="vat[{{ $in->value }}]" value="{{ old('vat.'.$in->value, $in->vat()) }}" required class="input" aria-label="VAT in prices in {{ $in->label() }}, percent"><span class="addon">%</span></div>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th>Paid by the year<div class="muted small">Twelve months at once, for less. Brands choose Monthly or Yearly once a plan has this. Discounts are for monthly payments.</div></th>
                        @foreach ($plans as $plan)
                            <td>
                                @if ($plan->isFree())
                                    <span class="muted">Costs nothing.</span>
                                @else
                                    @php
                                        $kind = old("plans.{$plan->id}.year_kind", $plan->year_off_kind);
                                        $amount = fn (int $cents) => $plan->year_off_kind === 'amount' && $cents ? rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.') : '';
                                    @endphp
                                    <div data-year>
                                        <select name="plans[{{ $plan->id }}][year_kind]" class="select" aria-label="{{ $plan->name }}: what a year saves" onchange="this.closest('[data-year]').querySelectorAll('[data-kind]').forEach((e) => { e.hidden = e.dataset.kind !== this.value })">
                                            @foreach (['' => 'Only by the month', 'percent' => 'Percent off', 'amount' => 'Amount off', 'months' => 'Free months'] as $value => $words)<option value="{{ $value }}" @selected((string) $kind === $value)>{{ $words }}</option>@endforeach
                                        </select>
                                        <div class="input-group mt-2" data-kind="percent" @if ($kind !== 'percent') hidden @endif><input type="number" min="0" max="50" name="plans[{{ $plan->id }}][year_percent]" value="{{ old("plans.{$plan->id}.year_percent", $plan->year_off_kind === 'percent' ? $plan->year_off : '') }}" placeholder="0" class="input" aria-label="{{ $plan->name }}: percent off a year"><span class="addon">%</span></div>
                                        <div data-kind="amount" @if ($kind !== 'amount') hidden @endif>
                                            <div class="input-group mt-2"><span class="addon">€</span><input type="number" step="0.01" min="0" name="plans[{{ $plan->id }}][year_amount]" value="{{ old("plans.{$plan->id}.year_amount", $amount($plan->year_off)) }}" class="input" aria-label="{{ $plan->name }}: euros off a year"></div>
                                            <div class="input-group mt-2"><span class="addon">£</span><input type="number" step="0.01" min="0" name="plans[{{ $plan->id }}][year_amount_gbp]" value="{{ old("plans.{$plan->id}.year_amount_gbp", $amount($plan->year_off_gbp)) }}" class="input" aria-label="{{ $plan->name }}: pounds off a year"></div>
                                        </div>
                                        <div class="input-group mt-2" data-kind="months" @if ($kind !== 'months') hidden @endif><input type="number" min="0" max="6" name="plans[{{ $plan->id }}][year_months]" value="{{ old("plans.{$plan->id}.year_months", $plan->year_off_kind === 'months' ? $plan->year_off : '') }}" placeholder="0" class="input" aria-label="{{ $plan->name }}: free months in a year"><span class="addon">of 12 free</span></div>
                                        @if ($plan->priceIn(\App\Domain\Billing\Currency::Eur, \App\Domain\Billing\Period::Year) !== null)
                                            <div class="muted small mt-1">{{ collect(\App\Domain\Billing\Currency::cases())->filter(fn ($c) => $plan->priceIn($c, \App\Domain\Billing\Period::Year) !== null)->map(fn ($c) => $c->money($plan->priceIn($c, \App\Domain\Billing\Period::Year)))->implode(' or ') }} a year.</div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th>Brands can choose it</th>
                        @foreach ($plans as $plan)
                            <td>
                                @if ($plan->isFree())
                                    <span class="muted">Always: brands that pay nothing are on it.</span>
                                @else
                                    <label class="check"><input type="checkbox" class="tick" name="plans[{{ $plan->id }}][offered]" value="1" @checked($plan->offered)><span>Offered</span></label>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th>Brands on it now</th>
                        @foreach ($plans as $plan)<td>{{ $on[$plan->id] ?? 0 }}@if ($loop->first && ($on[0] ?? 0))<div class="muted small">{{ $on[0] }} without a plan</div>@endif</td>@endforeach
                    </tr>
                    @foreach ($features as $feature)
                        <tr>
                            <th>{{ $feature->label() }}<div class="muted small">{{ $feature->hint() }}</div></th>
                            @foreach ($plans as $plan)
                                <td>
                                    <div class="flex">
                                        <label class="check"><input type="checkbox" class="tick" name="plans[{{ $plan->id }}][features][{{ $feature->value }}][on]" value="1" @checked($plan->includes($feature)) aria-label="{{ $plan->name }}: {{ $feature->label() }}"><span>Included</span></label>
                                        @if ($feature->isCounted())
                                            <input type="number" min="1" name="plans[{{ $plan->id }}][features][{{ $feature->value }}][limit]" value="{{ $plan->limit($feature) }}" placeholder="No limit" class="input" style="width: 110px;" aria-label="{{ $plan->name }}: {{ $feature->label() }}, at most">
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr>
                        <th></th>
                        @foreach ($plans as $plan)
                            <td>@unless ($plan->isFree())<button type="submit" form="remove-{{ $plan->id }}" class="btn btn--soft-danger btn--sm" onclick="return confirm(@js('Remove '.$plan->name.'?'))">Remove</button>@endunless</td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card-foot flex">
            <button type="submit" class="btn btn--primary fixed">Save plans</button>
            <span class="muted small">A plan only stops something new. What a brand has stays: its bookings, live invitations, locations and people.</span>
        </div>
    </form>

    @foreach ($plans as $plan)
        @unless ($plan->isFree())<form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" id="remove-{{ $plan->id }}">@csrf @method('DELETE')</form>@endunless
    @endforeach


    @if ($plans->count() < \App\Domain\Billing\Plan::MAX)
        <form method="POST" action="{{ route('admin.plans.store') }}" class="card">
            @csrf
            <div class="card-head"><h2 class="card-title">Add a plan</h2></div>
            <div class="card-body row form">
                <div class="c3"><label class="field-label" for="new-name">Name</label><input id="new-name" type="text" name="name" maxlength="40" required class="input"></div>
                <div class="c2"><label class="field-label" for="new-price">Price a month (€)</label><input id="new-price" type="number" step="0.01" min="1" max="10000" name="price" required class="input"></div>
                <div class="c2"><label class="field-label" for="new-price-gbp">In pounds (£)</label><input id="new-price-gbp" type="number" step="0.01" min="1" max="10000" name="price_gbp" @required($pounds) class="input"></div>
                <div class="c5"><label class="field-label" for="new-tagline">Line below the name</label><input id="new-tagline" type="text" name="tagline" maxlength="160" class="input"></div>
            </div>
            <div class="card-foot"><button type="submit" class="btn btn--ghost">Add plan</button></div>
        </form>
    @endif

@endsection
