<?php

namespace App\Models;

use App\Services\ImageCropService;
use App\Services\Uploads;
use Illuminate\Database\Eloquent\Model;

/**
 * One of a member's photos. The first (`position` 0) is the main one, which the
 * profile's `profile_image` repeats for every list; ProfilePhotos keeps both the
 * same. Its files go with it.
 *
 * @property int $id
 * @property int $user_id
 * @property int $position
 * @property string $path
 * @property ?string $whole the whole picture (private disk), for its member alone
 * @property ?array{x: float, y: float, width: float, height: float} $frame
 */
class ProfilePhoto extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['position' => 'integer', 'frame' => 'array'];

    protected static function booted(): void
    {
        static::updated(fn (self $p) => Uploads::drop(array_diff([$p->getOriginal('path'), $p->getOriginal('whole')], $p->files())));
        static::deleted(fn (self $p) => Uploads::drop($p->files()));
    }

    /** @return list<string> */
    public function files(): array
    {
        return array_values(array_filter([$this->path, $this->whole]));
    }

    public function url(): string
    {
        return asset($this->path);
    }

    /** As large as we have it. */
    public function largeUrl(): string
    {
        return asset((string) ImageCropService::largest($this->path));
    }
}
