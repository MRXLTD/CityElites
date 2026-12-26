<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a member says about themselves (Domain\Identity\About knows the rules).
 *
 * @property int $user_id
 * @property ?string $intro
 * @property ?list<array{key: string, answer: string}> $answers
 * @property ?array<string, string> $details
 * @property ?list<array{day: int, opens: string|null, closes: string|null}> $hours
 * @property ?list<array{name: string|null, url: string}> $links
 * @property ?string $more
 */
class ProfileAbout extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['answers' => 'array', 'details' => 'array', 'hours' => 'array', 'links' => 'array'];
}
