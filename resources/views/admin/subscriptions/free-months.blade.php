{{-- Free time a brand has, had or gets, and giving it more. Wants $brand and $editedUser. --}}
@php
    $planGrants = \App\Domain\Billing\Plans::grants($brand)->load('grantedBy', 'fromBrand.user');
    $mayChange = \App\Support\AdminRoles::allows(auth()->user(), 'admin.users.plan.give', false);
@endphp
<div class="card" id="free-months">
    <div class="card-head"><h2 class="card-title">Free months</h2></div>
    @if ($planGrants->isNotEmpty())
        <div class="table-scroll">
            <table class="table">
                <tbody>
                    @foreach ($planGrants as $grant)
                        <tr>
                            <td>{{ $grant->plan->name }}<div class="muted small">{{ \App\Domain\Billing\PlanGrant::REASONS[$grant->reason] ?? $grant->reason }}{{ $grant->fromBrand ? ': '.$grant->fromBrand->business_name : '' }}{{ $grant->grantedBy ? ', by '.$grant->grantedBy->name : '' }}{{ $grant->note ? '. '.$grant->note : '' }}</div></td>
                            <td class="muted">@include('admin.partials.when', ['at' => $grant->starts_at, 'day' => true]) to @include('admin.partials.when', ['at' => $grant->ends_at, 'day' => true])</td>
                            <td class="fit">
                                @if ($mayChange && $grant->reason !== 'paid')
                                    <form method="POST" action="{{ route('admin.users.plan.end', [$editedUser, $grant]) }}" onsubmit="return confirm('End this free time now?');">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn--sm btn--outline-danger">End</button>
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
        <div class="card-body {{ $planGrants->isNotEmpty() ? 'ruled' : '' }}">
            <form method="POST" action="{{ route('admin.users.plan.give', $editedUser) }}" class="row form bottom">
                @csrf
                <div class="c3"><label class="field-label" for="gift-months">Free months</label><input id="gift-months" type="number" name="months" min="1" max="24" value="1" required class="input"></div>
                <div class="c3"><label class="field-label" for="gift-plan">Of</label><select id="gift-plan" name="plan_id" class="select">@foreach (\App\Domain\Billing\Plan::query()->where('price_cents', '>', 0)->inOrder()->get()->reverse() as $plan)<option value="{{ $plan->id }}">{{ $plan->name }}</option>@endforeach</select></div>
                <div class="c4"><label class="field-label" for="gift-note">Note for the team</label><input id="gift-note" type="text" name="note" maxlength="200" class="input"></div>
                <div class="c2"><button type="submit" class="btn btn--ghost full">Give</button></div>
            </form>
            <div class="muted small mt-2">They hear about it in Updates. After free time they already have; a brand that pays keeps its own plan and pays that much later.</div>
        </div>
    @endif
    @if (! $mayChange && $planGrants->isEmpty())<div class="empty">None so far.</div>@endif
</div>
