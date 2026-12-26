<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Removal;
use App\Domain\Membership\Retention;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** What a creator hands in, links and pictures (user decision 2026-12-25), and the visit in their own calendar. */
class DeliveryApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private Collaboration $booking;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->freezeSecond();
        $this->brand = $this->makeBrand();
        $this->brand->locations()->update(['formatted_address' => '1 Test Street, London; UK', 'timezone' => 'Europe/London']);
        $this->offer = $this->makeOffer($this->brand, ['name' => 'Dinner, for two', 'brand_brief' => 'One reel and three stories, tag the house']);
        $this->creator = $this->makeInfluencer();
        $slot = OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(3)->setTime(19, 0), 'capacity' => 2, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $this->booking = $machine->accept($machine->request($this->creator, $this->offer, $slot, partySize: 2), $this->brand->user);
    }

    private function visited(): Collaboration
    {
        $this->booking->slot->forceFill(['starts_at' => now()->subHours(2)])->save();
        $this->booking->forceFill(['status' => 'checked_in', 'checked_in_at' => now(), 'deliver_by' => now()->addDays(14)])->save();

        return $this->booking->fresh();
    }

    private function url(string $rest = ''): string
    {
        return "/api/v1/collaborations/{$this->booking->code}{$rest}";
    }

    private function upload(int $width = 3000, int $height = 1500): TestResponse
    {
        return $this->post($this->url('/pictures'), ['picture' => UploadedFile::fake()->image('story.png', $width, $height)], ['Accept' => 'application/json']);
    }

    public function test_links_and_pictures_are_handed_in_together(): void
    {
        Sanctum::actingAs($this->creator->user);
        $this->upload()->assertStatus(409);
        $this->visited();
        $draft = $this->upload()->assertCreated()->assertJsonPath('delivery_draft.max', 10)->assertJsonCount(1, 'delivery_draft.pictures')->json('delivery_draft.pictures.0');
        $second = $this->upload(800, 1600)->assertCreated()->json('delivery_draft.pictures.1');
        $size = getimagesizefromstring($this->get($draft['url'])->assertOk()->assertHeader('Content-Type', 'image/webp')->streamedContent());
        $this->assertSame([2000, 1000], [$size[0], $size[1]], 'smaller, but whole');
        $this->deleteJson($second['url'])->assertOk()->assertJsonCount(1, 'delivery_draft.pictures');
        $this->assertCount(1, Storage::disk('local')->allFiles(DeliveryItem::folder($this->booking->id)));

        // The brand sees nothing before it is handed in, nobody else ever.
        Sanctum::actingAs($this->brand->user);
        $this->getJson($this->url())->assertOk()->assertJsonPath('delivery_draft', null)->assertJsonPath('delivery', null);
        $this->getJson($draft['url'])->assertNotFound();
        $this->upload()->assertStatus(409);
        Sanctum::actingAs($this->makeInfluencer()->user);
        $this->getJson($draft['url'])->assertNotFound();
        $this->upload()->assertNotFound();

        Sanctum::actingAs($this->creator->user);
        $links = ['https://example.test/reel', 'https://example.test/story'];
        $this->postJson($this->url('/delivery'), ['links' => [$links[0], 'not a link'], 'ad_labelled' => true])->assertStatus(422)->assertJsonValidationErrors('links.1');
        $this->postJson($this->url('/delivery'), ['links' => [$links[0], $links[0]], 'ad_labelled' => true])->assertStatus(422);
        $this->postJson($this->url('/delivery'), ['links' => array_map(fn ($i) => "https://example.test/{$i}", range(1, 11)), 'ad_labelled' => true])->assertStatus(422)->assertJsonValidationErrors('links');
        $this->postJson($this->url('/delivery'), ['links' => $links, 'note' => 'The reel is pinned.', 'ad_labelled' => true])->assertOk()
            ->assertJsonPath('delivery.links', $links)->assertJsonPath('delivery.url', $links[0])->assertJsonCount(1, 'delivery.pictures')->assertJsonPath('delivery_draft', null);
        $this->upload()->assertStatus(409);

        Sanctum::actingAs($this->brand->user);
        $picture = $this->getJson($this->url())->assertOk()->assertJsonPath('delivery.links', $links)->assertJsonPath('delivery.note', 'The reel is pinned.')->json('delivery.pictures.0.url');
        $this->get($picture)->assertOk();
    }

    public function test_only_pictures_are_enough_and_ten_is_the_most(): void
    {
        $this->visited();
        Sanctum::actingAs($this->creator->user);
        $this->postJson($this->url('/delivery'), ['ad_labelled' => true])->assertStatus(422)->assertJsonPath('error.code', 'missing_proof');
        foreach (range(1, 10) as $i) {
            $this->upload(40, 40)->assertCreated();
        }
        $this->upload(40, 40)->assertStatus(409);
        $this->assertCount(10, Storage::disk('local')->allFiles(DeliveryItem::folder($this->booking->id)));
        $this->postJson($this->url('/delivery'), ['ad_labelled' => true])->assertOk()->assertJsonCount(10, 'delivery.pictures')->assertJsonPath('delivery.links', []);
    }

    public function test_apps_from_before_hand_in_one_link(): void
    {
        $this->visited();
        Sanctum::actingAs($this->creator->user);
        $this->postJson($this->url('/delivery'), ['url' => 'https://example.test/reel'])->assertOk()->assertJsonPath('delivery.links', ['https://example.test/reel']);
    }

    public function test_the_pictures_of_the_last_time_are_kept_when_the_brand_asks_for_changes(): void
    {
        $this->offer->forceFill(['collaboration_type' => 'advertisement'])->save();
        $this->booking->forceFill(['terms' => ['collaboration_type' => 'advertisement'] + (array) $this->booking->terms])->save();
        $this->visited();
        Sanctum::actingAs($this->creator->user);
        $this->upload()->assertCreated();
        $this->postJson($this->url('/delivery'), ['links' => ['https://example.test/one'], 'ad_labelled' => true])->assertOk();
        Sanctum::actingAs($this->brand->user);
        $this->postJson($this->url('/changes'), ['note' => 'Please tag the house.'])->assertOk();
        Sanctum::actingAs($this->creator->user);
        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'delivery_draft.pictures');
        $this->postJson($this->url('/delivery'), ['links' => ['https://example.test/two'], 'ad_labelled' => true])->assertOk()->assertJsonPath('delivery.links', ['https://example.test/two'])->assertJsonCount(1, 'delivery.pictures')->assertJsonPath('delivery.rounds', 2);
    }

    public function test_the_visit_for_a_calendar(): void
    {
        Sanctum::actingAs($this->creator->user);
        $c = $this->getJson($this->url())->assertOk()
            ->assertJsonPath('calendar.title', $this->brand->business_name.': Dinner, for two')
            ->assertJsonPath('calendar.starts_at', $this->booking->slot->starts_at->toIso8601String())
            ->assertJsonPath('calendar.all_day', false)->assertJsonPath('calendar.place', '1 Test Street, London; UK')->json('calendar');
        $stamp = $this->booking->slot->starts_at->format('Ymd\THis\Z');
        $this->assertStringContainsString('dates='.$stamp.'%2F'.$this->booking->slot->starts_at->copy()->addHours(2)->format('Ymd\THis\Z'), $c['google']);
        $this->assertStringContainsString('startdt=', $c['outlook']);

        // The link works in a browser that isn't signed in; without its signature it doesn't.
        $this->app['auth']->forgetGuards();
        $this->get(strtok($c['file'], '?'))->assertForbidden();
        $file = $this->get($c['file'])->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        foreach (["BEGIN:VCALENDAR\r\n", "DTSTART:{$stamp}\r\n", 'SUMMARY:'.$this->brand->business_name.': Dinner\, for two', 'LOCATION:1 Test Street\, London\; UK', 'With 1 guest\n', "TRIGGER:-P1D\r\n", "TRIGGER:-PT2H\r\n", "SEQUENCE:0\r\n", "END:VCALENDAR\r\n"] as $piece) {
            $this->assertStringContainsString($piece, $file);
        }
        foreach (explode("\r\n", $file) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
        $this->travel(3)->days();
        $this->get($c['file'])->assertForbidden();
        $this->travelBack();

        Sanctum::actingAs($this->brand->user);
        $brand = $this->getJson($this->url())->assertOk()->assertJsonPath('calendar.title', $this->creator->known_as.': Dinner, for two')->json('calendar');
        $this->assertStringContainsString('/requests/'.$this->booking->code, $brand['note']);

        // Any time that day is a whole day, with a word at ten the morning before.
        $this->booking->slot->forceFill(['any_time' => true, 'starts_at' => now()->addDays(3)->setTime(23, 59)])->save();
        $day = $this->getJson($this->url())->assertOk()->assertJsonPath('calendar.all_day', true)->json('calendar');
        $this->assertSame([now()->addDays(3)->toDateString(), now()->addDays(4)->toDateString()], [$day['starts_at'], $day['ends_at']]);
        $file = $this->get($day['file'])->assertOk()->getContent();
        $this->assertStringContainsString('DTSTART;VALUE=DATE:'.now()->addDays(3)->format('Ymd'), $file);
        $this->assertStringContainsString('TRIGGER:-PT14H', $file);

        $this->visited();
        $this->getJson($this->url())->assertOk()->assertJsonPath('calendar', null);
    }

    public function test_pictures_go_with_the_booking_and_forgotten_ones_after_two_months(): void
    {
        $this->visited();
        Sanctum::actingAs($this->creator->user);
        $this->upload()->assertCreated();
        $this->creator->trips()->create(['location_id' => DB::table('locations')->insertGetId(['name' => 'Porto', 'country' => 'Portugal', 'country_code' => 'PT']), 'starts_on' => now()->subDays(9), 'ends_on' => now()->subDays(3)]);
        DB::table('member_days')->insert([['user_id' => $this->creator->user_id, 'day' => now()->subMonths(14)->toDateString()], ['user_id' => $this->creator->user_id, 'day' => now()->toDateString()]]);
        $folder = DeliveryItem::folder($this->booking->id);
        Retention::sweep();
        $this->assertSame([1, 0, 1], [DeliveryItem::query()->count(), DB::table('trips')->count(), DB::table('member_days')->count()]);
        $this->travel(61)->days();
        Retention::sweep();
        $this->assertSame([], Storage::disk('local')->allFiles($folder));
        $this->travelBack();
        $this->upload()->assertCreated();
        app(Removal::class)->offer($this->offer->fresh(), $this->brand->user);
        $this->assertSame([], Storage::disk('local')->allFiles($folder));
    }
}
