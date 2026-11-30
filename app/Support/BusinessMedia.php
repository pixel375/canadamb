<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BusinessMedia
{
    public static function enabled(): bool
    {
        return (bool) config('network.business_profile_media') && Schema::hasColumns('business_profile_media', ['id', 'business_id', 'author_id', 'reviewer_id', 'kind', 'image_path', 'thumbnail_path', 'image_sha256', 'thumbnail_sha256', 'status', 'review_note', 'created_at', 'updated_at']);
    }

    public static function approved(int $business): Collection
    {
        return self::enabled() ? DB::table('business_profile_media')->where('business_id', $business)->where('status', 'approved')
            ->whereNotNull('reviewer_id')->whereColumn('reviewer_id', '!=', 'author_id')->orderBy('id')->get() : collect();
    }

    public static function version(object $row): string
    {
        return hash('sha256', json_encode([$row->id, $row->status, $row->image_sha256, $row->thumbnail_sha256], JSON_THROW_ON_ERROR));
    }
}
