<?php

namespace Tests\Feature;

use App\Domain\Words\Catalogue;
use App\Domain\Words\Collector;
use App\Domain\Words\Language;
use App\Domain\Words\Numbers;
use App\Domain\Words\Samples;
use App\Domain\Words\Words;
use App\Mail\LoginCodeMail;
use App\Models\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Languages and every text, written in the admin (user decision 2026-12-30). */
class WordsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function latvian(array $texts = [], bool $active = true): void
    {
        Language::query()->create(['code' => 'lv', 'name' => 'Latviešu', 'is_active' => $active]);
        Words::publish('lv', $texts, null);
    }

    public function test_the_lists_of_texts_are_fresh(): void
    {
        $this->assertSame(File::get(resource_path('words/server.json')), Collector::json(Collector::server()), 'Run: php artisan words:collect');
        $this->assertSame(File::get(resource_path('words/iphone.json')), Collector::json(Collector::phone()), 'Run: php artisan words:collect');
        foreach (Catalogue::groups() as $part => $groups) {
            $this->assertNotSame([], $groups, $part);
        }
        $shown = collect(Catalogue::groups())->flatten(1)->flatMap(fn (array $g) => $g['ids'])->unique();
        $this->assertEqualsCanonicalizing(array_map('strval', array_keys(Catalogue::all())), $shown->values()->all(), 'every text can be found in a group');
    }

    /** How far each page is in a language, in percent (user decision 2026-12-31). */
    public function test_the_admin_shows_how_much_of_a_page_is_written(): void
    {
        $page = array_values(Catalogue::groups())[0];
        $ids = array_map('strval', array_values($page)[0]['ids']);
        $all = count($ids);
        $this->latvian(array_fill_keys(array_slice($ids, 1), 'x'));
        $this->actingAs($this->makeUser('admin', ['admin_role' => 'owner']));
        $this->get('/admin/texts?language=lv')->assertOk()->assertSeeInOrder([intdiv(100 * ($all - 1), $all).'%', ($all - 1)." of {$all}"])->assertDontSee('100%');
        Words::publish('lv', [$ids[0] => 'x'], null);
        $this->get('/admin/texts?language=lv')->assertSeeInOrder(['text-success">100%', "{$all} of {$all}"], false);
    }

    public function test_swift_texts_are_read_with_what_is_filled_in(): void
    {
        $this->assertSame(['Hello {1}, “{2}”', "You have {1} on {app}\nnow", 'It’s "{1}"'], Collector::swift(<<<'SWIFT'
            Text(tr("Hello \(name(of: me, or: "you (all)")), “\(title)”"))
            let x = tr( "You have \(n) on \(AppConfig.displayName)\nnow"); str("no")
            tr("It\u{2019}s \"\(what ?? "a (b")\"")
            SWIFT));
    }

    public function test_one_text_is_changed_everywhere_at_once(): void
    {
        $this->assertSame('Anna invited you', w('{brand} invited you', ['brand' => 'Anna']));
        $before = Language::query()->find('en')->version;
        $this->assertSame(1, Words::publish('en', ['{1} invited you' => 'You are asked over by {1}'], null));
        $this->assertSame('You are asked over by Anna', w('{brand} invited you', ['brand' => 'Anna']));
        $this->assertSame('You are asked over by Anna', w('{who} invited you', ['who' => 'Anna']));
        $this->assertSame($before + 1, Language::query()->find('en')->version);
        // The same again changes nothing; the original or nothing takes it away.
        $this->assertSame(0, Words::publish('en', ['{1} invited you' => 'You are asked over by {1}'], null));
        $this->assertSame(1, Words::publish('en', ['{1} invited you' => '{1} invited you'], null));
        $this->assertSame(0, DB::table('wordings')->count());
    }

    public function test_another_language_falls_back_to_the_english_an_admin_wrote(): void
    {
        $this->latvian(['Unread messages' => 'Nelasītas ziņas']);
        Words::publish('en', ['Your booking' => 'Your visit'], null);
        app()->setLocale('lv');
        $this->assertSame('Your visit', w('Your booking'));
        $this->assertSame('Something nobody wrote', w('Something nobody wrote'));
    }

    public function test_a_notice_reaches_everybody_in_their_own_language(): void
    {
        $this->latvian(['{1} invited you' => '{1} tevi aicina', 'Look at it' => 'Apskatīt']);
        $creator = $this->makeInfluencer()->user;
        $creator->forceFill(['language' => 'lv'])->save();
        $row = AppNotification::send($creator, 'v2_requested', w('{brand} invited you', ['brand' => 'Anna']), 'Lunch');
        $this->assertSame('Anna tevi aicina', $row->title);
        $this->assertSame('Lunch', $row->body);

        $english = $this->makeInfluencer()->user;
        $this->assertSame('Anna invited you', AppNotification::send($english, 'v2_requested', w('{brand} invited you', ['brand' => 'Anna']))->title);
    }

    public function test_an_email_is_written_in_the_language_of_its_reader(): void
    {
        $this->latvian(['Your login code' => 'Tavs kods', '{1} is your {app} login code' => '{1} ir tavs kods']);
        $user = $this->makeInfluencer()->user;
        $user->forceFill(['language' => 'lv'])->save();
        Mail::fake();
        $this->postJson('/api/v1/auth/login-code', ['email' => $user->email])->assertSuccessful();
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) {
            return $mail->locale === 'lv' && str_contains((string) $mail->render(), 'Tavs kods');
        });
        $this->assertSame('en', app()->getLocale());
    }

    public function test_the_choice_belongs_to_the_account_and_stays_on_the_device(): void
    {
        $this->latvian(['Home' => 'Sākums']);
        $user = $this->makeInfluencer()->user;

        // Chosen before logging in: the account takes it over.
        $this->withUnencryptedCookie('language', 'lv')->get('/')->assertOk()->assertSee('<html lang="lv">', false)->assertSee('"language":"lv"', false);
        $this->actingAs($user)->withHeader('X-Language', 'lv')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('language', 'lv')->assertJsonPath('languages', [['code' => 'en', 'name' => 'English'], ['code' => 'lv', 'name' => 'Latviešu']]);
        $this->assertSame('lv', $user->fresh()->language);

        // The account's own wins from then on, whatever the phone says.
        $this->patchJson('/api/v1/me/preferences', ['language' => 'en'])->assertOk()->assertJsonPath('language', 'en');
        $this->withHeader('X-Language', 'lv')->getJson('/api/v1/me')->assertJsonPath('language', 'en');
        $this->patchJson('/api/v1/me/preferences', ['language' => 'fr'])->assertStatus(422);

        // Switched off: everybody who had it reads English, and has it back when it returns.
        $this->patchJson('/api/v1/me/preferences', ['language' => 'lv'])->assertOk();
        Language::query()->find('lv')->update(['is_active' => false]);
        $this->getJson('/api/v1/me')->assertJsonPath('language', 'en')->assertJsonCount(1, 'languages');
        Language::query()->find('lv')->update(['is_active' => true]);
        $this->getJson('/api/v1/me')->assertJsonPath('language', 'lv');
    }

    public function test_answers_and_forms_speak_it_too(): void
    {
        $this->latvian(['The {1} field is required.' => 'Lauks “{1}” ir jāaizpilda.', 'The email or password is not correct.' => 'E-pasts vai parole nav pareiza.']);
        $this->withHeader('X-Language', 'lv')->postJson('/api/v1/auth/login', [])->assertStatus(422)->assertJsonPath('errors.email.0', 'Lauks “email” ir jāaizpilda.');
        $this->flushHeaders()->postJson('/api/v1/auth/login', [])->assertJsonPath('errors.email.0', 'The email field is required.');
    }

    public function test_the_apps_hear_what_is_new(): void
    {
        $this->latvian();
        $phone = collect(Catalogue::phone())->keys()->first(fn (string $id) => str_contains($id, '{1}'));
        Words::publish('lv', [$phone => 'Pa latviski {1}'], null);
        $version = Language::query()->find('lv')->version;
        $this->getJson('/api/v1/words/lv')->assertOk()->assertJsonPath('version', $version)->assertJson(['texts' => [$phone => 'Pa latviski {1}']])->assertHeaderMissing('X-Words');
        $this->withHeader('X-Language', 'lv')->withToken('none')->getJson('/api/v1/words/xx')->assertJsonPath('language', 'en')->assertHeader('X-Words', "lv.$version");
    }

    public function test_the_page_carries_only_what_was_changed(): void
    {
        Words::publish('en', ['@landing.title' => 'Good company </script>'], null);
        $html = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('"texts":{"landing.title":"Good company \\u003C\/script\\u003E"}}</script>', $html);
        Words::publish('en', ['@landing.title' => ''], null);
        $this->assertStringContainsString('"texts":{}}</script>', (string) $this->get('/')->getContent());
    }

    public function test_the_admin_writes_and_publishes(): void
    {
        $admin = $this->makeUser('admin', ['admin_role' => 'owner']);
        $this->actingAs($admin)->get(route('admin.texts.index'))->assertOk()->assertSee('Notices and answers')->assertSee('Login code');
        foreach (Catalogue::groups() as $part => $groups) {
            foreach (array_keys($groups) as $group) {
                $this->get(route('admin.texts.page', [$part, $group]))->assertOk()->assertSee('Save and publish');
            }
        }
        $field = fn (string $key) => substr(sha1($key), 0, 14);
        $this->get(route('admin.texts.search', ['q' => 'invited you']))->assertOk()->assertSee('{brand} invited you');
        $this->post(route('admin.texts.publish'), ['language' => 'en', 'texts' => [$field('{1} invited you') => 'Come over, says {brand}']])->assertSessionHas('admin_success');
        $this->assertSame('Come over, says Anna', w('{brand} invited you', ['brand' => 'Anna']));
        $this->get(route('admin.texts.search', ['show' => 'changed']))->assertSee('Come over, says {brand}')->assertSee('Came as: {brand} invited you');
        $this->post(route('admin.texts.publish'), ['language' => 'en', 'texts' => [$field('{1} invited you') => 'Come over, says {somebody}']])->assertSessionHasErrors('texts.'.$field('{1} invited you'));
        $this->post(route('admin.texts.publish'), ['language' => 'en', 'texts' => [$field('{1} invited you') => 'Come over']])->assertSessionHasErrors();

        // A language: added, hidden, switched on, taken away.
        $this->post(route('admin.texts.languages.store'), ['code' => 'lv'])->assertSessionHas('admin_success');
        $this->assertSame('Latviešu', Language::query()->find('lv')->name);
        $this->assertCount(1, Language::choices());
        $this->post(route('admin.texts.languages.update', 'lv'), ['name' => 'Latviski', 'is_active' => 1])->assertSessionHas('admin_success');
        $this->assertCount(2, Language::choices());
        $this->get(route('admin.texts.page', ['emails', 'logincodemail', 'language' => 'lv']))->assertOk()->assertSee('How it looks');
        $this->post(route('admin.texts.languages.update', 'en'), ['name' => 'English'])->assertSessionHas('admin_success');
        $this->assertTrue(Language::query()->find('en')->is_active);

        // Out to a translator and back.
        $csv = $this->get(route('admin.texts.export', 'lv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Come over, says {brand}', $csv);
        $rows = "Key;Where;English;Text\n".$field('{1} invited you').";x;y;\"{brand} tevi aicina\"\n".$field('Look at it').";x;y;\"{nobody} skatās\"\n";
        $this->post(route('admin.texts.import', 'lv'), ['file' => UploadedFile::fake()->createWithContent('lv.csv', $rows)])->assertSessionHas('admin_success', fn (string $m) => str_starts_with($m, 'Published 1 text. Left out 1'));
        $this->assertSame(['{1} invited you' => '{1} tevi aicina'], Words::written('lv'));

        $this->delete(route('admin.texts.languages.destroy', 'lv'))->assertSessionHas('admin_success');
        $this->delete(route('admin.texts.languages.destroy', 'en'))->assertStatus(422);
        $this->assertSame(['en'], Language::query()->pluck('code')->all());
        $this->assertSame(0, DB::table('wordings')->where('language', 'lv')->count());
    }

    public function test_nothing_that_was_written_is_hidden_from_the_admin(): void
    {
        $this->latvian();
        $owner = $this->makeUser('admin', ['admin_role' => 'owner']);
        $field = fn (string $key) => substr(sha1($key), 0, 14);
        // As it was moved over from the first editor: the footer's line as one place, and written again since.
        $row = fn (string $original, string $text, int $ago, string $language = 'en') => DB::table('wordings')->insert(['language' => $language, 'original' => $original, 'text' => $text, 'created_at' => now(), 'updated_at' => now()->subMinutes($ago)]);
        $row('@site.copyright', 'The old line', 60);
        $row('© 2026 {app}', 'The new line', 5);
        $row('@site.download.ios', 'iPhone and iPad', 60);
        Words::forget();
        $this->actingAs($owner)->get(route('admin.texts.page', ['site', 'download']))->assertOk()->assertSee('iPhone and iPad');
        Words::tidy();
        $this->assertSame(['The new line', 'iPhone and iPad'], [Words::forWeb('en')['site.copyright'], Words::forWeb('en')['site.download.ios']]);
        $this->assertFalse(DB::table('wordings')->where('original', 'like', '@%')->exists());
        $this->post(route('admin.texts.publish'), ['language' => 'en', 'texts' => [$field('iPhone') => '']]);
        $this->assertArrayNotHasKey('site.download.ios', Words::forWeb('en'));

        // The button on Home is listed with Home, stays in view after it was saved, and is found by what it says there.
        $missing = route('admin.texts.page', ['site', 'home', 'language' => 'lv', 'show' => 'missing']);
        $this->get($missing)->assertOk()->assertSee('Request membership');
        $this->from($missing)->followingRedirects()->post(route('admin.texts.publish'), ['language' => 'lv', 'texts' => [$field('Request membership') => 'Pieteikties']])->assertOk()->assertSee('Pieteikties');
        $this->get($missing)->assertDontSee('Pieteikties');
        $this->post(route('admin.texts.publish'), ['language' => 'lv', 'texts' => [$field('@auth.requestMembership') => 'Dalība sākas šeit']]);
        $this->get(route('admin.texts.search', ['language' => 'lv', 'q' => 'Dalība sākas']))->assertOk()->assertSee('Dalība sākas šeit')->assertSee('Pieteikties');
    }

    public function test_a_language_has_its_own_forms_for_numbers(): void
    {
        $this->assertSame(['one' => [1, 21, 31, 41], 'zero' => [0, 10, 11, 12]], Numbers::forms('lv'));
        $this->assertSame([['one' => [1]], [0, 2, 3, 4], ['one', null, 'one', null], null], [Numbers::forms('en'), Numbers::rest('en'), array_map(fn (int $n) => Numbers::form('lv', $n), [201, 2, 1221, 104]), Numbers::form('pl', 5)]);
        $field = fn (string $key) => substr(sha1($key), 0, 14);
        $this->latvian();
        $this->actingAs($this->makeUser('admin', ['admin_role' => 'owner']));
        // Words beside a number, and a text with one in it.
        foreach (['Eligible now', '{1} requests'] as $id) {
            $this->assertArrayHasKey($id, Catalogue::all());
        }
        $this->post(route('admin.texts.publish'), ['language' => 'lv', 'texts' => [
            $field('{1} requests') => '{count} pieprasījumi', $field('~one~{1} requests') => '{count} pieprasījums',
            $field('Eligible now') => 'pieejami', $field('~one~Eligible now') => 'pieejams',
        ]])->assertSessionHas('admin_success', fn (string $m) => str_starts_with($m, 'Published 4'));
        $this->post(route('admin.texts.publish'), ['language' => 'lv', 'texts' => [$field('~zero~{1} requests') => 'pieprasījumu']])->assertSessionHasErrors('texts.'.$field('~zero~{1} requests'));

        // The website, the iPhone app and the server say it.
        $web = Words::forWeb('lv');
        $this->assertSame(['pieejami', 'pieejams', '{count} pieprasījums'], [$web['home.statEligible'], $web['home.statEligible~one'], $web['house.topRequests~one']]);
        $this->getJson('/api/v1/words/lv')->assertOk()->assertJsonPath('texts.~one~Eligible now', 'pieejams')->assertJsonPath('plural', Numbers::table('lv'));
        $this->getJson('/api/v1/words/lv?for=web')->assertOk()->assertJsonPath('language', 'lv')->assertJsonPath('texts', $web);
        $this->getJson('/api/v1/words/lv?for=else')->assertUnprocessable();
        $this->assertSame(200, strlen(Numbers::table('lv')));
        Words::publish('lv', ['{1} live invitations at a time' => '{1} aicinājumi', '~one~{1} live invitations at a time' => '{1} aicinājums'], null);
        $this->assertSame(['21 aicinājums', '5 aicinājumi'], array_map(fn (int $n) => Words::say('{limit} live invitations at a time', ['limit' => $n], 'lv'), [21, 5]));

        // The admin shows a field for each, lists what is missing, and takes them out and back in.
        $this->get(route('admin.texts.search', ['language' => 'lv', 'q' => 'Eligible now']))->assertOk()->assertSee('With 1, 21, 31, 41…')->assertSee('With 0, 10, 11, 12…')->assertSee('pieejams');
        $this->get(route('admin.texts.search', ['language' => 'lv', 'show' => 'numbers', 'q' => 'Eligible now']))->assertSee('With 0, 10, 11, 12…');
        $this->get(route('admin.texts.search', ['language' => 'lv', 'show' => 'numbers', 'q' => 'Log out']))->assertSee('No texts found');
        $this->assertStringContainsString($field('~one~Eligible now'), $this->get(route('admin.texts.export', 'lv'))->streamedContent());
        $this->post(route('admin.texts.publish'), ['language' => 'lv', 'texts' => [$field('~one~Eligible now') => '']]);
        $this->assertArrayNotHasKey('home.statEligible~one', Words::forWeb('lv'));
    }

    public function test_google_fills_a_field_and_saves_nothing(): void
    {
        $this->latvian();
        $owner = $this->makeUser('admin', ['admin_role' => 'owner']);
        $ask = fn (string $key) => $this->postJson(route('admin.texts.translate'), ['language' => 'lv', 'field' => substr(sha1($key), 0, 14)]);
        $this->actingAs($owner);
        // Without a key: Google's own page, with the text in it.
        config(['services.google_translate.key' => null]);
        $this->get(route('admin.texts.search', ['language' => 'lv', 'q' => 'invited you']))->assertOk()->assertSee('https://translate.google.com/?sl=en', false);

        config(['services.google_translate.key' => 'a-key']);
        $this->get(route('admin.texts.search', ['language' => 'lv', 'q' => 'invited you']))->assertSee('data-google=', false)->assertDontSee('translate.google.com', false);
        Http::fake(['translation.googleapis.com/*' => fn ($request) => Http::response(['data' => ['translations' => [['translatedText' => match (strip_tags($request['q'])) {
            '{brand} invited you' => '<span translate="no">{brand}</span> uzaicināja tevi &amp; draugus', '21 requests' => '21 pieprasījums', '21 Eligible now' => '21 pieejams tagad', '2 Eligible now' => '2 pieejami tagad', default => 'Cits',
        }]]]])]);
        $ask('{1} invited you')->assertOk()->assertExactJson(['text' => '{brand} uzaicināja tevi & draugus', 'problem' => null]);
        // A form for some numbers is asked with one of them.
        $ask('~one~{1} requests')->assertJsonPath('text', '{count} pieprasījums');
        $ask('~one~Eligible now')->assertJsonPath('text', 'Pieejams tagad');
        $ask('Eligible now')->assertJsonPath('text', 'Pieejami tagad');
        Http::assertSent(fn ($request) => $request->hasHeader('X-goog-api-key', 'a-key') && $request['target'] === 'lv' && ! str_contains($request->url(), 'a-key'));
        $this->assertSame([], Words::written('lv'));
        $ask('nothing')->assertNotFound();

        $this->actingAs($this->makeUser('admin', ['admin_role' => 'support']));
        $ask('{1} invited you')->assertForbidden();
    }

    public function test_google_says_what_is_wrong(): void
    {
        $this->latvian();
        config(['services.google_translate.key' => 'a-key']);
        Http::fake(['translation.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid.']], 400)]);
        $this->actingAs($this->makeUser('admin', ['admin_role' => 'owner']))->postJson(route('admin.texts.translate'), ['language' => 'lv', 'field' => substr(sha1('Log out'), 0, 14)])
            ->assertStatus(422)->assertJsonPath('message', 'Google Translate says: API key not valid.');
    }

    public function test_the_pages_of_the_site_list_every_text_they_show(): void
    {
        $listed = array_merge(...array_values(Catalogue::ALSO));
        foreach (glob(base_path('clients/packages/features/src/{landing,site}/*Screen.tsx'), GLOB_BRACE) + ['l' => base_path('clients/packages/features/src/site/SiteLayout.tsx')] as $file) {
            preg_match_all("/'([a-zA-Z]+(?:\\.[a-zA-Z0-9]+)+)'/", (string) file_get_contents($file), $m);
            foreach (array_unique($m[1]) as $name) {
                if (isset(Catalogue::web()[$name]) && ! str_starts_with($name, 'site.') && ! str_starts_with($name, 'landing.')) {
                    $this->assertContains($name, $listed, basename($file));
                }
            }
        }
    }

    public function test_every_email_can_be_looked_at_and_sent_to_oneself(): void
    {
        $admin = $this->makeUser('admin', ['admin_role' => 'owner']);
        $this->latvian(['Turn these emails off' => 'Izslēgt šos e-pastus']);
        $this->actingAs($admin);
        foreach (array_keys(Samples::NAMES) as $name) {
            $this->get(route('admin.texts.email', [$name, 'language' => 'lv']))->assertOk()->assertSee('<html lang="lv"', false);
        }
        $this->get(route('admin.texts.email', ['NoticeMail', 'language' => 'lv']))->assertSee('Izslēgt šos e-pastus');
        $this->get(route('admin.texts.email', 'Nothing'))->assertNotFound();
        Mail::fake();
        $this->post(route('admin.texts.email.send', 'LoginCodeMail'), ['language' => 'lv'])->assertSessionHas('admin_success');
        Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $m) => $m->hasTo($admin->email));

        $this->actingAs($this->makeUser('admin', ['admin_role' => 'manager']))->get(route('admin.texts.index'))->assertForbidden();
    }
}
