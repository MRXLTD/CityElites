<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Domain\Identity\Languages;
use App\Models\ProfileAbout;
use App\Models\ProfilePhoto;
use App\Models\SocialLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The line under the name and the About tab. */
class AboutApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_a_creator_introduces_themselves(): void
    {
        $me = $this->makeInfluencer()->user;
        Sanctum::actingAs($me);
        $this->getJson('/api/v1/account/about')->assertOk()->assertJsonPath('intro', null)->assertJsonCount(10, 'questions')->assertJsonPath('questions.0.question', 'What I make best')->assertJsonPath('has_hours', false);
        $this->getJson("/api/v1/profiles/{$me->username}")->assertJsonPath('about', null)->assertJsonPath('intro', null);

        $this->putJson('/api/v1/account/about', ['intro' => "Music by night,\n good tables by day. "])->assertOk()->assertJsonPath('intro', 'Music by night, good tables by day.');
        // The intro alone makes no About tab.
        $this->getJson("/api/v1/profiles/{$me->username}")->assertJsonPath('intro', 'Music by night, good tables by day.')->assertJsonPath('about', null);

        $this->putJson('/api/v1/account/about', [
            'answers' => [['key' => 'ask_me', 'answer' => 'Vinyl.'], ['key' => 'make_best', 'answer' => 'Short films.'], ['key' => 'style', 'answer' => '  ']],
            'details' => [['key' => 'ready', 'value' => 'In 3 days'], ['key' => 'formats', 'value' => 'Reels'], ['key' => 'days', 'value' => '']],
            'links' => [['name' => '', 'url' => 'www.marexkai.example/'], ['name' => 'My music', 'url' => 'http://sound.example/marex']],
            'hours' => [['day' => 1, 'opens' => '10:00', 'closes' => '11:00']],
            'more' => 'I bring my own light.',
        ])->assertOk()->assertJsonCount(2, 'answers')->assertJsonPath('details.0.key', 'formats')->assertJsonPath('hours', null)->assertJsonPath('intro', 'Music by night, good tables by day.');

        // Guests see it too; the answers in the order chosen, the facts in the order of the list.
        $this->app['auth']->forgetGuards();
        $about = $this->getJson("/api/v1/profiles/{$me->username}")->assertOk()->json('about');
        $this->assertSame(['Ask me about', 'What I make best'], array_column($about['answers'], 'question'));
        $this->assertSame(['What I make', 'Ready within'], array_column($about['details'], 'label'));
        $this->assertSame([['name' => 'marexkai.example', 'url' => 'https://www.marexkai.example/'], ['name' => 'My music', 'url' => 'http://sound.example/marex']], $about['links']);
        $this->assertSame([[], 'I bring my own light.'], [$about['hours'], $about['more']]);

        Sanctum::actingAs($me);
        $this->putJson('/api/v1/account/about', ['intro' => '', 'answers' => [], 'details' => null, 'links' => [], 'more' => null])->assertOk();
        $this->assertSame(0, ProfileAbout::query()->count());
    }

    public function test_a_creators_languages_come_from_a_list(): void
    {
        $creator = $this->makeInfluencer();
        $me = $creator->user;
        Sanctum::actingAs($me);
        $this->getJson('/api/v1/me')->assertJsonPath('languages_missing', true);
        $this->getJson('/api/v1/account')->assertJsonPath('language_codes', [])->assertJsonFragment(['code' => 'lv', 'name' => 'Latvian']);
        foreach ([[], ['xx'], ['lv', 'lv'], array_slice(array_keys(Languages::NAMES), 0, Languages::MAX + 1)] as $wrong) {
            $this->putJson('/api/v1/account/languages', ['codes' => $wrong])->assertStatus(422);
        }
        $this->putJson('/api/v1/account/languages', ['codes' => ['lv', 'en']])->assertOk()->assertJsonPath('language_codes', ['lv', 'en']);
        $this->getJson('/api/v1/me')->assertJsonPath('languages_missing', false);
        // Under Good to know, first; alone they don't make About the first page.
        $this->getJson("/api/v1/profiles/{$me->username}")->assertJsonPath('about.details.0', ['key' => 'languages', 'label' => 'Languages', 'value' => 'Latvian, English'])->assertJsonPath('about_first', false);
        $this->putJson('/api/v1/account/about', ['more' => 'Hello.'])->assertOk()->assertJsonPath('details', []);
        $this->getJson("/api/v1/profiles/{$me->username}")->assertJsonPath('about_first', true);

        $this->assertSame(['en', 'lv', 'es'], Languages::read('English, Latvian and a little spanish'));
        Sanctum::actingAs($this->makeBrand()->user);
        $this->getJson('/api/v1/me')->assertJsonPath('languages_missing', false);
        $this->putJson('/api/v1/account/languages', ['codes' => ['en']])->assertForbidden();
    }

    public function test_only_what_there_is_to_choose_from_and_only_web_addresses(): void
    {
        Sanctum::actingAs($this->makeInfluencer()->user);
        $q = fn (string $key) => ['key' => $key, 'answer' => 'x'];
        foreach ([
            ['answers' => [$q('known_for')]],
            ['answers' => [$q('style'), $q('style')]],
            ['answers' => [$q('style'), $q('ask_me'), $q('make_best'), $q('back_to')]],
            ['answers' => [['key' => 'style', 'answer' => str_repeat('x', 151)]]],
            ['details' => [['key' => 'dress', 'value' => 'Smart']]],
            ['intro' => str_repeat('x', 101)],
            ['more' => str_repeat('x', 301)],
            ['links' => [['url' => 'javascript:alert(1)']]],
            ['links' => [['url' => 'https://user:pass@bank.example']]],
            ['links' => [['url' => 'localhost']]],
            ['links' => [['url' => 'https://10.0.0.1/']]],
            ['links' => array_fill(0, 6, ['url' => 'a.example'])],
        ] as $wrong) {
            $this->putJson('/api/v1/account/about', $wrong)->assertStatus(422);
        }
        $this->assertSame(0, ProfileAbout::query()->count());
    }

    public function test_a_brand_has_opening_hours_and_days_alike_stand_together(): void
    {
        $brand = $this->makeBrand()->user;
        Sanctum::actingAs($brand);
        $day = fn (int $d, ?string $a = null, ?string $b = null) => ['day' => $d, 'opens' => $a, 'closes' => $b];
        $this->putJson('/api/v1/account/about', ['hours' => [$day(7, '12:00', '22:00'), $day(1), $day(2, '18:00', '23:00'), $day(3, '18:00', '23:00'), $day(4, '18:00', '23:00'), $day(5, '12:00', '01:00'), $day(6, '12:00', '01:00')]])
            ->assertOk()->assertJsonPath('hours.0.day', 1)->assertJsonPath('has_hours', true);
        $this->assertSame([
            ['days' => 'Monday', 'time' => 'Closed'],
            ['days' => 'Tue to Thu', 'time' => '18:00 – 23:00'],
            ['days' => 'Fri and Sat', 'time' => '12:00 – 01:00'],
            ['days' => 'Sunday', 'time' => '12:00 – 22:00'],
        ], $this->getJson("/api/v1/profiles/{$brand->username}")->json('about.hours'));

        $this->putJson('/api/v1/account/about', ['hours' => array_map(fn (int $d) => $day($d, '09:00', '18:00'), range(1, 7))])->assertOk();
        $this->assertSame([['days' => 'Every day', 'time' => '09:00 – 18:00']], $this->getJson("/api/v1/profiles/{$brand->username}")->json('about.hours'));
        $this->putJson('/api/v1/account/about', ['hours' => [$day(1), $day(2)]])->assertOk()->assertJsonPath('hours', null);
        $this->putJson('/api/v1/account/about', ['hours' => [$day(1, '25:00', '26:00')]])->assertStatus(422);
    }

    public function test_a_brand_chooses_its_languages_from_the_list(): void
    {
        $brand = $this->makeBrand()->user;
        Sanctum::actingAs($brand);
        $this->putJson('/api/v1/account/about', ['details' => [['key' => 'dress', 'value' => 'Smart casual']]])->assertOk()->assertJsonPath('languages', []);
        $this->putJson('/api/v1/account/about', ['languages' => ['en', 'pt']])->assertOk()->assertJsonPath('languages', ['en', 'pt'])->assertJsonPath('details.1.value', 'English, Portuguese')->assertJsonCount(2, 'details');
        $this->putJson('/api/v1/account/about', ['languages' => ['xx']])->assertStatus(422);
        $this->assertContains('English, Portuguese', array_column($this->getJson("/api/v1/profiles/{$brand->username}")->json('about.details'), 'value'));
        $this->putJson('/api/v1/account/about', ['languages' => []])->assertOk()->assertJsonCount(1, 'details');
    }

    public function test_our_team_sees_all_of_it_and_takes_away_what_must_go(): void
    {
        $creator = $this->makeInfluencer();
        $me = $creator->user;
        ProfileAbout::query()->create(['user_id' => $me->id, 'intro' => 'My intro line', 'answers' => [['key' => 'style', 'answer' => 'Loud and clear']], 'more' => 'More of me']);
        $creator->update(['profile_image' => 'storage/influencers/a.webp']);
        $second = ProfilePhoto::query()->create(['user_id' => $me->id, 'position' => 1, 'path' => 'storage/influencers/b.webp']);
        $first = ProfilePhoto::query()->where('position', 0)->sole();
        $me->forceFill(['setup_done' => ['photo', 'name', 'socials', 'birthday', 'phone'], 'setup_completed_at' => now()])->save();

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.users.edit', $me))->assertOk()->assertSee('My intro line')->assertSee('My style in three words: Loud and clear')->assertSee('2 of 5');
        $this->actingAs($admin)->delete(route('admin.users.about.destroy', $me), ['part' => 'answers'])->assertSessionHas('admin_success');
        $this->assertSame([null, 'My intro line'], [ProfileAbout::query()->sole()->answers, ProfileAbout::query()->sole()->intro]);

        $this->actingAs($admin)->post(route('admin.users.photos.main', [$me, $second]))->assertSessionHas('admin_success');
        $this->assertSame('storage/influencers/b.webp', $creator->fresh()->profile_image);
        $this->actingAs($admin)->delete(route('admin.users.photos.destroy', [$this->makeInfluencer()->user, $first]))->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.users.photos.destroy', [$me, $first]))->assertSessionHas('admin_success');
        $this->assertNotContains('photo', array_diff(['photo'], (array) $me->fresh()->setup_done));
        // The last one too: then they add another before anything else.
        $this->actingAs($admin)->delete(route('admin.users.photos.destroy', [$me, $second->fresh()]))->assertSessionHas('admin_success');
        $this->assertNull($creator->fresh()->profile_image);
        $this->assertNotContains('photo', (array) $me->fresh()->setup_done);
    }

    public function test_a_brand_links_its_social_accounts(): void
    {
        $brand = $this->makeBrand()->user;
        Sanctum::actingAs($brand);
        $this->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'instagram', 'username' => '@harbour.kitchen'], ['platform' => 'tiktok', 'username' => 'harbourkitchen']]])
            ->assertOk()->assertJsonPath('socials.0.username', 'harbour.kitchen')->assertJsonPath('socials.0.crawled', false);
        $this->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'myspace', 'username' => 'x']]])->assertStatus(422);

        $links = [['platform' => 'instagram', 'username' => 'harbour.kitchen', 'followers' => null], ['platform' => 'tiktok', 'username' => 'harbourkitchen', 'followers' => null]];
        $this->assertSame($links, $this->getJson("/api/v1/profiles/{$brand->username}")->assertJsonPath('audience', null)->json('socials'));
        // The crawler counts them, and the total stands with them (user decision 2026-12-30).
        SocialLookup::query()->forceCreate(['platform' => 'instagram', 'handle' => 'harbour.kitchen', 'followers' => 12000, 'status' => 'ok', 'checked_at' => now()]);
        SocialLookup::query()->forceCreate(['platform' => 'tiktok', 'handle' => 'harbourkitchen', 'followers' => 500, 'status' => 'ok', 'checked_at' => now()]);
        $this->getJson("/api/v1/profiles/{$brand->username}")->assertJsonPath('audience', 12500)->assertJsonPath('socials.0.followers', 12000);
        $this->getJson('/api/v1/account')->assertJsonPath('socials.1.following_count', 500);
        // Builds from before 0.18.0 read a number there.
        $this->getJson("/api/v1/profiles/{$brand->username}", ['X-App-Version' => '0.17.2 (202)'])->assertJsonPath('socials', []);

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.users.edit', $brand))->assertOk()->assertSee('harbour.kitchen')->assertSee('Count now')->assertSee('12,000 followers');
        $this->actingAs($admin)->post(route('admin.users.socials.update', $brand), ['socials' => [['platform' => 'x', 'username' => 'harbour']]])->assertSessionHas('admin_success');
        $this->assertSame([['platform' => 'x', 'username' => 'harbour']], $brand->brandProfile->fresh()->socials);

        // None is fine too: they are optional for a brand.
        Sanctum::actingAs($brand);
        $this->putJson('/api/v1/account/socials', ['socials' => []])->assertOk()->assertJsonPath('socials', []);
    }

    public function test_a_brand_shows_whom_it_has_worked_with(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $other = $this->makeInfluencer(8000);
        $mia = $this->makeInfluencer(120000);
        $gone = $this->makeInfluencer(5000);
        $asked = $this->makeInfluencer(5000);
        foreach ([[$other, 9, Status::Completed], [$mia, 3, Status::Completed], [$mia, 30, Status::Completed], [$gone, 1, Status::Completed], [$asked, 1, Status::Confirmed]] as [$creator, $days, $status]) {
            $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->subDays($days), 'capacity' => 5]);
            $c = Collaboration::query()->create(['offer_id' => $offer->id, 'offer_slot_id' => $slot->id, 'influencer_profile_id' => $creator->id, 'brand_profile_id' => $brand->id, 'status' => $status, 'initiated_by' => 'influencer', 'party_size' => 1]);
            $c->forceFill(['completed_at' => $status === Status::Completed ? now()->subDays($days) : null])->save();
            $creator->user->forceFill(['account_status' => 2])->save();
        }
        $gone->user->forceFill(['suspended_at' => now()])->save();
        $url = '/api/v1/profiles/'.$brand->user->username;

        // Each once, the last visit first; not who only has a booking, nor who is suspended. Guests see them too.
        $this->getJson($url)->assertOk()->assertJsonPath('collaborators.total', 2)
            ->assertJsonPath('collaborators.people.0.username', $mia->user->username)
            ->assertJsonPath('collaborators.people.0.audience', 120000)
            ->assertJsonPath('collaborators.people.0.elite', false)
            ->assertJsonPath('collaborators.people.1.username', $other->user->username);
        $this->getJson($url.'/collaborators?page=2')->assertOk()->assertJsonPath('collaborators.people', []);

        // Whoever blocked one of them doesn't meet them here either.
        DB::table('blocks')->insert(['user_id' => $other->user_id, 'blocked_user_id' => $mia->user_id, 'created_at' => now()]);
        Sanctum::actingAs($mia->user);
        $this->getJson($url)->assertJsonPath('collaborators.total', 1);
    }

    public function test_a_creator_shows_the_brands_they_have_worked_with(): void
    {
        $mia = $this->makeInfluencer(120000);
        [$first, $second, $gone, $new, $asked] = [$this->makeBrand(), $this->makeBrand(), $this->makeBrand(), $this->makeBrand(), $this->makeBrand()];
        foreach ([[$first, 9, Status::Completed], [$second, 3, Status::Completed], [$second, 30, Status::Completed], [$gone, 1, Status::Completed], [$new, 1, Status::Completed], [$asked, 1, Status::Confirmed]] as [$brand, $days, $status]) {
            $offer = $this->makeOffer($brand);
            $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->subDays($days), 'capacity' => 5]);
            $c = Collaboration::query()->create(['offer_id' => $offer->id, 'offer_slot_id' => $slot->id, 'influencer_profile_id' => $mia->id, 'brand_profile_id' => $brand->id, 'status' => $status, 'initiated_by' => 'influencer', 'party_size' => 1]);
            $c->forceFill(['completed_at' => $status === Status::Completed ? now()->subDays($days) : null])->save();
            $brand->forceFill(['approved_at' => now()])->save();
        }
        $gone->user->forceFill(['paused_at' => now()])->save();
        $new->forceFill(['approved_at' => null])->save();
        $url = '/api/v1/profiles/'.$mia->user->username;

        // Each once, the last visit first; not who is only booked, paused or not approved. Guests see them too.
        $this->getJson($url)->assertOk()->assertJsonPath('collaborators.total', 2)
            ->assertJsonPath('collaborators.people.0.username', $second->user->username)
            ->assertJsonPath('collaborators.people.0.name', $second->business_name)
            ->assertJsonPath('collaborators.people.0.status', 'New')
            ->assertJsonPath('collaborators.people.0.audience', null)
            ->assertJsonPath('collaborators.people.1.username', $first->user->username);
        $this->getJson($url.'/collaborators?page=1')->assertOk()->assertJsonPath('collaborators.total', 2);

        // A brand's page lists what it has done, and with whom.
        $this->getJson('/api/v1/profiles/'.$second->user->username.'?list=past&page=1')->assertOk()->assertJsonCount(2, 'past.items')->assertJsonPath('past.pages', 1)
            ->assertJsonPath('past.items.0.subtitle', $mia->known_as ?: $mia->user->name)->assertJsonPath('items', []);

        // A blocked one is not among them.
        DB::table('blocks')->insert(['user_id' => $first->user_id, 'blocked_user_id' => $mia->user_id, 'created_at' => now()]);
        Sanctum::actingAs($mia->user);
        $this->getJson($url)->assertJsonPath('collaborators.total', 1);
    }

    public function test_a_creator_saves_brands_and_only_they_know(): void
    {
        $mia = $this->makeInfluencer(9000);
        [$harbour, $rooftop, $waiting] = [$this->makeBrand(), $this->makeBrand(), $this->makeBrand()];
        $harbour->forceFill(['approved_at' => now()])->save();
        $rooftop->forceFill(['approved_at' => now()])->save();
        $waiting->forceFill(['approved_at' => null])->save();
        Sanctum::actingAs($mia->user);
        $this->getJson('/api/v1/saved/brands')->assertOk()->assertExactJson(['brands' => []]);
        foreach ([$harbour, $harbour, $rooftop] as $brand) {
            $this->putJson('/api/v1/saved/brands/'.$brand->user->username)->assertOk()->assertExactJson(['saved' => true]);
        }
        $this->putJson('/api/v1/saved/brands/'.$waiting->user->username)->assertNotFound();
        $this->putJson('/api/v1/saved/brands/'.$mia->user->username)->assertNotFound();
        $this->getJson('/api/v1/saved/brands')->assertOk()->assertJsonCount(2, 'brands')
            ->assertJsonPath('brands.0.username', $rooftop->user->username)->assertJsonPath('brands.0.status', 'New');
        $this->getJson('/api/v1/profiles/'.$harbour->user->username)->assertJsonPath('saved', true);
        // An older iPhone build would ask the server for a creator there: no heart for it.
        $this->getJson('/api/v1/profiles/'.$harbour->user->username, ['X-App-Version' => '0.17.2'])->assertJsonPath('saved', null);

        // Paused and blocked ones are left out, and come back.
        $rooftop->user->forceFill(['paused_at' => now()])->save();
        $this->getJson('/api/v1/saved/brands')->assertJsonCount(1, 'brands');
        DB::table('blocks')->insert(['user_id' => $mia->user_id, 'blocked_user_id' => $harbour->user_id, 'created_at' => now()]);
        $this->getJson('/api/v1/saved/brands')->assertJsonCount(0, 'brands');
        $this->putJson('/api/v1/saved/brands/'.$harbour->user->username)->assertNotFound();
        DB::table('blocks')->delete();
        $this->deleteJson('/api/v1/saved/brands/'.$harbour->user->username)->assertOk()->assertExactJson(['saved' => false]);
        $this->assertSame(1, DB::table('saved_brands')->count());

        // Each list is one creator's own, and brands have none.
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->makeInfluencer(500)->user);
        $this->getJson('/api/v1/saved/brands')->assertExactJson(['brands' => []]);
        $this->deleteJson('/api/v1/saved/brands/'.$rooftop->user->username)->assertOk();
        $this->assertSame(1, DB::table('saved_brands')->count());
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($harbour->user);
        $this->getJson('/api/v1/saved/brands')->assertForbidden();
        $this->putJson('/api/v1/saved/brands/'.$rooftop->user->username)->assertForbidden();
        $this->getJson('/api/v1/profiles/'.$rooftop->user->username)->assertJsonPath('saved', null);
    }
}
