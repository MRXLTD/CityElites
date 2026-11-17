<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Serves the built React app's index.html for every SPA path at the site root.
 * Asset files under public/app/assets are served directly by the web server.
 */
class SpaController extends Controller
{
    public function __invoke(): Response
    {
        $index = public_path('app/index.html');

        abort_unless(is_file($index), 404, 'The app has not been published. Run bin/publish-app.');

        return response((string) file_get_contents($index), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
