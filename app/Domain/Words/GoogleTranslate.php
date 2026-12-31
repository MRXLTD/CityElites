<?php

namespace App\Domain\Words;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * A first translation from Google for the admin's Texts (user decision
 * 2026-12-31): it fills the field and stays to be edited; nothing is saved here.
 * Only our own texts go there, never anything of a member.
 */
final class GoogleTranslate
{
    public static function isOn(): bool
    {
        return (string) config('services.google_translate.key') !== '' || config('services.google_translate.fake');
    }

    /** The same text on Google's own page, for whoever has no key. */
    public static function page(string $english, string $language): string
    {
        return 'https://translate.google.com/?'.http_build_query(['sl' => 'en', 'tl' => $language, 'op' => 'translate', 'text' => $english]);
    }

    /**
     * @param  string  $english  with its places as {names}
     * @param  int|null  $number  the text as it is with this number: Google bends the words to it
     * @param  string|null  $counted  the name of the place the number stands in; null when it stands beside the text
     *
     * @throws TranslateException
     */
    public static function text(string $english, string $language, ?int $number = null, ?string $counted = null): string
    {
        $asked = $number === null ? $english : ($counted === null ? "{$number} {$english}" : str_replace('{'.$counted.'}', (string) $number, $english));
        $said = self::ask($asked, $language);
        if ($number === null) {
            return $said;
        }
        if ($counted === null) {
            $said = trim((string) preg_replace('/(?<!\d)'.$number.'(?!\d)\s*/u', '', $said, 1));

            return mb_strtoupper(mb_substr($said, 0, 1)).mb_substr($said, 1);
        }

        return (string) preg_replace('/(?<!\d)'.$number.'(?!\d)/u', '{'.$counted.'}', $said, 1);
    }

    private static function ask(string $text, string $language): string
    {
        // What stands in braces is ours: Google leaves it as it is, and where the grammar wants it.
        $html = (string) preg_replace('/\{\w+\}/', '<span translate="no">$0</span>', nl2br(e($text), false));
        if (config('services.google_translate.fake')) {
            return "[{$language}] {$text}";
        }
        try {
            $answer = Http::timeout(12)->acceptJson()->withHeaders(['X-goog-api-key' => (string) config('services.google_translate.key')])
                ->post('https://translation.googleapis.com/language/translate/v2', ['q' => $html, 'source' => 'en', 'target' => $language, 'format' => 'html']);
        } catch (ConnectionException) {
            throw new TranslateException('Google Translate does not answer. Try again in a moment.');
        }
        $said = $answer->json('data.translations.0.translatedText');
        if (! $answer->successful() || ! is_string($said)) {
            throw new TranslateException('Google Translate says: '.mb_strimwidth((string) ($answer->json('error.message') ?? 'error '.$answer->status()), 0, 200, '…'));
        }
        $said = (string) preg_replace('/\s*<br\s*\/?>\s*/i', "\n", $said);

        return trim(html_entity_decode(strip_tags($said), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
