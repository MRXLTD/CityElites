<?php

namespace Tests\Feature\Notices;

use App\Domain\Collaboration\CollaborationException;
use App\Domain\Ops\ErrorLog;
use App\Domain\Ops\ErrorReport;
use App\Mail\AdminNoticeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Errors of the server, the website and the iPhone app are collected by kind, with one email for a new one. */
class ErrorCollectionTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
        $this->makeUser('admin', ['admin_role' => 'owner']);
        Route::get('/api/v1/broken/{id}', fn (string $id) => throw new \RuntimeException("Order {$id} of 'Harbour' is broken"));
        Route::get('/api/v1/refused', fn () => throw CollaborationException::forbidden());
        Route::get('/api/v1/query', fn () => DB::select('select * from nowhere where secret = ?', ['my address']));
    }

    public function test_a_fault_on_the_server_is_one_row_however_often_it_happens(): void
    {
        $member = $this->makeInfluencer()->user;
        Sanctum::actingAs($member);
        $this->getJson('/api/v1/broken/17?email=elena@example.test')->assertStatus(500);
        $this->getJson('/api/v1/broken/18')->assertStatus(500);

        $error = ErrorReport::query()->sole();
        $this->assertSame(2, $error->count);
        $this->assertSame('server', $error->source);
        $this->assertSame("RuntimeException: Order 18 of 'Harbour' is broken", $error->title);
        $this->assertStringContainsString('ErrorCollectionTest.php:', $error->place);
        $this->assertSame('GET /api/v1/broken/18', $error->sample['request']);
        $this->assertStringNotContainsString('elena@example.test', (string) json_encode($error->getAttributes()));
        Mail::assertSent(AdminNoticeMail::class, 1);
        Mail::assertSent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->kind === 'errors' && $mail->hasSubject('A new kind of error') && str_contains($mail->render(), "/admin/errors/{$error->id}"));
    }

    public function test_answers_are_no_faults_and_a_failed_query_keeps_its_values_to_itself(): void
    {
        $this->getJson('/api/v1/refused')->assertStatus(403);
        $this->getJson('/api/v1/nothing-here')->assertNotFound();
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422);
        $this->assertSame(0, ErrorReport::query()->count());

        ErrorLog::server(new \Illuminate\Database\QueryException('pgsql', 'select * from nowhere where secret = ?', ['my address'], new \PDOException('relation "nowhere" does not exist')));
        $error = ErrorReport::query()->sole();
        $this->assertStringContainsString('relation "nowhere" does not exist', $error->title);
        $this->assertStringNotContainsString('my address', (string) json_encode($error->getAttributes()));
    }

    public function test_browsers_and_iphones_report_theirs(): void
    {
        $stack = "TypeError: Cannot read properties of undefined (reading 'name')\n    at s (https://www.example.com/app/assets/vendor-AAAABBBB.js:3:55)\n    at Home (https://www.example.com/app/assets/index-CCCCDDDD.js:12:340)";
        $report = ['source' => 'web', 'message' => "TypeError: Cannot read properties of undefined (reading 'name')", 'stack' => $stack, 'page' => '/bookings/CABCD', 'version' => '0.14.0', 'device' => 'Mozilla/5.0'];
        $this->postJson('/api/v1/errors', $report)->assertNoContent();
        // The next build has other file names; the error is the same.
        $this->postJson('/api/v1/errors', ['stack' => str_replace(['AAAABBBB', 'CCCCDDDD', ':3:55'], ['EEEEFFFF', 'GGGGHHHH', ':3:60'], $stack)] + $report)->assertNoContent();
        $error = ErrorReport::query()->sole();
        $this->assertSame(2, $error->count);
        $this->assertSame('0.14.0', $error->version);
        $this->assertStringContainsString('vendor.js', $error->place);
        $this->assertSame('/bookings/CABCD', $error->sample['request']);

        // Lost connections and add-ons are nobody's fault here.
        foreach (['Failed to fetch', 'ResizeObserver loop completed with undelivered notifications.', 'Script error.'] as $noise) {
            $this->postJson('/api/v1/errors', ['source' => 'web', 'message' => $noise])->assertNoContent();
        }
        $this->postJson('/api/v1/errors', ['source' => 'web', 'message' => 'x is null', 'stack' => 'at chrome-extension://abc/content.js:1:1'])->assertNoContent();
        $this->assertSame(1, ErrorReport::query()->count());

        $this->postJson('/api/v1/errors', ['source' => 'iphone', 'message' => 'Crash: EXC_BREAKPOINT', 'version' => '0.14.0'])->assertNoContent();
        $this->assertSame(['iphone', 'web'], ErrorReport::query()->orderBy('source')->pluck('source')->all());
        $this->postJson('/api/v1/errors', ['source' => 'server', 'message' => 'x'])->assertStatus(422);
    }

    public function test_owners_settle_an_error_and_hear_when_it_is_back(): void
    {
        $owner = User::query()->where('account_type', 'admin')->sole();
        $this->getJson('/api/v1/broken/1')->assertStatus(500);
        $error = ErrorReport::query()->sole();
        $this->actingAs($owner)->get(route('admin.errors.index'))->assertOk()->assertSee('is broken');
        $this->actingAs($owner)->get(route('admin.errors.show', $error))->assertOk()->assertSee('GET /api/v1/broken/1');
        $this->actingAs($owner)->post(route('admin.errors.resolve', $error))->assertSessionHas('admin_success');
        $this->actingAs($owner)->get(route('admin.errors.index'))->assertOk()->assertDontSee('is broken')->assertSee('No open errors.');
        $this->actingAs($owner)->get(route('admin.errors.index', ['show' => 'settled']))->assertOk()->assertSee('is broken');

        $this->getJson('/api/v1/broken/2')->assertStatus(500);
        $this->assertNull($error->fresh()->resolved_at);
        Mail::assertSent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->hasSubject('An error is back'));

        $this->actingAs($owner)->delete(route('admin.errors.destroy', $error))->assertSessionHas('admin_success');
        $this->assertSame(0, ErrorReport::query()->count());
        foreach (['manager', 'support'] as $role) {
            $this->actingAs($this->makeUser('admin', ['admin_role' => $role]))->get(route('admin.errors.index'))->assertForbidden();
        }
    }

    public function test_a_flood_of_new_kinds_sends_five_emails_an_hour_and_old_ones_go(): void
    {
        foreach (['one', 'two', 'three', 'four', 'five', 'six', 'seven'] as $word) {
            ErrorLog::server(new \RuntimeException("The {$word} is broken"));
        }
        $this->assertSame(7, ErrorReport::query()->count());
        Mail::assertSent(AdminNoticeMail::class, 5);

        ErrorReport::query()->orderBy('id')->first()->forceFill(['last_seen_at' => now()->subDays(91)])->save();
        ErrorReport::query()->orderByDesc('id')->first()->forceFill(['resolved_at' => now()->subDays(31)])->save();
        $this->assertSame(2, ErrorLog::prune());
        $this->assertSame(5, ErrorReport::query()->count());
    }
}
