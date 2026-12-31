@php
    $statusLabels = \App\Domain\Collaboration\Reputation::LABELS;
@endphp
<div class="row">
    <div class="l6">
<div class="card">
    <div class="card-head"><h2 class="card-title">Status</h2></div>
<form method="POST" action="{{ route('admin.users.status.update', $editedUser) }}" class="vstack">
            @csrf
            <label class="field-label">Status</label>
            <select name="status" class="select">
                <option value="auto" {{ ($standing['set_by_admin'] ?? false) ? '' : 'selected' }}>Automatic (the rules give {{ $statusLabels[$standing['earned']] ?? '—' }})</option>
                @foreach ($statusLabels as $value => $label)
                    <option value="{{ $value }}" {{ ($standing['set_by_admin'] ?? false) && $standing['status'] === $value ? 'selected' : '' }}>{{ $label }}, set by admin</option>
                @endforeach
            </select>
            <p class="muted small">A status set here stays, whatever the member's collaborations, until you choose Automatic again. It decides the card's status, its finishes and shimmers, and Instant Book.</p>
            <button type="submit" class="btn btn--ghost">Save status</button>
        </form>
</div>
<div class="card">
    <div class="card-head"><h2 class="card-title">Card number</h2></div>
<form method="POST" action="{{ route('admin.users.card-number.update', $editedUser) }}">
            @csrf
            
            <div class="flex wrap">
                <input type="text" name="card_number" id="card-number" aria-label="Card number" class="input code @error('card_number') is-invalid @enderror" inputmode="numeric" maxlength="9" value="{{ old('card_number', trim(chunk_split($editedUser->cardNumber(), 4, ' '))) }}">
                <button type="submit" class="btn btn--ghost grow">Save</button>
                <button type="submit" name="next" value="1" class="btn btn--ghost nowrap grow" onclick="return confirm('Give this card another number?');">New number</button>
            </div>
            @error('card_number')<div class="bad small mt-1">{{ $message }}</div>@enderror
            <div class="field-help">Never begins with 0 or 2. The member isn’t told; the QR code stays the same.</div>
        </form>
</div>
    </div>
    <div class="l6">
<div class="card">
    <div class="card-head"><h2 class="card-title">Look of the card</h2></div>
<form method="POST" action="{{ route('admin.users.card.update', $editedUser) }}" class="vstack">
            @csrf
            <label class="field-label">Card finish</label>
            <select name="card_finish" class="select">
                @foreach (\App\Domain\Collaboration\CardStyle::FINISHES as $status => $finishes)
                    <optgroup label="{{ \App\Domain\Collaboration\Reputation::LABELS[$status] }}">
                        @foreach ($finishes as $finish)
                            <option value="{{ $finish }}" {{ $editedUser->card_finish === $finish ? 'selected' : '' }}>{{ \App\Domain\Collaboration\CardStyle::LABELS[$finish] }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <label class="field-label">Shimmer</label>
            <select name="card_shimmer" class="select">
                @foreach (\App\Domain\Collaboration\CardStyle::SHIMMERS as $status => $shimmers)
                    @foreach ($shimmers as $shimmer)
                        <option value="{{ $shimmer }}" {{ $editedUser->card_shimmer === $shimmer ? 'selected' : '' }}>{{ \App\Domain\Collaboration\CardStyle::LABELS[$shimmer] }} ({{ \App\Domain\Collaboration\Reputation::LABELS[$status] }})</option>
                    @endforeach
                @endforeach
            </select>
            <p class="muted small">The card shows a finish or shimmer only while the member's status includes it; until then it shows Electric and Matte.</p>
            <button type="submit" class="btn btn--ghost">Save card</button>
        </form>
</div>
    </div>
</div>
