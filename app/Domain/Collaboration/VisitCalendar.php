<?php

namespace App\Domain\Collaboration;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;

/**
 * A confirmed visit for somebody's own calendar (user decision 2026-12-25):
 * the time, the address and a reminder. A file for Apple's and every other
 * calendar, links for Google's and Outlook's; the iPhone app uses the figures.
 */
final class VisitCalendar
{
    /** Most visits have no end; this is how long they are taken to last. */
    private const HOURS = 2;

    /** @return array{title: string, starts_at: string, ends_at: string, all_day: bool, place: string|null, note: string, url: string, file: string, google: string, outlook: string} */
    public static function of(Collaboration $c, string $party): array
    {
        [$from, $to, $allDay] = self::times($c);
        $title = self::title($c, $party);
        $place = $c->location?->remote ? null : $c->location?->formatted_address;
        $url = self::url($c, $party);
        $note = self::note($c, $url);
        // An all-day event ends on the day after its last one, in both calendars.
        $google = $allDay ? $from->format('Ymd').'/'.$to->format('Ymd') : $from->format('Ymd\THis\Z').'/'.$to->format('Ymd\THis\Z');
        $outlook = $allDay ? 'Y-m-d' : 'Y-m-d\TH:i:s\Z';

        return [
            'title' => $title,
            'starts_at' => $allDay ? $from->toDateString() : $from->toIso8601String(),
            'ends_at' => $allDay ? $to->toDateString() : $to->toIso8601String(),
            'all_day' => $allDay,
            'place' => $place,
            'note' => $note,
            'url' => $url,
            /** Good until the end of tomorrow: the link stays the same while somebody looks at the booking. */
            'file' => URL::temporarySignedRoute('api.v1.collaborations.calendar', now()->addDay()->endOfDay(), ['collaboration' => $c->code, 'party' => $party], false),
            'google' => 'https://calendar.google.com/calendar/render?'.http_build_query(array_filter(['action' => 'TEMPLATE', 'text' => $title, 'dates' => $google, 'location' => $place, 'details' => $note]), '', '&', PHP_QUERY_RFC3986),
            'outlook' => 'https://outlook.live.com/calendar/0/deeplink/compose?'.http_build_query(array_filter(['path' => '/calendar/action/compose', 'rru' => 'addevent', 'subject' => $title, 'startdt' => $from->format($outlook), 'enddt' => $to->format($outlook), 'allday' => $allDay ? 'true' : null, 'location' => $place, 'body' => $note]), '', '&', PHP_QUERY_RFC3986),
        ];
    }

    /** The file. Adding it again after the date has changed moves the event instead of making a second one. */
    public static function file(Collaboration $c, string $party): string
    {
        [$from, $to, $allDay] = self::times($c);
        $url = self::url($c, $party);
        $day = $allDay ? ';VALUE=DATE:' : ':';
        $format = $allDay ? 'Ymd' : 'Ymd\THis\Z';
        $title = self::title($c, $party);
        $reminder = fn (string $before) => ['BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:'.self::text($title), "TRIGGER:-{$before}", 'END:VALARM'];

        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.self::text((string) config('app.name')).'//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$c->code.'@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'SEQUENCE:'.$c->events()->where('type', 'rescheduled')->count(),
            'DTSTART'.$day.$from->format($format),
            'DTEND'.$day.$to->format($format),
            'SUMMARY:'.self::text($title),
            ...($c->location && ! $c->location->remote ? ['LOCATION:'.self::text((string) $c->location->formatted_address), 'GEO:'.(float) $c->location->latitude.';'.(float) $c->location->longitude] : []),
            'DESCRIPTION:'.self::text(self::note($c, $url)),
            'URL:'.$url,
            // The day before (at ten in the morning when it is any time that day), and two hours before.
            ...$reminder($allDay ? 'PT14H' : 'P1D'),
            ...($allDay ? [] : $reminder('PT2H')),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface, 2: bool} in UTC; for any time that day the day and the one after */
    private static function times(Collaboration $c): array
    {
        $slot = $c->slot;
        $from = $slot->starts_at->copy()->utc();
        if ($slot->any_time) {
            return [$from->startOfDay(), $from->copy()->addDay(), true];
        }

        return [$from, ($slot->ends_at?->copy()->utc() ?? $from->copy()->addHours(self::HOURS)), false];
    }

    private static function title(Collaboration $c, string $party): string
    {
        $with = $party === 'brand' ? (string) ($c->influencer->known_as ?: $c->influencer->user?->name) : (string) $c->brand->business_name;

        return $with.': '.($c->agreed()['title'] ?? $c->offer->displayName());
    }

    private static function url(Collaboration $c, string $party): string
    {
        return url(($party === 'brand' ? '/requests/' : '/bookings/').$c->code);
    }

    private static function note(Collaboration $c, string $url): string
    {
        $guests = max(0, (int) $c->party_size - 1);

        return implode("\n", array_filter([$c->slot?->any_from === null ? null : ucfirst($c->slot->anyTimeWords()), $guests > 0 ? ($guests === 1 ? w('With 1 guest') : w('With {guests} guests', ['guests' => $guests])) : null, $url]));
    }

    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $value);
    }

    /** At most 75 bytes a line, never through the middle of a letter. */
    private static function fold(string $line): string
    {
        $out = [];
        while (strlen($line) > 73) {
            $piece = mb_strcut($line, 0, 73, 'UTF-8');
            $out[] = $piece;
            $line = substr($line, strlen($piece));
        }

        return implode("\r\n ", [...$out, $line]);
    }
}
