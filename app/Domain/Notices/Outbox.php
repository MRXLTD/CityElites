<?php

namespace App\Domain\Notices;

use App\Domain\Ops\EmailCount;
use App\Domain\Words\Words;
use App\Models\User;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails nobody waits for. They leave once the answer is out, and a mail
 * server in trouble never breaks the action behind them. (Codes and links
 * somebody is waiting for are sent at once, with Mail itself.)
 */
final class Outbox
{
    /** Names that can never receive mail (RFC 2606): demo and test accounts have such addresses. */
    private const NOWHERE = '/(\.|@)(test|example|invalid|localhost)$|@example\.(com|net|org)$/i';

    public static function send(User $to, Mailable $mail): void
    {
        $box = $to->isSuspended() || $to->paused_at !== null ? null : $to->mailbox();
        if ($box !== null) {
            self::to((string) $box->email, $mail, (string) $box->displayName());
        }
    }

    /** To an address, member or not: what they have to know whatever their account is. */
    public static function to(string $email, Mailable $mail, ?string $name = null): void
    {
        if ($email === '' || ! self::reachable($email)) {
            return;
        }
        $asked = app()->getLocale();
        $send = function () use ($email, $name, $mail, $asked) {
            try {
                // A member reads it in their language, anybody else in the one of the page they are on.
                Mail::to($email, $name)->locale(Words::ofEmail($email) ?? $asked)->send($mail);
            } catch (Throwable $e) {
                report($e);
                EmailCount::failed();
            }
        };

        // The hourly and daily jobs have no answer to wait for.
        app()->runningInConsole() && ! app()->runningUnitTests() ? $send() : \Illuminate\Support\defer($send);
    }

    public static function reachable(string $email): bool
    {
        return config('mail.reserved_addresses') || preg_match(self::NOWHERE, $email) !== 1;
    }
}
