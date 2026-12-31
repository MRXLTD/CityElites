<?php

namespace App\Domain\Words;

use App\Domain\Collaboration\CardStyle;
use App\Domain\Collaboration\Content;
use App\Domain\Collaboration\Reputation;
use App\Domain\Identity\About;
use App\Domain\Identity\Languages;
use App\Domain\Membership\Setup;
use App\Domain\Notices\NoticeKind;
use App\Domain\SupportDesk\SupportDesk;
use App\Domain\Trust\Report;
use App\Models\Offer;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use PhpToken;
use ReflectionClass;

/** Finds the texts: `w('…')` in the server's code, `tr("…")` in the iPhone app's (`words:collect`). */
final class Collector
{
    /** Lists whose words go through w() where they are given out: class => [constant, …]. */
    private const LISTS = [
        Reputation::class => ['LABELS'], CardStyle::class => ['LABELS'], Offer::class => ['COLLABORATION_TYPES', 'GIFT_BY'],
        Content::class => ['KINDS', 'FORMATS'], SupportDesk::class => ['TOPICS', 'NAME'], Report::class => ['REASONS'],
        NoticeKind::class => ['LABELS'], About::class => ['QUESTIONS', 'DETAILS', 'DAYS'], Languages::class => ['NAMES'], Setup::class => ['MISSING'],
    ];

    /** The names of a booking's facts in an email (BookingFacts, PlanMail, ReportMail). */
    private const FACTS = ['Invitation', 'Creator', 'Brand', 'When', 'Where', 'Amount', 'Date', 'Reason', 'What you wrote', 'Reported as'];

    /** @return array<string, array{names: list<string>, files: list<string>}> */
    public static function server(): array
    {
        $found = [];
        $add = function (string $text, string $file) use (&$found) {
            [$id, $names] = Words::placed($text);
            $found[$id] ??= ['names' => $names, 'files' => []];
            $found[$id]['files'][$file] = $file;
        };
        foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views/emails'))] as $file) {
            $blade = str_ends_with($file->getFilename(), '.blade.php');
            foreach (self::said($blade ? Blade::compileString($file->getContents()) : $file->getContents()) as $text) {
                $add($text, ($blade ? 'emails/' : '').$file->getRelativePathname());
            }
        }
        foreach (self::LISTS as $class => $constants) {
            $of = new ReflectionClass($class);
            $file = str_replace('\\', '/', substr($class, 4)).'.php';
            foreach ($constants as $constant) {
                $value = $of->getConstant($constant);
                foreach ($class === Content::class && $constant === 'FORMATS' ? self::formats($value) : self::leaves($value, $class) as $text) {
                    $add($text, $file);
                }
            }
        }
        foreach (self::FACTS as $text) {
            $add($text, 'Mail/facts');
        }
        foreach (FormWords::texts() as $text) {
            $add($text, 'lang/forms');
        }

        return self::sorted(array_map(function (array $at) {
            sort($at['files']);

            return $at;
        }, $found));
    }

    /** @return list<string> */
    private static function said(string $code): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $t) => ! $t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $texts = [];
        foreach ($tokens as $i => $t) {
            if ($t->is(T_STRING) && $t->text === 'w' && ($tokens[$i + 1] ?? null)?->text === '(' && $tokens[$i + 2]->is(T_CONSTANT_ENCAPSED_STRING) && in_array($tokens[$i + 3]->text, [')', ','], true)) {
                $raw = $tokens[$i + 2]->text;
                $texts[] = $raw[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], substr($raw, 1, -1)) : stripcslashes(substr($raw, 1, -1));
            }
        }

        return $texts;
    }

    /** @return list<string> */
    private static function leaves(mixed $value, string $class): array
    {
        if (is_string($value)) {
            // Which side a topic is for stands beside it in the list.
            return $class === SupportDesk::class && in_array($value, ['influencer', 'brand'], true) ? [] : [$value];
        }
        $texts = [];
        foreach ((array) $value as $v) {
            $texts = [...$texts, ...self::leaves($v, $class)];
        }

        return $texts;
    }

    /**
     * What a creator makes: its name, "1 Reel" and "{count} Reels".
     *
     * @param  array<string, array<string, array<string, list<string>>>>  $formats
     * @return list<string>
     */
    private static function formats(array $formats): array
    {
        $texts = ['1 piece', '{count} pieces'];
        foreach ($formats as $platforms) {
            foreach ($platforms as $of) {
                foreach ($of as [$name, $one, $many]) {
                    array_push($texts, $name, '1 '.$one, '{count} '.$many);
                }
            }
        }

        return $texts;
    }

    /** @return array<string, list<string>> original => files; an `\(…)` in Swift is a place */
    public static function phone(): array
    {
        $found = [];
        foreach (['App/Sources', 'Packages/DesignSystem/Sources'] as $folder) {
            foreach (File::allFiles(base_path("clients/apps/ios/$folder")) as $file) {
                foreach (self::swift($file->getContents()) as $text) {
                    $found[$text][$file->getFilename()] = $file->getFilename();
                }
            }
        }

        // The names of the accents and of the card's finishes, which the app has from the tokens.
        preg_match_all('/(?:AccentTokens|CardFinishTokens)\(name: "\w+", label: "([^"]+)"/', File::get(base_path('clients/apps/ios/Packages/DesignSystem/Sources/DesignSystem/Generated/Tokens.swift')), $names);
        foreach ($names[1] as $name) {
            $found[$name]['Tokens.swift'] = 'Tokens.swift';
        }

        return self::sorted(array_map(function (array $files) {
            sort($files);

            return $files;
        }, $found));
    }

    /** @return list<string> the text of every tr("…") */
    public static function swift(string $code): array
    {
        $texts = [];
        $at = 0;
        while (preg_match('/(?<![\w.])tr\(\s*"/', $code, $m, PREG_OFFSET_CAPTURE, $at)) {
            $i = $m[0][1] + strlen($m[0][0]);
            [$text, $at] = self::literal($code, $i);
            $texts[] = $text;
        }

        return $texts;
    }

    /** @return array{0: string, 1: int} the literal from here to its closing quote, and where that is */
    private static function literal(string $code, int $i): array
    {
        $text = '';
        $places = [];
        for (; $code[$i] !== '"'; $i++) {
            if ($code[$i] !== '\\') {
                $text .= $code[$i];

                continue;
            }
            $i++;
            if ($code[$i] === '(') {
                $from = $i + 1;
                $i = self::closing($code, $from);
                $what = substr($code, $from, $i - $from);
                if ($what === 'AppConfig.displayName') {
                    $text .= '{app}';

                    continue;
                }
                $places[] = $what;
                $text .= '{'.count($places).'}';
            } elseif ($code[$i] === 'u') {
                $end = strpos($code, '}', $i);
                $text .= mb_chr((int) hexdec(substr($code, $i + 2, $end - $i - 2)));
                $i = $end;
            } else {
                $text .= ['n' => "\n", 't' => "\t"][$code[$i]] ?? $code[$i];
            }
        }

        return [$text, $i + 1];
    }

    /** Where the bracket opened before $i closes, past texts within. */
    private static function closing(string $code, int $i): int
    {
        for ($depth = 1; ; $i++) {
            if ($code[$i] === '"') {
                $i = self::literal($code, $i + 1)[1] - 1;
            } elseif ($code[$i] === '(') {
                $depth++;
            } elseif ($code[$i] === ')' && --$depth === 0) {
                return $i;
            }
        }
    }

    /**
     * @template T
     *
     * @param  array<string, T>  $texts
     * @return array<string, T>
     */
    private static function sorted(array $texts): array
    {
        ksort($texts, SORT_STRING);

        return $texts;
    }

    /** @param array<string, mixed> $texts */
    public static function json(array $texts): string
    {
        return json_encode((object) $texts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }
}
