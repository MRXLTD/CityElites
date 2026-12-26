<?php

namespace App\Domain\Notices;

use App\Domain\Collaboration\Collaboration;
use App\Mail\NoticeMail;
use App\Models\AppNotification;
use App\Models\User;

/** The email that goes with an update, when its kind is switched on. */
final class NoticeEmails
{
    public static function send(User $to, AppNotification $notice, ?Collaboration $booking = null): void
    {
        $kind = NoticeKind::of((string) $notice->type);
        if ($kind === null || ! NoticeKind::hasEmail((string) $notice->type) || ! NoticeKind::wants($to, $kind, 'email')) {
            return;
        }
        $facts = $booking ? BookingFacts::of($booking, $to->isBrandSide() ? 'brand' : 'influencer') : [];
        $brand = $notice->brandToName($to);
        Outbox::send($to, new NoticeMail($to, $notice, $kind, $brand === null ? $facts : ['Brand' => $brand] + $facts));
    }
}
