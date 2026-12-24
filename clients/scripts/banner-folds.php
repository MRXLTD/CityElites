<?php

/**
 * The folds of the site's lime artwork without their colour, for the "New for
 * you this week" banner (HomeScreen): blended with hard-light over the member's
 * accent, middle grey leaves the colour as it is, darker is a shadow and lighter
 * a highlight. The tones stay inside a range where the words read on every
 * accent (the test "words on the folded banner" in packages/tokens has the same
 * two numbers). Run after the artwork changes:
 *   php clients/scripts/banner-folds.php
 */
const DARKEST = 111;
const LIGHTEST = 143;

$images = dirname(__DIR__, 2).'/public/gfx/images/landing';
$art = imagecreatefromjpeg("$images/Banner-img-1.jpg");
[$w, $h] = [imagesx($art), imagesy($art)];

$tones = [];
for ($y = 0; $y < $h; $y++) {
    for ($x = 0; $x < $w; $x++) {
        $c = imagecolorat($art, $x, $y);
        $tones[] = 0.2126 * ($c >> 16 & 255) + 0.7152 * ($c >> 8 & 255) + 0.0722 * ($c & 255);
    }
}
$sorted = $tones;
sort($sorted);
$usual = $sorted[intdiv(count($sorted), 2)];

$folds = imagecreatetruecolor($w, $h);
foreach ($tones as $i => $tone) {
    $by = $tone - $usual;
    // Shadows as deep as the artwork's own, highlights a little stronger.
    $grey = (int) round(max(DARKEST, min(LIGHTEST, 127.5 + $by * ($by < 0 ? 0.55 : 0.9))));
    imagesetpixel($folds, $i % $w, intdiv($i, $w), $grey << 16 | $grey << 8 | $grey);
}
imagewebp($folds, "$images/banner-folds.webp", 90);
echo "banner-folds.webp: {$w}x{$h}, ".round(filesize("$images/banner-folds.webp") / 1024)." KB\n";
