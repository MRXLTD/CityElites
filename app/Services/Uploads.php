<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\ProfilePhoto;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A picture or file goes with what it belonged to (user decision 2026-12-26).
 * Public photos are deleted as soon as they are replaced or their owner is
 * deleted (`drop`); `sweep` takes away what is left: photos added to an
 * invitation that was never published, and whatever was missed.
 */
final class Uploads
{
    /** Where the public photos are: nothing outside these is ever deleted. */
    private const PHOTOS = ['brands', 'influencers', 'campaigns'];

    /** The whole pictures behind the profile photos, for their members alone (ProfilePhoto). */
    public const ORIGINALS = 'photo-originals';

    /** Private files, and the columns that name them. */
    private const PRIVATE = [
        'chat' => ['collab_messages', 'attachment_path'],
        'deliveries' => ['delivery_items', 'path'],
        'support' => ['support_messages', 'attachment_path'],
        'membership-proofs' => ['membership_requests', 'proof_path'],
        self::ORIGINALS => ['profile_photos', 'whole'],
    ];

    /** A photo waiting for its invitation is kept for a day (POST /house/covers). */
    private const WAITING_HOURS = 26;

    /** More than this at once, and more than half of a folder, is a mistake of ours rather than leftovers. */
    private const SUSPICIOUS = 25;

    /** Whose a photo is that waits for its invitation; its token is the file's name. */
    public static function waitingKey(string $token): string
    {
        return 'house-cover:'.$token;
    }

    /**
     * Deletes photos nothing uses any more, once what let go of them is saved.
     *
     * @param  iterable<string|null>  $paths  as they are stored: "storage/brands/….webp", or "photo-originals/brands/….webp" on the private disk
     */
    public static function drop(iterable $paths): void
    {
        $paths = collect($paths)->filter(fn ($p) => is_string($p) && (self::isPhoto($p) || self::isOriginal($p)))->unique()->values();
        if ($paths->isNotEmpty()) {
            DB::afterCommit(fn () => $paths->reject(fn (string $p) => self::inUse($p))
                ->each(fn (string $p) => self::isOriginal($p) ? Storage::disk('local')->delete($p) : self::deletePhoto($p)));
        }
    }

    /**
     * Daily.
     *
     * @param  bool  $sure  delete however many there are
     * @return array<string, int> files deleted per folder
     */
    public static function sweep(bool $sure = false): array
    {
        $gone = [];
        $doubtful = [];
        // Another database beside the live files would find none of them in use.
        if (! app()->isProduction() && ! str_contains(Storage::disk('public')->path(''), 'framework/testing')) {
            return $gone;
        }

        $photos = self::photosInUse();
        foreach (self::PHOTOS as $folder) {
            self::clear('public', $folder, fn (string $file) => isset($photos[self::usual($file)]), $sure, $gone, $doubtful);
        }
        foreach (self::PRIVATE as $folder => [$table, $column]) {
            $kept = DB::table($table)->whereNotNull($column)->pluck($column)->flip();
            self::clear('local', $folder, fn (string $file) => $kept->has($file), $sure, $gone, $doubtful);
        }
        if ($doubtful) {
            throw new RuntimeException('Unused files were left alone, there are too many to be true: '.implode(', ', $doubtful));
        }

        return $gone;
    }

    /**
     * @param  callable(string): bool  $used
     * @param  array<string, int>  $gone
     * @param  list<string>  $doubtful
     */
    private static function clear(string $disk, string $folder, callable $used, bool $sure, array &$gone, array &$doubtful): void
    {
        $files = Storage::disk($disk);
        $all = $files->allFiles($folder);
        $before = now()->subHours(self::WAITING_HOURS)->getTimestamp();
        $left = array_values(array_filter($all, fn (string $f) => ! $used($f) && $files->lastModified($f) < $before));
        if (! $sure && count($left) > self::SUSPICIOUS && count($left) > count($all) / 2) {
            $doubtful[] = $folder.' ('.count($left).' of '.count($all).')';

            return;
        }
        foreach ($left as $file) {
            $disk === 'public' ? self::deletePhoto('storage/'.self::usual($file)) : $files->delete($file);
        }
        if ($left) {
            $gone[$folder] = count($left);
        }
    }

    private static function isPhoto(string $path): bool
    {
        return (bool) preg_match('#^storage/('.implode('|', self::PHOTOS).')/[\w.-]+$#', $path) && ! str_contains($path, '..');
    }

    private static function isOriginal(string $path): bool
    {
        return (bool) preg_match('#^'.self::ORIGINALS.'/(brands|influencers)/[\w-]+\.webp$#', $path);
    }

    /** The larger copy of a profile photo belongs to the photo itself. */
    private static function usual(string $file): string
    {
        return (string) preg_replace('/-large(\.\w+)$/', '$1', $file);
    }

    private static function deletePhoto(string $path): void
    {
        $file = Str::after($path, 'storage/');
        Storage::disk('public')->delete([$file, (string) preg_replace('/(\.\w+)$/', '-large$1', $file)]);
        // Taken out of an invitation again, it has to be added again.
        Cache::forget(self::waitingKey(pathinfo($file, PATHINFO_FILENAME)));
        // An update of somebody who is gone still names their photo.
        AppNotification::query()->where('image_url', asset($path))->update(['image_url' => null]);
    }

    private static function inUse(string $path): bool
    {
        if (self::isOriginal($path)) {
            return ProfilePhoto::query()->where('whole', $path)->exists();
        }

        return BrandProfile::query()->where('profile_image', $path)->exists()
            || InfluencerProfile::query()->where('profile_image', $path)->exists()
            || ProfilePhoto::query()->where('path', $path)->exists()
            || Offer::query()->where('feature_image', $path)->orWhereJsonContains('gallery', $path)->exists();
    }

    /** @return array<string, true> by their place on the disk */
    private static function photosInUse(): array
    {
        $paths = [
            ...BrandProfile::query()->whereNotNull('profile_image')->pluck('profile_image'),
            ...InfluencerProfile::query()->whereNotNull('profile_image')->pluck('profile_image'),
            ...ProfilePhoto::query()->pluck('path'),
            ...Offer::query()->get(['id', 'feature_image', 'gallery'])->flatMap(fn (Offer $o) => $o->imagePaths()),
        ];

        return array_fill_keys(array_map(fn (string $p) => Str::after($p, 'storage/'), $paths), true);
    }
}
