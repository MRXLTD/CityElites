<?php

namespace App\Domain\Ops;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Throwable;

/** How many emails left each day, and how many the mail server refused (Admin → Health). */
final class EmailCount
{
    public static function watch(): void
    {
        app('events')->listen(MessageSent::class, fn () => self::add('sent'));
    }

    public static function failed(): void
    {
        self::add('failed');
    }

    /** @param 'sent'|'failed' $what */
    private static function add(string $what): void
    {
        try {
            DB::statement("INSERT INTO email_days (day, {$what}) VALUES (?, 1) ON CONFLICT (day) DO UPDATE SET {$what} = email_days.{$what} + 1", [today()->toDateString()]);
        } catch (Throwable $e) {
            // Counting never stands in the way of an email.
        }
    }

    /** @return array{sent: int, failed: int} the last so many days, today included */
    public static function last(int $days): array
    {
        $row = DB::table('email_days')->where('day', '>', today()->subDays($days)->toDateString())->selectRaw('COALESCE(SUM(sent), 0) as sent, COALESCE(SUM(failed), 0) as failed')->first();

        return ['sent' => (int) $row->sent, 'failed' => (int) $row->failed];
    }
}
