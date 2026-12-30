@extends('admin.layouts.admin')

@section('title', 'Plans')
@section('page_title', 'Plans')

@php
    $money = fn (int $cents) => \App\Domain\Billing\Plan::money($cents);
@endphp

@section('content')

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row row-deck row-cards mb-3">
        @foreach ([['Brands paying', $income['paying'], $income['failing'] ? $income['failing'].' with a payment that failed' : ''], ['A month', $income['money'], 'Without VAT'], ['Pay later', $income['later'], 'Subscribed, in their free time']] as [$text, $value, $small])
            <div class="col-md-4">
                <div class="card"><div class="card-body">
                    <div class="text-secondary mb-1">{{ $text }}</div>
                    <div class="h1 mb-0">{{ $value }}</div>
                    <div class="text-secondary small">{{ $small }}&nbsp;</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.plans.update') }}" class="card mb-4">
        @csrf
        <div class="card-header"><h3 class="card-title">What they are called, cost and include</h3></div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <tbody>
                    <tr>
                        <th class="text-wrap" style="min-width: 220px;">Name</th>
                        @foreach ($plans as $plan)
                            <td style="min-width: 210px;"><input type="text" name="plans[{{ $plan->id }}][name]" value="{{ old("plans.{$plan->id}.name", $plan->name) }}" maxlength="40" required class="form-control" aria-label="Name"></td>
                        @endforeach
                    </tr>
                    <tr>
                        <th class="text-wrap">Line below the name</th>
                        @foreach ($plans as $plan)
                            <td><textarea name="plans[{{ $plan->id }}][tagline]" maxlength="160" rows="2" class="form-control" aria-label="{{ $plan->name }}: line below the name">{{ old("plans.{$plan->id}.tagline", $plan->tagline) }}</textarea></td>
                        @endforeach
                    </tr>
                    <tr>
                        <th class="text-wrap">Price a month<div class="text-secondary small fw-normal">Without VAT. A new price is for those who choose the plan from now on. One plan can cost nothing.<div class="mt-1">{{ $pounds ? 'Brands choose Euro or British Pound with their first paid plan and stay with it.' : 'Once every plan on offer has a price in pounds, brands can choose between Euro and British Pound.' }}</div></div></th>
                        @foreach ($plans as $plan)
                            <td>
                                    <div class="input-group"><span class="input-group-text">€</span><input type="number" step="0.01" min="0" max="10000" name="plans[{{ $plan->id }}][price]" value="{{ old("plans.{$plan->id}.price", rtrim(rtrim(number_format($plan->price_cents / 100, 2, '.', ''), '0'), '.')) }}" required class="form-control" aria-label="{{ $plan->name }}: price a month"></div>
                                    <div class="input-group mt-2"><span class="input-group-text">£</span><input type="number" step="0.01" min="1" max="10000" name="plans[{{ $plan->id }}][price_gbp]" value="{{ old("plans.{$plan->id}.price_gbp", $plan->price_gbp_cents === null ? '' : rtrim(rtrim(number_format($plan->price_gbp_cents / 100, 2, '.', ''), '0'), '.')) }}" placeholder="{{ $plan->isFree() ? '0' : 'No price yet' }}" class="form-control" aria-label="{{ $plan->name }}: price a month in pounds"></div>
                                    @if ($oldPrices[$plan->id] ?? 0)<div class="text-secondary small mt-1">{{ $oldPrices[$plan->id] }} {{ $oldPrices[$plan->id] === 1 ? 'brand pays' : 'brands pay' }} an earlier price.</div>@endif
                                    @if ($plan->isFree())<div class="text-secondary small mt-1">With a price, no plan is free any more: brands on it keep it for another month, then they have to choose one. Everything they have stays.</div>@endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th class="text-wrap">Paid by the year<div class="text-secondary small fw-normal">Twelve months at once, for less. Brands choose Monthly or Yearly once a plan has this. Discounts below are for monthly payments.</div></th>
                        @foreach ($plans as $plan)
                            <td>
                                @if ($plan->isFree())
                                    <span class="text-secondary">Costs nothing.</span>
                                @else
                                    @php
                                        $kind = old("plans.{$plan->id}.year_kind", $plan->year_off_kind);
                                        $amount = fn (int $cents) => $plan->year_off_kind === 'amount' && $cents ? rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.') : '';
                                    @endphp
                                    <div data-year>
                                        <select name="plans[{{ $plan->id }}][year_kind]" class="form-select" aria-label="{{ $plan->name }}: what a year saves" onchange="this.closest('[data-year]').querySelectorAll('[data-kind]').forEach((e) => { e.hidden = e.dataset.kind !== this.value })">
                                            @foreach (['' => 'Only by the month', 'percent' => 'Percent off', 'amount' => 'Amount off', 'months' => 'Free months'] as $value => $words)<option value="{{ $value }}" @selected((string) $kind === $value)>{{ $words }}</option>@endforeach
                                        </select>
                                        <div class="input-group mt-2" data-kind="percent" @if ($kind !== 'percent') hidden @endif><input type="number" min="0" max="50" name="plans[{{ $plan->id }}][year_percent]" value="{{ old("plans.{$plan->id}.year_percent", $plan->year_off_kind === 'percent' ? $plan->year_off : '') }}" placeholder="0" class="form-control" aria-label="{{ $plan->name }}: percent off a year"><span class="input-group-text">%</span></div>
                                        <div data-kind="amount" @if ($kind !== 'amount') hidden @endif>
                                            <div class="input-group mt-2"><span class="input-group-text">€</span><input type="number" step="0.01" min="0" name="plans[{{ $plan->id }}][year_amount]" value="{{ old("plans.{$plan->id}.year_amount", $amount($plan->year_off)) }}" class="form-control" aria-label="{{ $plan->name }}: euros off a year"></div>
                                            <div class="input-group mt-2"><span class="input-group-text">£</span><input type="number" step="0.01" min="0" name="plans[{{ $plan->id }}][year_amount_gbp]" value="{{ old("plans.{$plan->id}.year_amount_gbp", $amount($plan->year_off_gbp)) }}" class="form-control" aria-label="{{ $plan->name }}: pounds off a year"></div>
                                        </div>
                                        <div class="input-group mt-2" data-kind="months" @if ($kind !== 'months') hidden @endif><input type="number" min="0" max="6" name="plans[{{ $plan->id }}][year_months]" value="{{ old("plans.{$plan->id}.year_months", $plan->year_off_kind === 'months' ? $plan->year_off : '') }}" placeholder="0" class="form-control" aria-label="{{ $plan->name }}: free months in a year"><span class="input-group-text">of 12 free</span></div>
                                        @if ($plan->priceIn(\App\Domain\Billing\Currency::Eur, \App\Domain\Billing\Period::Year) !== null)
                                            <div class="text-secondary small mt-1">{{ collect(\App\Domain\Billing\Currency::cases())->filter(fn ($c) => $plan->priceIn($c, \App\Domain\Billing\Period::Year) !== null)->map(fn ($c) => $c->money($plan->priceIn($c, \App\Domain\Billing\Period::Year)))->implode(' or ') }} a year.</div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th class="text-wrap">Brands can choose it</th>
                        @foreach ($plans as $plan)
                            <td>
                                @if ($plan->isFree())
                                    <span class="text-secondary">Always: brands that pay nothing are on it.</span>
                                @else
                                    <label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="plans[{{ $plan->id }}][offered]" value="1" @checked($plan->offered)><span class="form-check-label">Offered</span></label>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th class="text-wrap">Brands on it now</th>
                        @foreach ($plans as $plan)<td>{{ $on[$plan->id] ?? 0 }}@if ($loop->first && ($on[0] ?? 0))<div class="text-secondary small">{{ $on[0] }} without a plan</div>@endif</td>@endforeach
                    </tr>
                    @foreach ($features as $feature)
                        <tr>
                            <th class="text-wrap">{{ $feature->label() }}<div class="text-secondary small fw-normal">{{ $feature->hint() }}</div></th>
                            @foreach ($plans as $plan)
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="plans[{{ $plan->id }}][features][{{ $feature->value }}][on]" value="1" @checked($plan->includes($feature)) aria-label="{{ $plan->name }}: {{ $feature->label() }}"><span class="form-check-label">Included</span></label>
                                        @if ($feature->isCounted())
                                            <input type="number" min="1" name="plans[{{ $plan->id }}][features][{{ $feature->value }}][limit]" value="{{ $plan->limit($feature) }}" placeholder="No limit" class="form-control" style="width: 110px;" aria-label="{{ $plan->name }}: {{ $feature->label() }}, at most">
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr>
                        <th></th>
                        @foreach ($plans as $plan)
                            <td>@unless ($plan->isFree())<button type="submit" form="remove-{{ $plan->id }}" class="btn btn-ghost-danger btn-sm" onclick="return confirm(@js('Remove '.$plan->name.'?'))">Remove</button>@endunless</td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center gap-3">
            <button type="submit" class="btn btn-primary flex-shrink-0">Save plans</button>
            <span class="text-secondary small">A plan only stops something new. What a brand has stays: its bookings, live invitations, locations and people.</span>
        </div>
    </form>

    @foreach ($plans as $plan)
        @unless ($plan->isFree())<form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" id="remove-{{ $plan->id }}">@csrf @method('DELETE')</form>@endunless
    @endforeach

    @include('admin.plans.discounts')

    <div class="row row-cards">
        <div class="col-lg-6">
            <form method="POST" action="{{ route('admin.plans.options') }}" class="card mb-4">
                @csrf
                <div class="card-header"><h3 class="card-title">Free months</h3></div>
                <div class="card-body">
                    @foreach (['welcome' => ['A new brand', 'From the day we let it in, without a card. Then '.($plans->first()->isFree() ? 'it is on '.$plans->first()->name.', unless it chooses a plan.' : 'it has to choose a plan.')], 'referral' => ['Bringing in a business', 'For both, once the new one has paid for the first time. Who pays already keeps their own plan for the free time.']] as $key => [$title, $hint])
                        <div class="{{ $loop->last ? '' : 'mb-4' }}">
                            <div class="fw-bold">{{ $title }}</div>
                            <div class="text-secondary small mb-2">{{ $hint }}</div>
                            <div class="d-flex align-items-center gap-2">
                                <input type="number" min="0" max="{{ $key === 'welcome' ? 24 : 12 }}" name="{{ $key }}_months" value="{{ old($key.'_months', $rules[$key]['months']) }}" required class="form-control" style="width: 90px;" aria-label="{{ $title }}: months">
                                <span class="text-nowrap">months of</span>
                                <select name="{{ $key }}_plan" class="form-select" aria-label="{{ $title }}: plan">
                                    @foreach ($plans->reject(fn ($p) => $p->isFree()) as $plan)<option value="{{ $plan->id }}" @selected((int) old($key.'_plan', $rules[$key]['plan'] ?? $plans->last()->id) === $plan->id)>{{ $plan->name }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                    @endforeach
                    <div class="text-secondary small mt-3">0 months switches it off.</div>
                </div>
                <div class="card-footer"><button type="submit" class="btn btn-primary">Save free months</button></div>
            </form>
        </div>

        <div class="col-lg-6">
            <form method="POST" action="{{ route('admin.plans.connect') }}" class="card mb-4" onsubmit="return !/_live_/.test(this.secret.value) || confirm('Switch to real payments? Brands are charged from now on. Subscriptions and invoices made with the test account are removed here.');">
                @csrf
                <div class="card-header">
                    <h3 class="card-title">Payments with Stripe</h3>
                    <div class="card-actions">@if ($connected)<span class="badge bg-{{ $connected['live'] ? 'green' : 'yellow' }}-lt">{{ $connected['live'] ? 'Connected' : 'Connected to a test account' }}</span>@else<span class="badge bg-secondary-lt">Not connected</span>@endif</div>
                </div>
                <div class="card-body">
                    @if ($connected)
                        <p>{{ $connected['live'] ? 'Brands can pay.' : 'Everything works as it will later, but no money moves: pay with the card number 4242 4242 4242 4242. A payment that is declined: 4000 0000 0000 0341. When you are ready for real payments, paste the live key (sk_live_…) here: plans, prices and discounts are set up in the live account by themselves, and what was tried out goes.' }}</p>
                    @else
                        <p>Until Stripe is connected, plans are shown and nobody can pay for one. Paste the secret key of your account (Stripe → Developers → API keys). Products, prices, the invoice pages and the messages back to us are then set up by themselves.</p>
                    @endif
                    <label class="form-label" for="stripe-secret">{{ $connected ? 'Another secret key' : 'Secret key' }}</label>
                    <input id="stripe-secret" type="password" name="secret" class="form-control" placeholder="sk_test_…" autocomplete="off" @required(! $connected)>
                    <div class="form-hint mt-2">Leave it out of messages and emails: whoever has it can move your money. VAT is only added once you have set up Stripe Tax there and switched it on under Settings, Payments.</div>
                </div>
                <div class="card-footer"><button type="submit" class="btn btn-primary">{{ $connected ? 'Set up again' : 'Connect Stripe' }}</button></div>
            </form>
        </div>
    </div>

    @if ($plans->count() < \App\Domain\Billing\Plan::MAX)
        <form method="POST" action="{{ route('admin.plans.store') }}" class="card">
            @csrf
            <div class="card-header"><h3 class="card-title">Add a plan</h3></div>
            <div class="card-body row g-3">
                <div class="col-md-3"><label class="form-label" for="new-name">Name</label><input id="new-name" type="text" name="name" maxlength="40" required class="form-control"></div>
                <div class="col-md-2"><label class="form-label" for="new-price">Price a month (€)</label><input id="new-price" type="number" step="0.01" min="1" max="10000" name="price" required class="form-control"></div>
                <div class="col-md-2"><label class="form-label" for="new-price-gbp">In pounds (£)</label><input id="new-price-gbp" type="number" step="0.01" min="1" max="10000" name="price_gbp" @required($pounds) class="form-control"></div>
                <div class="col-md-5"><label class="form-label" for="new-tagline">Line below the name</label><input id="new-tagline" type="text" name="tagline" maxlength="160" class="form-control"></div>
            </div>
            <div class="card-footer"><button type="submit" class="btn btn-outline-primary">Add plan</button></div>
        </form>
    @endif

@endsection
