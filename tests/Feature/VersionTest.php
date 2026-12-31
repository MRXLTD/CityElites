<?php

namespace Tests\Feature;

use App\Support\Changelog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** One version for the app, the website and the server: the file VERSION. */
class VersionTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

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

    /** Admin → System → Changelog (user decision 2026-12-31). */
    public function test_every_change_stands_under_what_it_is(): void
    {
        foreach (Changelog::versions() as $v) {
            $this->assertNotEmpty($v['kinds'], "{$v['version']} has no changes");
            $this->assertSame([], array_diff(array_keys($v['kinds']), array_keys(Changelog::KINDS)), "Each line of {$v['version']} stands under Added, Changed, Fixed or Removed");
            $this->assertTrue(in_array($v['version'], [null, '0.1.0'], true) || $v['date'] !== null, "{$v['version']} has no date (dd.mm.yyyy, below its number)");
        }
    }

    public function test_the_admin_shows_every_version_and_finds_a_change(): void
    {
        $page = $this->actingAs($this->makeUser('admin', ['admin_role' => 'support']))->get(route('admin.changelog.index'))->assertOk()
            ->assertSee('Current')->assertSee('Changelog')
            ->assertSee('Fixed ('.array_sum(array_map(fn (array $v) => count($v['kinds']['Fixed'] ?? []), Changelog::versions())).')');
        $this->assertSame(1, preg_match_all('/<details name="version"[^>]* open>/', (string) $page->getContent()), 'Only the newest is open');
        foreach (Changelog::versions() as $v) {
            $page->assertSee($v['version'] ?? 'Next');
        }
        $this->get(route('admin.changelog.index', ['kind' => 'Removed', 'q' => 'trips']))->assertOk()->assertSee('Trips are gone')->assertSee('0.16.1')->assertDontSee('Champagne');
        $this->get(route('admin.changelog.index', ['q' => 'nothing like this']))->assertOk()->assertSee('Nothing found.');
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
