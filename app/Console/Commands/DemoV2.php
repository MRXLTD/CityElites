<?php

namespace App\Console\Commands;

use App\Domain\Membership\Setup;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Messaging\ThreadService;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Tagged demo world for the live site so the v2 app has something to show.
 * Every account uses @demo.collabhub.test, so `demo:v2 remove` deletes exactly
 * those users (their profiles, campaigns, bookings and messages cascade) and
 * nothing else. Real accounts are never touched. Mail is never sent.
 */
class DemoV2 extends Command
{
    private const DOMAIN = '@demo.collabhub.test';

    protected $signature = 'demo:v2 {action : seed or remove}';

    protected $description = 'Seed or remove the tagged v2 demo accounts and bookings.';

    public function handle(CollaborationMachine $machine, ThreadService $threads): int
    {
        $existing = User::query()->where('email', 'like', '%'.self::DOMAIN)->get();

        if ($this->argument('action') === 'remove') {
            foreach ($existing as $user) {
                $user->delete();
            }
            $this->info("Removed {$existing->count()} demo account(s).");

            return self::SUCCESS;
        }
        if ($this->argument('action') !== 'seed') {
            $this->error('Use seed or remove.');

            return self::FAILURE;
        }
        if ($existing->isNotEmpty()) {
            $this->error('Demo data already exists. Run `demo:v2 remove` first.');

            return self::FAILURE;
        }

        $password = Str::password(14, symbols: false);
        $niches = DB::table('content_niches')->orderBy('sort_order')->pluck('id');
        $covers = File::isDirectory(storage_path('app/public/campaigns'))
            ? collect(File::files(storage_path('app/public/campaigns')))->map(fn ($f) => 'storage/campaigns/'.$f->getFilename())->values() : collect();
        $cover = fn (int $i) => $covers->isEmpty() ? null : $covers[$i % $covers->count()];

        $brandUser = $this->user('brand', 'demo-harbour-kitchen', 'demo-brand', 'Ana Ruiz', $password);
        $brand = BrandProfile::forceCreate(['user_id' => $brandUser->id, 'business_name' => 'Demo · Harbour Kitchen', 'contact_name' => 'Ana Ruiz', 'contact_phone' => '+351910000000', 'profile_completed_at' => now(), 'approved_at' => now()]);
        $place = BrandLocation::forceCreate(['brand_profile_id' => $brand->id, 'formatted_address' => 'Rua do Porto 12, Lisbon', 'latitude' => 38.7071, 'longitude' => -9.1355]);

        $mia = $this->creator('demo-mia', 'demo-creator', 'Mia Fernandes', 'Demo · Mia Travels', [['instagram', 'miatravels', 48000], ['tiktok', 'miatravels', 120000]], $niches->take(4), $password);
        $leo = $this->creator('demo-leo', 'demo-creator2', 'Leo Martins', 'Demo · Leo Eats', [['instagram', 'leoeats', 9000]], $niches->slice(2, 3), $password);

        $campaign = Campaign::forceCreate(['brand_profile_id' => $brand->id, 'name' => 'Demo · Chef\'s Table Evenings', 'description' => 'An intimate evening showcasing our seasonal menu, paired with local wines.', 'feature_image' => $cover(0), 'capacity_mode' => 'offer', 'status' => 'active']);
        foreach ($niches->take(3) as $id) {
            DB::table('campaign_niches')->insert(['campaign_id' => $campaign->id, 'content_niche_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $offer = Offer::forceCreate([
            'campaign_id' => $campaign->id, 'name' => 'Demo · Tasting menu for two', 'collaboration_type' => 'review',
            'brand_brief' => 'Show the atmosphere, the open kitchen and at least two signature dishes.',
            'payment_type' => 'experience', 'rewards' => [['type' => 'experience', 'details' => 'Full tasting menu with wine pairing for two guests.']],
            'min_followers' => 5000, 'allow_ineligible_to_apply' => false, 'slots' => 6, 'guests_allowed' => 1,
            'location_mode' => 'all', 'feature_image' => $cover(1),
            'visit_window_start' => now()->toDateString(), 'visit_window_end' => now()->addDays(30)->toDateString(),
        ]);
        foreach (['instagram', 'tiktok'] as $platform) {
            DB::table('offer_platforms')->insert(['offer_id' => $offer->id, 'platform' => $platform, 'created_at' => now(), 'updated_at' => now()]);
        }

        $today = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->setTime(23, 59), 'capacity' => 3, 'party_size_max' => 2]);
        OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3)->setTime(19, 30), 'capacity' => 2, 'party_size_max' => 2, 'instant_book' => true]);
        $later = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(6)->setTime(20, 0), 'capacity' => 2, 'party_size_max' => 2]);

        // Mia: a confirmed booking for today (the pass works) with a short chat.
        $booked = $machine->request($mia, $offer, $today, 'Cannot wait to visit!', 2, $place->id);
        $machine->accept($booked, $brandUser);
        $threads->send($booked, $mia->user, 'Hi! Could we have a table by the window?');
        $threads->send($booked, $brandUser, 'Of course. We will reserve it for you.');
        // Leo: a pending request for the brand to decide.
        $machine->request($leo, $offer, $later, 'Love your kitchen, would be great to feature it.', 1, $place->id);
        // The instant-book date stays open so a creator can book it live.

        $this->info('Demo seeded. Log in at /app/ (password for all three: '.$password.')');
        $this->line('  brand:   demo-brand'.self::DOMAIN);
        $this->line('  creator: demo-creator'.self::DOMAIN.'  (Mia)');
        $this->line('  creator: demo-creator2'.self::DOMAIN.'  (Leo)');
        $this->line('Remove everything with: php artisan demo:v2 remove');

        return self::SUCCESS;
    }

    private function user(string $type, string $username, string $local, string $name, string $password): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name, 'username' => $username, 'email' => $local.self::DOMAIN, 'password' => bcrypt($password),
            'account_type' => $type, 'account_status' => 2, 'username_selected_at' => now(), 'password_set_at' => now(),
            'setup_done' => $type === 'brand' ? Setup::BRAND : Setup::CREATOR, 'setup_completed_at' => now(),
        ])->save();

        return $user;
    }

    private function creator(string $username, string $local, string $name, string $knownAs, array $socials, $nicheIds, string $password): InfluencerProfile
    {
        $profile = InfluencerProfile::forceCreate([
            'user_id' => $this->user('influencer', $username, $local, $name, $password)->id,
            'known_as' => $knownAs, 'phone' => '+351920000000', 'bio' => 'Food & travel stories.', 'profile_completed_at' => now(),
        ]);
        foreach ($socials as [$platform, $handle, $followers]) {
            $profile->socials()->forceCreate(['platform' => $platform, 'username' => $handle, 'following_count' => $followers, 'proven_at' => now()]);
        }
        foreach ($nicheIds as $id) {
            DB::table('influencer_content_niches')->insert(['influencer_profile_id' => $profile->id, 'content_niche_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $profile->load('user');
    }
}
