<?php

/**
 * Every crown the product shows, made from one drawing: design/brand/crown.svg.
 * That is the owner's own file (crown-as-delivered.svg, a trace) with its edges
 * straight, level and the same on both sides, nowhere more than 1.5 of its 666
 * units away. Run after the drawing changes, and the accents' app icons after it:
 *   php clients/scripts/brand-mark.php
 *   php clients/apps/ios/scripts/accent-icons.php
 *
 * Vectors: the web's logo and icon (packages/ui, mark.ts), the iPhone's
 * (MarkCrown.svg, MarkBar.svg) and favicon.svg. Pictures only where a vector does
 * not work: app icons, favicon.ico, emails, the badge of a notification.
 */
ini_set('memory_limit', '512M');

const LIME = [0xE7, 0xF4, 0x00];
const WHITE = [0xFF, 0xFF, 0xFF];
/** The browser tab's rounded square: Apple's corner, in parts of its side. */
const CORNER = 0.2237;
/** Every row of pixels is measured along this many lines, exactly from edge to edge. */
const LINES = 16;

$root = dirname(__DIR__, 2);
$drawing = file_get_contents("$root/design/brand/crown.svg");
preg_match('/viewBox="0 0 ([\d.]+) ([\d.]+)"/', $drawing, $box);
[, $markWidth, $markHeight] = array_map('floatval', $box);
$path = fn (string $id): string => preg_match('/id="'.$id.'" d="([^"]+)"/', $drawing, $m) ? $m[1] : exit("No path \"$id\" in crown.svg\n");
[$crown, $bar] = [$path('crown'), $path('bar')];

/** The corners of a path of straight edges: a list of [x, y] for each of its parts. */
function corners(string $path): array
{
    return array_map(function (string $part) {
        preg_match_all('/[ML]\s*(-?[\d.]+)[ ,]+(-?[\d.]+)/', $part, $m, PREG_SET_ORDER);

        return array_map(fn ($p) => [(float) $p[1], (float) $p[2]], $m);
    }, array_values(array_filter(array_map('trim', explode('Z', $path)))));
}

/** The app icon's outline in a square of 1: Android's squircle, or a square with Apple's corner. */
function outline(string $shape): array
{
    $curve = function (array $a, array $b, array $c, array $d): array {
        return array_map(function (int $i) use ($a, $b, $c, $d) {
            [$t, $u] = [$i / 64, 1 - $i / 64];

            return [$u ** 3 * $a[0] + 3 * $u * $u * $t * $b[0] + 3 * $u * $t * $t * $c[0] + $t ** 3 * $d[0], $u ** 3 * $a[1] + 3 * $u * $u * $t * $b[1] + 3 * $u * $t * $t * $c[1] + $t ** 3 * $d[1]];
        }, range(0, 63));
    };
    if ($shape === 'squircle') {
        return [array_merge($curve([.5, 0], [.9, 0], [1, .1], [1, .5]), $curve([1, .5], [1, .9], [.9, 1], [.5, 1]), $curve([.5, 1], [.1, 1], [0, .9], [0, .5]), $curve([0, .5], [0, .1], [.1, 0], [.5, 0]))];
    }
    $r = CORNER;
    $k = $r * 0.4477; // where a circle's curve has its handles

    return [array_merge($curve([1 - $r, 0], [1 - $k, 0], [1, $k], [1, $r]), $curve([1, 1 - $r], [1, 1 - $k], [1 - $k, 1], [1 - $r, 1]), $curve([$r, 1], [$k, 1], [0, 1 - $k], [0, 1 - $r]), $curve([0, $r], [0, $k], [$k, 0], [$r, 0]))];
}

/** How much of every pixel a shape covers, 0 to 1, row by row. A part inside another is a hole. */
function coverage(int $w, int $h, array $parts): array
{
    $edges = [];
    foreach ($parts as $part) {
        foreach ($part as $i => $a) {
            $b = $part[($i + 1) % count($part)];
            if ($a[1] !== $b[1]) {
                $edges[] = $a[1] < $b[1] ? [...$a, ...$b] : [...$b, ...$a];
            }
        }
    }
    $rows = [];
    for ($y = 0; $y < $h; $y++) {
        $row = array_fill(0, $w, 0.0);
        for ($line = 0; $line < LINES; $line++) {
            $at = $y + ($line + 0.5) / LINES;
            $cuts = [];
            foreach ($edges as [$x0, $y0, $x1, $y1]) {
                if ($y0 <= $at && $at < $y1) {
                    $cuts[] = $x0 + ($at - $y0) / ($y1 - $y0) * ($x1 - $x0);
                }
            }
            sort($cuts);
            for ($i = 0; $i + 1 < count($cuts); $i += 2) {
                [$from, $to] = [max(0, $cuts[$i]), min($w, $cuts[$i + 1])];
                for ($x = (int) $from; $x < $to; $x++) {
                    $row[$x] += (min($to, $x + 1) - max($from, $x)) / LINES;
                }
            }
        }
        $rows[] = $row;
    }

    return $rows;
}

/** The tile's black at a height from 0 to 1, as in the icons of 19 December 2026: a grey sheen above, lime coming up from below. */
function tile(float $y): array
{
    $grey = 21.5 * max(0, 1 - $y / 0.7) ** 2;
    $lime = 0.161 * max(0, ($y - 0.35) / 0.65) ** 1.9;

    return array_map(fn ($c) => $grey + $c * $lime, LIME);
}

/**
 * The mark on a picture: $wide of its width, starting $top of its height down.
 * On the tile (square, squircle or rounded; $from and $to say which part of its
 * height shows), or on nothing.
 */
function picture(int $w, int $h, float $wide, float $top, ?string $tile = null, float $from = 0, float $to = 1, array $crownInk = LIME): GdImage
{
    global $crown, $bar, $markWidth;
    $scale = $wide * $w / $markWidth;
    $place = fn (string $path) => coverage($w, $h, array_map(fn ($part) => array_map(fn ($p) => [(1 - $wide) / 2 * $w + $p[0] * $scale, $top * $h + $p[1] * $scale], $part), corners($path)));
    [$crownOn, $barOn] = [$place($crown), $place($bar)];
    $shape = in_array($tile, [null, 'square'], true) ? null : coverage($w, $h, array_map(fn ($part) => array_map(fn ($p) => [$p[0] * $w, $p[1] * $h], $part), outline($tile)));

    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, $tile !== 'square'); // an app icon must not have an alpha channel
    for ($y = 0; $y < $h; $y++) {
        $under = tile($from + ($y + 0.5) / $h * ($to - $from));
        for ($x = 0; $x < $w; $x++) {
            [$c, $b] = [$crownOn[$y][$x], $barOn[$y][$x]];
            $seen = min(1, $tile === null ? $c + $b : ($shape[$y][$x] ?? 1));
            $ink = [0, 0, 0];
            foreach ($ink as $i => $_) {
                $ink[$i] = $tile === null
                    ? ($seen > 0 ? ($crownInk[$i] * $c + WHITE[$i] * $b) / ($c + $b) : 0)
                    : $under[$i] * (1 - $c - $b) + $crownInk[$i] * $c + WHITE[$i] * $b;
            }
            [$r, $g, $bl] = array_map(fn ($v) => (int) round(max(0, min(255, $v))), $ink);
            imagesetpixel($out, $x, $y, ((int) round(127 * (1 - $seen)) << 24) | ($r << 16) | ($g << 8) | $bl);
        }
    }

    return $out;
}

function png(GdImage $picture): string
{
    ob_start();
    imagepng($picture, null, 9);

    return (string) ob_get_clean();
}

$write = function (string $file, string $content) use ($root): void {
    file_put_contents("$root/$file", $content);
    printf("%-105s %s\n", $file, strlen($content) > 2048 ? round(strlen($content) / 1024).' KB' : strlen($content).' bytes');
};

// ---- Vectors --------------------------------------------------------------
$view = "0 0 $markWidth $markHeight";
$write('clients/packages/ui/src/components/mark.ts', <<<TS
    // Made by clients/scripts/brand-mark.php from design/brand/crown.svg: change the drawing, not this file.
    export const mark = {
      viewBox: '$view',
      crown: '$crown',
      bar: '$bar',
    } as const;

    TS);

$catalog = 'clients/apps/ios/Packages/DesignSystem/Sources/DesignSystem/Resources/Brand.xcassets';
foreach (['MarkCrown' => $crown, 'MarkBar' => $bar] as $name => $d) {
    $write("$catalog/$name.imageset/$name.svg", "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$markWidth\" height=\"$markHeight\" viewBox=\"$view\"><path fill=\"#000000\" d=\"$d\"/></svg>\n");
}

// ---- Icons: the crown where the artwork of 19 December 2026 has it ----------
[$wide, $top] = [0.6194, 0.2844];
$write('clients/apps/ios/App/Assets.xcassets/AppIcon.appiconset/AppIcon-1024.png', png(picture(1024, 1024, $wide, $top, 'square')));
$write('clients/apps/ios/App/Assets.xcassets/SupportAvatar.imageset/SupportAvatar.png', png(picture(240, 240, $wide, $top, 'square')));
$write('public/apple-touch-icon.png', png(picture(180, 180, $wide, $top, 'square')));
foreach ([192, 512] as $size) {
    $write("public/icon-$size.png", png(picture($size, $size, $wide, $top, 'squircle')));
    $write("public/icon-$size-maskable.png", png(picture($size, $size, $wide, $top, 'square')));
}

// ---- The browser's tab: the same icon closer up, its bar on whole pixels at 16, 32, 48 and 64 ----
$tabWide = 4 / 64 * $markWidth / 46; // the bar, 46 of the drawing, is 4 of 64
$tabTop = 52 / 64 - $tabWide * $markHeight / $markWidth;
$seen = fn (float $y): float => $top + ($y - $tabTop) * $wide / $tabWide;
$stops = implode('', array_map(fn ($y) => sprintf('<stop offset="%s" stop-color="#%02x%02x%02x"/>', $y, ...array_map(fn ($v) => (int) round($v), tile($seen($y)))), [0, 0.2, 0.4, 0.55, 0.7, 0.8, 0.9, 1]));
$write('public/favicon.svg', sprintf(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><defs><linearGradient id="tile" x2="0" y2="1">%s</linearGradient></defs><rect width="64" height="64" rx="%s" fill="url(#tile)"/><g transform="translate(%s %s) scale(%s)"><path fill="#%02x%02x%02x" d="%s"/><path fill="#%02x%02x%02x" d="%s"/></g></svg>'."\n",
    $stops, round(64 * CORNER, 2), round(32 * (1 - $tabWide), 3), round(64 * $tabTop, 3), round(64 * $tabWide / $markWidth, 6), ...[...LIME, $crown, ...WHITE, $bar],
));

$sizes = [16, 32, 48, 64];
$pages = array_map(fn ($size) => png(picture($size, $size, $tabWide, $tabTop, 'rounded', $seen(0), $seen(1))), $sizes);
$ico = pack('vvv', 0, 1, count($sizes));
$at = 6 + 16 * count($sizes);
foreach ($sizes as $i => $size) {
    $ico .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($pages[$i]), $at);
    $at += strlen($pages[$i]);
}
$write('public/favicon.ico', $ico.implode('', $pages));

// ---- On its own: in emails (shown at 30 by 20) and as the badge of a notification ----
$write('public/gfx/images/brand/mark-email.png', png(picture(180, 120, 120 / $markHeight * $markWidth / 180, 0)));
$badge = 0.86;
$write('public/push-badge.png', png(picture(96, 96, $badge, (1 - $badge * $markHeight / $markWidth) / 2, crownInk: WHITE)));
