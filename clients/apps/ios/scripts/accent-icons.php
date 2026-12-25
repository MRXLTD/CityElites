<?php

/**
 * One app icon per accent colour (App Settings → Accent colour): the base
 * icon's lime (the crown and the glow at the bottom) is swapped for the accent's
 * dark-scheme fill; the white bar and the black stay. Every pixel of the base
 * is a neutral grey plus some amount of lime, so the swap is exact:
 * grey = blue channel, amount = (min(red, green) - blue) / lime's green-ish
 * strength. Run after the base icon or the accents change:
 *   php clients/apps/ios/scripts/accent-icons.php
 * Writes App/Assets.xcassets/AppIcon-<accent>.appiconset (lime keeps AppIcon).
 */
$root = dirname(__DIR__);
$base = imagecreatefrompng("$root/App/Assets.xcassets/AppIcon.appiconset/AppIcon-1024.png");
$size = imagesx($base);

preg_match_all("/a\\('(\\w+)', '[^']*', '#[0-9a-f]{6}', \\{ fill: '#([0-9a-f]{6})'/", file_get_contents("$root/../../packages/tokens/src/accents.ts"), $m, PREG_SET_ORDER);
if (count($m) < 2) {
    fwrite(STDERR, "No accents found in accents.ts\n");
    exit(1);
}

$lime = 241; // min(red, green) of the base lime #f1fc00, minus its blue (0)
foreach ($m as [, $name, $hex]) {
    if ($name === 'lime') {
        continue;
    }
    [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
    $out = imagecreatetruecolor($size, $size);
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            $c = imagecolorat($base, $x, $y);
            $pr = ($c >> 16) & 255; $pg = ($c >> 8) & 255; $pb = $c & 255;
            $t = max(0, min(1, (min($pr, $pg) - $pb) / $lime));
            // The grey under the lime: what is left once the lime is taken out.
            $grey = $pb;
            $nr = (int) round(min(255, $grey * (1 - $t) + $r * $t));
            $ng = (int) round(min(255, $grey * (1 - $t) + $g * $t));
            $nb = (int) round(min(255, $grey * (1 - $t) + $b * $t));
            imagesetpixel($out, $x, $y, ($nr << 16) | ($ng << 8) | $nb);
        }
    }
    $dir = "$root/App/Assets.xcassets/AppIcon-$name.appiconset";
    @mkdir($dir, 0755, true);
    imagepng($out, "$dir/AppIcon-1024.png", 9);
    file_put_contents("$dir/Contents.json", json_encode([
        'images' => [['filename' => 'AppIcon-1024.png', 'idiom' => 'universal', 'platform' => 'ios', 'size' => '1024x1024']],
        'info' => ['author' => 'xcode', 'version' => 1],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    echo "AppIcon-$name\n";
}
