<?php

namespace App\Domain\Collaboration;

use App\Domain\Billing\Billing;
use App\Domain\Membership\Retention;
use App\Domain\SupportDesk\SupportDesk;
use App\Domain\Team\Team;
use App\Domain\Trust\Block;
use App\Models\AppNotification;
use App\Models\Campaign;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deleting an account, invitation or collection cascades to its bookings in
 * the database, which would make them vanish for the other party without a
 * word. Everything that deletes one goes through here: live bookings are
 * cancelled first (the other side is told, a freed place moves the waitlist),
 * links in notifications that would lead nowhere are cleared, and private
 * chat files are removed.
 */
class Removal
{
    public function __construct(private readonly CollaborationMachine $machine) {}

    /** Live bookings that deleting this would end (for confirm dialogs and checks). */
    public static function liveCount(User|Offer|Campaign $subject): int
    {
        return self::bookings($subject)->whereIn('status', Status::activeValues())->count();
    }

    /** @return Collection<int, Collaboration> */
    public static function live(User|Offer|Campaign $subject): Collection
    {
        return self::bookings($subject)->whereIn('status', Status::activeValues())->orderBy('id')->get();
    }

    /**
     * Remove an account. With `$how` (member | inactive | admin) the holder is
     * kept in `cancelled_cards` first (name, email, card number, status, their
     * reason), so admin can review a later application and the number is never
     * issued again (user decision 2026-12-18).
     */
    public function user(User $user, string $reason = 'The account was closed', ?string $how = null, ?string $memberReason = null): void
    {
        // Somebody who only works for brands: they leave the teams, the brands stay.
        if ($user->account_type === 'team') {
            app(Team::class)->removeLogin($user);

            return;
        }
        // First of all, and without it nothing else: a brand that is gone must not go on paying.
        if ($user->account_type === 'brand' && $user->brandProfile) {
            app(Billing::class)->end($user->brandProfile);
        }
        if ($how !== null) {
            $creator = $user->influencerProfile;
            $status = $creator ? (string) (Reputation::forCreator($creator)['status'] ?? '') : '';
            \App\Models\CancelledCard::query()->create([
                'card_number' => $user->account_type === 'influencer' ? $user->card_number : null,
                'code' => $user->code,
                'account_type' => (string) $user->account_type,
                'name' => (string) $user->displayName(),
                'email' => (string) $user->mailbox()?->email,
                'username' => $user->username,
                'status' => $status !== '' ? $status : null,
                'how' => $how,
                'reason' => filled($memberReason) ? trim((string) $memberReason) : null,
                'joined_at' => $user->created_at,
                'cancelled_at' => now(),
            ]);
        }

        $creator = $user->account_type === 'influencer';
        // The leaving member is the actor: only the other party is notified.
        $this->close($user, $user, $creator ? 'influencer' : 'brand', $reason, promote: $creator);
        DB::transaction(function () use ($user) {
            // First, so the history goes with its booking instead of losing its actor halfway through the cascade.
            self::bookings($user)->delete();
            $brand = $user->account_type === 'brand' ? $user->brandProfile : null;
            // Whoever opened the brand may still work for another one: then only the brand goes, not their login.
            if ($brand && app(Team::class)->dissolve($brand)) {
                Retention::forgetBrand($user);
                Block::query()->where('user_id', $user->id)->orWhere('blocked_user_id', $user->id)->delete();
                $brand->delete();
                app(Team::class)->keepLogin($user);

                return;
            }
            $user->signOutEverywhere();
            SupportDesk::forget($user);
            // Their application and what they wrote through the contact form go too.
            Retention::forget($user);
            $user->delete();
        });
    }

    public function offer(Offer $offer, User $admin, string $reason = 'The invitation was removed'): void
    {
        $this->close($offer, $admin, 'admin', $reason, promote: false);
        $this->clearLinks(["/discover/{$offer->code}", "/invitations/{$offer->code}"]);
        $offer->delete();
    }

    public function campaign(Campaign $campaign, User $admin, string $reason = 'The invitation was removed'): void
    {
        $this->close($campaign, $admin, 'admin', $reason, promote: false);
        $this->clearLinks($campaign->offers()->pluck('code')->flatMap(fn ($code) => ["/discover/{$code}", "/invitations/{$code}"])->all());
        $campaign->delete();
    }

    private function close(User|Offer|Campaign $subject, User $actor, string $by, string $reason, bool $promote): void
    {
        /** @var Collection<int, Collaboration> $all */
        $all = self::bookings($subject)->with('offer.campaign', 'influencer.user', 'brand.user')->get();

        foreach ($all->filter(fn (Collaboration $c) => $c->status->isActive()) as $c) {
            $this->machine->closeForRemoval($c, $actor, $by, $reason, $promote);
        }
        $this->clearLinks($all->flatMap(fn (Collaboration $c) => ["/bookings/{$c->code}", "/requests/{$c->code}", "/inbox/{$c->code}"])->all());
        foreach ($all as $c) {
            Storage::disk('local')->deleteDirectory("chat/{$c->id}");
            Storage::disk('local')->deleteDirectory(DeliveryItem::folder((int) $c->id));
        }
    }

    /** @return Builder<Collaboration> */
    private static function bookings(User|Offer|Campaign $subject): Builder
    {
        $q = Collaboration::query();

        return match (true) {
            $subject instanceof Offer => $q->where('offer_id', $subject->id),
            $subject instanceof Campaign => $q->whereIn('offer_id', $subject->offers()->select('id')),
            $subject->account_type === 'brand' => $q->where('brand_profile_id', $subject->brandProfile?->id ?? 0),
            default => $q->where('influencer_profile_id', $subject->influencerProfile?->id ?? 0),
        };
    }

    /** @param list<string> $urls */
    private function clearLinks(array $urls): void
    {
        if ($urls) {
            AppNotification::query()->whereIn('url', $urls)->update(['url' => null]);
        }
    }
}
