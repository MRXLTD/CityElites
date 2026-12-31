<?php

namespace App\Domain\Identity;

use App\Domain\Team\TeamMember;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\User;

/**
 * An email address and a phone number belong to one member, like a social media profile (user
 * decision 2026-12-31). No two accounts ever have the same email; a phone number an approved
 * member has can't be added by anybody else, but whoever had it before this rule keeps it.
 */
final class TakenContacts
{
    /** What is wrong with a new email for this person, or null. */
    public static function email(User $person, string $email): ?string
    {
        $email = trim($email);
        if (mb_strtolower($email) === mb_strtolower((string) $person->email)) {
            return w('That is already your email address.');
        }

        return $email !== '' && ($other = User::findByEmail($email)) && ! $other->is($person)
            ? w('Another member already uses this email address. If it’s yours, please write to us.') : null;
    }

    /** What is wrong with a phone number for this account, or null. */
    public static function phone(User $account, string $phone): ?string
    {
        $number = self::digits($phone);
        // Theirs already; but in the first setup it has to be another one.
        if ($number === '' || ($account->setup_completed_at !== null && $number === self::digits((string) ($account->influencerProfile->phone ?? $account->brandProfile->contact_phone ?? '')))) {
            return null;
        }

        return self::byPhone($number, $account) ? w('Another member already uses this phone number. If it’s yours, please write to us.') : null;
    }

    /** The approved member who has it; the brands of the same people share theirs. */
    public static function byPhone(string $phone, ?User $except = null): ?User
    {
        $number = self::digits($phone);
        $same = fn (string $column) => "regexp_replace({$column}, '\\D', '', 'g') = ?";

        return User::query()->where('account_status', '>=', 2)
            ->when($except, fn ($q) => $q->whereNotIn('id', self::together($except)))
            ->where(fn ($q) => $q
                ->whereIn('id', InfluencerProfile::query()->select('user_id')->whereRaw($same('phone'), [$number]))
                ->orWhereIn('id', BrandProfile::query()->select('user_id')->whereRaw($same('contact_phone'), [$number])))
            ->first();
    }

    /** @return list<int> the account, and the other brands of the people who run it */
    private static function together(User $account): array
    {
        $people = TeamMember::query()->select('user_id')->where('brand_profile_id', $account->brandProfile->id ?? 0);
        $brands = TeamMember::query()->select('brand_profile_id')->whereIn('user_id', $people);

        return [$account->id, ...BrandProfile::query()->whereIn('id', $brands)->pluck('user_id')->map(fn ($id) => (int) $id)->all()];
    }

    private static function digits(string $phone): string
    {
        return (string) preg_replace('/\D/', '', $phone);
    }
}
