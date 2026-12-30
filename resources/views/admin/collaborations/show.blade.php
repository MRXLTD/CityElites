@extends('admin.layouts.admin')

@section('title', 'Booking '.$c->code)
@section('page_title', 'Booking '.$c->code)

@php
    $label = fn (?string $v) => $v === null ? '' : ucfirst(str_replace('_', ' ', $v));
    $type = fn (?string $v) => \App\Models\Offer::COLLABORATION_TYPES[$v] ?? '—';
    $status = fn (?string $v) => \App\Domain\Collaboration\Status::tryFrom((string) $v)?->label() ?? $label($v);
    $stamp = fn ($at) => $at ? '<time data-local datetime="'.$at->toIso8601String().'">'.e($at->format('d.m.Y H:i')).' UTC</time>' : '&mdash;';
    $rate = fn ($stars, $comment) => $stars === null ? '<span class="text-secondary">Not yet</span>' : '<span class="'.($stars >= 4 ? 'text-green' : 'text-red').'">'.$stars.' of 5</span>'.($comment ? '<br><span class="text-secondary">&ldquo;'.e($comment).'&rdquo;</span>' : '');
    $revealed = $c->ratingsShown();
    $agreed = $c->agreed();
    $actorName = function ($e) use ($c) {
        if (! $e->actor_user_id) {
            return 'System';
        }
        if ($e->actor?->account_type === 'admin') {
            return 'Admin ('.$e->actor->name.')';
        }

        return $e->actor_user_id === $c->brandUserId() ? ($c->brand?->business_name ?? 'Brand') : ($c->influencer?->known_as ?: $c->influencer?->user?->name ?? 'Creator');
    };
@endphp

@section('content')

    <div class="row row-cards">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">Code</dt><dd class="col-7"><code>{{ $c->code }}</code></dd>
                        <dt class="col-5">Status</dt><dd class="col-7">@include('admin.partials.booking-status', ['status' => $c->status])</dd>
                        <dt class="col-5">Type</dt><dd class="col-7">{{ $type($agreed['collaboration_type'] ?? null) }}@if ($c->requiresContentApproval()) <span class="text-secondary">(content needs approval)</span>@elseif ($c->isAttendance()) <span class="text-secondary">(completes at check-in)</span>@endif</dd>
                        <dt class="col-5">Creator</dt><dd class="col-7">@if ($c->influencer?->user)<a href="{{ route('admin.users.edit', $c->influencer->user) }}">{{ $c->influencer->user->displayName() }}</a> <span class="text-secondary">({{ $c->influencer->user->username }})</span>@endif</dd>
                        <dt class="col-5">Brand</dt><dd class="col-7">@if ($c->brand?->user)<a href="{{ route('admin.users.edit', $c->brand->user) }}">{{ $c->brand->business_name }}</a>@else{{ $c->brand?->business_name }}@endif</dd>
                        <dt class="col-5">Invitation</dt><dd class="col-7">@if ($c->offer)<a href="{{ route('admin.invitations.edit', $c->offer) }}">{{ $c->offer->displayName() }}</a> <span class="text-secondary">({{ $c->offer->code }})</span>@endif</dd>
                        @if ($c->is_gift)
                            <dt class="col-5">Gift</dt><dd class="col-7">{{ \App\Models\Offer::GIFT_BY[$c->giftBy()] ?? '' }}@if ($agreed['gift_details'] ?? null)<br><span class="text-secondary">{{ $agreed['gift_details'] }}</span>@endif</dd>
                            @if ($c->giftBy() === 'post')
                                <dt class="col-5">Send it to</dt><dd class="col-7">@if ($c->gift_address){{ implode(', ', array_filter($c->gift_address)) }}@elseif ($c->gift_address_at)<span class="text-secondary">Deleted, as promised</span>@else<span class="text-secondary">Not given yet</span>@endif</dd>
                                <dt class="col-5">Sent</dt><dd class="col-7">{!! $stamp($c->gift_sent_at) !!}@if ($c->gift_note)<br><span class="text-secondary">{{ $c->gift_note }}</span>@endif</dd>
                            @endif
                        @endif
                        @if ($c->walk_in)<dt class="col-5">Walk-in</dt><dd class="col-7">Let in at the door</dd>@endif
                        <dt class="col-5">{{ $c->is_gift ? 'Available until' : 'Date' }}</dt><dd class="col-7">@include('admin.partials.slot-time', ['slot' => $c->slot])</dd>
                        @if ($c->proposedSlot)
                            <dt class="col-5">Reschedule</dt><dd class="col-7">Proposed @include('admin.partials.slot-time', ['slot' => $c->proposedSlot]) <span class="text-secondary">by {{ (int) $c->reschedule_by_user_id === $c->brandUserId() ? 'the brand' : 'the creator' }}</span></dd>
                        @endif
                        <dt class="col-5">Location</dt><dd class="col-7">{{ $c->location?->formatted_address ?? '—' }}</dd>
                        <dt class="col-5">Local day</dt><dd class="col-7">{{ $c->timezone() }} <span class="text-secondary">({{ now($c->timezone())->format('d.m.Y H:i') }} there now)</span></dd>
                        <dt class="col-5">Party</dt><dd class="col-7">{{ $c->party_size }}</dd>
                        <dt class="col-5">Started by</dt><dd class="col-7">{{ $c->initiated_by === 'brand' ? 'The brand (invited)' : 'The creator (requested)' }}</dd>
                        @if ($c->intro_note)<dt class="col-5">Note</dt><dd class="col-7">{{ $c->intro_note }}</dd>@endif
                        <dt class="col-5">Confirmed</dt><dd class="col-7">{!! $stamp($c->confirmed_at) !!}</dd>
                        <dt class="col-5">Checked in</dt><dd class="col-7">{!! $stamp($c->checked_in_at) !!}</dd>
                        @if (! $c->isAttendance())<dt class="col-5">Delivered</dt><dd class="col-7">{!! $stamp($c->delivered_at) !!}</dd>@endif
                        <dt class="col-5">Completed</dt><dd class="col-7">{!! $stamp($c->completed_at) !!}</dd>
                        @if ($c->delivered_at || $c->deliveryItems->isNotEmpty())
                            <dt class="col-5">Delivery</dt><dd class="col-7">
                                @foreach ($c->deliveryItems->where('kind', 'link') as $item)
                                    <a href="{{ $item->url }}" target="_blank" rel="noopener noreferrer" class="d-block text-break">{{ $item->url }}</a>
                                @endforeach
                                @if ($c->deliveryItems->where('kind', 'link')->isEmpty() && $c->delivery_url)<a href="{{ $c->delivery_url }}" target="_blank" rel="noopener noreferrer" class="d-block text-break">{{ $c->delivery_url }}</a>@endif
                                {{ $c->delivery_note }}
                                @if ($c->delivery_rounds > 1) <span class="text-secondary">(round {{ $c->delivery_rounds }})</span>@endif
                                @if ($c->deliveryItems->where('kind', 'picture')->isNotEmpty())
                                    <span class="d-flex flex-wrap gap-2 mt-2">
                                        @foreach ($c->deliveryItems->where('kind', 'picture') as $item)
                                            <a href="{{ route('admin.collaborations.picture', [$c, $item->id]) }}" target="_blank" title="{{ $item->sent_at ? 'Handed in' : 'Uploaded, not handed in yet' }}"><img src="{{ route('admin.collaborations.picture', [$c, $item->id]) }}" alt="Picture {{ $loop->iteration }} of the delivery" loading="lazy" style="width: 72px; height: 72px; object-fit: cover; border-radius: 6px;{{ $item->sent_at ? '' : ' opacity: .45;' }}"></a>
                                        @endforeach
                                    </span>
                                @endif
                            </dd>
                        @endif
                        @if ($c->changes_requested_at)
                            <dt class="col-5">Changes asked</dt><dd class="col-7">{{ $c->changes_note }} <span class="text-secondary">({!! $stamp($c->changes_requested_at) !!})</span></dd>
                        @endif
                        @unless ($c->is_gift)<dt class="col-5">Brand rated</dt><dd class="col-7">{!! $rate($c->brand_stars, $c->brand_comment) !!}</dd>
                        <dt class="col-5">Creator rated</dt><dd class="col-7">{!! $rate($c->creator_stars, $c->creator_comment) !!} @if (! $revealed && ($c->brand_rated_at || $c->creator_rated_at))<span class="text-secondary small">(hidden until both rate @if ($c->rating_closes_at)or {{ $c->rating_closes_at->format('d.m.Y') }}@endif)</span>@endif</dd>@endunless
                        @if ($c->reminder_sent_at || $c->day_of_notified_at)
                            <dt class="col-5">Reminders</dt><dd class="col-7">@if ($c->reminder_sent_at)Day before: {!! $stamp($c->reminder_sent_at) !!}@endif @if ($c->day_of_notified_at)<br>Day of: {!! $stamp($c->day_of_notified_at) !!}@endif</dd>
                        @endif
                        @if ($c->answer_by && $c->status === \App\Domain\Collaboration\Status::Requested)<dt class="col-5">Answer by</dt><dd class="col-7">{!! $stamp($c->answer_by) !!}</dd>@endif
                        @if ($c->deliver_by && $c->status === \App\Domain\Collaboration\Status::CheckedIn)<dt class="col-5">Content due</dt><dd class="col-7">{{ \App\Domain\Collaboration\Terms::isFlexible($agreed) ? 'Flexible, the brand is asked ' : '' }}{!! $stamp($c->deliver_by) !!}@if ($c->deliver_overdue_at) <span class="text-red">overdue</span>@endif</dd>@endif
                        @if ($c->arrival_asked_at)<dt class="col-5">Nobody scanned</dt><dd class="col-7">Brand asked {!! $stamp($c->arrival_asked_at) !!}@if ($c->arrival_asked_creator_at)<br>Creator asked {!! $stamp($c->arrival_asked_creator_at) !!}@endif</dd>@endif
                        @if ($c->objection_note)<dt class="col-5">Creator objects</dt><dd class="col-7">{{ $c->objection_note }} <span class="text-secondary">({!! $stamp($c->objected_at) !!})</span></dd>@endif
                        <dt class="col-5">Agreed terms</dt><dd class="col-7">{{ ($agreed['brief'] ?? '') ?: '—' }}@if ($wanted = \App\Domain\Collaboration\Content::summary($agreed['content'] ?? []))<br>{{ $wanted }}@endif @if ($agreed['languages'] ?? [])<br><span class="text-secondary">In {{ collect(\App\Domain\Identity\Languages::shown($agreed['languages']))->pluck('name')->implode(', ') }}</span>@endif<br><span class="text-secondary">{{ collect($agreed['rewards'] ?? [])->map(fn ($r) => (\App\Models\Offer::REWARD_LABELS[$r['type']] ?? $r['type']).': '.$r['details'])->implode(' · ') }}</span></dd>
                        @if ($c->cancelled_by)<dt class="col-5">Cancelled by</dt><dd class="col-7">{{ ['influencer' => 'The creator', 'brand' => 'The brand', 'admin' => 'Admin'][$c->cancelled_by] ?? ucfirst($c->cancelled_by) }}@if ($c->cancel_reason): {{ $c->cancel_reason }}@endif</dd>@endif
                    </dl>
                </div>
            </div>

            @if ($c->status->isActive() || $c->status === \App\Domain\Collaboration\Status::NoShow)
                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title">Override</h3></div>
                    <div class="card-body d-flex flex-column gap-4">
                        <p class="text-secondary mb-0">Each override goes through the booking rules, is written to the history with your reason, and notifies both parties.</p>

                        @if (in_array($c->status, [\App\Domain\Collaboration\Status::Requested, \App\Domain\Collaboration\Status::Waitlisted], true) && $c->slot && $c->slot->starts_at->isFuture())
                            <form method="POST" action="{{ route('admin.collaborations.confirm', $c) }}" class="d-flex flex-column gap-2">
                                @csrf
                                <label class="form-label mb-0" for="confirm-reason">Confirm for {{ $c->initiated_by === 'brand' ? 'the creator' : 'the brand' }}</label>
                                <input id="confirm-reason" name="reason" class="form-control" placeholder="Reason" required minlength="3" maxlength="255">
                                <button class="btn btn-outline-primary" type="submit">Confirm booking</button>
                            </form>
                        @endif

                        @if ($moveTo->isNotEmpty())
                            <form method="POST" action="{{ route('admin.collaborations.move', $c) }}" class="d-flex flex-column gap-2">
                                @csrf
                                <label class="form-label mb-0" for="move-slot">Move to another date</label>
                                <select id="move-slot" name="slot_id" class="form-select" required>
                                    @foreach ($moveTo as $slot)
                                        @if ($slot->any_time)<option value="{{ $slot->id }}">{{ $slot->starts_at->format('d.m.Y') }} · Any time</option>@else<option value="{{ $slot->id }}" data-local datetime="{{ $slot->starts_at->toIso8601String() }}">{{ $slot->starts_at->format('d.m.Y H:i') }} UTC</option>@endif
                                    @endforeach
                                </select>
                                <input name="reason" class="form-control" placeholder="Reason" required minlength="3" maxlength="255">
                                <button class="btn btn-outline-primary" type="submit">Move booking</button>
                            </form>
                        @endif

                        @if (! $c->is_gift && in_array($c->status, [\App\Domain\Collaboration\Status::Confirmed, \App\Domain\Collaboration\Status::NoShow, \App\Domain\Collaboration\Status::Disputed], true))
                            <form method="POST" action="{{ route('admin.collaborations.attended', $c) }}" class="d-flex flex-column gap-2">
                                @csrf
                                <label class="form-label mb-0">{{ $c->status !== \App\Domain\Collaboration\Status::Confirmed ? 'They did come: undo the no-show' : 'Record the visit (no scan happened)' }}</label>
                                <input name="reason" class="form-control" placeholder="Reason" required minlength="3" maxlength="255">
                                <button class="btn btn-outline-primary" type="submit">{{ $c->isAttendance() ? 'Mark attended and complete' : 'Mark attended' }}</button>
                            </form>
                        @endif

                        @if ($c->status === \App\Domain\Collaboration\Status::Disputed)
                            <form method="POST" action="{{ route('admin.collaborations.no-show', $c) }}" class="d-flex flex-column gap-2">
                                @csrf
                                <label class="form-label mb-0" for="no-show-reason">They did not come: the no-show stands</label>
                                <input id="no-show-reason" name="reason" class="form-control" placeholder="Reason" required minlength="3" maxlength="255">
                                <button class="btn btn-outline-primary" type="submit">Confirm the no-show</button>
                            </form>
                        @endif

                        @if (in_array($c->status, $c->is_gift ? [\App\Domain\Collaboration\Status::Confirmed] : [\App\Domain\Collaboration\Status::CheckedIn, \App\Domain\Collaboration\Status::Delivered], true))
                            <form method="POST" action="{{ route('admin.collaborations.complete', $c) }}" class="d-flex flex-column gap-2">
                                @csrf
                                <label class="form-label mb-0">Complete without the delivery or approval step</label>
                                <input name="reason" class="form-control" placeholder="Reason" required minlength="3" maxlength="255">
                                <button class="btn btn-outline-primary" type="submit">Mark completed</button>
                            </form>
                        @endif

                        @if ($c->status->isActive())
                            <form method="POST" action="{{ route('admin.collaborations.cancel', $c) }}" class="d-flex flex-column gap-2" onsubmit="return confirm('Cancel this booking for both parties?')">
                                @csrf
                                <label class="form-label mb-0" for="reason">Cancel this booking</label>
                                <input id="reason" name="reason" class="form-control" placeholder="Reason, shown in the history" required minlength="3" maxlength="255">
                                <button class="btn btn-danger" type="submit">Cancel booking</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-7">
            @if (! $c->is_gift && $c->status === \App\Domain\Collaboration\Status::Completed)
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Ratings</h3></div>
                    <form method="POST" action="{{ route('admin.collaborations.rate', $c) }}" class="card-body">
                        @csrf
                        <p class="text-secondary">1 to 5 stars; 4 and 5 count as positive for a creator's status. A change counts at once. "Not rated" lets that side rate again. Members see the ratings when both are in, or 7 days after the completion.</p>
                        <div class="row g-2">
                            @foreach (['brand_stars' => 'The brand about the creator', 'creator_stars' => 'The creator about the brand'] as $field => $text)
                                <div class="col-sm-6">
                                    <label class="form-label" for="{{ $field }}">{{ $text }}</label>
                                    <select id="{{ $field }}" name="{{ $field }}" class="form-select">
                                        <option value="" {{ $c->{$field} === null ? 'selected' : '' }}>Not rated</option>
                                        @foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}" {{ (int) $c->{$field} === $n ? 'selected' : '' }}>{{ $n }} {{ $n === 1 ? 'star' : 'stars' }}</option>@endforeach
                                    </select>
                                </div>
                            @endforeach
                            <div class="col-sm"><input name="reason" class="form-control" placeholder="Reason" aria-label="Reason" required minlength="3" maxlength="255"></div>
                            <div class="col-sm-auto"><button class="btn btn-outline-primary w-100" type="submit">Save ratings</button></div>
                        </div>
                    </form>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h3 class="card-title">History</h3></div>
                <div class="list-group list-group-flush">
                    @foreach ($c->events as $e)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <strong>{{ $label($e->type) }}</strong>
                                <span class="text-secondary">{!! $stamp($e->created_at) !!}</span>
                            </div>
                            <div class="text-secondary small">
                                {{ $actorName($e) }}{{ $e->person_name ? ' ('.$e->person_name.')' : '' }}
                                @if ($e->from_status !== $e->to_status) &middot; @if ($e->from_status){{ $status($e->from_status) }} &rarr; @endif{{ $status($e->to_status) }}@endif
                                @if (! empty($e->payload['method'])) &middot; by {{ match ($e->payload['method']) { 'card' => 'Member card', 'card_number' => 'card number', 'answer' => 'answering afterwards', 'walk_in' => 'a walk-in', default => 'admin' } }}@endif
                                @if (! empty($e->payload['starts_at'])) &middot; to {{ ! empty($e->payload['any_time']) ? \Illuminate\Support\Carbon::parse($e->payload['starts_at'])->format('d.m.Y').' (any time)' : '' }}@if (empty($e->payload['any_time']))<time data-local datetime="{{ $e->payload['starts_at'] }}">{{ \Illuminate\Support\Carbon::parse($e->payload['starts_at'])->utc()->format('d.m.Y H:i') }} UTC</time>@endif @endif
                                @if (! empty($e->payload['late'])) &middot; late @endif
                                @if (! empty($e->payload['reason'])) &middot; {{ $e->payload['reason'] }} @endif
                                @if (! empty($e->payload['note'])) &middot; {{ $e->payload['note'] }} @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="card mt-3">
                <div class="card-header"><h3 class="card-title">Messages ({{ $messages->count() }})</h3></div>
                <div class="list-group list-group-flush">
                    @forelse ($messages as $m)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <div>
                                <strong>{{ $m->sender->displayName() }}</strong>{{ $m->author && ! $m->author->is($m->sender) ? ' ('.$m->author->name.')' : '' }}
                                <span class="text-secondary small">{!! $stamp($m->created_at) !!}@if ($m->edited_at) &middot; edited @endif</span>
                                <div>
                                    @if ($m->isGone()) <em class="text-secondary">{{ $m->removed_by_admin_at ? 'Removed by admin' : 'Unsent' }}</em>@endif
                                    @unless ($m->isGone()) {{ $m->body }} @endunless
                                    @if ($m->isGone())
                                    @elseif ($m->attachment_lat !== null)
                                        <a class="badge bg-green-lt" href="https://www.openstreetmap.org/?mlat={{ $m->attachment_lat }}&mlon={{ $m->attachment_lng }}#map=17/{{ $m->attachment_lat }}/{{ $m->attachment_lng }}" target="_blank" rel="noopener noreferrer">Location</a>
                                    @elseif ($m->attachment_path)
                                        <a class="badge bg-blue-lt" href="{{ route('admin.collab-messages.attachment', $m) }}" target="_blank" rel="noopener">{{ $m->attachment_name ? 'File: '.$m->attachment_name : 'Photo' }}</a>
                                    @endif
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
