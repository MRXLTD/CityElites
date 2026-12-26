<?php

namespace App\Domain\Notices;

use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\SuggestedCreators;
use App\Domain\Travel\Near;
use App\Models\AppNotification;
use App\Models\InfluencerProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A free place for tonight (user decision 2026-12-25): eligible creators who
 * are nearby today hear about it at once, a few times a day at most and not
 * late in the evening. They can switch it off (App settings, Tonight).
 */
final class TonightAlert
{
    public function __construct(private readonly SuggestedCreators $creators) {}

    /** @return Collection<int, InfluencerProfile> who hears about it, the higher statuses first */
    public function audience(OfferSlot $slot): Collection
    {
        $there = now($slot->location?->timezone ?: 'UTC');
        if ($there->hour < (int) config('notices.quiet_before') || $there->hour >= (int) config('notices.tonight_until')) {
            return collect();
        }
        $near = $this->creators->fitting($slot->offer)
            ->filter(fn (InfluencerProfile $p) => Near::any(Near::whereabouts($p, $there), [$slot->location], (int) config('notices.tonight_km')));
        $told = DB::table('app_notifications')->where('type', 'tonight')->where('created_at', '>', now()->subDay())
            ->whereIn('user_id', $near->pluck('user_id'))->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');

        return $near->reject(fn (InfluencerProfile $p) => (int) ($told[$p->user_id] ?? 0) >= (int) config('notices.tonight_per_day'))
            ->sortByDesc('status_rank')->values();
    }

    /** @param Collection<int, InfluencerProfile> $creators */
    public function send(OfferSlot $slot, Collection $creators): void
    {
        $offer = $slot->offer;
        $brand = $offer->campaign->brandProfile;
        $at = $slot->starts_at->copy()->setTimezone($slot->location?->timezone ?: 'UTC');
        $title = $brand->user->displayName().' has a free place '.($at->hour < 17 ? 'today' : 'tonight');
        $body = implode(' · ', array_filter([(string) $offer->displayName(), $at->format('H:i'), (string) $slot->location?->city]));
        foreach ($creators as $creator) {
            AppNotification::send($creator->user, 'tonight', $title, $body, '/discover/'.$offer->code, $brand->profileImageUrl(), $brand->user);
        }
    }
}
