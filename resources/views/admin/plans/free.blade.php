@extends('admin.layouts.admin')

@section('title', 'Free months')
@section('page_title', 'Free months')
@section('page_sub', 'What a new brand gets, and what bringing in a business is worth.')

@section('content')

    <form method="POST" action="{{ route('admin.plans.options') }}" class="card" style="max-width: 640px">
        @csrf
        <div class="card-head"><h2 class="card-title">Free months</h2></div>
        <div class="card-body">
            @foreach (['welcome' => ['A new brand', 'From the day we let it in, without a card. Then '.($plans->first()->isFree() ? 'it is on '.$plans->first()->name.', unless it chooses a plan.' : 'it has to choose a plan.')], 'referral' => ['Bringing in a business', 'For both, once the new one has paid for the first time. Who pays already keeps their own plan for the free time.']] as $key => [$title, $hint])
                <div class="{{ $loop->last ? '' : 'mb-4' }}">
                    <div class="field-label">{{ $title }}</div>
                    <div class="muted small mb-2">{{ $hint }}</div>
                    <div class="flex">
                        <input type="number" min="0" max="{{ $key === 'welcome' ? 24 : 12 }}" name="{{ $key }}_months" value="{{ old($key.'_months', $rules[$key]['months']) }}" required class="input" style="width: 90px;" aria-label="{{ $title }}: months">
                        <span class="nowrap">months of</span>
                        <select name="{{ $key }}_plan" class="select" aria-label="{{ $title }}: plan">
                            @foreach ($plans->reject(fn ($p) => $p->isFree()) as $plan)<option value="{{ $plan->id }}" @selected((int) old($key.'_plan', $rules[$key]['plan'] ?? $plans->last()->id) === $plan->id)>{{ $plan->name }}</option>@endforeach
                        </select>
                    </div>
                </div>
            @endforeach
            <div class="muted small mt-3">0 months switches it off.</div>
        </div>
        <div class="card-foot"><button type="submit" class="btn btn--primary">Save free months</button></div>
    </form>

@endsection
