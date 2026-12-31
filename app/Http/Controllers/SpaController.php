<?php

namespace App\Http\Controllers;

use App\Domain\Site\LinkPreview;
use App\Domain\Stats\Usage;
use App\Domain\Words\Words;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the built React app's index.html for every SPA path at the site root.
 * Live: public/app (asset files served directly by the web server). The
 * bin/browse sandbox sets SPA_BUILD_PATH to its own build outside public/,
 * whose assets come through asset() below, so testing never needs a live publish.
 */
class SpaController extends Controller
{
    /** Route parameters ({any}, {token}) are ignored: the React router reads the URL. */
    public function __invoke(): Response
    {
        return $this->page();
    }

    public function page(int $status = 200): Response
    {
        $index = self::buildPath().'/index.html';

        abort_unless(is_file($index), 404, config('app.spa_build')
            ? 'The sandbox app is not built. Run bin/browse build.'
            : 'The app has not been published. Run bin/publish-app.');

        // The built page names the app with %APP_NAME% placeholders (title,
        // application-name meta the client reads), so APP_NAME in .env renames
        // it without a rebuild.
        $html = str_replace('%APP_NAME%', e((string) config('app.name')), (string) file_get_contents($index));
        $html = str_replace('</head>', LinkPreview::tags(request()).self::appearanceMeta().self::storeMeta().Words::tag().'</head>', $html);
        $html = str_replace('<html lang="en">', '<html lang="'.e(app()->getLocale()).'">', $html);
        if ($status === 200) {
            Usage::visit(request());
        }

        // Installed on an iPhone, a clock drawn over the page is always white:
        // a member in light mode gets the phone's own status bar instead.
        if (auth()->user()?->theme_mode === 'light') {
            $html = str_replace('content="black-translucent"', 'content="default"', $html);
        }

        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            // The page carries the signed-in member's appearance: never a shared cache.
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /**
     * Appearance belongs to the account: the signed-in member's mode and
     * accent ride in the page, so the first paint already has them (the
     * client's ThemeProvider reads this meta). Guests get none, so they always
     * see the default look, whoever used the browser before.
     */
    private static function appearanceMeta(): string
    {
        $user = auth()->user();
        if (! $user) {
            return '';
        }

        return sprintf('<meta name="appearance" data-mode="%s" data-accent="%s" />', e((string) $user->theme_mode), e((string) $user->accent_color));
    }

    /** The app's page in each store, once an admin has filled it in: the Download page's buttons lead there. */
    private static function storeMeta(): string
    {
        return collect((array) config('app.stores'))
            ->filter(fn ($url) => is_string($url) && str_starts_with($url, 'https://'))
            ->map(fn (string $url, string $store) => sprintf('<meta name="store-%s" content="%s" />', e($store), e($url)))
            ->implode('');
    }

    /** Sandbox only (route exists only when SPA_BUILD_PATH is set). */
    public function asset(string $path): BinaryFileResponse
    {
        $root = realpath(self::buildPath().'/assets');
        $file = $root ? realpath($root.'/'.$path) : false;
        abort_unless($file && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        $types = ['js' => 'text/javascript', 'css' => 'text/css', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'webp' => 'image/webp', 'json' => 'application/json'];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        return response()->file($file, ['Content-Type' => $types[$ext] ?? 'application/octet-stream']);
    }

    /** The published build, by the name of the script its page begins with. */
    public static function build(): ?string
    {
        $index = self::buildPath().'/index.html';

        return is_file($index) && preg_match('~/assets/(index-[^"/]+\.js)"~', (string) file_get_contents($index), $m) ? $m[1] : null;
    }

    public static function buildPath(): string
    {
        return rtrim((string) (config('app.spa_build') ?: public_path('app')), '/');
    }
}
