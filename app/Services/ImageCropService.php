<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Admin-only counterpart to the interactive crop pipelines in
 * CampaignController::uploadCoverImage() / Brand|InfluencerOnboardingController
 * ::uploadProfileImage() — same GD decode/resample/webp-encode approach, but
 * with no client-supplied crop rectangle: Tabler/admin has no AppKit JS and
 * building an interactive cropper there isn't worth it for an admin
 * convenience upload, so this always takes a CENTERED crop to the target
 * aspect ratio instead. Those three existing endpoints are left untouched —
 * this is a separate, net-new code path used only by the admin controllers.
 */
class ImageCropService
{
    /**
     * @return array{path: string, url: string}
     */
    public function saveCentered(UploadedFile $file, string $publicSubdir, int $width, int $height): array
    {
        $sourceImage = @imagecreatefromstring(file_get_contents($file->getRealPath()));

        abort_unless((bool) $sourceImage, 422, 'That image could not be processed. Please choose a JPEG, PNG, or WEBP photo.');

        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);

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

        imagedestroy($sourceImage);

        $filename = Str::uuid().'.webp';

        Storage::disk('public')->makeDirectory($publicSubdir);
        imagewebp($output, Storage::disk('public')->path($publicSubdir.'/'.$filename), 82);
        imagedestroy($output);

        $relativePath = 'storage/'.$publicSubdir.'/'.$filename;

        return [
            'path' => $relativePath,
            'url' => asset($relativePath),
        ];
    }
}
