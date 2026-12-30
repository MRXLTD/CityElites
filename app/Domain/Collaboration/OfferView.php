<?php

namespace App\Domain\Collaboration;

use Illuminate\Database\Eloquent\Model;

/** A creator has opened an invitation, once however often: the brand sees only how many did. */
class OfferView extends Model
{
    protected $table = 'offer_views';

    protected $guarded = [];

    public $timestamps = false;

    public $incrementing = false;

    public static function seen(int $offerId, int $userId): void
    {
        self::query()->insertOrIgnore(['offer_id' => $offerId, 'user_id' => $userId, 'created_at' => now()]);
    }
}
