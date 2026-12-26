<?php

namespace App\Console\Commands;

use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Notices\InvitationMatch;
use App\Domain\Travel\Near;
use App\Models\AppNotification;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tells creators about new invitations that suit them (user decision
 * 2026-12-25): at most two a day, never at night, higher statuses before the
 * others (EarlyAccess). What they could not be told within three days waits for
 * the weekly email.
 */
class AnnounceInvitations extends Command
{
    protected $signature = 'invitations:announce';

    protected $description = 'Tell creators about new invitations that suit them, two a day at most.';

    public function handle(InvitationMatch $match): int
    {
        $new = Offer::query()->openToCreators()->whereNull('announced_at')
            ->where('created_at', '<=', now()->subMinutes((int) config('notices.announce_after_minutes')))->orderBy('id')->get();
        foreach ($new as $offer) {
            $rows = $match->creators($offer)->map(fn (InfluencerProfile $p) => ['user_id' => $p->user_id, 'offer_id' => $offer->id, 'created_at' => now()]);
            $rows->chunk(500)->each(fn (Collection $chunk) => DB::table('invitation_alerts')->insertOrIgnore($chunk->values()->all()));
            DB::table('offers')->where('id', $offer->id)->update(['announced_at' => now()]);
        }

        $told = 0;
        $waiting = DB::table('invitation_alerts')->whereNull('told_at')->where('created_at', '>=', now()->subDays((int) config('notices.announce_within_days')))->get(['user_id', 'offer_id'])->groupBy('user_id');
        foreach ($waiting as $userId => $alerts) {
            $told += $this->tell((int) $userId, $alerts->pluck('offer_id'));
        }
        $this->info("New invitations: {$new->count()}, creators told: {$told}.");

        return self::SUCCESS;
    }

    /** @param Collection<int, int> $offerIds */
    private function tell(int $userId, Collection $offerIds): int
    {
        $creator = InfluencerProfile::query()->where('user_id', $userId)->with('user', 'locations.location', 'trips.location')->first();
        if (! $creator?->user || $creator->user->isSuspended() || $creator->user->paused_at !== null) {
            return 0;
        }
        $hour = now(InvitationMatch::timezone($creator))->hour;
        if ($hour < (int) config('notices.quiet_before') || $hour >= (int) config('notices.quiet_from')) {
            return 0;
        }
        $left = (int) config('notices.announce_per_day') - DB::table('invitation_alerts')->where('user_id', $userId)->where('told_at', '>', now()->subDay())->count();
        if ($left < 1) {
            return 0;
        }

        // Open to them by now, and they have not found it themselves.
        $status = InvitationMatch::status($creator);
        $offers = EarlyAccess::scope(Offer::query()->openToCreators(), $status)->whereKey($offerIds)
            ->whereDoesntHave('collaborations', fn ($c) => $c->where('influencer_profile_id', $creator->id))
            ->with(InvitationMatch::RELATIONS)->orderByDesc('id')->limit($left)->get();
        $told = 0;
        foreach ($offers as $offer) {
            // Marked first, so two runs at once never both tell them.
            if (DB::table('invitation_alerts')->where('user_id', $userId)->where('offer_id', $offer->id)->whereNull('told_at')->update(['told_at' => now()]) !== 1) {
                continue;
            }
            $brand = $offer->campaign->brandProfile;
            $trip = Near::trip($creator, $offer);
            $city = $trip?->location?->name ?? $offer->eligibleLocations()->pluck('city')->filter()->first();
            $first = EarlyAccess::hours($status) > 0 && EarlyAccess::opensAt($offer, 'member') !== null;
            AppNotification::send(
                $creator->user,
                'new_invitation',
                $brand->user->displayName().' has a new invitation for you',
                implode(' · ', array_filter([(string) $offer->displayName(), (string) $city, $trip ? 'On your trip' : null, $first ? 'Early access' : null])),
                '/discover/'.$offer->code,
                $brand->profileImageUrl(),
                $brand->user,
            );
            $told++;
        }

        return $told;
    }
}
