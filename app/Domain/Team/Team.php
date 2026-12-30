<?php

namespace App\Domain\Team;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Membership\Leaving;
use App\Domain\Notices\Outbox;
use App\Domain\Site\SiteTexts;
use App\Domain\SupportDesk\SupportDesk;
use App\Mail\TeamInviteMail;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\User;
use App\Support\PublicCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The people who work for a brand (user decisions 2026-12-25 and 30): its owner
 * (`main`), who alone can pause or end the membership or hand the brand on and
 * can't be taken out, managers, who do everything else, and staff, who don't
 * change the profile, the team, the locations and the plan (EnsureManager). Their locations decide which visits they
 * hear about, not what they see. One login can work for several brands where
 * `membership.several_brands` is on.
 */
final class Team
{
    public const MAX = 50;

    public const MAX_BRANDS = 10;

    public const INVITE_DAYS = 14;

    /** @return Collection<int, TeamMember> who opened the brand first, then in the order they came */
    public static function of(BrandProfile $brand): Collection
    {
        return TeamMember::query()->where('brand_profile_id', $brand->id)->with('user', 'locations')->orderByDesc('main')->orderBy('id')->get()
            ->filter(fn (TeamMember $m) => $m->user !== null)->values();
    }

    /**
     * Who hears about something at this location; whoever opened the brand when
     * nobody else would.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function audience(BrandProfile $brand, ?int $locationId = null, bool $managersOnly = false): \Illuminate\Support\Collection
    {
        $team = self::of($brand)->filter(fn (TeamMember $m) => ! $managersOnly || $m->isManager())->values();
        $covering = $team->filter(fn (TeamMember $m) => $m->covers($locationId));

        return ($covering->isEmpty() ? $team->take(1) : $covering)->map(fn (TeamMember $m) => $m->user)->values()->toBase();
    }

    /** Whom we write to about the brand's account. */
    public static function main(BrandProfile $brand): ?User
    {
        return self::of($brand)->first()?->user;
    }

    /** @param list<int>|null $locationIds null for every location */
    public function invite(BrandProfile $brand, User $by, string $email, ?array $locationIds, string $role = TeamMember::STAFF): TeamInvite
    {
        $email = Str::lower(trim($email));
        $known = User::findByEmail($email);
        if ($known && TeamMember::query()->where(['brand_profile_id' => $brand->id, 'user_id' => $known->id])->exists()) {
            throw TeamException::alreadyInTeam();
        }
        $open = TeamInvite::query()->where('brand_profile_id', $brand->id)->where('email', '!=', $email)->where('expires_at', '>', now())->count();
        if (self::of($brand)->count() + $open >= self::MAX) {
            throw TeamException::full(self::MAX);
        }
        // The same address again only gets a new link.
        if (! TeamInvite::query()->where(['brand_profile_id' => $brand->id, 'email' => $email])->where('expires_at', '>', now())->exists()) {
            Plans::require($brand, Feature::Team);
        }

        $token = Str::random(48);
        $invite = TeamInvite::query()->updateOrCreate(['brand_profile_id' => $brand->id, 'email' => $email], [
            'role' => $role,
            'all_locations' => $locationIds === null,
            'location_ids' => $locationIds,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $by->id,
            'sent_at' => now(),
            'expires_at' => now()->addDays(self::INVITE_DAYS),
        ]);
        // A creator's or an admin's address can't join, nor one that has a brand: only they are told, not the brand.
        Outbox::to($email, new TeamInviteMail($invite, self::canJoin($known, $brand) ? $token : null));

        return $invite;
    }

    public function resend(TeamInvite $invite, User $by): TeamInvite
    {
        return $this->invite($invite->brand, $by, $invite->email, $invite->all_locations ? null : (array) $invite->location_ids, $invite->role);
    }

    /** The invitation behind an emailed link, while it can be used. */
    public function invitation(string $token): TeamInvite
    {
        $invite = TeamInvite::query()->with('brand.user', 'inviter')->where('token_hash', hash('sha256', $token))->first();
        $known = $invite ? User::findByEmail($invite->email) : null;
        if (! $invite || $invite->expires_at->isPast() || ! self::canJoin($known, $invite->brand)) {
            throw TeamException::invalidInvite();
        }

        return $invite;
    }

    private static function canJoin(?User $known, BrandProfile $brand): bool
    {
        return $known === null || $known->isBrandSide() && (config('membership.several_brands')
            || ! TeamMember::query()->where('user_id', $known->id)->where('brand_profile_id', '!=', $brand->id)->exists());
    }

    /** Joins the team with the invited address: the login it has, or a new one with this name. */
    public function accept(string $token, ?string $name): User
    {
        return DB::transaction(function () use ($token, $name) {
            TeamInvite::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            $invite = $this->invitation($token);
            $user = User::findByEmail($invite->email) ?? $this->newLogin($invite->email, (string) $name);

            $seat = TeamMember::query()->firstOrCreate(['brand_profile_id' => $invite->brand_profile_id, 'user_id' => $user->id], [
                'role' => $invite->role,
                'all_locations' => $invite->all_locations,
                'added_by' => $invite->invited_by,
            ]);
            $this->assign($seat, $invite->all_locations ? null : (array) $invite->location_ids);
            $user->forceFill(['current_brand_id' => $invite->brand_profile_id])->save();
            $invite->delete();

            return $user;
        });
    }

    /** @param list<int>|null $locationIds null for every location */
    public function assign(TeamMember $seat, ?array $locationIds): void
    {
        $own = $locationIds === null ? [] : $seat->brand->locations()->whereKey($locationIds)->pluck('id')->all();
        $seat->locations()->sync($own);
        $seat->forceFill(['all_locations' => $own === []])->save();
        $seat->unsetRelation('locations');
    }

    /** Manager or staff; whoever owns the brand stays both. */
    public function setRole(TeamMember $seat, string $role): void
    {
        if ($seat->main) {
            throw TeamException::mainStays();
        }
        $seat->update(['role' => $role]);
    }

    /**
     * The brand gets another owner (user decision 2026-12-30), and whoever had it
     * goes on as a manager. The brand's own account may be their login: then that
     * person gets a login of their own, with everything that is theirs, and the
     * account stays the brand's, without an address or a password. They log in again.
     */
    public function handOver(TeamMember $to): User
    {
        return DB::transaction(function () use ($to) {
            $brand = BrandProfile::query()->whereKey($to->brand_profile_id)->lockForUpdate()->firstOrFail();
            $from = TeamMember::query()->where(['brand_profile_id' => $brand->id, 'main' => true])->firstOrFail();
            $person = $from->user;
            if ($person->is($brand->user)) {
                $person = $this->ownLogin($brand->user);
                $from->user_id = $person->id;
            }
            $from->forceFill(['main' => false, 'role' => TeamMember::MANAGER])->save();
            $to->forceFill(['main' => true, 'role' => TeamMember::MANAGER])->save();
            $brand->update(['contact_name' => $to->user->name]);

            return $person;
        });
    }

    /** Takes the person out of a brand's account, into a login that is theirs alone. */
    private function ownLogin(User $account): User
    {
        $theirs = ['name', 'email', 'email_verified_at', 'password', 'password_set_at', 'theme_mode', 'accent_color', 'notification_sound_enabled',
            'notification_settings', 'terms_version', 'terms_accepted_at', 'current_brand_id'];
        $values = array_intersect_key($account->getAttributes(), array_flip($theirs));
        $account->signOutEverywhere();
        $account->forceFill(['email' => null, 'password' => Str::random(48), 'password_set_at' => null, 'pending_email' => null])->save();

        $person = new User;
        // As they are stored: the password is hashed already.
        $person->setRawAttributes($values + ['username' => null, 'account_type' => 'team', 'account_status' => 2]);
        $person->save();
        foreach (['app_notifications', 'devices', 'push_subscriptions', 'support_tickets', 'support_messages'] as $table) {
            DB::table($table)->where('user_id', $account->id)->update(['user_id' => $person->id]);
        }
        DB::table('collab_messages')->where('author_user_id', $account->id)->update(['author_user_id' => $person->id]);
        // Their other brands are theirs, not this account's.
        DB::table('brand_team')->where('user_id', $account->id)->update(['user_id' => $person->id]);

        return $person;
    }

    /** Takes somebody out, or they leave. A login that works for no other brand goes with it. */
    public function remove(TeamMember $seat): void
    {
        if ($seat->main) {
            throw TeamException::mainStays();
        }
        DB::transaction(function () use ($seat) {
            $user = $seat->user;
            $seat->delete();
            $this->afterLeaving($user, $seat->brand_profile_id);
        });
    }

    /** The whole login (admin). Refused while they are the one who opened a brand: that brand goes first. */
    public function removeLogin(User $login): void
    {
        DB::transaction(function () use ($login) {
            $seats = TeamMember::query()->where('user_id', $login->id)->with('user')->get();
            $seats->firstWhere('main', true) && throw TeamException::mainStays();
            $seats->isEmpty() ? $this->endLogin($login) : $seats->each(fn (TeamMember $s) => $this->remove($s));
        });
    }

    /** Another brand for somebody who logs in already: an account without a login of its own. */
    public function open(User $login, string $businessName): BrandProfile
    {
        if (! config('membership.several_brands')) {
            throw TeamException::oneBrand();
        }
        if (Acting::seats($login)->where('main', true)->count() >= self::MAX_BRANDS) {
            throw TeamException::tooManyBrands(self::MAX_BRANDS);
        }

        return DB::transaction(function () use ($login, $businessName) {
            $account = new User;
            $account->forceFill([
                'name' => $login->name,
                'username' => User::generateUsernameFrom($businessName),
                'username_selected_at' => now(),
                'email' => null,
                'password' => Str::random(48),
                'account_type' => 'brand',
                'account_status' => 2,
                'theme_mode' => $login->theme_mode ?: 'auto',
                'accent_color' => $login->accent_color ?: 'lime',
            ])->save();
            $brand = BrandProfile::forceCreate(['user_id' => $account->id, 'business_name' => $businessName, 'contact_name' => $login->name]);
            TeamMember::query()->create(['brand_profile_id' => $brand->id, 'user_id' => $login->id, 'main' => true]);
            $login->forceFill(['current_brand_id' => $brand->id])->save();

            return $brand->fresh('user');
        });
    }

    /** From now on this login works for that brand, on every device that starts anew. A paused one is back. */
    public function choose(User $login, TeamMember $seat): void
    {
        $login->forceFill(['current_brand_id' => $seat->brand_profile_id])->save();
        app(Leaving::class)->resume($seat->brand->user);
    }

    /** Before a brand is removed: who worked for nobody else goes too. True when the brand's own login lives on, in another team. */
    public function dissolve(BrandProfile $brand): bool
    {
        $account = $brand->user;
        $livesOn = $account !== null && TeamMember::query()->where('user_id', $account->id)->where('brand_profile_id', '!=', $brand->id)->exists();
        foreach (self::of($brand) as $seat) {
            $seat->delete();
            if (! $seat->user->is($account)) {
                $this->afterLeaving($seat->user, $brand->id);
            }
        }

        return $livesOn;
    }

    /** The brand is gone, the person who opened it goes on for their other brands: a login and nothing else. */
    public function keepLogin(User $account): void
    {
        $account->forceFill([
            'account_type' => 'team',
            'code' => PublicCode::generate('P', $account),
            'username' => null,
            'setup_done' => null,
            'setup_completed_at' => null,
            'paused_at' => null,
            'suspended_at' => null,
            'current_brand_id' => null,
        ])->save();
    }

    private function newLogin(string $email, string $name): User
    {
        $user = new User;
        $user->forceFill([
            'name' => trim($name),
            'username' => null,
            'email' => $email,
            // The emailed link is the proof.
            'email_verified_at' => now(),
            'password' => Str::random(48),
            'account_type' => 'team',
            'account_status' => 2,
            'accent_color' => 'lime',
            'terms_version' => SiteTexts::version('terms'),
            'terms_accepted_at' => now(),
        ])->save();

        return $user;
    }

    private function afterLeaving(User $user, int $brandId): void
    {
        AppNotification::query()->where('user_id', $user->id)->where('brand_profile_id', $brandId)->delete();
        if ($user->account_type === 'team' && ! TeamMember::query()->where('user_id', $user->id)->exists()) {
            $this->endLogin($user);
        } elseif ($user->current_brand_id === $brandId) {
            $user->forceFill(['current_brand_id' => null])->save();
        }
    }

    private function endLogin(User $login): void
    {
        $login->signOutEverywhere();
        SupportDesk::forget($login);
        $login->delete();
    }
}
