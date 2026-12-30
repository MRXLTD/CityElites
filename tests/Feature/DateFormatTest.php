<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Every date people read is dd.mm.yyyy, on the website, in the app, the admin and emails (user decision 2026-12-30). */
class DateFormatTest extends TestCase
{
    public function test_nothing_writes_a_date_another_way(): void
    {
        $found = [];
        $look = function (array $folders, string $file, string $pattern) use (&$found): void {
            foreach ($folders as $folder) {
                foreach (File::allFiles(base_path($folder)) as $f) {
                    if (! preg_match($file, $f->getFilename()) || str_contains($f->getPathname(), 'node_modules') || str_contains($f->getPathname(), 'DemoRiga')) {
                        continue;
                    }
                    foreach (explode("\n", $f->getContents()) as $i => $line) {
                        if (preg_match($pattern, $line)) {
                            $found[] = $f->getRelativePathname().':'.($i + 1).' '.trim($line);
                        }
                    }
                }
            }
        };
        // PHP: a month's or a weekday's name, or a day without its nought.
        $look(['app', 'resources/views'], '/\.php$/', '/(?:->|\?->)(?:translatedFormat|isoFormat|toFormattedDateString|toDayDateTimeString|format)\(\s*[\'"](?!Y-m-d)[^\'"]*(?<!\\\\)[lDjMFnS]/');
        $look(['app', 'resources/views'], '/\.php$/', '/format\([\'"](?:m\/d|m\.d|d\/m)/');
        // The website and the admin's own script.
        $look(['clients/packages/features/src', 'clients/packages/ui/src', 'clients/apps/web/src', 'resources/views'], '/\.(tsx?|php)$/', '/(?:month|weekday): \'(?:short|long|numeric|narrow)\'|toLocaleDateString|dateStyle/');
        $look(['clients/packages/features/src', 'clients/apps/web/src'], '/\.tsx$/', '/type="date"/');
        // The iPhone app.
        $look(['clients/apps/ios/App/Sources', 'clients/apps/ios/Packages/DesignSystem/Sources'], '/\.swift$/', '/\.month\(|\.weekday\(|dateStyle|FormatStyle\(date:|dateFormat = "(?!yyyy-MM-dd"|HH:mm")/');

        $this->assertSame([], $found);
    }
}
