<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Every uploaded photo ends here: cropped to its place's size and saved as
 * WebP. The apps and the admin frame a photo before they send it (drag and
 * zoom), so the centred crop only cuts what came another way.
 */
class ImageCropService
{
    /**
     * @return array{path: string, url: string}
     */
    public function saveCentered(UploadedFile $file, string $publicSubdir, int $width, int $height): array
    {
        return $this->save($file, $publicSubdir, $width, $height, null);
    }

    /**
     * Crops to the given rectangle (source pixels, chosen in an interactive
     * cropper) — or centred to the target ratio when none is given — and
     * saves a WebP. The rectangle is clamped inside the decoded image: client
     * geometry is never trusted as is.
     *
     * @param  array{x: float|int, y: float|int, width: float|int, height: float|int}|null  $rect
     * @return array{path: string, url: string}
     */
    public function save(UploadedFile $file, string $publicSubdir, int $width, int $height, ?array $rect): array
    {
        $sourceImage = @imagecreatefromstring(file_get_contents($file->getRealPath()));

        abort_unless((bool) $sourceImage, 422, w('That image could not be processed. Please choose a JPEG, PNG, or WEBP photo.'));

        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);

        if ($rect !== null) {
            $cropX = (int) max(0, min((int) $rect['x'], $sourceWidth - 1));
            $cropY = (int) max(0, min((int) $rect['y'], $sourceHeight - 1));
            $cropWidth = (int) max(1, min((int) $rect['width'], $sourceWidth - $cropX));
            $cropHeight = (int) max(1, min((int) $rect['height'], $sourceHeight - $cropY));

            return $this->write($sourceImage, $publicSubdir, $width, $height, $cropX, $cropY, $cropWidth, $cropHeight);
        }

        $targetRatio = $width / $height;
        $sourceRatio = $sourceWidth / $sourceHeight;

        if ($sourceRatio > $targetRatio) {
            // Source is relatively wider than the target — crop its sides.
            $cropHeight = $sourceHeight;
            $cropWidth = (int) round($sourceHeight * $targetRatio);
            $cropX = (int) round(($sourceWidth - $cropWidth) / 2);
            $cropY = 0;
        } else {
            // Source is relatively taller than the target — crop top/bottom.
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $targetRatio);
            $cropX = 0;
            $cropY = (int) round(($sourceHeight - $cropHeight) / 2);
        }

        return $this->write($sourceImage, $publicSubdir, $width, $height, $cropX, $cropY, $cropWidth, $cropHeight);
    }

    /** A profile picture as it stands beside a name, and as it fills the top of a phone (user decision 2026-12-26). */
    public const PROFILE = 500;

    public const PROFILE_LARGE = 1200;

    /**
     * A profile picture, a square from the middle: the usual size, and next to
     * it a larger one for the top of the profile, never larger than it came.
     *
     * @return array{path: string, url: string}
     */
    public function saveProfile(UploadedFile $file, string $publicSubdir): array
    {
        $saved = $this->saveCentered($file, $publicSubdir, self::PROFILE, self::PROFILE);
        [$width, $height] = getimagesize($file->getRealPath()) ?: [0, 0];
        $side = min(self::PROFILE_LARGE, $width, $height);
        if ($side > self::PROFILE) {
            $large = $this->saveCentered($file, $publicSubdir, $side, $side);
            $files = Storage::disk('public');
            $files->move(self::onDisk($large['path']), self::onDisk(self::largeName($saved['path'])));
        }

        return $saved;
    }

    /** The larger one of a profile picture; the picture itself where there is none (from before 0.17.0, or it came small). */
    public static function largest(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $large = self::largeName($path);

        return Storage::disk('public')->exists(self::onDisk($large)) ? $large : $path;
    }

    private static function largeName(string $path): string
    {
        return (string) preg_replace('/(\.\w+)$/', '-large$1', $path);
    }

    private static function onDisk(string $path): string
    {
        return Str::after($path, 'storage/');
    }

    /** Pictures larger than this can't be opened in the memory a request has. */
    private const MAX_PIXELS = 40_000_000;

    /**
     * Keeps the whole picture, at most `$longest` pixels on its longer side, as
     * a WebP on the private disk: a delivery's screenshots and photos. Drawing
     * it anew also leaves out what a camera writes into a file, such as where
     * it was taken.
     *
     * @return string the path on the private disk
     */
    public function saveWhole(UploadedFile $file, string $folder, int $longest): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $size = @getimagesizefromstring($bytes) ?: [0, 0];
        abort_if($size[0] * $size[1] > self::MAX_PIXELS, 422, w('That picture is too large. Please choose a smaller one.'));
        $source = @imagecreatefromstring($bytes);
        abort_unless((bool) $source, 422, w('That image could not be processed. Please choose a JPEG, PNG, or WEBP photo.'));

        $source = $this->upright($source, $file);
        $scale = min(1, $longest / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $output = imagecreatetruecolor($width, $height);
        // A see-through screenshot stands on white, as in every photo app.
        imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
        imagecopyresampled($output, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        $path = $folder.'/'.Str::uuid().'.webp';
        Storage::disk('local')->makeDirectory($folder);
        imagewebp($output, Storage::disk('local')->path($path), 85);

        return $path;
    }

    /** A copy of a profile picture as everybody sees it, for its member's own folder; null when its file is gone. */
    public function keepWhole(?string $photo, string $folder): ?string
    {
        $bytes = $photo ? Storage::disk('public')->get(self::onDisk((string) self::largest($photo))) : null;
        if ($bytes === null) {
            return null;
        }
        $path = $folder.'/'.Str::uuid().'.webp';
        Storage::disk('local')->put($path, $bytes);

        return $path;
    }

    /** Turns a photo the way the camera was held. */
    private function upright(\GdImage $image, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data') || $file->getMimeType() !== 'image/jpeg') {
            return $image;
        }
        $turn = match ((int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $turn === 0 ? $image : (imagerotate($image, $turn, 0) ?: $image);
    }

    /**
     * @param  \GdImage  $sourceImage
     * @return array{path: string, url: string}
     */
    private function write($sourceImage, string $publicSubdir, int $width, int $height, int $cropX, int $cropY, int $cropWidth, int $cropHeight): array
    {
        $output = imagecreatetruecolor($width, $height);

        imagecopyresampled(
            $output,
            $sourceImage,
            0,
            0,
            $cropX,
            $cropY,
            $width,
            $height,
            $cropWidth,
            $cropHeight
        );


        $filename = Str::uuid().'.webp';

        Storage::disk('public')->makeDirectory($publicSubdir);
        imagewebp($output, Storage::disk('public')->path($publicSubdir.'/'.$filename), 82);

        $relativePath = 'storage/'.$publicSubdir.'/'.$filename;

        return [
            'path' => $relativePath,
            'url' => asset($relativePath),
        ];
    }
}
