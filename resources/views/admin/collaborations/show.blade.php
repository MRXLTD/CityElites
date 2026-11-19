@extends('admin.layouts.admin')

@section('title', 'Booking #'.$c->id)
@section('page_title', 'Booking #'.$c->id)

@section('content')

    <div class="row row-cards">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">Status</dt><dd class="col-7">{{ ucfirst(str_replace('_', ' ', $c->status->value)) }}</dd>
                        <dt class="col-5">Creator</dt><dd class="col-7">{{ $c->influencer?->user?->name }} <span class="text-secondary">({{ $c->influencer?->user?->username }})</span></dd>
                        <dt class="col-5">Brand</dt><dd class="col-7">{{ $c->brand?->business_name }}</dd>
                        <dt class="col-5">Invitation</dt><dd class="col-7">{{ $c->offer?->displayName() }}</dd>
                        <dt class="col-5">Slot</dt><dd class="col-7">{{ $c->slot?->starts_at?->format('M j, Y H:i') ?? '—' }}</dd>
                        <dt class="col-5">Location</dt><dd class="col-7">{{ $c->location?->formatted_address ?? '—' }}</dd>
                        <dt class="col-5">Party</dt><dd class="col-7">{{ $c->party_size }}</dd>
                        <dt class="col-5">Started by</dt><dd class="col-7">{{ ucfirst($c->initiated_by) }}</dd>
                        @if ($c->intro_note)<dt class="col-5">Note</dt><dd class="col-7">{{ $c->intro_note }}</dd>@endif
                        @if ($c->delivery_url || $c->delivery_note)
                            <dt class="col-5">Delivery</dt><dd class="col-7">{{ $c->delivery_url }} {{ $c->delivery_note }}@if ($c->delivery_rounds > 1) <span class="text-secondary">(round {{ $c->delivery_rounds }})</span>@endif</dd>
                        @endif
                        @if ($c->changes_requested_at)
                            <dt class="col-5">Changes asked</dt><dd class="col-7">{{ $c->changes_note }} <span class="text-secondary">({{ $c->changes_requested_at->format('M j, Y H:i') }})</span></dd>
                        @endif
                        @if ($c->reminder_sent_at || $c->day_of_notified_at)
                            <dt class="col-5">Reminders</dt><dd class="col-7">@if ($c->reminder_sent_at)Day before: {{ $c->reminder_sent_at->format('M j, H:i') }}@endif @if ($c->day_of_notified_at)<br>Day of: {{ $c->day_of_notified_at->format('M j, H:i') }}@endif</dd>
                        @endif
                        @if ($c->cancelled_by)<dt class="col-5">Cancelled by</dt><dd class="col-7">{{ $c->cancelled_by }}: {{ $c->cancel_reason }}</dd>@endif
                    </dl>
                </div>
            </div>

            @if ($c->status->isActive())
                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title">Override</h3></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.collaborations.cancel', $c) }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-label" for="reason">Cancel this booking</label>
                            <input id="reason" name="reason" class="form-control" placeholder="Reason, shown in the history" required minlength="3" maxlength="255">
                            <button class="btn btn-danger" type="submit">Cancel booking</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h3 class="card-title">History</h3></div>
                <div class="list-group list-group-flush">
                    @foreach ($c->events as $e)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <strong>{{ ucfirst(str_replace('_', ' ', $e->type)) }}</strong>
                                <span class="text-secondary">{{ $e->created_at->format('M j, Y H:i') }}</span>
                            </div>
                            <div class="text-secondary small">
                                @if ($e->from_status) {{ $e->from_status }} &rarr; @endif {{ $e->to_status }}
                                @if (! empty($e->payload['reason'])) &middot; {{ $e->payload['reason'] }} @endif
                                @if (! empty($e->payload['note'])) &middot; {{ $e->payload['note'] }} @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="card mt-3">
                <div class="card-header"><h3 class="card-title">Messages</h3></div>
                <div class="list-group list-group-flush">
                    @forelse ($messages as $m)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <div>
                                <strong>{{ $m->sender->name }}</strong>
                                <span class="text-secondary small">{{ $m->created_at->format('M j, H:i') }}</span>
                                <div>
                                    @if ($m->isGone()) <em class="text-secondary">{{ $m->removed_by_admin_at ? 'Removed by admin' : 'Unsent' }}</em>
                                    @else {{ $m->body }} @if ($m->attachment_path) <span class="badge bg-blue-lt">Photo</span> @endif @endif
                                </div>
                            </div>
                            @unless ($m->isGone())
                                <form method="POST" action="{{ route('admin.collab-messages.remove', $m) }}" onsubmit="return confirm('Remove this message for both parties?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Remove</button>
                                </form>
                            @endunless
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No messages yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

@endsection
