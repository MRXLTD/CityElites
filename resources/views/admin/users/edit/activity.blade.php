<div class="row">
    <div class="l6">
@if ($type !== 'admin')
<div class="card">
            <div class="card-head"><h2 class="card-title">Recent notifications</h2></div>
            <div class="list">
                @forelse ($notifications as $n)
                    <div class="list-item">
                        <div class="flex between">
                            <span class="{{ $n->read_at ? 'muted' : '' }}">{{ $n->title }}</span>
                            <span class="muted small nowrap"><time data-local datetime="{{ $n->created_at->toIso8601String() }}">{{ $n->created_at->format('d.m.Y H:i') }} UTC</time></span>
                        </div>
                        @if ($n->body)<div class="muted small">{{ \Illuminate\Support\Str::limit($n->body, 90) }}</div>@endif
                    </div>
                @empty
                    <div class="list-item muted">No notifications yet.</div>
                @endforelse
            </div>
        </div>
@endif
    </div>
    <div class="{{ $type === 'admin' ? 'l8' : 'l6' }}">
<div class="card">
        <div class="card-head">
            <h2 class="card-title">Emails and push</h2>
        </div>
        @php
            $pushDevices = $editedUser->pushSubscriptions()->latest()->get();
            $phones = $editedUser->devices()->latest()->get();
            $switchedOff = collect(\App\Domain\Notices\NoticeKind::settings($editedUser));
            $off = array_filter(['Emails' => $switchedOff->where('email', false)->pluck('label')->implode(', '), 'Push' => $editedUser->account_type === 'admin' ? '' : $switchedOff->where('push', false)->pluck('label')->implode(', ')]);
        @endphp
        <div class="card-body">
            @foreach ($off as $channel => $kinds)
                <p class="mb-2">{{ $channel }} they turned off: <strong>{{ $kinds }}</strong></p>
            @endforeach
            @forelse ($pushDevices as $device)
                <div class="flex mb-2">
                    <div class="grow">
                        <div>{{ $device->deviceLabel() }}</div>
                        <div class="muted small">
                            Added @include('admin.partials.when', ['at' => $device->created_at, 'day' => true])
                            · Last delivered {{ $device->last_used_at?->diffForHumans() ?? 'never' }}
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.users.push.destroy', [$editedUser, $device]) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn--sm btn--outline-danger">Remove</button>
                    </form>
                </div>
            @empty
                @if ($phones->isEmpty())<p class="muted">Push isn't turned on for any device.</p>@endif
            @endforelse
            @foreach ($phones as $phone)
                <div class="flex mb-2">
                    <div class="grow">
                        <div>iPhone app{{ $phone->app_version ? ' '.$phone->app_version : '' }}</div>
                        <div class="muted small">
                            Added @include('admin.partials.when', ['at' => $phone->created_at, 'day' => true])
                            · Last delivered {{ $phone->last_used_at?->diffForHumans() ?? 'never' }}
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.users.devices.destroy', [$editedUser, $phone]) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn--sm btn--outline-danger">Remove</button>
                    </form>
                </div>
            @endforeach

            @if ($pushDevices->isNotEmpty() || $phones->isNotEmpty())
                <form method="POST" action="{{ route('admin.users.push.test', $editedUser) }}" class="mt-3">
                    @csrf
                    <button type="submit" class="btn btn--ghost full">
                        <i class="ti ti-bell" aria-hidden="true"></i> Send a test
                    </button>
                </form>
            @endif
        </div>
    </div>
@if ($type !== 'admin')
@if ($reports->isNotEmpty() || $blocks->isNotEmpty())
            <div class="card">
                <div class="card-head"><h2 class="card-title">Reports and blocks</h2></div>
                <div class="list">
                    @foreach ($reports as $report)
                        <a class="list-item" href="{{ route('admin.reports.show', $report) }}">Reported: {{ \App\Domain\Trust\Report::REASONS[$report->reason] ?? $report->reason }} <span class="muted small">{{ \App\Domain\Trust\Report::STATUSES[$report->status] ?? $report->status }}, {{ $report->created_at->diffForHumans() }}</span></a>
                    @endforeach
                    @foreach ($blocks as $block)
                        @if ($block->blocked)<a class="list-item" href="{{ route('admin.users.edit', $block->blocked) }}">Has blocked {{ $block->blocked->displayName() }} <span class="muted small">{{ $block->created_at->diffForHumans() }}</span></a>@endif
                    @endforeach
                </div>
            </div>
        @endif
@endif
    </div>
</div>
