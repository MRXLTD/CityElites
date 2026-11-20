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

    public function endsAtOrDefault()
    {
        return $this->ends_at ?? $this->starts_at->copy()->addHours(6);
    }
}
