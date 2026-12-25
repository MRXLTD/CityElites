<?php

namespace App\Domain\Notices;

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
        if ($to->isSuspended() || $to->paused_at !== null || ! self::reachable((string) $to->email)) {
            return;
        }
        $send = function () use ($to, $mail) {
            try {
                Mail::to((string) $to->email, (string) $to->displayName())->send($mail);
            } catch (Throwable $e) {
                report($e);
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
