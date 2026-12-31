<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Words\Language;
use App\Domain\Words\Numbers;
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
     * is not there is shown as built. `~one~…` is the form of a text for some numbers;
     * `plural` says which: one letter for each number from 0 to 199 (z zero, o one,
     * t two, f few, m many, x other), from 200 on by the last two digits. A language that is switched off answers in
     * English. Every other answer names the newest in `X-Words` ("lv.3").
     *
     * @unauthenticated
     *
     * @response array{language: string, version: int, plural: string, languages: list<array{code: string, name: string}>, texts: array<string, string>}
     */
    public function __invoke(string $language): JsonResponse
    {
        $language = Language::orEnglish($language);

        return response()->json([
            'language' => $language,
            'version' => (int) (Language::active()[$language]['version'] ?? 1),
            'languages' => Language::choices(),
            'plural' => Numbers::table($language),
            'texts' => (object) Words::forPhone($language),
        ]);
    }
}
