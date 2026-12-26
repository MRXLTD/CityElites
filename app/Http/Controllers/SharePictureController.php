<?php

namespace App\Http\Controllers;

use App\Domain\Site\LinkPreview;
use App\Domain\Site\SharePicture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** The picture of a link preview (LinkPreview): a profile's photo or an invitation's cover, as far as guests may see it. */
class SharePictureController extends Controller
{
    public function __invoke(string $code): Response|RedirectResponse
    {
        $photo = LinkPreview::photo($code);
        $jpeg = $photo === null ? null : SharePicture::make(public_path($photo), ! str_starts_with($code, 'E'));

        return $jpeg === null
            ? redirect('/gfx/images/share.png')
            : response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }
}
