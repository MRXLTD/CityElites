<?php

namespace Tests\Feature;

use Tests\TestCase;

/** One version for the app, the website and the server: the file VERSION. */
class VersionTest extends TestCase
{
    public function test_the_version_is_the_newest_in_the_changelog(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', config('app.version'));

        preg_match_all('/^## (\S+)$/m', (string) file_get_contents(base_path('CHANGELOG.md')), $found);
        $listed = $found[1];

        $this->assertSame(config('app.version'), $listed[0], 'VERSION needs its entry at the top of CHANGELOG.md');
        $sorted = $listed;
        usort($sorted, fn ($a, $b) => version_compare($b, $a));
        $this->assertSame($sorted, $listed, 'Newest first');
        $this->assertSame(array_values(array_unique($listed)), $listed, 'Every version once');
    }

    public function test_the_health_check_says_which_version_runs(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('version', config('app.version'));
    }

    public function test_the_iphone_build_takes_its_version_from_the_same_file(): void
    {
        $workflow = (string) file_get_contents(base_path('.github/workflows/ios.yml'));

        $this->assertStringContainsString("- 'VERSION'", $workflow, 'A new version starts a build');
        $this->assertSame(2, substr_count($workflow, 'MARKETING_VERSION="$MARKETING_VERSION"'), 'The IPA and the screenshot build both carry it');
    }
}
