{{-- A brand's plan on its page: what it has, changing it, and giving it free months. The rest is under Subscriptions. --}}
<div class="card">
    <div class="card-head"><h2 class="card-title">Plan</h2><a class="btn btn--ghost btn--sm ms-auto" href="{{ route('admin.subscriptions.show', $editedUser) }}">Subscription and payments</a></div>
    @include('admin.subscriptions.facts', ['now' => null, 'has' => null])
</div>
@include('admin.subscriptions.change', ['has' => null])
@include('admin.subscriptions.free-months')
