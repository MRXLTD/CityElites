<?php

namespace App\Domain\Words;

use Illuminate\Support\Arr;
use Illuminate\Translation\Translator;

/**
 * What the framework says about a field ("The :attribute field is required.")
 * goes through the same texts as everything else (Admin → Texts → Forms).
 */
final class FormWords extends Translator
{
    public const GROUPS = ['validation', 'auth', 'passwords'];

    /** @param array<string, mixed> $replace */
    protected function getLine($namespace, $group, $locale, $item, array $replace)
    {
        if ($namespace !== '*' || ! in_array($group, self::GROUPS, true)) {
            return parent::getLine($namespace, $group, $locale, $item, $replace);
        }
        $this->load($namespace, $group, Language::ENGLISH);
        $line = Arr::get($this->loaded[$namespace][$group][Language::ENGLISH] ?? [], $item);
        if (! is_string($line)) {
            return parent::getLine($namespace, $group, Language::ENGLISH, $item, $replace);
        }

        return $this->makeReplacements((string) preg_replace('/\{(\w+)\}/', ':$1', Words::plain(self::ours($line))), $replace);
    }

    /** ":attribute" as we write it: "{attribute}". */
    public static function ours(string $line): string
    {
        return (string) preg_replace('/:([a-z_]+)/', '{$1}', $line);
    }

    /** @return list<string> every one of its texts */
    public static function texts(): array
    {
        $texts = [];
        foreach (self::GROUPS as $group) {
            $lines = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/$group.php");
            foreach (Arr::dot(Arr::except($lines, ['custom', 'attributes'])) as $line) {
                $texts[] = self::ours((string) $line);
            }
        }

        return array_values(array_unique($texts));
    }
}
