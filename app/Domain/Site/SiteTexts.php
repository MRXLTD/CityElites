<?php

namespace App\Domain\Site;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The site's legal pages. The text stands in resources/legal; what an admin
 * writes instead (Admin → Texts) is kept in the database and wins. Written in
 * a small part of Markdown: `## ` headings, paragraphs, `- ` lists, **bold**
 * and [links](https://…). `{app}`, `{support}` and `{url}` are filled in.
 */
class SiteTexts extends Model
{
    public const PAGES = ['terms' => 'Terms of service', 'privacy' => 'Privacy policy'];

    protected $table = 'site_texts';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    public static function source(string $page): string
    {
        return (string) (self::query()->find($page)?->body ?? self::original($page));
    }

    public static function original(string $page): string
    {
        return (string) file_get_contents(resource_path("legal/{$page}.md"));
    }

    /** An admin's own text, or null for "as it came with the app". */
    public static function write(string $page, ?string $body, int $by): void
    {
        $body = trim(str_replace("\r\n", "\n", (string) $body));
        $body === '' || $body === trim(self::original($page))
            ? self::query()->whereKey($page)->delete()
            : self::query()->updateOrCreate(['key' => $page], ['body' => $body, 'updated_by' => $by]);
    }

    /** The day this text dates from, which is also the version a member accepts. */
    public static function version(string $page): string
    {
        if ($changed = self::query()->find($page)?->updated_at) {
            return $changed->toDateString();
        }

        return preg_match('/^<!-- (\d{4}-\d{2}-\d{2}) -->/', self::original($page), $m) ? $m[1] : '';
    }

    /**
     * The page as blocks, for an app to set in its own type.
     *
     * @return list<array{kind: 'heading'|'text'|'list', text: string, items: list<string>}>
     */
    public static function blocks(string $page): array
    {
        $text = strtr((string) preg_replace('/<!--.*?-->/s', '', self::source($page)), [
            '{app}' => (string) config('app.name'),
            '{support}' => (string) config('app.support_email'),
            '{url}' => rtrim((string) config('app.url'), '/'),
        ]);

        return collect(preg_split('/\n\s*\n/', trim($text)) ?: [])->map(function (string $part) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $part)), fn (string $l) => $l !== ''));
            if ($lines !== [] && str_starts_with($lines[0], '#')) {
                return ['kind' => 'heading', 'text' => ltrim($lines[0], '# '), 'items' => []];
            }
            if ($lines !== [] && Str::startsWith($lines[0], '- ')) {
                $items = [];
                foreach ($lines as $line) {
                    // A line that goes on belongs to the item above it.
                    str_starts_with($line, '- ') ? $items[] = substr($line, 2) : $items[count($items) - 1] .= ' '.$line;
                }

                return ['kind' => 'list', 'text' => '', 'items' => $items];
            }

            return ['kind' => 'text', 'text' => implode(' ', $lines), 'items' => []];
        })->filter(fn (array $b) => $b['text'] !== '' || $b['items'] !== [])->values()->all();
    }
}
