<?php

namespace Tests\Feature;

use App\Domain\Ops\DatabaseBackup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        // Never the live folder.
        $this->dir = sys_get_temp_dir().'/backup-test-'.uniqid();
        config(['app.backup_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function copy(string $name, int $daysAgo): string
    {
        File::ensureDirectoryExists($this->dir);
        file_put_contents("$this->dir/$name", 'x');
        touch("$this->dir/$name", now()->subDays($daysAgo)->getTimestamp());

        return "$this->dir/$name";
    }

    public function test_it_saves_a_private_copy_that_can_be_read_back(): void
    {
        $this->artisan('db:backup')->assertSuccessful();

        $files = File::files($this->dir);
        $this->assertCount(1, $files, 'One finished file, nothing partial left');
        $this->assertMatchesRegularExpression('/^nightly-\d{8}-\d{6}\.dump$/', $files[0]->getFilename());
        $this->assertSame('0600', substr(sprintf('%o', $files[0]->getPerms()), -4));
        $this->assertSame('PGDMP', file_get_contents($files[0]->getPathname(), length: 5));
    }

    public function test_a_failed_backup_says_so_and_keeps_the_earlier_ones(): void
    {
        $old = $this->copy('nightly-20200101-233000.dump', 400);
        config(['database.connections.pgsql.port' => 1]);

        $this->artisan('db:backup')->assertFailed();

        $this->assertFileExists($old);
        $this->assertCount(1, File::files($this->dir));
    }

    public function test_only_its_own_old_copies_are_cleared_and_seven_always_stay(): void
    {
        $byHand = $this->copy('before-cleanup.dump', 400);
        $copies = [];
        foreach (range(31, 40) as $days) {
            $copies[$days] = $this->copy('nightly-'.now()->subDays($days)->format('Ymd-His').'.dump', $days);
        }

        $this->artisan('db:backup')->assertSuccessful();

        $this->assertFileExists($byHand);
        $this->assertCount(DatabaseBackup::KEEP_AT_LEAST, File::glob("$this->dir/nightly-*.dump"));
        // By the name it was given: worked out again, the clock may be a second further.
        $this->assertFileExists($copies[31]);
    }

    public function test_the_admin_dashboard_warns_when_a_night_was_missed(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['account_type' => 'admin', 'account_status' => 2])->save();
        $warning = 'database backup that did not run last night';

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee($warning);

        $this->copy('nightly-'.now()->format('Ymd-His').'.dump', 0);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee($warning);
        $this->actingAs($admin)->get(route('admin.health.index'))->assertOk()->assertSee('Last night’s is there');
    }
}
