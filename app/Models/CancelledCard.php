<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Who held a card that was cancelled (Leave → Cancel my card, a year paused,
 * or an admin deleting the account). Kept so a later application can be
 * reviewed; its number is never issued again (User::cardNumber()).
 */
class CancelledCard extends Model
{
    public const HOW = ['member' => 'Cancelled by the member', 'inactive' => 'A year paused', 'admin' => 'Deleted by an admin'];

    protected $guarded = [];

    protected $casts = ['joined_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public static function forEmail(string $email): ?self
    {
        return self::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->latest('cancelled_at')->first();
    }
}
