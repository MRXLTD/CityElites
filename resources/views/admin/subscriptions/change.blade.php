{{-- Another plan, up or down, for any brand (user decision 2026-12-31): on its own page and under Subscriptions. Wants $brand and $editedUser. --}}
@if (\App\Support\AdminRoles::allows(auth()->user(), 'admin.subscriptions.change', false))
    @php
        $has ??= \App\Domain\Billing\Plans::subscription($brand);
        $runs = (bool) $has?->isRunning();
        $nowOn = \App\Domain\Billing\Plans::of($brand)->plan;
        $plans = \App\Domain\Billing\Plan::query()->inOrder()->get();
        $in = $has?->in() ?? \App\Domain\Billing\Currency::Eur;
        $years = $runs && $plans->contains(fn ($p) => $p->stripePrice($in, \App\Domain\Billing\Period::Year) !== null);
        $end = \App\Domain\Billing\BillingDesk::periodEnd($brand);
        $when = old('when', 'end');
    @endphp
    <form method="POST" action="{{ route('admin.subscriptions.change', $editedUser) }}" class="card" id="change-plan" data-confirm="Change the plan of {{ $brand->business_name }}? They are told at once.">
        @csrf
        <div class="card-head"><h2 class="card-title">Change the plan</h2></div>
        <div class="row form">
            <div class="c6"><label class="field-label" for="s-plan">Plan</label><select id="s-plan" name="plan_id" class="select">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) old('plan_id', $nowOn->id) === $p->id)>{{ $p->name }}, {{ $p->isFree() ? 'free' : $in->money((int) ($p->priceIn($in) ?? $p->price_cents)).' a month' }}</option>@endforeach</select></div>
            @if ($runs)
                <div class="c6"><label class="field-label" for="s-period">If they go on paying</label><select id="s-period" name="period" class="select"><option value="month">By the month</option>@if ($years || $has->by()->value === 'year')<option value="year" @selected($has->by()->value === 'year')>By the year</option>@endif</select></div>
                <div>
                    <div class="checks col">
                        <label class="check"><input type="radio" class="tick" name="when" value="end" @checked($when === 'end')><span>Now, until {{ $end->format('d.m.Y') }}<span class="field-help" style="display:block">Nothing is charged for it. Their subscription ends that day, and they choose a plan themselves to go on.</span></span></label>
                        <label class="check"><input type="radio" class="tick" name="when" value="next" @checked($when === 'next')><span>Now, and they go on paying<span class="field-help" style="display:block">The price of the new plan is charged from the next payment on.</span></span></label>
                        <label class="check"><input type="radio" class="tick" name="when" value="now" @checked($when === 'now')><span>Now, and settle the difference<span class="field-help" style="display:block">The rest of the month is charged to their card at once, or counts towards the next invoices.</span></span></label>
                    </div>
                    @if ($years)<div class="field-help mt-2">If they go on paying: a year is always paid at once, and months after a year begin when it is over.</div>@endif
                </div>
            @else
                <input type="hidden" name="when" value="end">
                <div class="c6"><label class="field-label" for="s-until">Until</label><input id="s-until" type="date" name="until" value="{{ old('until', $end->format('Y-m-d')) }}" min="{{ now()->addDay()->format('Y-m-d') }}" class="input">@error('until')<div class="field-error">{{ $message }}</div>@enderror</div>
                <div class="field-help">It counts at once, up or down, in place of the free time they have. Nothing is charged; after that day they choose a plan themselves to go on. The free plan has no end.</div>
            @endif
        </div>
        <div class="card-foot"><button class="btn btn--primary">Change plan</button></div>
    </form>
@endif
