<?php

namespace App\Domain\Billing;

use App\Domain\Team\TeamMember;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A brand brings in another business (user decision 2026-12-25): once that one
 * has paid for a plan for the first time, both get a free month (or what the
 * admin has set). Brands of the same people don't bring in each other.
 */
class Referrals
{
    public function __construct(private readonly Billing $billing) {}

    public static function url(BrandProfile $brand): string
    {
        return rtrim((string) config('app.url'), '/').'/join/brand?from='.$brand->user->code;
    }

    /** Whose link this is, if it is anybody's who is let in and here. */
    public static function brandOf(?string $code): ?BrandProfile
    {
        if (! preg_match('/^B[A-Z]{4}$/', strtoupper((string) $code))) {
            return null;
        }
        $user = User::query()->where('code', strtoupper((string) $code))->where('account_type', 'brand')->whereNull('suspended_at')->whereNull('paused_at')->first();

        return $user?->brandProfile?->isApproved() ? $user->brandProfile : null;
    }

    /** Called with every paid invoice; only the first one of a brand somebody brought in counts. */
    public function firstPayment(BrandProfile $brand): void
    {
        $gift = Plans::referral();
        $new = DB::transaction(function () use ($brand) {
            $row = BrandProfile::query()->whereKey($brand->id)->lockForUpdate()->first();
            if ($row?->referred_by_id === null || $row->referral_rewarded_at !== null) {
                return null;
            }
            $row->forceFill(['referral_rewarded_at' => now()])->save();

            return $row;
        });
        $by = $new?->referredBy;
        if ($gift === null || $by === null || self::share($new, $by)) {
            return;
        }

        foreach ([[$new, $by], [$by, $new]] as [$gets, $other]) {
            $this->billing->giveMonths($gets, $gift['plan'], $gift['months'], 'referral', fromBrandId: $other->id);
            $time = $gift['months'] === 1 ? w('A free month') : w('{months} free months', ['months' => $gift['months']]);
            AppNotification::send($gets->user, 'plan_gift', w('{time} for you', ['time' => $time]), $gets->is($by)
                ? w('{brand} joined through your link and is on a plan now. Thank you.', ['brand' => $other->business_name])
                : w('You joined through {brand}, so you both get this.', ['brand' => $other->business_name]), '/settings/plan', $other->profileImageUrl(), $other->user);
        }
    }

    private static function share(BrandProfile $a, BrandProfile $b): bool
    {
        return TeamMember::query()->where('brand_profile_id', $a->id)->whereIn('user_id', TeamMember::query()->where('brand_profile_id', $b->id)->select('user_id'))->exists();
    }
}
