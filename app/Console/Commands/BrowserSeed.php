<?php

namespace App\Console\Commands;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Billing\Stripe;
use App\Domain\Billing\StripeSetup;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationEvent;
use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Domain\Collaboration\Terms;
use App\Domain\Identity\About;
use App\Domain\Identity\ProfilePhotos;
use App\Domain\Membership\Setup;
use App\Domain\Messaging\CollabMessage;
use App\Domain\Site\SiteTexts;
use App\Domain\Team\Team;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Rebuilds the `influencer_browser` sandbox DB used by bin/browse (the
 * Playwright tooling in tools/browser/) with a known, realistic fixture
 * world. Refuses to run against any other database.
 *
 * Accounts (password "password" for all — sandbox-only test values):
 *   brand@sandbox.test        "Harbour Kitchen" (2 locations)
 *   influencer@sandbox.test   "Mia Travels" (Instagram 48k, TikTok 120k)
 *   influencer2@sandbox.test  "Leo Eats" (Instagram 9k)
 *   admin@sandbox.test        admin
 *   new@sandbox.test          a creator who has not set up their account yet
 *   newbrand@sandbox.test     a brand that has not
 *   team@sandbox.test         Ines Duarte: in Harbour Kitchen's team (Cascais)
 *   rooftop@sandbox.test      "Rooftop 22", which pays for its plan
 *
 * v2 bookings: Mia confirmed for Sunday Brunch today (pass + check-in),
 * Leo's request for the tasting menu, and Leo's delivered "Wine pairing
 * night" advertisement awaiting the brand's sign-off (content-v2).
 *
 * Reference tables (content_niches, locations) are
 * copied read-only from the live `influencer` DB so wizards/pickers have
 * real options; nothing is ever written to live.
 */
class BrowserSeed extends Command
{
    protected $signature = 'browser:seed
        {--reference=live : live = copy reference tables from the live DB; fixture = load database/fixtures/reference.json (CI, no live DB)}
        {--ios : also give Mia a booking to deliver, one to rate and a second date to move to, and two creators more: one suspended, one paused (the iOS UI journey)}';

    protected $description = 'Reset and seed the influencer_browser sandbox database for bin/browse.';

    public function handle(): int
    {
        $database = config('database.connections.'.config('database.default').'.database');

        if (preg_match('/^influencer_browser(_\d)?$/', $database) !== 1) {
            $this->error("Refusing to seed [{$database}] — run with DB_DATABASE=influencer_browser (bin/browse does this).");

            return self::FAILURE;
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->copyReferenceData();

        $niches = DB::table('content_niches')->orderBy('sort_order')->pluck('id');
        $coverDir = storage_path('app/public/campaigns');
        $covers = collect(File::isDirectory($coverDir) ? File::files($coverDir) : [])
            ->map(fn ($f) => 'storage/campaigns/'.$f->getFilename())->sort()->values();
        $cover = fn (int $i) => $covers->isEmpty() ? null : $covers[$i % $covers->count()];

        // --- Accounts -----------------------------------------------------
        $brandUser = $this->user('brand', 'harbour-kitchen', 'brand@sandbox.test', 'Ana Ruiz');
        $brand = BrandProfile::forceCreate([
            'user_id' => $brandUser->id,
            'business_name' => 'Harbour Kitchen',
            'contact_name' => 'Ana Ruiz',
            'contact_phone' => '+351910000000',
            'profile_completed_at' => now(),
            'approved_at' => now(),
        ]);
        $harbour = BrandLocation::forceCreate(['brand_profile_id' => $brand->id, 'formatted_address' => 'Rua do Porto 12, Lisbon', 'latitude' => 38.7071, 'longitude' => -9.1355]);
        $beach = BrandLocation::forceCreate(['brand_profile_id' => $brand->id, 'formatted_address' => 'Avenida da Praia 3, Cascais', 'latitude' => 38.6979, 'longitude' => -9.4215]);
        $this->team($brand, $beach);

        $this->newcomers($niches->take(2));
        $this->plans($brand);
        $mia = $this->influencer('mia-travels', 'influencer@sandbox.test', 'Mia Fernandes', 'Mia Travels',
            [['instagram', 'miatravels', 48000], ['tiktok', 'miatravels', 120000]], $niches->take(4));
        $leo = $this->influencer('leo-eats', 'influencer2@sandbox.test', 'Leo Martins', 'Leo Eats',
            [['instagram', 'leoeats', 9000]], $niches->slice(2, 3));
        // City Elite, set by an admin: his photo wears the crown.
        $leo->forceFill(['status_override' => 'city_elite', 'status_override_at' => now()])->save();

        $this->user('admin', 'admin', 'admin@sandbox.test', 'Sandbox Admin');
        $this->profiles($mia->user, $brandUser);

        // --- Invitations -------------------------------------------------
        $words = 'An intimate evening showcasing our seasonal menu, paired with local wines.';
        $dinnerRange = $this->offer($brand, 'Tasting menu for two', $words, 'review', now()->addDay(), now()->addDays(30), $cover(1), ['instagram', 'tiktok'], $niches->take(3));
        $dinnerDate = $this->offer($brand, 'Wine pairing night', $words, 'advertisement', now()->addDays(10), now()->addDays(10), $cover(2), ['instagram'], $niches->take(3));
        // A gallery to swipe through (cover first, then three more).
        $dinnerRange->forceFill(['gallery' => array_values(array_filter([$cover(3), $cover(4), $cover(5)])) ?: null])->save();
        $brunchOffer = $this->offer($brand, 'Sunday Brunch Club', $words, 'review', now()->subDays(3), now()->addDays(20), $cover(4), ['instagram'], $niches->slice(2, 3));
        $past = $this->offer($brand, 'Sunset cocktails', $words, 'review', now()->subDays(30), now()->subDays(2), $cover(6), ['instagram'], $niches->take(2));

        // --- Bookings ----------------------------------------------------
        // Open slots for Mia to request (the first one is Instant Book).
        OfferSlot::query()->create(['offer_id' => $dinnerRange->id, 'starts_at' => now()->addDays(3)->setTime(19, 30), 'capacity' => 2, 'party_size_max' => 2, 'instant_book' => true]);
        OfferSlot::query()->create(['offer_id' => $dinnerRange->id, 'starts_at' => now()->addDays(5)->setTime(20, 0), 'capacity' => 1, 'party_size_max' => 2]);

        // A booking confirmed for later today, so the check-in is reachable.
        $todaySlot = OfferSlot::query()->create(['offer_id' => $brunchOffer->id, 'starts_at' => now()->setTime(23, 59, 0), 'capacity' => 3, 'party_size_max' => 2]);
        $v2 = Collaboration::query()->create([
            'offer_id' => $brunchOffer->id, 'offer_slot_id' => $todaySlot->id, 'influencer_profile_id' => $mia->id,
            'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
            'status' => Status::Confirmed, 'initiated_by' => 'influencer', 'party_size' => 2, 'confirmed_at' => now(),
        ]);
        foreach (['requested', 'confirmed'] as $type) {
            CollaborationEvent::query()->create(['collaboration_id' => $v2->id, 'type' => $type, 'to_status' => $type]);
        }

        // Leo comes in two days: the arrivals on the brand's Home swipe.
        $soon = OfferSlot::query()->create(['offer_id' => $brunchOffer->id, 'starts_at' => now()->addDays(2)->setTime(11, 0), 'capacity' => 3, 'party_size_max' => 2]);
        $leoSoon = Collaboration::query()->create([
            'offer_id' => $brunchOffer->id, 'offer_slot_id' => $soon->id, 'influencer_profile_id' => $leo->id,
            'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
            'status' => Status::Confirmed, 'initiated_by' => 'influencer', 'party_size' => 1, 'confirmed_at' => now(),
        ]);
        CollaborationEvent::query()->create(['collaboration_id' => $leoSoon->id, 'type' => 'confirmed', 'to_status' => 'confirmed']);

        // Weeks ago: Leo has worked with them (a collaborator on their profile), Mia had to cancel.
        $then = OfferSlot::query()->create(['offer_id' => $past->id, 'starts_at' => now()->subDays(20)->setTime(19, 0), 'capacity' => 3, 'party_size_max' => 2]);
        foreach ([[$leo, ['status' => Status::Completed, 'checked_in_at' => now()->subDays(20), 'completed_at' => now()->subDays(18)]], [$mia, ['status' => Status::Cancelled, 'cancelled_at' => now()->subDays(25)]]] as [$creator, $how]) {
            Collaboration::query()->create([
                'offer_id' => $past->id, 'offer_slot_id' => $then->id, 'influencer_profile_id' => $creator->id,
                'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
                'initiated_by' => 'influencer', 'party_size' => 1, 'confirmed_at' => now()->subDays(30),
            ] + $how);
        }

        // They have written to each other: the Inbox shows only conversations someone has written in.
        foreach ([[$mia->user_id, 'Looking forward to brunch. Is the terrace open?'], [$brand->user_id, 'It is. Your table by the window is set.']] as [$from, $words]) {
            CollabMessage::query()->create(['collaboration_id' => $v2->id, 'sender_user_id' => $from, 'body' => $words]);
        }

        // A request waiting on the brand's desk (Leo asks for the second dinner date).
        $leoRequest = Collaboration::query()->create([
            'offer_id' => $dinnerRange->id, 'offer_slot_id' => OfferSlot::query()->where('offer_id', $dinnerRange->id)->orderByDesc('starts_at')->value('id'),
            'influencer_profile_id' => $leo->id, 'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
            'status' => Status::Requested, 'initiated_by' => 'influencer', 'party_size' => 1,
            'intro_note' => 'I would love to cover your tasting menu for my food audience.',
        ]);
        CollaborationEvent::query()->create(['collaboration_id' => $leoRequest->id, 'type' => 'requested', 'to_status' => 'requested']);

        // An advertisement Leo visited yesterday and delivered: waiting on the
        // brand's sign-off (approve, or send back for changes).
        $adSlot = OfferSlot::query()->create(['offer_id' => $dinnerDate->id, 'starts_at' => now()->subDay()->setTime(19, 0), 'capacity' => 2, 'party_size_max' => 2]);
        $ad = Collaboration::query()->create([
            'offer_id' => $dinnerDate->id, 'offer_slot_id' => $adSlot->id, 'influencer_profile_id' => $leo->id,
            'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
            'status' => Status::Delivered, 'initiated_by' => 'brand', 'party_size' => 1,
            'confirmed_at' => now()->subDays(3), 'checked_in_at' => now()->subDay(), 'delivered_at' => now()->subHours(2),
            'delivery_url' => 'https://instagram.com/p/winepairing', 'delivery_note' => 'Reel with the sommelier, posted at 18:00.', 'delivery_rounds' => 1,
        ]);
        foreach (['requested', 'confirmed', 'checked_in', 'delivered'] as $type) {
            CollaborationEvent::query()->create(['collaboration_id' => $ad->id, 'type' => $type, 'to_status' => $type]);
        }

        $this->newerThings($brand, $mia, $leo, $dinnerRange, $ad);

        if ($this->option('ios')) {
            $this->iosJourney($brand, $harbour, $mia, $brunchOffer, $dinnerDate);
            // One who may not come in, and one who comes back from a pause.
            $this->influencer('sam-stays-out', 'suspended@sandbox.test', 'Sam Ortiz', 'Sam Stays Out', [], [])->user->forceFill(['suspended_at' => now()])->save();
            $this->influencer('nora-rests', 'paused@sandbox.test', 'Nora Lind', 'Nora Rests', [], [])->user->forceFill(['paused_at' => now()->subWeek()])->save();
        }

        $this->info('Sandbox seeded: brand@sandbox.test / influencer@sandbox.test / influencer2@sandbox.test / admin@sandbox.test (password: password).');

        return self::SUCCESS;
    }

    /**
     * Invitations open to everyone by now, one that says exactly what it wants,
     * gifts, a delivery of links and pictures,
     * a saved creator, and a few weeks of statistics.
     */
    private function newerThings(BrandProfile $brand, InfluencerProfile $mia, InfluencerProfile $leo, Offer $dinner, Collaboration $ad): void
    {
        Offer::query()->update(['created_at' => now()->subDays(3)]);
        $dinner->forceFill(['created_at' => now()->subDays(2), 'languages' => ['en', 'pt']])->save();
        // Exactly what is wanted, on a platform both are on.
        $dinner->setContent([['platform' => 'instagram', 'format' => 'reel', 'count' => 1], ['platform' => 'instagram', 'format' => 'story', 'count' => 3]]);
        Collaboration::query()->where('offer_id', $dinner->id)->get()->each(fn (Collaboration $c) => $c->forceFill(['terms' => Terms::of($dinner->fresh())])->save());
        $this->gifts($brand, $mia, $leo);

        foreach (['https://instagram.com/p/winepairing', 'https://www.tiktok.com/@leoeats/video/7301'] as $url) {
            DeliveryItem::query()->create(['collaboration_id' => $ad->id, 'kind' => 'link', 'url' => $url, 'sent_at' => $ad->delivered_at]);
        }
        $this->pictures($ad);

        DB::table('saved_brands')->insert(['influencer_profile_id' => $leo->id, 'brand_profile_id' => $brand->id, 'created_at' => now()]);
        DB::table('saved_creators')->insert(['brand_profile_id' => $brand->id, 'influencer_profile_id' => $leo->id, 'created_at' => now()]);

        for ($i = 1; $i <= 40; $i++) {
            $day = now()->subDays($i)->toDateString();
            DB::table('site_days')->insert(['day' => $day, 'kind' => 'site', 'count' => 20 + ($i * 7) % 31]);
            foreach (array_filter([$brand->user_id, $i % 2 ? $mia->user_id : null, $i % 3 ? null : $leo->user_id]) as $id) {
                DB::table('member_days')->insert(['user_id' => $id, 'day' => $day]);
            }
        }
        Artisan::call('statuses:refresh');
    }

    /** Two gifts: one by post that Leo has asked for and got, one with a code for whoever is first. */
    private function gifts(BrandProfile $brand, InfluencerProfile $mia, InfluencerProfile $leo): void
    {
        $gift = function (string $name, string $words, string $by, bool $first, ?string $details, ?string $cover) use ($brand) {
            $offer = Offer::forceCreate([
                'brand_profile_id' => $brand->id, 'status' => 'active', 'name' => $name, 'description' => $words, 'collaboration_type' => 'gift', 'brand_brief' => '',
                'rewards' => [['type' => 'product', 'details' => $words]], 'content' => [], 'gift_by' => $by, 'gift_first_come' => $first, 'gift_details' => $details,
                'slots' => 5, 'guests_allowed' => 0, 'location_mode' => 'all', 'feature_image' => $cover, 'created_at' => now()->subDays(5),
                'visit_window_start' => now()->toDateString(), 'visit_window_end' => now()->addDays(21)->toDateString(),
            ]);
            OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(21)->setTime(23, 59), 'any_time' => true, 'any_from' => '12:00', 'any_until' => '18:00', 'capacity' => 5, 'party_size_max' => 1]);

            return $offer;
        };
        $box = $gift('A box from the harbour', 'Smoked fish, sea salt and a bottle of olive oil, packed by our kitchen.', 'post', false, null, Offer::query()->where('name', 'Wine pairing night')->value('feature_image'));
        // Long out: nothing to say about it but that it can be had.
        $box->forceFill(['created_at' => now()->subDays(20)])->save();
        $lunch = $gift('Ten euros for your next lunch', 'A code for ten euros off, for a table on any weekday at noon.', 'code', true, 'HARBOUR-10', Offer::query()->where('name', 'Sunset cocktails')->value('feature_image'));
        // The newest, on a later date than the tasting menu: Discover's Latest and Earliest are two orders.
        $lunch->forceFill(['created_at' => now()->subDay()])->save();
        $c = Collaboration::query()->create([
            'offer_id' => $box->id, 'offer_slot_id' => $box->bookingSlots()->value('id'), 'influencer_profile_id' => $leo->id, 'brand_profile_id' => $brand->id,
            'status' => Status::Confirmed, 'initiated_by' => 'influencer', 'party_size' => 1, 'confirmed_at' => now()->subDay(),
        ]);
        foreach (['requested', 'confirmed'] as $type) {
            CollaborationEvent::query()->create(['collaboration_id' => $c->id, 'type' => $type, 'to_status' => $type]);
        }
    }

    /** Two pictures handed in with a booking's delivery. */
    private function pictures(Collaboration $c): void
    {
        foreach (['face-4', 'reward-experience'] as $name) {
            $photo = public_path("gfx/images/site/{$name}.webp");
            if (File::exists($photo)) {
                $path = DeliveryItem::folder($c->id)."/{$name}.webp";
                Storage::disk('local')->put($path, File::get($photo));
                DeliveryItem::query()->create(['collaboration_id' => $c->id, 'kind' => 'picture', 'path' => $path, 'sent_at' => $c->delivered_at]);
            }
        }
    }

    /**
     * Mia's extra bookings for the iOS UI journey: one visited yesterday (to
     * deliver, on the wine night so the tasting menu stays
     * free to request), one completed with what
     * she delivered (to rate; Leo's delivery is sent back for changes on the way), and a second brunch date so today's
     * booking can be moved.
     */
    private function iosJourney(BrandProfile $brand, BrandLocation $harbour, InfluencerProfile $mia, Offer $brunch, Offer $dinner): void
    {
        $slot = fn (Offer $offer, $at) => OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => $at, 'capacity' => 3, 'party_size_max' => 2]);
        $slot($brunch, now()->addDays(6)->setTime(11, 0));
        $brunch->forceFill(['created_at' => now()->subDays(4)])->save();

        $booking = function (Offer $offer, $at, Status $status, array $extra, array $events) use ($slot, $brand, $harbour, $mia) {
            $c = Collaboration::query()->create([
                'offer_id' => $offer->id, 'offer_slot_id' => $slot($offer, $at)->id, 'influencer_profile_id' => $mia->id,
                'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
                'status' => $status, 'initiated_by' => 'influencer', 'party_size' => 1, 'confirmed_at' => now()->subDays(4),
            ] + $extra);
            foreach ($events as $type) {
                CollaborationEvent::query()->create(['collaboration_id' => $c->id, 'type' => $type, 'to_status' => $type]);
            }

            return $c;
        };

        $booking($dinner, now()->subDay()->setTime(19, 30), Status::CheckedIn,
            ['checked_in_at' => now()->subDay()], ['requested', 'confirmed', 'checked_in']);
        $rated = $booking($brunch, now()->subDays(3)->setTime(11, 0), Status::Completed,
            ['checked_in_at' => now()->subDays(3), 'delivered_at' => now()->subDays(3), 'completed_at' => now()->subDays(3), 'rating_closes_at' => now()->addDays(4)], ['requested', 'confirmed', 'checked_in', 'completed']);
        $this->pictures($rated);
    }

    private function copyReferenceData(): void
    {
        if ($this->option('reference') === 'fixture') {
            // CI has no live DB: a snapshot of niches, audience segments and
            // the larger cities (database/fixtures/reference.json).
            $data = json_decode(File::get(database_path('fixtures/reference.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach (['content_niches', 'locations'] as $table) {
                foreach (array_chunk($data[$table], 500) as $rows) {
                    DB::table($table)->insert($rows);
                }
                DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1))");
            }

            return;
        }

        config(['database.connections.live_readonly' => array_merge(config('database.connections.pgsql'), ['database' => 'influencer'])]);
        $live = DB::connection('live_readonly');

        foreach (['content_niches', 'locations'] as $table) {
            $live->table($table)->orderBy('id')->chunk(2000, function ($rows) use ($table) {
                DB::table($table)->insert($rows->map(fn ($r) => (array) $r)->all());
            });
            DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1))");
        }

        DB::purge('live_readonly');
    }

    private function user(string $type, string $username, string $email, string $name): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name, 'username' => $username, 'email' => $email, 'password' => bcrypt('password'),
            // Creators are approved members (joining is by request), so they appear in the Club.
            'account_type' => $type, 'account_status' => 2,
            'username_selected_at' => $type === 'admin' ? null : now(),
            'password_set_at' => now(),
            'setup_done' => match ($type) {
                'influencer' => Setup::CREATOR,
                'brand' => Setup::BRAND,
                default => null,
            },
            'setup_completed_at' => now(),
            'terms_version' => SiteTexts::version('terms'), 'terms_accepted_at' => now(),
        ])->save();

        return $user;
    }

    /** Somebody who works for the brand at one of its places, and an invitation nobody has answered yet; and another brand. */
    private function team(BrandProfile $brand, BrandLocation $place): void
    {
        $team = app(Team::class);
        $ines = $this->user('team', 'none', 'team@sandbox.test', 'Ines Duarte');
        $ines->forceFill(['username' => null])->save();
        $team->assign(TeamMember::query()->create(['brand_profile_id' => $brand->id, 'user_id' => $ines->id, 'added_by' => $brand->user_id]), [$place->id]);

        $rooftop = BrandProfile::forceCreate(['user_id' => $this->user('brand', 'rooftop22', 'rooftop@sandbox.test', 'Tiago Reis')->id, 'business_name' => 'Rooftop 22', 'contact_name' => 'Tiago Reis']);
        $rooftop->forceFill(['contact_phone' => '+351910000022', 'profile_completed_at' => now(), 'approved_at' => now()])->save();
        BrandLocation::forceCreate(['brand_profile_id' => $rooftop->id, 'formatted_address' => 'Rua Garrett 22, Lisbon', 'latitude' => 38.7107, 'longitude' => -9.1416]);

        TeamInvite::query()->create(['brand_profile_id' => $brand->id, 'email' => 'joao@sandbox.test', 'all_locations' => true, 'token_hash' => hash('sha256', 'sandbox-invite'), 'invited_by' => $brand->user_id, 'sent_at' => now()->subDay(), 'expires_at' => now()->addDays(13)]);
    }

    /**
     * Harbour Kitchen is in its free months and has brought in Casa Verde.
     * Rooftop 22 pays, where the sandbox's made-up Stripe is (not in the iOS
     * journey, which has nothing to do with money).
     */
    private function plans(BrandProfile $harbour): void
    {
        PlanGrant::query()->where('brand_profile_id', $harbour->id)->update(['starts_at' => now()->subMonthNoOverflow(), 'ends_at' => now()->addMonthsNoOverflow(2)]);
        BrandProfile::query()->where('business_name', 'Casa Verde')->update(['referred_by_id' => $harbour->id]);
        if (! config('services.stripe.fake')) {
            return;
        }
        // In pounds and by the year too.
        Plan::query()->where('slug', 'plus')->update(['price_gbp_cents' => 5900, 'year_off_kind' => 'percent', 'year_off' => 20]);
        Plan::query()->where('slug', 'pro')->update(['price_gbp_cents' => 8500, 'year_off_kind' => 'months', 'year_off' => 2]);
        app()->forgetInstance(Plans::ALL);
        app(StripeSetup::class)->connect();
        $rooftop = BrandProfile::query()->where('business_name', 'Rooftop 22')->sole();
        PlanGrant::query()->where('brand_profile_id', $rooftop->id)->delete();
        app(Billing::class)->checkout($rooftop, Plan::query()->where('slug', 'plus')->sole());
        app(Billing::class)->sync($rooftop);
        $customer = Plans::subscription($rooftop)?->stripe_customer_id;
        foreach ([1 => 'CE-0007', 0 => 'CE-0012'] as $monthsAgo => $number) {
            app(Stripe::class)->post('invoices', ['id' => 'in_'.$number, 'customer' => $customer, 'number' => $number, 'status' => 'paid', 'total' => 6900, 'amount_paid' => 6900, 'currency' => 'eur', 'created' => now()->subMonthsNoOverflow($monthsAgo)->timestamp]);
            Invoice::query()->create(['brand_profile_id' => $rooftop->id, 'stripe_invoice_id' => 'in_'.$number, 'number' => $number, 'status' => 'paid', 'total_cents' => 6900, 'currency' => 'eur', 'page_url' => 'https://invoice.stripe.com/i/'.$number, 'issued_at' => now()->subMonthsNoOverflow($monthsAgo), 'emailed_at' => now()]);
        }
    }

    /** Several photos, an intro line and an About tab, for a creator and a brand; the brand's own accounts. */
    private function profiles(User $mia, User $harbour): void
    {
        foreach ([[$mia, ['face-4', 'band-terrace', 'brand-resort']], [$harbour, ['hero-chef', 'hero-dining']]] as [$user, $names]) {
            foreach ($names as $name) {
                app(ProfilePhotos::class)->add($user->refresh(), new UploadedFile(public_path("gfx/images/site/{$name}.webp"), "{$name}.webp", 'image/webp', null, true), null, null);
            }
        }
        About::save($mia, [
            'intro' => 'Slow travel, long lunches and the light just before sunset.',
            'answers' => [
                ['key' => 'follow_for', 'answer' => 'Quiet corners of loud cities.'],
                ['key' => 'ideal_evening', 'answer' => 'A market, a slow walk home, and dinner that starts late.'],
                ['key' => 'wish_list', 'answer' => 'A week with a kitchen, from the boat to the plate.'],
            ],
            'details' => [['key' => 'formats', 'value' => 'Reels, stories, photos']],
            'links' => [['name' => 'Portfolio', 'url' => 'https://example.com/mia']],
            'more' => 'I film with one camera and natural light, and I send a short plan before every visit.',
        ]);
        $mia->influencerProfile->forceFill(['languages' => ['pt', 'en']])->save();
        About::save($harbour, [
            'intro' => 'Seafood and natural wine by the river.',
            'answers' => [
                ['key' => 'known_for', 'answer' => 'A harbour kitchen that cooks what the boats bring in.'],
                ['key' => 'try_first', 'answer' => 'Clams with garlic, and the bread that comes with them.'],
            ],
            'details' => [['key' => 'filming', 'value' => 'Everywhere but the wine cellar'], ['key' => 'parking', 'value' => 'Two free places behind the house']],
            'hours' => array_map(fn (int $day) => ['day' => $day, 'opens' => $day === 1 ? null : '12:00', 'closes' => $day === 1 ? null : '23:00'], range(1, 7)),
            'links' => [['name' => 'Menu', 'url' => 'https://example.com/menu']],
        ]);
        $harbour->brandProfile->forceFill(['socials' => [['platform' => 'instagram', 'username' => 'harbourkitchen'], ['platform' => 'facebook', 'username' => 'harbourkitchen'], ['platform' => 'tiktok', 'username' => 'harbourkitchen']]])->save();
    }

    /** Two who log in for the first time: the app asks them to set up their account first. */
    private function newcomers($nicheIds): void
    {
        $new = ['setup_done' => null, 'setup_completed_at' => null, 'terms_version' => null, 'terms_accepted_at' => null, 'password_set_at' => null];
        $nora = $this->user('influencer', 'noralind', 'new@sandbox.test', 'Nora Lind');
        $nora->forceFill($new)->save();
        $profile = InfluencerProfile::forceCreate(['user_id' => $nora->id, 'born_on' => '1996-04-12']);
        $profile->socials()->create(['platform' => 'instagram', 'username' => 'noralind']);
        foreach ($nicheIds as $id) {
            $profile->niches()->create(['content_niche_id' => $id]);
        }
        if ($city = DB::table('locations')->where('name', 'Lisbon')->value('id')) {
            $profile->locations()->create(['location_id' => $city, 'sort_order' => 1]);
        }
        $brand = $this->user('brand', 'casa-verde', 'newbrand@sandbox.test', 'Rui Matos');
        $brand->forceFill($new)->save();
        BrandProfile::forceCreate(['user_id' => $brand->id, 'business_name' => 'Casa Verde', 'contact_name' => 'Rui Matos', 'approved_at' => now()]);
    }

    private function influencer(string $username, string $email, string $name, string $knownAs, array $socials, $nicheIds): InfluencerProfile
    {
        $profile = InfluencerProfile::forceCreate([
            'user_id' => $this->user('influencer', $username, $email, $name)->id,
            'known_as' => $knownAs,
            'phone' => '+351920000000',
            'born_on' => '1994-06-21',
            'profile_completed_at' => now(),
        ]);

        foreach ($socials as [$platform, $handle, $followers]) {
            $profile->socials()->forceCreate(['platform' => $platform, 'username' => $handle, 'following_count' => $followers, 'verified_at' => now()]);
        }
        foreach ($nicheIds as $id) {
            DB::table('influencer_content_niches')->insert(['influencer_profile_id' => $profile->id, 'content_niche_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($city = DB::table('locations')->where('name', 'Lisbon')->value('id')) {
            DB::table('influencer_locations')->insert(['influencer_profile_id' => $profile->id, 'location_id' => $city, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $profile->load('user');
    }

    private function offer(BrandProfile $brand, string $name, string $description, string $type, $start, $end, ?string $cover, array $platforms, $nicheIds): Offer
    {
        $offer = Offer::forceCreate([
            'brand_profile_id' => $brand->id, 'status' => 'active', 'name' => $name, 'description' => $description, 'collaboration_type' => $type,
            'brand_brief' => 'Show the atmosphere, the open kitchen and at least two signature dishes.',
            'rewards' => [['type' => 'experience', 'details' => 'Full tasting menu with wine pairing for two guests.']],
            'allow_ineligible_to_apply' => false, 'slots' => 4, 'guests_allowed' => 1,
            'location_mode' => 'all', 'feature_image' => $cover,
            'visit_window_start' => $start->toDateString(), 'visit_window_end' => $end->toDateString(),
        ]);
        foreach ($platforms as $platform) {
            DB::table('offer_platforms')->insert(['offer_id' => $offer->id, 'platform' => $platform, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($nicheIds as $id) {
            $offer->niches()->create(['content_niche_id' => $id]);
        }

        return $offer;
    }
}
