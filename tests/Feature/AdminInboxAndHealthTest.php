<?php

namespace Tests\Feature;

use App\Domain\Notices\Announcement;
use App\Domain\Ops\EmailCount;
use App\Domain\Ops\JobRuns;
use App\Domain\Site\SiteWords;
use App\Domain\SupportDesk\AdminInbox;
use App\Mail\NoticeMail;
use App\Models\AppNotification;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The admin's one inbox, announcements, health and the website's texts (user decisions 2026-12-25). */
class AdminInboxAndHealthTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Mail::fake();
    }

    private function admin(): User
    {
        return User::factory()->create(['account_type' => 'admin', 'admin_role' => 'owner', 'email_verified_at' => now()])->forceFill(['account_status' => 2]);
    }

    public function test_members_and_the_website_write_into_one_inbox(): void
    {
        $mia = $this->makeInfluencer();
        Sanctum::actingAs($mia->user);
        $this->postJson('/api/v1/support', ['topic' => 'app', 'message' => 'My card does not open since this morning.'])->assertCreated();
        ContactMessage::query()->create(['name' => 'Ana Silva', 'email' => 'ana@example.com', 'topic' => 'other', 'message' => 'Is there a press kit?']);
        $this->assertSame(2, AdminInbox::waiting());

        $this->app['auth']->forgetGuards();
        $inbox = fn (array $query = []) => $this->actingAs($this->admin())->get(route('admin.inbox.index', $query))->assertOk();
        $inbox()->assertSee('Ana Silva')->assertSee('My card does not open')->assertSee('Member')->assertSee('Website');
        $inbox(['from' => 'member'])->assertSee('My card does not open')->assertDontSee('Ana Silva');
        $inbox(['from' => 'website'])->assertDontSee('My card does not open')->assertSee('Ana Silva');
        $inbox(['q' => 'press kit', 'filter' => 'all'])->assertSee('Ana Silva')->assertDontSee('My card does not open');
        $inbox(['q' => $mia->user->code, 'filter' => 'all'])->assertSee('My card does not open')->assertDontSee('Ana Silva');

        // An answer to the website goes by email and puts the message away.
        $this->actingAs($this->admin())->post(route('admin.contact.reply', ContactMessage::query()->sole()), ['reply' => 'Yes, here it is.'])->assertSessionHas('admin_success');
        $this->assertSame(1, AdminInbox::waiting());
        $inbox()->assertDontSee('Ana Silva');
        $inbox(['filter' => 'closed'])->assertSee('Ana Silva');
        $this->get('/admin/support')->assertRedirect('/admin/inbox?from=member');
        $this->get('/admin/messages')->assertRedirect('/admin/inbox?from=website');
    }

    public function test_an_announcement_reaches_whom_it_is_for_once_and_in_the_ways_chosen(): void
    {
        $mia = $this->makeInfluencer()->user;
        $leo = $this->makeInfluencer()->user;
        $leo->forceFill(['notification_settings' => ['news' => ['email' => false]]])->save();
        $paused = $this->makeInfluencer()->user;
        $paused->forceFill(['paused_at' => now()])->save();
        $brand = $this->makeBrand()->user;
        $admin = $this->admin();
        $say = ['title' => 'The app is one year old', 'body' => "Thank you for being here.\n\nThere is cake.", 'url' => '/discover'];

        // To nobody in no way; to another website never.
        $this->actingAs($admin)->post(route('admin.announcements.store'), $say + ['audience' => 'creators'])->assertSessionHasErrors('ways');
        $this->actingAs($admin)->post(route('admin.announcements.store'), ['url' => '//elsewhere.test', 'as_update' => 1, 'audience' => 'all'] + $say)->assertSessionHasErrors('url');
        // First to oneself.
        $this->actingAs($admin)->post(route('admin.announcements.store'), $say + ['audience' => 'creators', 'as_email' => 1, 'test' => 1])->assertSessionHas('admin_success');
        Mail::assertSent(NoticeMail::class, 1);
        $this->assertSame(0, Announcement::query()->count());

        $this->actingAs($admin)->post(route('admin.announcements.store'), $say + ['audience' => 'creators', 'as_update' => 1, 'as_email' => 1])->assertSessionHas('admin_success');
        $this->assertSame(0, AppNotification::query()->count(), 'the page does not wait for it');
        $this->assertSame(2, Announcement::sendNext());
        $this->assertSame(0, Announcement::sendNext());

        $this->assertEqualsCanonicalizing([$mia->id, $leo->id], AppNotification::query()->where('type', 'announcement')->pluck('user_id')->all());
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo($mia->email) && str_contains($m->render(), 'There is cake.') && str_contains($m->render(), '/discover'));
        Mail::assertNotSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo($leo->email) || $m->hasTo($brand->email) || $m->hasTo($paused->email));
        $this->actingAs($admin)->get(route('admin.announcements.index'))->assertOk()->assertSee('The app is one year old')->assertSee('2 people');

        // In the member's Inbox it reads like every other update.
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($mia);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonFragment(['url' => '/discover']);
    }

    public function test_an_announcement_can_be_stopped_and_brands_hear_it_as_a_team(): void
    {
        $brand = $this->makeBrand()->user;
        $this->makeInfluencer();
        $this->assertSame([$brand->id], Announcement::people('brands')->pluck('id')->all());
        $this->assertSame(2, Announcement::people('all')->count());

        $announcement = Announcement::query()->create(['title' => 'Hello', 'body' => 'All of you.', 'audience' => 'all', 'as_update' => true]);
        $this->actingAs($this->admin())->post(route('admin.announcements.stop', $announcement))->assertRedirect();
        $this->assertSame(0, Announcement::sendNext());
        $this->assertSame(0, AppNotification::query()->count());
    }

    public function test_health_shows_what_ran_what_failed_and_what_is_late(): void
    {
        DB::table('job_runs')->where('name', 'watched-since')->update(['ran_at' => '2027-03-01 00:00:00']);
        $this->travelTo('2027-03-15 12:00:00');
        JobRuns::note('db:backup', null, 4);
        JobRuns::note('socials:refresh', 'It ended with code 1.', 2);
        $jobs = collect(JobRuns::all())->keyBy('name');
        $this->assertSame([], array_diff(array_keys($jobs->all()), array_keys(JobRuns::LABELS), ['visits:send-reminders', 'visits:flag-no-shows']), 'every job has a name for people');
        $this->assertFalse($jobs['db:backup']['late']);
        $this->assertNotNull($jobs['socials:refresh']['problem']);
        $this->assertTrue($jobs['plans:sweep']['late'], 'due at 9:30 and never seen');

        // A run that went well takes the problem away.
        JobRuns::note('socials:refresh', null, 2);
        $this->assertNull(collect(JobRuns::all())->firstWhere('name', 'socials:refresh')['problem']);

        EmailCount::failed();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.health.index'))->assertOk()->assertSee('Follower counts')->assertSee('1 refused');
        $this->actingAs($admin)->post(route('admin.health.email'))->assertSessionHas('admin_success');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('did not run as they should');
    }

    public function test_the_websites_texts_are_changed_in_the_admin(): void
    {
        $admin = $this->admin();
        foreach (array_keys(SiteWords::PAGES) as $page) {
            $this->assertNotSame([], SiteWords::of($page));
            $this->actingAs($admin)->get(route('admin.texts.page', $page))->assertOk();
        }
        $this->assertSame(count(SiteWords::originals()), collect(SiteWords::PAGES)->keys()->sum(fn ($page) => count(SiteWords::of($page))), 'each text on one page');

        $texts = array_values(SiteWords::of('home'));
        $title = array_search('landing.title', array_keys(SiteWords::of('home')), true);
        $texts[$title] = 'Good company </script>';
        $this->actingAs($admin)->post(route('admin.texts.page.update', 'home'), ['texts' => $texts])->assertSessionHas('admin_success');
        $this->assertSame(['landing.title' => 'Good company </script>'], SiteWords::changed());

        $this->app['auth']->forgetGuards();
        $html = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="site-texts">{"landing.title":"Good company \\u003C\/script\\u003E"}</script>', $html);

        // A name nobody fills in, and the way back.
        $texts[$title] = 'Good {company}';
        $this->actingAs($admin)->post(route('admin.texts.page.update', 'home'), ['texts' => $texts])->assertSessionHasErrors("texts.{$title}");
        $texts[$title] = '';
        $this->actingAs($admin)->post(route('admin.texts.page.update', 'home'), ['texts' => $texts])->assertSessionHas('admin_success');
        $this->assertSame([], SiteWords::changed());
        $this->app['auth']->forgetGuards();
        $this->assertStringNotContainsString('site-texts', (string) $this->get('/')->getContent());
    }
}
