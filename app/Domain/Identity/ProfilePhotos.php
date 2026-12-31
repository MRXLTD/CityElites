<?php

namespace App\Domain\Identity;

use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\ProfilePhoto;
use App\Models\User;
use App\Services\ImageCropService;
use App\Services\Uploads;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Up to five photos of a creator or a brand, the main one first (user decision 2026-12-26). */
final class ProfilePhotos
{
    public const MAX = 5;

    /** The longer side of the picture kept behind a photo. */
    private const ORIGINAL = 2400;

    public function __construct(private readonly ImageCropService $images) {}

    public static function profile(User $user): InfluencerProfile|BrandProfile|null
    {
        return $user->account_type === 'brand' ? $user->brandProfile : $user->influencerProfile;
    }

    /** @param array{x: float, y: float, width: float, height: float}|null $frame */
    public function add(User $user, UploadedFile $photo, ?UploadedFile $original, ?array $frame): void
    {
        if (($count = $this->all($user)->count()) >= self::MAX) {
            throw ValidationException::withMessages(['photo' => w('You have {max} photos. Remove one to add another.', ['max' => self::MAX])]);
        }
        $files = $this->files($user, $photo, $original, $frame);
        $this->change($user, function () use ($user, $files) {
            // Two at once: the second is refused here, its files go with the daily clean-up.
            $now = $this->all($user);
            if ($now->count() >= self::MAX) {
                throw ValidationException::withMessages(['photo' => w('You have {max} photos. Remove one to add another.', ['max' => self::MAX])]);
            }
            ProfilePhoto::query()->create(['user_id' => $user->id, 'position' => $now->isEmpty() ? 0 : $now->max('position') + 1, ...$files]);
        });
    }

    /**
     * Another picture in its place, or another part of the same one (`$reframed`).
     *
     * @param  array{x: float, y: float, width: float, height: float}|null  $frame
     */
    public function replace(User $user, ProfilePhoto $old, UploadedFile $photo, ?UploadedFile $original, ?array $frame, bool $reframed = false): void
    {
        $files = $this->files($user, $photo, $original, $frame);
        if ($reframed && ! $original) {
            // A photo from before there was more of it: what everybody saw is the whole of it.
            $files['whole'] = $old->whole ?? $this->images->keepWhole($old->path, Uploads::ORIGINALS.'/'.self::folder($user));
            $files['frame'] = $frame;
        }
        $this->change($user, fn () => $old->update($files));
    }

    /** The main photo in one step (the first setup, the admin, older iPhone builds). */
    public function setMain(User $user, UploadedFile $photo, ?UploadedFile $original = null, ?array $frame = null): void
    {
        $main = $this->all($user)->first();
        $main ? $this->replace($user, $main, $photo, $original, $frame) : $this->add($user, $photo, $original, $frame);
    }

    public function makeMain(User $user, ProfilePhoto $photo): void
    {
        $this->change($user, function () use ($user, $photo) {
            $photo->update(['position' => 0]);
            $this->all($user)->reject(fn (ProfilePhoto $p) => $p->is($photo))->values()->each(fn (ProfilePhoto $p, int $i) => $p->update(['position' => $i + 1]));
        });
    }

    /** @param list<int> $ids every photo of theirs, the main one first */
    public function order(User $user, array $ids): void
    {
        $this->change($user, function () use ($user, $ids) {
            $photos = $this->all($user)->keyBy('id');
            if ($photos->count() !== count($ids) || $photos->only($ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['ids' => w('Your photos have changed since. Please try again.')]);
            }
            foreach ($ids as $i => $id) {
                $photos[$id]->update(['position' => $i]);
            }
        });
    }

    /** @param bool $last also the only one there is (our team); a member keeps one */
    public function remove(User $user, ProfilePhoto $photo, bool $last = false): void
    {
        $this->change($user, function () use ($user, $photo, $last) {
            if (! $last && $this->all($user)->count() < 2) {
                throw ValidationException::withMessages(['photo' => w('Your profile needs a photo. Change it instead.')]);
            }
            $photo->delete();
            $this->all($user)->values()->each(fn (ProfilePhoto $p, int $i) => $p->update(['position' => $i]));
        });
    }

    /** Somebody wrote the profile's own column: the list follows it. */
    public static function follow(InfluencerProfile|BrandProfile $profile): void
    {
        $photos = $profile->photos();
        if (! $profile->profile_image) {
            $photos->each(fn (ProfilePhoto $p) => $p->delete());

            return;
        }
        $main = $photos->first();
        if (! $main) {
            ProfilePhoto::query()->create(['user_id' => $profile->user_id, 'position' => 0, 'path' => $profile->profile_image]);
        } elseif ($main->path !== $profile->profile_image) {
            $main->update(['path' => $profile->profile_image, 'whole' => null, 'frame' => null]);
        }
    }

    /** @return Collection<int, ProfilePhoto> */
    private function all(User $user): Collection
    {
        return ProfilePhoto::query()->where('user_id', $user->id)->orderBy('position')->orderBy('id')->get();
    }

    private function change(User $user, \Closure $act): void
    {
        DB::transaction(function () use ($user, $act) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $act();
            $profile = self::profile($user)?->fresh();
            $first = $this->all($user)->first()?->path;
            if ($profile && $profile->profile_image !== $first) {
                $profile->update(['profile_image' => $first]);
            }
            if ($profile instanceof BrandProfile) {
                $profile->completeIfReady();
            }
        });
    }

    /** @return array{path: string, whole: string|null, frame: array<string, float>|null} */
    private function files(User $user, UploadedFile $photo, ?UploadedFile $original, ?array $frame): array
    {
        $folder = self::folder($user);
        $whole = $original ? $this->images->saveWhole($original, Uploads::ORIGINALS.'/'.$folder, self::ORIGINAL) : null;

        return ['path' => $this->images->saveProfile($photo, $folder)['path'], 'whole' => $whole, 'frame' => $whole ? $frame : null];
    }

    private static function folder(User $user): string
    {
        return $user->account_type === 'brand' ? 'brands' : 'influencers';
    }
}
