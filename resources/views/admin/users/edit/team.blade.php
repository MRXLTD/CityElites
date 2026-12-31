@if ($editedUser->brandProfile)
<div class="card">
            <div class="card-head"><h2 class="card-title">Team ({{ $team->count() }})</h2></div>
            <div class="table-scroll">
                <table class="table">
                    <tbody>
                        @foreach ($team as $seat)
                            <tr>
                                <td>
                                    @if ($seat->user->is($editedUser)){{ $seat->user->name }}@else<a href="{{ route('admin.users.edit', $seat->user) }}">{{ $seat->user->name }}</a>@endif
                                    <span class="badge {{ $seat->main ? 'info' : '' }} ms-1">{{ ucfirst($seat->access()) }}</span>
                                    @if ($seat->user->isSuspended() && ! $seat->user->is($editedUser))<span class="badge danger ms-1">Suspended</span>@endif
                                    <div class="muted small">{{ $seat->user->email }}</div>
                                </td>
                                <td class="muted">{{ $seat->all_locations ? 'All locations' : $seat->locations->map(fn ($l) => $l->label())->implode(' · ') }}</td>
                                <td class="fit">
                                    @unless ($seat->main)
                                        <div class="flex end">
                                        <form method="POST" action="{{ route('admin.users.team.role', [$editedUser, $seat]) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="role" value="{{ $seat->isManager() ? 'staff' : 'manager' }}">
                                            <button type="submit" class="btn btn--sm">{{ $seat->isManager() ? 'Make staff' : 'Make manager' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.users.team.owner', [$editedUser, $seat]) }}" onsubmit="return confirm(@js('Make '.$seat->user->name.' the owner of this brand? The owner until now goes on as a manager and has to log in again.'));">
                                            @csrf
                                            <button type="submit" class="btn btn--sm">Make owner</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.users.team.destroy', [$editedUser, $seat]) }}" onsubmit="return confirm(@js('Take '.$seat->user->name.' out of the team? They are signed out at once.'));">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn--sm btn--outline-danger">Remove</button>
                                        </form>
                                        </div>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                        @foreach ($teamInvites as $invite)
                            <tr>
                                <td>{{ $invite->email }}<div class="muted small">{{ ucfirst($invite->role) }}, invited {{ $invite->sent_at->diffForHumans() }}{{ $invite->expires_at->isPast() ? ', the link has expired' : '' }}</div></td>
                                <td class="muted">Not joined yet</td>
                                <td class="fit">
                                    <form method="POST" action="{{ route('admin.users.team-invites.destroy', [$editedUser, $invite]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn--sm btn--outline-danger">Withdraw</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
@endif
@if ($worksFor->isNotEmpty())
        <div class="card">
            <div class="card-head"><h2 class="card-title">{{ $editedUser->brandProfile ? 'Also works for' : 'Works for' }}</h2></div>
            <div class="list">
                @foreach ($worksFor as $seat)
                    <a class="list-item" href="{{ route('admin.users.edit', $seat->brand->user) }}">{{ $seat->brand->business_name }}@if ($seat->main) <span class="badge {{ $seat->main ? 'info' : '' }} ms-1">{{ ucfirst($seat->access()) }}</span>@endif</a>
                @endforeach
            </div>
        </div>
    @endif
