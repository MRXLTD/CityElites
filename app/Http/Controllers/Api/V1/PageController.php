<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Site\SiteTexts;
use App\Http\Controllers\Controller;
use Illuminate\Support\Carbon;

class PageController extends Controller
{
    /**
     * Terms and privacy policy
     *
     * `terms` or `privacy`, as blocks for the app to set in its own type:
     * a heading, a paragraph or a list. Words may hold **bold** and
     * [links](https://…).
     *
     * @unauthenticated
     *
     * @return array{page: string, title: string, version: string, blocks: list<array{kind: string, text: string, items: list<string>}>}
     */
    public function __invoke(string $page): array
    {
        abort_unless(isset(SiteTexts::PAGES[$page]), 404);

        return [
            'page' => $page,
            'title' => SiteTexts::PAGES[$page],
            'version' => Carbon::parse(SiteTexts::version($page))->toDateString(),
            'blocks' => SiteTexts::blocks($page),
        ];
    }
}
