<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Words\Language;
use App\Domain\Words\Words;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class WordsController extends Controller
{
    /**
     * The app's texts
     *
     * Every text of the iPhone app that an admin has written, in one language, by
     * the English the app was built with (`{1}`, `{2}`: what is filled in). One that
     * is not there is shown as built. A language that is switched off answers in
     * English. Every other answer names the newest in `X-Words` ("lv.3").
     *
     * @unauthenticated
     *
     * @response array{language: string, version: int, languages: list<array{code: string, name: string}>, texts: array<string, string>}
     */
    public function __invoke(string $language): JsonResponse
    {
        $language = Language::orEnglish($language);

        return response()->json([
            'language' => $language,
            'version' => (int) (Language::active()[$language]['version'] ?? 1),
            'languages' => Language::choices(),
            'texts' => (object) Words::forPhone($language),
        ]);
    }
}
