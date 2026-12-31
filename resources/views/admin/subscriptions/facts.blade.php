{{-- What a brand has and pays. Wants $brand; $now, $has if they are there already. --}}
@php
    $now ??= \App\Domain\Billing\Plans::of($brand);
    $has ??= \App\Domain\Billing\Plans::subscription($brand);
    $brought = \App\Models\BrandProfile::query()->where('referred_by_id', $brand->id)->with('user')->get();
    $runs = (bool) $has?->isRunning();
@endphp
<dl class="facts">
    <dt>Plan</dt><dd>{{ $now->plan->name }}@if ($now->source !== 'free' && $now->source !== 'subscription')<span class="muted">, {{ lcfirst(\App\Domain\Billing\PlanGrant::REASONS[$now->source] ?? $now->source) }}</span>@endif @if ($now->until)<span class="muted">until @include('admin.partials.when', ['at' => $now->until, 'day' => true])</span>@endif</dd>
    @if ($runs)
        <dt>Subscription</dt><dd>{{ $has->plan?->name }} <span class="badge {{ \App\Http\Controllers\Admin\SubscriptionController::WORDS[$has->status][1] ?? '' }}">{{ \App\Http\Controllers\Admin\SubscriptionController::WORDS[$has->status][0] ?? $has->status }}</span></dd>
        <dt>{{ $has->status === 'trialing' ? 'Will pay' : 'Pays' }}</dt><dd>{{ $has->in()->money($has->pays()) }} {{ $has->by()->words() }}@if ($has->hasSale()) <span class="muted">instead of {{ $has->in()->money((int) $has->price_cents) }}, {{ $has->discount?->name ?? 'a discount at Stripe' }}@if ($has->sale_until), until @include('admin.partials.when', ['at' => $has->sale_until, 'day' => true])@endif</span>@endif</dd>
        <dt>{{ $has->isEnding() ? 'Ends' : 'Next payment' }}</dt><dd>@include('admin.partials.when', ['at' => $has->isEnding() ? $has->ends_at : $has->renews_at, 'day' => true])@if ($has->next)<span class="muted">, then {{ $has->next->name }} by the month</span>@endif</dd>
        @if ($has->card_last4)<dt>Card</dt><dd>{{ ucfirst((string) $has->card_brand) }} ending in {{ $has->card_last4 }}</dd>@endif
    @else
        <dt>Pays</dt><dd>Nothing</dd>
    @endif
    @if ($brand->referredBy)<dt>Joined through</dt><dd><a class="link" href="{{ route('admin.users.edit', $brand->referredBy->user) }}">{{ $brand->referredBy->business_name }}</a>{{ $brand->referral_rewarded_at ? ', and both have had their free months' : '' }}</dd>@endif
    @if ($brought->isNotEmpty())<dt>Brought in</dt><dd>@foreach ($brought as $b)<a class="link" href="{{ route('admin.users.edit', $b->user) }}">{{ $b->business_name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</dd>@endif
</dl>
