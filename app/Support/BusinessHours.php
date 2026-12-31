<?php

namespace App\Support;

final class BusinessHours
{
    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    private const DAY = '(?:mon(?:day)?|tue(?:s(?:day)?)?|wed(?:nesday)?|thu(?:rs?(?:day)?)?|fri(?:day)?|sat(?:urday)?|sun(?:day)?)\.?';

    /**
     * Turn recognizable weekday schedules into rows while preserving any free-form
     * hours, holidays, departments, or service notes exactly as entered.
     */
    public static function display(?string $hours): array
    {
        $hours = trim($hours ?? '');
        if ($hours === '') {
            return ['days' => [], 'notes' => []];
        }

        $day = self::DAY;
        $range = "$day(?:\s*(?:[-–—]|\bto\b)\s*$day)?";
        $label = "(?:$range|weekdays|weekends|daily)";
        $schedule = "/(?:^|(?<=[,;.]))\h*($label(?:\h*(?:,|\/|&|\band\b)\h*$label)*)(?:\h*[:\-–]\h*|\h+)(.+?)(?=(?:[,;.]\h*$label\b)|$)/iu";
        $days = [];
        $notes = [];
        foreach (preg_split('/\R/u', $hours) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $scheduleLine = preg_replace('/^regular hours\h*:?\h*/iu', '', $line);
            $scheduleLine = preg_replace('/\bweekends and holidays closed\.?$/iu', 'Weekends closed', $scheduleLine, -1, $holidays);
            preg_match_all($schedule, $scheduleLine, $parts, PREG_SET_ORDER);
            $unparsed = trim(preg_replace($schedule, '', $scheduleLine), " \t;,.");
            if ($parts === [] || $unparsed !== '') {
                $notes[] = $line;

                continue;
            }

            $daily = [];
            foreach ($parts as [, $labels, $value]) {
                foreach (preg_split('/\h*(?:,|\/|&|\band\b)\h*/iu', $labels) as $entry) {
                    [$first, $last] = self::dayRange($entry);
                    if ($first > $last) {
                        $notes[] = $line;

                        continue 3;
                    }
                    $value = trim($value);
                    $value = match (strtolower(rtrim($value, '.'))) {
                        'closed' => 'Closed',
                        'unavailable', 'not available', 'unknown', 'n/a' => 'Unavailable',
                        default => $value,
                    };
                    for ($index = $first; $index <= $last; $index++) {
                        $daily[self::DAYS[$index]][] = $value;
                    }
                }
            }
            if ($holidays) {
                $notes[] = 'Holidays closed.';
            }
            foreach ($daily as $name => $values) {
                $days[$name] = array_merge($days[$name] ?? [], $values);
            }
        }

        $ordered = array_filter(array_replace(array_fill_keys(self::DAYS, []), $days));

        return ['days' => array_map(fn ($values) => array_values(array_unique($values)), $ordered), 'notes' => $notes];
    }

    private static function dayRange(string $entry): array
    {
        return match (strtolower($entry)) {
            'daily' => [0, 6],
            'weekdays' => [0, 4],
            'weekends' => [5, 6],
            default => self::specificRange($entry),
        };
    }

    private static function specificRange(string $entry): array
    {
        $ends = preg_split('/\h*(?:[-–—]|\bto\b)\h*/iu', $entry);

        return [self::dayIndex($ends[0]), self::dayIndex($ends[1] ?? $ends[0])];
    }

    private static function dayIndex(string $day): int
    {
        return array_search(strtolower(substr($day, 0, 3)), ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], true);
    }
}
