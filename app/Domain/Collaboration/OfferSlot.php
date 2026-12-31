<?php

namespace App\Domain\Collaboration;

use App\Models\Offer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfferSlot extends Model
{
    protected $table = 'offer_slots';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'any_time' => 'boolean',
            'instant_book' => 'boolean',
            'is_blackout' => 'boolean',
            'walk_in' => 'boolean',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function collaborations(): HasMany
    {
        return $this->hasMany(Collaboration::class, 'offer_slot_id');
    }

    /** Whether the date falls on that day, read in that moment's own zone. An any-time date is a calendar day anywhere. */
    public function isOn(\Carbon\CarbonInterface $localNow): bool
    {
        $day = $this->any_time ? $this->starts_at->toDateString() : $this->starts_at->copy()->setTimezone($localNow->getTimezone())->toDateString();

        return $day === $localNow->toDateString();
    }

    /** "any time between 10:00 and 18:00", or "any time". */
    public function anyTimeWords(): string
    {
        return $this->any_from === null ? w('any time') : w('any time between {from} and {until}', ['from' => $this->any_from, 'until' => $this->any_until]);
    }

    /** Places currently taken (confirmed and beyond). */
    public function heldCount(?int $exceptCollaborationId = null): int
    {
        return $this->collaborations()
            ->whereIn('status', Status::holdingValues())
            ->when($exceptCollaborationId, fn ($q) => $q->where('id', '!=', $exceptCollaborationId))
            ->count();
    }

    public function isFull(?int $exceptCollaborationId = null): bool
    {
        return $this->heldCount($exceptCollaborationId) >= $this->capacity;
    }

    /** Live bookings on this date (anything not yet ended): while there are any, the date cannot move or go. */
    public function activeCount(): int
    {
        return $this->collaborations()->whereIn('status', array_map(fn (Status $s) => $s->value, array_filter(Status::cases(), fn (Status $s) => $s->isActive())))->count();
    }

    /**
     * Slot columns from validated input (API or admin). Stored in UTC: a timed
     * slot converts from the offset it was sent with; an any-time slot keeps
     * its calendar day at 23:59 UTC.
     *
     * @param  array<string, mixed>  $slot
     * @return array<string, mixed>
     */
    public static function attributesFrom(array $slot): array
    {
        return [
            'starts_at' => ! empty($slot['any_time'])
                ? \Illuminate\Support\Carbon::parse(substr((string) $slot['starts_at'], 0, 10), 'UTC')->setTime(23, 59)
                : \Illuminate\Support\Carbon::parse($slot['starts_at'])->utc(),
            'any_time' => (bool) ($slot['any_time'] ?? false),
            // Between these hours, read on the clock of the place.
            'any_from' => ! empty($slot['any_time']) && ! empty($slot['any_until']) ? ($slot['any_from'] ?? null) : null,
            'any_until' => ! empty($slot['any_time']) && ! empty($slot['any_from']) ? ($slot['any_until'] ?? null) : null,
            'capacity' => (int) $slot['capacity'],
            'party_size_max' => (int) ($slot['party_size_max'] ?? 1),
            'instant_book' => (bool) ($slot['instant_book'] ?? false),
            'instant_min_tier' => ! empty($slot['instant_book']) ? ($slot['instant_status'] ?? null) : null,
        ];
    }
}
