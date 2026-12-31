<?php

namespace Tests\Feature;

use App\Domain\Words\PlaceMatcher;
use App\Domain\Words\Places;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Admin → Texts: where each text appears, on pictures of the app and the website. */
class WordPlacesTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/word-places-'.uniqid();
        File::ensureDirectoryExists($this->folder.'/walk');
        // Never the real pictures, nor what a test before this one read of them.
        (new \ReflectionProperty(Places::class, 'read'))->setValue(null, []);
        $this->app->useStoragePath($this->folder);
        foreach (['cache', 'sessions', 'views'] as $of) {
            File::ensureDirectoryExists("{$this->folder}/framework/$of");
        }
        config(['view.compiled' => $this->folder.'/framework/views']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    /** @param list<array{0: string, 1: list<int>, 2?: string}> $words */
    private function page(string $name, array $words, int $width = 390, string $title = 'Settings', string $path = '/settings'): void
    {
        $picture = imagecreatetruecolor($width, 844);
        foreach (array_filter($words, fn (array $w) => ($w[2] ?? 'seen') === 'seen') as [, [$x, $y, $w, $h]]) {
            imagefilledrectangle($picture, $x, $y, $x + intdiv($w, 2), $y + $h, 0xFFFFFF);
        }
        imagejpeg($picture, "{$this->folder}/walk/$name.jpg");
        file_put_contents("{$this->folder}/walk/$name.json", json_encode(['width' => $width, 'height' => 844, 'side' => 'influencer', 'title' => $title, 'path' => $path, 'picture' => "$name.jpg",
            'words' => array_map(fn (array $w) => ['text' => $w[0], 'box' => $w[1], 'how' => $w[2] ?? 'seen'], $words)]));
    }

    public function test_a_text_is_found_as_it_stands_and_with_its_places_filled_in(): void
    {
        $match = new PlaceMatcher;
        $this->assertSame(['Log out'], $match->ids(' Log  out '));
        $this->assertSame(['An audience of {1}'], $match->ids('An audience of 129K'));
        // The iPhone reads a row aloud as one.
        $this->assertSame(['Your content', 'Everything creators delivered'], $match->ids('Your content, Everything creators delivered', true));
        // A sentence is one text, whatever stands between its commas.
        $this->assertSame([], $match->ids('It depends on your status, niches, languages or platforms.'));
        $this->assertSame([[], ['{1} photos']], [$match->ids('Great photos'), $match->ids('3 photos')]);
        $this->assertSame([], $match->ids('Mia Travels'));
    }

    public function test_a_box_with_nothing_in_it_and_the_logo_count_for_nothing(): void
    {
        config(['app.name' => 'City Elites']);
        $this->page('logo', [['City', [20, 10, 40, 20]], ['Elites', [64, 10, 50, 20]], ['Log out', [20, 700, 80, 20]]]);
        $this->page('field', [['City', [20, 300, 40, 20]]], 390, 'Your profile', '/me/account');
        // It had moved on before its picture was taken.
        $this->page('moved', [['Discover', [100, 780, 60, 20]]]);
        imagejpeg(imagecreatetruecolor(390, 844), "{$this->folder}/walk/moved.jpg");
        $this->artisan('words:places', ['folder' => $this->folder.'/walk'])->assertSuccessful();
        $this->assertSame([[20, 300, 40, 20]], array_column(Places::of('City')['phone'], 'box'));
        $this->assertSame([], Places::of('Discover'));
        $this->assertNotSame([], Places::of('Log out'));
    }

    public function test_the_sidebar_shows_the_pictures_a_walk_has_taken(): void
    {
        $this->page('one', [['Log out', [20, 700, 80, 20]], ['Discover', [100, 780, 60, 20]]]);
        $this->page('two', [['Log out', [20, 700, 80, 20]]]);
        $this->page('three', [['Log out', [20, 700, 80, 20]], ['Close', [340, 10, 30, 30], 'spoken']], 1280, 'Your profile', '/me/account');
        $this->artisan('words:places', ['folder' => $this->folder.'/walk'])->assertSuccessful();

        // The same page twice is one place.
        $found = Places::of('Log out');
        $this->assertCount(1, $found['phone']);
        $this->assertSame(['Creators · Settings', [20, 700, 80, 20], false], [$found['phone'][0]['caption'], $found['phone'][0]['box'], $found['phone'][0]['spoken']]);
        $this->assertSame('Creators · Your profile', $found['desktop'][0]['caption']);
        $this->assertTrue(Places::of('Close')['desktop'][0]['spoken']);

        $owner = User::factory()->create(['account_type' => 'admin', 'admin_role' => 'owner', 'email_verified_at' => now()])->forceFill(['account_status' => 2]);
        $url = route('admin.texts.picture', ['phone', 'one']);
        $this->get($url)->assertRedirect();
        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('admin.texts.picture', ['phone', 'nothing']))->assertNotFound();
        $this->get(route('admin.texts.search', ['q' => 'Log out']))->assertOk()->assertSee('Where it appears')->assertSee('Creators \u00b7 Settings', false)->assertSee(str_replace('/', '\/', $url), false);
        // A text of an email shows the email.
        $this->get(route('admin.texts.search', ['q' => 'Your invoice']))->assertOk()->assertSee(str_replace('/', '\/', '/admin/texts/emails/'), false);

        // The iPhone's pictures come on their own and leave the website's alone.
        File::ensureDirectoryExists($this->folder.'/mac/journey-Creator');
        imagefilledrectangle($picture = imagecreatetruecolor(1206, 2622), 450, 2100, 550, 2160, 0xFFFFFF);
        imagepng($picture, $this->folder.'/mac/journey-Creator/21-settings.png');
        file_put_contents($this->folder.'/mac/journey-Creator/words-21-settings.txt', json_encode(['width' => 402, 'height' => 874, 'words' => [
            ['texts' => ['Settings'], 'type' => 48, 'id' => 'page-title', 'box' => [20, 60, 200, 40]], ['texts' => ['Log out'], 'type' => 9, 'id' => '', 'box' => [150, 700, 90.4, 20]],
        ]]));
        $this->artisan('words:places', ['folder' => $this->folder.'/mac', '--iphone' => true])->assertSuccessful();
        $this->assertSame(['iphone', 'phone', 'desktop'], array_keys($found = Places::of('Log out')));
        $this->assertSame(['Creators · Settings', [150, 700, 90, 20]], [$found['iphone'][0]['caption'], $found['iphone'][0]['box']]);
    }
}
