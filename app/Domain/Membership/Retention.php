<?php

namespace App\Domain\Membership;

use App\Domain\Trust\Report;
use App\Models\CancelledCard;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** How long we keep what is about people: the periods stand in the privacy policy (resources/legal/privacy.md), so change both together. */
final class Retention
{
    public const CANCELLED_YEARS = 3;

    public const APPLICATION_YEARS = 2;

    public const CONTACT_YEARS = 2;

    public const REPORT_YEARS = 3;

    /** With an account goes what they sent us before they had one. */
    public static function forget(User $user): void
    {
        self::deleteApplications(MembershipRequest::query()->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [mb_strtolower((string) $user->email)]));
        ContactMessage::query()->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [mb_strtolower((string) $user->email)])->delete();
    }

    /** The brand goes, the person who opened it stays for their other brands. */
    public static function forgetBrand(User $account): void
    {
        self::deleteApplications(MembershipRequest::query()->where('user_id', $account->id));
    }

    /** Daily. */
    public static function sweep(): void
    {
        // The card number is never given out again, whoever had it.
        CancelledCard::query()->where('cancelled_at', '<', now()->subYears(self::CANCELLED_YEARS))->where('email', '!=', '')
            ->update(['name' => 'A former member', 'email' => '', 'username' => null, 'reason' => null]);
        self::deleteApplications(MembershipRequest::query()->whereNull('user_id')->whereIn('status', ['declined', 'waitlisted'])->where('reviewed_at', '<', now()->subYears(self::APPLICATION_YEARS)));
        ContactMessage::query()->where('created_at', '<', now()->subYears(self::CONTACT_YEARS))->delete();
        Report::query()->where('decided_at', '<', now()->subYears(self::REPORT_YEARS))->delete();
        DB::table('login_codes')->where('created_at', '<', now()->subDays(30))->delete();
    }

    /** @param \Illuminate\Database\Eloquent\Builder<MembershipRequest> $requests */
    private static function deleteApplications($requests): void
    {
        $requests->get()->each(function (MembershipRequest $r) {
            if ($r->proof_path) {
                Storage::disk('local')->delete($r->proof_path);
            }
            $r->delete();
        });
    }
}
