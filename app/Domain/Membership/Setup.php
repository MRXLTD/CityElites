<?php

namespace App\Domain\Membership;

use App\Domain\Collaboration\CollaborationException;
use App\Domain\Site\SiteTexts;
use App\Domain\Team\Team;
use App\Domain\Social\TakenHandles;
use App\Models\User;
use App\Support\AppVersion;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * What a member fills in before the app opens (user decision 2026-12-25), one
 * step at a time and none to skip. What they said when they applied is filled
 * in: they look at it and confirm each step. `users.setup_done` keeps the
 * confirmed ones; a step can be opened again (a photo our team removed).
 */
final class Setup
{
    /** A password comes first of all (user decision 2026-12-26), for whoever has none. */
    public const CREATOR = ['password', 'photo', 'name', 'socials', 'birthday', 'phone'];

    public const BRAND = ['password', 'photo', 'location', 'contact'];

    public const MIN_AGE = 18;

    /** Older iPhone builds show the reason of a refused request as it is. */
    private const MISSING = [
        'password' => 'Choose a password first.',
        'photo' => 'Add a photo first.',
        'name' => 'Add your name and the city you live in.',
        'socials' => 'Add at least one of your accounts.',
        'birthday' => 'Add your date of birth.',
        'phone' => 'Add your phone number.',
        'location' => 'Add your first location.',
        'contact' => 'Add your name and a phone number.',
    ];

    /** @return list<string> every step of this kind of member, in order */
    public static function steps(User $user): array
    {
        $steps = match ($user->account_type) {
            'influencer' => self::CREATOR,
            'brand' => self::BRAND,
            default => [],
        };
        // Nobody who has finished is asked for a password again, nor builds that don't know how to.
        $asks = $user->setup_completed_at === null && ! AppVersion::isBefore(request(), AppVersion::ASKS_FOR_PASSWORD)
            && (in_array('password', (array) ($user->setup_done ?? []), true) || ! self::login($user)->hasPassword());

        return array_values(array_diff($steps, $asks ? [] : ['password'], array_intersect(['socials', 'birthday'], self::told($user))));
    }

    /**
     * What they said when they asked to join, which the first setup doesn't ask again (user
     * decision 2026-12-31): two steps of a creator's go, and of the others the fields that are known.
     *
     * @return list<string> of name, city, socials, birthday; a brand's contact_name
     */
    public static function told(User $user): array
    {
        if ($user->setup_completed_at !== null) {
            return [];
        }
        if ($user->account_type !== 'influencer') {
            return filled($user->brandProfile?->contact_name) ? ['contact_name'] : [];
        }
        $said = $user->membershipRequest()?->details;
        if (! is_array($said)) {
            return [];
        }

        return array_keys(array_filter([
            'name' => filled($user->name),
            'city' => (bool) $user->influencerProfile?->locations()->exists(),
            // One that another member has by now is theirs to change.
            'socials' => ! empty($said['socials']) && self::filled($user, 'socials') && TakenHandles::problems($user, $said['socials']) === [],
            'birthday' => ! empty($said['born_on']) && self::filled($user, 'birthday'),
        ]));
    }

    /** @return list<string> those still to do */
    public static function open(User $user): array
    {
        return array_values(array_diff(self::steps($user), (array) ($user->setup_done ?? [])));
    }

    /** The member has looked at a step and says it is right. The last one opens the app. */
    public static function confirm(User $user, string $step): void
    {
        $user->refresh();
        if (! self::filled($user, $step)) {
            throw ValidationException::withMessages(['step' => w(self::MISSING[$step])]);
        }
        $user->forceFill(['setup_done' => array_values(array_intersect($user->account_type === 'brand' ? self::BRAND : self::CREATOR, [...(array) $user->setup_done, $step]))])->save();

        if (self::open($user) === []) {
            self::finish($user);
        }
    }

    /** One step again: the app shows it before anything else. */
    public static function reopen(User $user, string $step): void
    {
        $user->forceFill(['setup_done' => array_values(array_diff((array) ($user->setup_done ?? []), [$step]))])->save();
    }

    /** Asking for a spot, accepting, publishing and inviting wait for the setup, and for brands until our team has looked at them. */
    public static function require(User $user): void
    {
        if (self::open($user) !== []) {
            throw CollaborationException::forbidden('setup_open', w('Finish setting up your account first.'));
        }
        if ($user->account_type === 'brand' && ! $user->brandProfile?->isApproved()) {
            throw CollaborationException::forbidden('brand_not_approved', w('We’re still looking at your brand. You can publish and invite once it’s approved.'));
        }
    }

    public static function tooYoung(): string
    {
        return w('You have to be {age} or older to join.', ['age' => self::MIN_AGE]);
    }

    public static function isOldEnough(string $birthday): bool
    {
        return Carbon::parse($birthday)->startOfDay()->lte(now()->subYears(self::MIN_AGE));
    }

    /** The person: a brand's own row may be opened by somebody with a login of their own. */
    private static function login(User $user): User
    {
        return $user->brandProfile ? (Team::main($user->brandProfile) ?? $user) : $user;
    }

    private static function filled(User $user, string $step): bool
    {
        $creator = $user->influencerProfile;
        $brand = $user->brandProfile;

        return match ($step) {
            'password' => self::login($user)->hasPassword(),
            'photo' => filled(($creator ?? $brand)?->profile_image),
            'name' => filled($user->name) && (bool) $creator?->locations()->exists(),
            'socials' => (bool) $creator?->socials()->exists(),
            'birthday' => $creator?->born_on !== null,
            'phone' => filled($creator?->phone),
            'location' => (bool) $brand?->locations()->exists(),
            'contact' => filled($brand?->contact_name) && filled($brand?->contact_phone),
            default => false,
        };
    }

    private static function finish(User $user): void
    {
        $done = [...(array) $user->setup_done, ...array_intersect(['socials', 'birthday'], self::told($user))];
        $user->forceFill([
            'setup_done' => array_values(array_intersect($user->account_type === 'brand' ? self::BRAND : self::CREATOR, $done)),
            'setup_completed_at' => $user->setup_completed_at ?? now(),
            // The last step says so above its button.
            'terms_version' => SiteTexts::version('terms'),
            'terms_accepted_at' => now(),
        ])->save();

        if ($creator = $user->influencerProfile) {
            // From now on brands find them in the Club.
            $creator->forceFill(['profile_completed_at' => $creator->profile_completed_at ?? now()])->save();
        }
        if ($brand = $user->brandProfile) {
            $brand->completeIfReady();
            if (! $brand->isApproved() && $brand->declined_at === null) {
                app(MembershipService::class)->askForBrand($user);
            }
        }
    }
}
