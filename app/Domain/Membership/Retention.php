<?php

namespace App\Domain\Membership;

use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\Removal;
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

    /** The days on which a member used the app: a year, and a month to compare it with. */
    public const USAGE_MONTHS = 13;

    /** A postal address for a gift, after it has arrived or come to nothing (CollaborationMachine::sweep). */
    public const GIFT_ADDRESS_DAYS = 30;

    /** Pictures added to a delivery that was never handed in. */
    public const LEFT_PICTURES_DAYS = 60;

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
        // The card number and the username are never given out again, whoever had them.
        CancelledCard::query()->where('cancelled_at', '<', now()->subYears(self::CANCELLED_YEARS))->where('email', '!=', '')
            ->update(['name' => 'A former member', 'email' => '', 'reason' => null]);
        self::deleteApplications(MembershipRequest::query()->whereNull('user_id')->whereIn('status', ['declined', 'waitlisted'])->where('reviewed_at', '<', now()->subYears(self::APPLICATION_YEARS)));
        // Somebody whose account waited for that answer goes with it.
        MembershipRequest::query()->whereNotNull('user_id')->where('status', 'declined')->where('reviewed_at', '<', now()->subYears(self::APPLICATION_YEARS))->with('user.brandProfile')->get()
            ->filter(fn (MembershipRequest $r) => $r->user && $r->user->membershipRequest()?->is($r) && ($r->user->brandProfile ? $r->user->brandProfile->declined_at !== null : ! $r->user->isApproved()))
            ->each(fn (MembershipRequest $r) => app(Removal::class)->user($r->user));
        ContactMessage::query()->where('created_at', '<', now()->subYears(self::CONTACT_YEARS))->delete();
        Report::query()->where('decided_at', '<', now()->subYears(self::REPORT_YEARS))->delete();
        DB::table('login_codes')->where('created_at', '<', now()->subDays(30))->delete();
        DB::table('member_days')->where('day', '<', now()->subMonths(self::USAGE_MONTHS)->toDateString())->delete();
        // One by one: each takes its file along.
        DeliveryItem::query()->whereNull('sent_at')->where('created_at', '<', now()->subDays(self::LEFT_PICTURES_DAYS))->get()->each->delete();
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
