<?php

namespace App\Domain\Membership;

use App\Domain\Collaboration\CollaborationException;
use App\Domain\Site\SiteTexts;
use App\Models\User;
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
    public const CREATOR = ['photo', 'name', 'socials', 'birthday', 'phone'];

    public const BRAND = ['photo', 'location', 'contact'];

    public const MIN_AGE = 18;

    public const TOO_YOUNG = 'You have to be '.self::MIN_AGE.' or older to join.';

    /** Older iPhone builds show the reason of a refused request as it is. */
    private const MISSING = [
        'photo' => 'Add a photo first.',
        'name' => 'Add your name and the city you live in.',
        'socials' => 'Show that one of your accounts is yours first.',
        'birthday' => 'Add your date of birth.',
        'phone' => 'Add your phone number.',
        'location' => 'Add your first location.',
        'contact' => 'Add a contact person and a phone number.',
    ];

    /** @return list<string> every step of this kind of member, in order */
    public static function steps(User $user): array
    {
        return match ($user->account_type) {
            'influencer' => self::CREATOR,
            'brand' => self::BRAND,
            default => [],
        };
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
            throw ValidationException::withMessages(['step' => self::MISSING[$step]]);
        }
        $user->forceFill(['setup_done' => array_values(array_intersect(self::steps($user), [...(array) $user->setup_done, $step]))])->save();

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
            throw CollaborationException::forbidden('setup_open', 'Finish setting up your account first.');
        }
        if ($user->account_type === 'brand' && ! $user->brandProfile?->isApproved()) {
            throw CollaborationException::forbidden('brand_not_approved', 'We’re still looking at your brand. You can publish and invite once it’s approved.');
        }
    }

    public static function isOldEnough(string $birthday): bool
    {
        return Carbon::parse($birthday)->startOfDay()->lte(now()->subYears(self::MIN_AGE));
    }

    private static function filled(User $user, string $step): bool
    {
        $creator = $user->influencerProfile;
        $brand = $user->brandProfile;

        return match ($step) {
            'photo' => filled(($creator ?? $brand)?->profile_image),
            'name' => filled($user->name) && (bool) $creator?->locations()->exists(),
            'socials' => (bool) $creator?->socials()->whereNotNull('proven_at')->exists(),
            'birthday' => $creator?->born_on !== null,
            'phone' => filled($creator?->phone),
            'location' => (bool) $brand?->locations()->exists(),
            'contact' => filled($brand?->contact_name) && filled($brand?->contact_phone),
            default => false,
        };
    }

    private static function finish(User $user): void
    {
        $user->forceFill([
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
