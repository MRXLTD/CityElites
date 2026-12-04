<?php

namespace App\Http\Controllers;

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

        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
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

    public static function buildPath(): string
    {
        return rtrim((string) (config('app.spa_build') ?: public_path('app')), '/');
    }
}
