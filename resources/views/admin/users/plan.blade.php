{{-- A brand's plan on its page in the admin: what it has, why, and giving it free months. --}}
@php
    $planNow = \App\Domain\Billing\Plans::of($brand);
    $planPaid = \App\Domain\Billing\Plans::subscription($brand);
    $planGrants = \App\Domain\Billing\Plans::grants($brand)->load('grantedBy', 'fromBrand.user');
    $planBrought = \App\Models\BrandProfile::query()->where('referred_by_id', $brand->id)->with('user')->get();
    $mayChange = \App\Support\AdminRoles::allows(auth()->user(), 'admin.users.plan.give', false);
@endphp
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Plan</h3><div class="card-actions"><span class="badge bg-{{ $planNow->plan->isFree() ? 'secondary' : 'green' }}-lt">{{ $planNow->plan->name }}</span></div></div>
    <div class="card-body">
        <p class="mb-0">
            @if ($planNow->source === 'free') Pays nothing. @elseif ($planNow->source === 'subscription') {{ $planPaid->status === 'trialing' ? 'Will pay' : 'Pays' }} {{ \App\Domain\Billing\Plan::money((int) $planPaid->price_cents, $planPaid->in()) }} {{ $planPaid->by()->words() }}. @else {{ \App\Domain\Billing\PlanGrant::REASONS[$planNow->source] }}, free. @endif
            @if ($planNow->until) Until @include('admin.partials.when', ['at' => $planNow->until, 'day' => true]). @endif
        </p>
        @if ($planPaid?->isRunning())
            <p class="mb-0 mt-2">
                Subscription: {{ $planPaid->plan?->name }}, {{ ['active' => 'paid', 'trialing' => 'pays later', 'past_due' => 'the last payment failed', 'unpaid' => 'not paid', 'paused' => 'paused'][$planPaid->status] ?? $planPaid->status }}.
                @if ($planPaid->ends_at) Ends @include('admin.partials.when', ['at' => $planPaid->ends_at, 'day' => true]). @elseif ($planPaid->renews_at) Next payment @include('admin.partials.when', ['at' => $planPaid->renews_at, 'day' => true]). @endif
                @if ($planPaid->next) Then {{ $planPaid->next->name }}, by the month. @endif
                <a href="https://dashboard.stripe.com/{{ $planPaid->live ? '' : 'test/' }}customers/{{ $planPaid->stripe_customer_id }}" target="_blank" rel="noreferrer">See it at Stripe</a>
            </p>
            @if ($mayChange)
                <form method="POST" action="{{ route('admin.users.subscription.end', $editedUser) }}" class="mt-2" onsubmit="return confirm(@js('End the subscription of '.$brand->business_name.' now? Nothing more is charged. Money back is given at Stripe.'));">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger">End the subscription now</button>
                </form>
            @endif
        @endif
        @if ($brand->referredBy)<p class="mb-0 mt-2">Joined through <a href="{{ route('admin.users.edit', $brand->referredBy->user) }}">{{ $brand->referredBy->business_name }}</a>{{ $brand->referral_rewarded_at ? ', and both have had their free months' : '' }}.</p>@endif
        @if ($planBrought->isNotEmpty())<p class="mb-0 mt-2">Brought in @foreach ($planBrought as $b)<a href="{{ route('admin.users.edit', $b->user) }}">{{ $b->business_name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>@endif
    </div>
    @if ($planGrants->isNotEmpty())
        <div class="table-responsive">
            <table class="table card-table table-vcenter">
                <tbody>
                    @foreach ($planGrants as $grant)
                        <tr>
                            <td>{{ $grant->plan->name }}<div class="text-secondary small">{{ \App\Domain\Billing\PlanGrant::REASONS[$grant->reason] ?? $grant->reason }}{{ $grant->fromBrand ? ': '.$grant->fromBrand->business_name : '' }}{{ $grant->grantedBy ? ', by '.$grant->grantedBy->name : '' }}{{ $grant->note ? '. '.$grant->note : '' }}</div></td>
                            <td class="text-secondary">@include('admin.partials.when', ['at' => $grant->starts_at, 'day' => true]) to @include('admin.partials.when', ['at' => $grant->ends_at, 'day' => true])</td>
                            <td class="w-1">
                                @if ($mayChange && $grant->reason !== 'paid')
                                    <form method="POST" action="{{ route('admin.users.plan.end', [$editedUser, $grant]) }}" onsubmit="return confirm('End this free time now?');">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">End</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if ($mayChange)
        <div class="card-footer">
            <form method="POST" action="{{ route('admin.users.plan.give', $editedUser) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-sm-3"><label class="form-label" for="gift-months">Free months</label><input id="gift-months" type="number" name="months" min="1" max="24" value="1" required class="form-control"></div>
                <div class="col-sm-3"><label class="form-label" for="gift-plan">Of</label><select id="gift-plan" name="plan_id" class="form-select">@foreach (\App\Domain\Billing\Plan::query()->where('price_cents', '>', 0)->inOrder()->get()->reverse() as $plan)<option value="{{ $plan->id }}">{{ $plan->name }}</option>@endforeach</select></div>
                <div class="col-sm-4"><label class="form-label" for="gift-note">Note for the team</label><input id="gift-note" type="text" name="note" maxlength="200" class="form-control"></div>
                <div class="col-sm-2"><button type="submit" class="btn btn-outline-primary w-100">Give</button></div>
            </form>
            <div class="text-secondary small mt-2">They hear about it in Updates. After free time they already have; a brand that pays keeps its own plan and pays that much later.</div>
        </div>
    @endif
</div>
