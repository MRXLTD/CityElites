<?php

namespace App\Models;

use App\Support\PublicCode;
use Illuminate\Database\Eloquent\Model;

/**
 * Who held a card that was cancelled (Leave → Cancel my card, a year paused,
 * or an admin deleting the account). Kept so a later application can be
 * reviewed; its number and its username are never given out again
 * (User::cardNumber(), User::usernameIsFree()).
 */
class CancelledCard extends Model
{
    public const HOW = ['member' => 'Cancelled by the member', 'inactive' => 'A year paused', 'admin' => 'Deleted by an admin'];

    protected $guarded = [];

    protected $casts = ['joined_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public static function hadUsername(string $username): bool
    {
        return self::query()->whereRaw('lower(username) = ?', [mb_strtolower($username)])->whereIn('account_type', ['influencer', 'brand'])->exists();
    }

    /** By username or code: a link to somebody who was here. */
    public static function wasAt(string $name): bool
    {
        return PublicCode::isCode($name) ? self::query()->where('code', $name)->whereIn('account_type', ['influencer', 'brand'])->exists() : self::hadUsername($name);
    }

    public static function forEmail(string $email): ?self
    {
        return self::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->latest('cancelled_at')->first();
    }
}
