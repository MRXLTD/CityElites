<?php

namespace App\Domain\Collaboration;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** One link or picture a creator hands in for a booking (user decision 2026-12-25: up to ten of each). */
class DeliveryItem extends Model
{
    public const MAX = 10;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** A picture goes with its row. */
    protected static function booted(): void
    {
        static::deleted(function (self $item) {
            if ($item->path !== null) {
                Storage::disk('local')->delete($item->path);
            }
        });
    }

    public function collaboration(): BelongsTo
    {
        return $this->belongsTo(Collaboration::class);
    }

    /** Where a booking's pictures are kept: private, only for the two sides and our team. */
    public static function folder(int $collaborationId): string
    {
        return "deliveries/{$collaborationId}";
    }
}
