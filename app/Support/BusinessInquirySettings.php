<?php

namespace App\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BusinessInquirySettings
{
    public static function enabled(): bool
    {
        return MessagingExtensions::enabled() && (bool) config('network.business_inquiry_controls') && Schema::hasTable('business_inquiry_settings');
    }

    public static function reset(int $business): void
    {
        if (Schema::hasTable('business_inquiry_settings')) {
            DB::table('business_inquiry_settings')->where('business_id', $business)->delete();
        }
    }

    public static function preferences(Business $business, int $owner): array
    {
        $row = DB::table('business_inquiry_settings')->where('business_id', $business->id)->where('owner_id', $owner)->first();

        return ['business_inquiries' => (bool) ($row->business_inquiries ?? false), 'job_inquiries' => (bool) ($row->job_inquiries ?? false)];
    }

    public static function version(Business $business, int $owner, array $preferences): string
    {
        return hash('sha256', json_encode([$business->id, $owner, $preferences], JSON_THROW_ON_ERROR));
    }

    public static function accepts(Business $business, bool $job): bool
    {
        return self::recipient($business, $job) !== null;
    }

    // Return the same unique owner whose consent was checked, so a display
    // caller does not need to resolve the owner again. Submission still
    // independently validates ownership, consent and participant access.
    public static function recipient(Business $business, bool $job): ?int
    {
        if (! self::enabled()) {
            return null;
        }
        $owners = $business->members()->wherePivot('role', 'owner')->limit(2)->pluck('users.id');
        if ($owners->count() !== 1) {
            return null;
        }

        $owner = (int) $owners->first();
        $consent = DB::table('business_inquiry_settings')->where('business_id', $business->id)
            ->where('owner_id', $owner)->value($job ? 'job_inquiries' : 'business_inquiries');

        return $consent ? $owner : null;
    }
}
