<?php

namespace App\Support;

use App\Models\CommunityEvent;
use Carbon\CarbonImmutable;

final class CalendarExport
{
    public static function event(CommunityEvent $event, ?int $reminder = null): string
    {
        return self::events([$event], $reminder);
    }

    public static function events(iterable $events, ?int $reminder = null): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//CanadaMB//Community Events//EN', 'CALSCALE:GREGORIAN'];
        foreach ($events as $event) {
            $lines = array_merge($lines, self::eventLines($event, $reminder));
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function eventLines(CommunityEvent $event, ?int $reminder): array
    {
        $lines = [
            'BEGIN:VEVENT', 'UID:event-'.$event->id.'@canadamb.ca',
            'DTSTAMP:'.CarbonImmutable::parse($event->updated_at, 'UTC')->utc()->format('Ymd\THis\Z'),
        ];
        if ($event->isDateOnly()) {
            $lines[] = 'DTSTART;VALUE=DATE:'.$event->localStart()->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$event->localEnd()->format('Ymd');
        } else {
            $lines[] = 'DTSTART:'.$event->localStart()->utc()->format('Ymd\THis\Z');
            if ($event->localEnd()) {
                $lines[] = 'DTEND:'.$event->localEnd()->utc()->format('Ymd\THis\Z');
            }
        }
        $lines = array_merge($lines, [
            'SUMMARY:'.self::escape($event->title),
            'DESCRIPTION:'.self::escape($event->body),
            'LOCATION:'.self::escape($event->venue.', '.$event->location->name.', Manitoba'),
            'STATUS:CONFIRMED',
        ]);
        // Only explicitly chosen alarms for timed events whose trigger is
        // still in the future. Date-only events have no assumed start time.
        if (in_array($reminder, [60, 1440], true) && ! $event->isDateOnly()
            && $event->localStart()->utc()->subMinutes($reminder)->isFuture()) {
            $lines = array_merge($lines, ['BEGIN:VALARM', 'ACTION:DISPLAY',
                'TRIGGER:-PT'.$reminder.'M', 'DESCRIPTION:Community event reminder', 'END:VALARM']);
        }
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    private static function escape(string $value): string
    {
        return str_replace([chr(92), "\r\n", "\r", "\n", ';', ','], [str_repeat(chr(92), 2), '\\n', '\\n', '\\n', '\\;', '\\,'], $value);
    }

    private static function fold(string $line): string
    {
        $parts = [];
        $limit = 75;
        while (strlen($line) > $limit) {
            $part = mb_strcut($line, 0, $limit, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
            $limit = 74;
        }
        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
