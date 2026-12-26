<?php

namespace App\Domain\Site;

/** The photo of a profile or an invitation as a JPEG for link previews: not every messenger reads the WebP we keep. */
final class SharePicture
{
    public const PROFILE = 500;

    public const WIDTH = 1200;

    public const HEIGHT = 630;

    /** @return string|null the JPEG's bytes; null when the file is gone or can't be read */
    public static function make(string $file, bool $square): ?string
    {
        $source = is_file($file) ? @imagecreatefromstring((string) file_get_contents($file)) : false;
        if (! $source) {
            return null;
        }
        [$width, $height] = $square ? [self::PROFILE, self::PROFILE] : [self::WIDTH, self::HEIGHT];
        $scale = max($width / imagesx($source), $height / imagesy($source));
        $cut = [(int) round($width / $scale), (int) round($height / $scale)];
        $out = imagecreatetruecolor($width, $height);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, 0, 0, intdiv(imagesx($source) - $cut[0], 2), intdiv(imagesy($source) - $cut[1], 2), $width, $height, $cut[0], $cut[1]);
        imageinterlace($out, true);
        ob_start();
        imagejpeg($out, null, 82);

        return (string) ob_get_clean();
    }
}
