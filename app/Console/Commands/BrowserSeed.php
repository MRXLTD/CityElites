<?php

namespace App\Console\Commands;

use App\Domain\Membership\Setup;
use App\Domain\Site\SiteTexts;
use App\Domain\Billing\Billing;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\StripeSetup;
use App\Domain\Team\Team;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Models\Application;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\InfluencerProfile;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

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
 *   team@sandbox.test         Ines Duarte: in Harbour Kitchen's team (Cascais), and opened "Rooftop 22"
 *
 * v2 bookings: Mia confirmed for Sunday Brunch today (pass + check-in),
 * Leo's request for the tasting menu, and Leo's delivered "Wine pairing
 * night" advertisement awaiting the brand's sign-off (content-v2).
 *
 * Reference tables (content_niches, audience_segments, locations) are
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

        // --- Campaigns & offers ------------------------------------------
        $dinner = $this->campaign($brand, 'Chef\'s Table Evenings', $niches->take(3), $cover(0));
        $dinnerRange = $this->offer($dinner, 'Tasting menu for two', 'review', now()->addDay(), now()->addDays(30), $cover(1), ['instagram', 'tiktok']);
        $dinnerDate = $this->offer($dinner, 'Wine pairing night', 'advertisement', now()->addDays(10), now()->addDays(10), $cover(2), ['instagram']);
        // A gallery to swipe through (cover first, then three more).
        $dinnerRange->forceFill(['gallery' => array_values(array_filter([$cover(3), $cover(4), $cover(5)])) ?: null])->save();

        $brunch = $this->campaign($brand, 'Sunday Brunch Club', $niches->slice(2, 3), $cover(3));
        $brunchOffer = $this->offer($brunch, null, 'review', now()->subDays(3), now()->addDays(20), $cover(4), ['instagram']);

        $past = $this->campaign($brand, 'Summer Rooftop Series', $niches->take(2), $cover(5));
        $pastOffer = $this->offer($past, 'Sunset cocktails', 'review', now()->subDays(30), now()->subDays(2), $cover(6), ['instagram']);

        // --- Applications in every interesting state ---------------------
        // Pending self-application (brand decides).
        $this->application($brunchOffer, $leo, $harbour, 'pending', 'influencer', now()->addDays(5), opening: 'Hi! Would love to feature your brunch this weekend.');

        // Pending brand invite (influencer decides).
        $this->application($dinnerDate, $mia, $harbour, 'pending', 'brand', now()->addDays(10));

        // Expired pending application (window ended).
        $this->application($pastOffer, $leo, $harbour, 'pending', 'influencer', now()->subDays(5));

        // Accepted, visit scheduled TODAY — QR/PIN completion is reachable.
        $today = $this->application($brunchOffer, $mia, $harbour, 'accepted', 'influencer', now(), opening: 'Can\'t wait to try the brunch!');
        $todayVisit = Visit::forceCreate(['application_id' => $today->id, 'status' => 'scheduled', 'scheduled_date' => now()->toDateString(), 'scheduled_at' => now()->subDays(2)]);
        $this->event($today, 'offer_accepted', $brandUser);
        $this->event($today, 'visit_scheduled', $brandUser, $todayVisit, now()->format('M j, Y'));
        $this->message($today, $brandUser, 'Great — see you at 8pm, ask for Ana at the door.');
        $this->message($today, $mia->user, 'Perfect, thank you!');

        // Accepted with a pending reschedule request.
        $reschedule = $this->application($dinnerRange, $leo, $harbour, 'accepted', 'influencer', now()->addDays(4));
        $rescheduleVisit = Visit::forceCreate([
            'application_id' => $reschedule->id, 'status' => 'proposed',
            'proposed_date' => now()->addDays(8)->toDateString(), 'proposed_by_user_id' => $leo->user_id, 'proposed_at' => now(),
            'previous_scheduled_date' => now()->addDays(4)->toDateString(),
        ]);
        $this->event($reschedule, 'offer_accepted', $brandUser);
        $this->event($reschedule, 'visit_reschedule_requested', $leo->user, $rescheduleVisit, now()->addDays(4)->format('M j, Y').' → '.now()->addDays(8)->format('M j, Y'));

        // --- v2 (Collaboration) fixtures ---------------------------------
        // Open slots for Mia to request (the first one is Instant Book).
        \App\Domain\Collaboration\OfferSlot::query()->create(['offer_id' => $dinnerRange->id, 'starts_at' => now()->addDays(3)->setTime(19, 30), 'capacity' => 2, 'party_size_max' => 2, 'instant_book' => true]);
        \App\Domain\Collaboration\OfferSlot::query()->create(['offer_id' => $dinnerRange->id, 'starts_at' => now()->addDays(5)->setTime(20, 0), 'capacity' => 1, 'party_size_max' => 2]);

        // A booking confirmed for later today, so the pass and check-in are reachable.
        $todaySlot = \App\Domain\Collaboration\OfferSlot::query()->create(['offer_id' => $brunchOffer->id, 'starts_at' => now()->setTime(23, 59, 0), 'capacity' => 3, 'party_size_max' => 2]);
        $v2 = \App\Domain\Collaboration\Collaboration::query()->create([
            'offer_id' => $brunchOffer->id, 'offer_slot_id' => $todaySlot->id, 'influencer_profile_id' => $mia->id,
            'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
            'status' => \App\Domain\Collaboration\Status::Confirmed, 'initiated_by' => 'influencer', 'party_size' => 2, 'confirmed_at' => now(),
        ]);
        foreach (['requested', 'confirmed'] as $type) {
            \App\Domain\Collaboration\CollaborationEvent::query()->create(['collaboration_id' => $v2->id, 'type' => $type, 'to_status' => $type]);
        }

        // They have written to each other: the Inbox shows only conversations someone has written in.
        foreach ([[$mia->user_id, 'Looking forward to brunch. Is the terrace open?'], [$brand->user_id, 'It is. Your table by the window is set.']] as [$from, $words]) {
            \App\Domain\Messaging\CollabMessage::query()->create(['collaboration_id' => $v2->id, 'sender_user_id' => $from, 'body' => $words]);
        }

        // A request waiting on the brand's desk (Leo asks for the second dinner date).
        $leoRequest = \App\Domain\Collaboration\Collaboration::query()->create([
            'offer_id' => $dinnerRange->id, 'offer_slot_id' => \App\Domain\Collaboration\OfferSlot::query()->where('offer_id', $dinnerRange->id)->orderByDesc('starts_at')->value('id'),
            'influencer_profile_id' => $leo->id, 'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
            'status' => \App\Domain\Collaboration\Status::Requested, 'initiated_by' => 'influencer', 'party_size' => 1,
            'intro_note' => 'I would love to cover your tasting menu for my food audience.',
        ]);
        \App\Domain\Collaboration\CollaborationEvent::query()->create(['collaboration_id' => $leoRequest->id, 'type' => 'requested', 'to_status' => 'requested']);

        // An advertisement Leo visited yesterday and delivered: waiting on the
        // brand's sign-off (approve, or send back for changes).
        $adSlot = \App\Domain\Collaboration\OfferSlot::query()->create(['offer_id' => $dinnerDate->id, 'starts_at' => now()->subDay()->setTime(19, 0), 'capacity' => 2, 'party_size_max' => 2]);
        $ad = \App\Domain\Collaboration\Collaboration::query()->create([
            'offer_id' => $dinnerDate->id, 'offer_slot_id' => $adSlot->id, 'influencer_profile_id' => $leo->id,
            'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
            'status' => \App\Domain\Collaboration\Status::Delivered, 'initiated_by' => 'brand', 'party_size' => 1,
            'confirmed_at' => now()->subDays(3), 'checked_in_at' => now()->subDay(), 'delivered_at' => now()->subHours(2),
            'delivery_url' => 'https://instagram.com/p/winepairing', 'delivery_note' => 'Reel with the sommelier, posted at 18:00.', 'delivery_rounds' => 1,
        ]);
        foreach (['requested', 'confirmed', 'checked_in', 'delivered'] as $type) {
            \App\Domain\Collaboration\CollaborationEvent::query()->create(['collaboration_id' => $ad->id, 'type' => $type, 'to_status' => $type]);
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
     * What came with 0.16.0: invitations open to everyone by now, something on top
     * for higher statuses, a delivery of links and pictures, a trip on each side
     * of the coast, a saved creator, and a few weeks of statistics.
     */
    private function newerThings(BrandProfile $brand, InfluencerProfile $mia, InfluencerProfile $leo, Offer $dinner, \App\Domain\Collaboration\Collaboration $ad): void
    {
        Offer::query()->update(['created_at' => now()->subDays(3)]);
        $dinner->forceFill(['created_at' => now()->subDays(2), 'extra_status' => 'club', 'extra_guests' => 1, 'extra_details' => 'A glass of champagne on arrival.'])->save();

        foreach (['https://instagram.com/p/winepairing', 'https://www.tiktok.com/@leoeats/video/7301'] as $url) {
            \App\Domain\Collaboration\DeliveryItem::query()->create(['collaboration_id' => $ad->id, 'kind' => 'link', 'url' => $url, 'sent_at' => $ad->delivered_at]);
        }
        foreach (['face-4', 'reward-experience'] as $name) {
            $photo = public_path("gfx/images/site/{$name}.webp");
            if (File::exists($photo)) {
                $path = \App\Domain\Collaboration\DeliveryItem::folder($ad->id)."/{$name}.webp";
                \Illuminate\Support\Facades\Storage::disk('local')->put($path, File::get($photo));
                \App\Domain\Collaboration\DeliveryItem::query()->create(['collaboration_id' => $ad->id, 'kind' => 'picture', 'path' => $path, 'sent_at' => $ad->delivered_at]);
            }
        }

        // Leo comes to the brand's own city, Mia goes away from it.
        foreach ([[$leo, 'Lisbon', 12, 15], [$mia, 'Porto', 20, 24]] as [$who, $city, $from, $to]) {
            if ($id = DB::table('locations')->where('name', $city)->value('id')) {
                \App\Domain\Travel\Trip::query()->create(['influencer_profile_id' => $who->id, 'location_id' => $id, 'starts_on' => now()->addDays($from)->toDateString(), 'ends_on' => now()->addDays($to)->toDateString()]);
            }
        }
        DB::table('saved_creators')->insert(['brand_profile_id' => $brand->id, 'influencer_profile_id' => $leo->id, 'created_at' => now()]);

        for ($i = 1; $i <= 40; $i++) {
            $day = now()->subDays($i)->toDateString();
            DB::table('site_days')->insert(['day' => $day, 'kind' => 'site', 'count' => 20 + ($i * 7) % 31]);
            foreach (array_filter([$brand->user_id, $i % 2 ? $mia->user_id : null, $i % 3 ? null : $leo->user_id]) as $id) {
                DB::table('member_days')->insert(['user_id' => $id, 'day' => $day]);
            }
        }
        \Illuminate\Support\Facades\Artisan::call('statuses:refresh');
    }

    /**
     * Mia's extra bookings for the iOS UI journey: one visited yesterday (to
     * deliver, on the wine night so the tasting menu stays
     * free to request), one completed (to rate), and a second brunch date so today's
     * booking can be moved.
     */
    private function iosJourney(BrandProfile $brand, BrandLocation $harbour, InfluencerProfile $mia, Offer $brunch, Offer $dinner): void
    {
        $slot = fn (Offer $offer, $at) => \App\Domain\Collaboration\OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => $at, 'capacity' => 3, 'party_size_max' => 2]);
        $slot($brunch, now()->addDays(6)->setTime(11, 0));
        // Of another day than the tasting menu: Discover's Latest and Earliest are two orders.
        $brunch->forceFill(['created_at' => now()->subDays(4)])->save();

        $booking = function (Offer $offer, $at, \App\Domain\Collaboration\Status $status, array $extra, array $events) use ($slot, $brand, $harbour, $mia) {
            $c = \App\Domain\Collaboration\Collaboration::query()->create([
                'offer_id' => $offer->id, 'offer_slot_id' => $slot($offer, $at)->id, 'influencer_profile_id' => $mia->id,
                'brand_profile_id' => $brand->id, 'brand_location_id' => $harbour->id,
                'status' => $status, 'initiated_by' => 'influencer', 'party_size' => 1, 'confirmed_at' => now()->subDays(4),
            ] + $extra);
            foreach ($events as $type) {
                \App\Domain\Collaboration\CollaborationEvent::query()->create(['collaboration_id' => $c->id, 'type' => $type, 'to_status' => $type]);
            }
        };

        $booking($dinner, now()->subDay()->setTime(19, 30), \App\Domain\Collaboration\Status::CheckedIn,
            ['checked_in_at' => now()->subDay()], ['requested', 'confirmed', 'checked_in']);
        $booking($brunch, now()->subDays(3)->setTime(11, 0), \App\Domain\Collaboration\Status::Completed,
            ['checked_in_at' => now()->subDays(3), 'completed_at' => now()->subDays(3)], ['requested', 'confirmed', 'checked_in', 'completed']);
    }

    private function copyReferenceData(): void
    {
        if ($this->option('reference') === 'fixture') {
            // CI has no live DB: a snapshot of niches, audience segments and
            // the larger cities (database/fixtures/reference.json).
            $data = json_decode(File::get(database_path('fixtures/reference.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach (['content_niches', 'audience_segments', 'locations'] as $table) {
                foreach (array_chunk($data[$table], 500) as $rows) {
                    DB::table($table)->insert($rows);
                }
                DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1))");
            }

            return;
        }

        config(['database.connections.live_readonly' => array_merge(config('database.connections.pgsql'), ['database' => 'influencer'])]);
        $live = DB::connection('live_readonly');

        foreach (['content_niches', 'audience_segments', 'locations'] as $table) {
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

    /** Somebody who works for the brand at one of its places and has a brand of her own; and an invitation nobody has answered yet. */
    private function team(BrandProfile $brand, BrandLocation $place): void
    {
        $team = app(Team::class);
        $ines = $this->user('team', 'none', 'team@sandbox.test', 'Ines Duarte');
        $ines->forceFill(['username' => null])->save();
        $team->assign(TeamMember::query()->create(['brand_profile_id' => $brand->id, 'user_id' => $ines->id, 'added_by' => $brand->user_id]), [$place->id]);

        $rooftop = $team->open($ines, 'Rooftop 22');
        $rooftop->forceFill(['contact_phone' => '+351910000022', 'profile_completed_at' => now(), 'approved_at' => now()])->save();
        $rooftop->user->forceFill(['setup_done' => Setup::BRAND, 'setup_completed_at' => now(), 'terms_version' => SiteTexts::version('terms'), 'terms_accepted_at' => now()])->save();
        BrandLocation::forceCreate(['brand_profile_id' => $rooftop->id, 'formatted_address' => 'Rua Garrett 22, Lisbon', 'latitude' => 38.7107, 'longitude' => -9.1416]);
        // She begins with the brand she works for, not with her own.
        $ines->forceFill(['current_brand_id' => $brand->id])->save();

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
        app(StripeSetup::class)->connect();
        $rooftop = BrandProfile::query()->where('business_name', 'Rooftop 22')->sole();
        PlanGrant::query()->where('brand_profile_id', $rooftop->id)->delete();
        app(Billing::class)->checkout($rooftop, Plan::query()->where('slug', 'plus')->sole());
        app(Billing::class)->sync($rooftop);
        foreach ([1 => 'CE-0007', 0 => 'CE-0012'] as $monthsAgo => $number) {
            Invoice::query()->create(['brand_profile_id' => $rooftop->id, 'stripe_invoice_id' => 'in_'.$number, 'number' => $number, 'status' => 'paid', 'total_cents' => 6900, 'currency' => 'eur', 'page_url' => 'https://invoice.stripe.com/i/'.$number, 'issued_at' => now()->subMonthsNoOverflow($monthsAgo), 'emailed_at' => now()]);
        }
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
        BrandProfile::forceCreate(['user_id' => $brand->id, 'business_name' => 'Casa Verde', 'contact_name' => 'Rui Matos']);
    }

    private function influencer(string $username, string $email, string $name, string $knownAs, array $socials, $nicheIds): InfluencerProfile
    {
        $profile = InfluencerProfile::forceCreate([
            'user_id' => $this->user('influencer', $username, $email, $name)->id,
            'known_as' => $knownAs,
            'phone' => '+351920000000',
            'born_on' => '1994-06-21',
            'bio' => 'Food & travel stories from Lisbon and beyond.',
            'profile_completed_at' => now(),
        ]);

        foreach ($socials as [$platform, $handle, $followers]) {
            $profile->socials()->forceCreate(['platform' => $platform, 'username' => $handle, 'following_count' => $followers, 'verified_at' => now(), 'proven_at' => $platform === $socials[0][0] ? now() : null]);
        }
        foreach ($nicheIds as $id) {
            DB::table('influencer_content_niches')->insert(['influencer_profile_id' => $profile->id, 'content_niche_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($city = DB::table('locations')->where('name', 'Lisbon')->value('id')) {
            DB::table('influencer_locations')->insert(['influencer_profile_id' => $profile->id, 'location_id' => $city, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $profile->load('user');
    }

    private function campaign(BrandProfile $brand, string $name, $nicheIds, ?string $cover): Campaign
    {
        $campaign = Campaign::forceCreate([
            'brand_profile_id' => $brand->id, 'name' => $name,
            'description' => 'An intimate evening showcasing our seasonal menu, paired with local wines and live music.',
            'feature_image' => $cover, 'capacity_mode' => 'offer', 'status' => 'active',
        ]);
        foreach ($nicheIds as $id) {
            DB::table('campaign_niches')->insert(['campaign_id' => $campaign->id, 'content_niche_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $campaign;
    }

    private function offer(Campaign $campaign, ?string $name, string $type, $start, $end, ?string $cover, array $platforms): Offer
    {
        $offer = Offer::forceCreate([
            'campaign_id' => $campaign->id, 'name' => $name, 'collaboration_type' => $type,
            'brand_brief' => 'Show the atmosphere, the open kitchen and at least two signature dishes.',
            'payment_type' => 'experience', 'rewards' => [['type' => 'experience', 'details' => 'Full tasting menu with wine pairing for two guests.']],
            'min_followers' => 5000, 'allow_ineligible_to_apply' => false, 'slots' => 4, 'guests_allowed' => 1,
            'location_mode' => 'all', 'feature_image' => $cover,
            'visit_window_start' => $start->toDateString(), 'visit_window_end' => $end->toDateString(),
        ]);
        foreach ($platforms as $platform) {
            DB::table('offer_platforms')->insert(['offer_id' => $offer->id, 'platform' => $platform, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $offer;
    }

    private function application(Offer $offer, InfluencerProfile $influencer, BrandLocation $location, string $status, string $initiatedBy, $date, ?string $opening = null): Application
    {
        $application = Application::forceCreate([
            'influencer_profile_id' => $influencer->id, 'campaign_id' => $offer->campaign_id, 'offer_id' => $offer->id,
            'offer_location_id' => $location->id, 'proposed_visit_date' => $date->toDateString(),
            'status' => $status, 'initiated_by' => $initiatedBy,
        ]);
        Conversation::findOrCreateForApplication($application);

        if ($opening) {
            $this->message($application, $initiatedBy === 'brand' ? $offer->campaign->brandProfile->user : $influencer->user, $opening);
        }

        return $application;
    }

    private function event(Application $application, string $type, User $actor, ?Visit $visit = null, ?string $date = null): void
    {
        $name = $application->offer->displayName();
        $application->conversation()->first()->logEvent($type, $date ? "{$name} · {$date}" : $name, $actor->id, null, $visit?->id);
    }

    private function message(Application $application, User $sender, string $body): void
    {
        Message::forceCreate([
            'conversation_id' => $application->conversation()->first()->id,
            'sender_user_id' => $sender->id,
            'body' => $body,
        ]);
    }
}
