<?php

namespace App\Models\Concerns;

use App\Domain\Identity\ProfilePhotos;
use App\Models\ProfileAbout;
use App\Models\ProfilePhoto;
use App\Services\Uploads;
use Illuminate\Database\Eloquent\Collection;

/** `profile_image` is the main one of up to five photos (ProfilePhoto); whoever changes one of the two changes both. */
trait HasProfilePhoto
{
    protected static function bootHasProfilePhoto(): void
    {
        static::created(fn (self $p) => $p->profile_image ? ProfilePhotos::follow($p) : null);
        static::updated(function (self $p): void {
            if ($p->wasChanged('profile_image')) {
                ProfilePhotos::follow($p);
                Uploads::drop([$p->getOriginal('profile_image')]);
            }
        });
        static::deleted(function (self $p): void {
            $p->photos()->each(fn (ProfilePhoto $photo) => $photo->delete());
            ProfileAbout::query()->whereKey($p->user_id)->delete();
            Uploads::drop([$p->profile_image]);
        });
    }

    /** @return Collection<int, ProfilePhoto> the main one first */
    public function photos(): Collection
    {
        return ProfilePhoto::query()->where('user_id', $this->user_id)->orderBy('position')->orderBy('id')->get();
    }

    /** @return list<string> */
    public function photoFiles(): array
    {
        return [...array_filter([$this->profile_image]), ...$this->photos()->flatMap(fn (ProfilePhoto $p) => $p->files())->all()];
    }

    public function profileImageUrl(): ?string
    {
        return $this->profile_image ? asset($this->profile_image) : null;
    }
}
