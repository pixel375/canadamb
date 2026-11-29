<?php

namespace App\Support;

use DateTimeImmutable;

final class NewcomerContactReview
{
    public static function inspect(array $record): array
    {
        $overridden = array_key_exists('contact_checked_on', $record) || array_key_exists('contact_review_due', $record);
        $checked = self::strictDate($overridden ? ($record['contact_checked_on'] ?? null) : config('newcomers.checked_on'));
        $due = self::strictDate($overridden ? ($record['contact_review_due'] ?? null) : config('newcomers.office_review_due'));
        $today = today('America/Winnipeg')->toDateString();
        $valid = $checked !== null && $due !== null && $checked->format('Y-m-d') <= $today
            && $due > $checked && $due <= $checked->modify('+7 days');

        return [
            'checked_on' => $checked?->format('Y-m-d'),
            'review_due' => $due?->format('Y-m-d'),
            'status' => ! $valid ? 'invalid' : ($today < $due->format('Y-m-d') ? 'current' : 'expired'),
            'independent' => $overridden,
        ];
    }

    private static function strictDate(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
