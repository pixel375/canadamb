<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BusinessMedia
{
    public const AUTOMATIC_APPROVAL = 'Published by policy';

    public static function enabled(): bool
    {
        return (bool) config('network.business_profile_media') && Schema::hasColumns('business_profile_media', ['id', 'business_id', 'author_id', 'reviewer_id', 'kind', 'image_path', 'thumbnail_path', 'image_sha256', 'thumbnail_sha256', 'status', 'review_note', 'created_at', 'updated_at']);
    }

    public static function reviewableBy(int $reviewer)
    {
        return DB::table('business_profile_media')->where('business_profile_media.author_id', '!=', $reviewer)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('business_memberships')
                ->whereColumn('business_memberships.business_id', 'business_profile_media.business_id')->where('user_id', $reviewer));
    }

    public static function approved(int $business): Collection
    {
        return self::enabled() ? self::approvedQuery($business)->orderBy('id')->get() : collect();
    }

    public static function approvedLogos(array $businesses): Collection
    {
        if ($businesses === [] || ! self::enabled()) {
            return collect();
        }

        return self::published()->whereIn('business_id', $businesses)->where('kind', 'logo')
            ->orderBy('id')->get()->groupBy('business_id')->map(fn ($rows) => $rows->first());
    }

    public static function approvedPhoto(int $business, int $media): ?object
    {
        return self::enabled() ? self::approvedQuery($business)->where('id', $media)->first() : null;
    }

    private static function approvedQuery(int $business): Builder
    {
        return self::published()->where('business_id', $business);
    }

    private static function published(): Builder
    {
        return DB::table('business_profile_media')->where('status', 'approved')
            ->where(fn (Builder $query) => $query->where(fn (Builder $manual) => $manual->whereNotNull('reviewer_id')->whereColumn('reviewer_id', '!=', 'author_id'))
                ->orWhere(fn (Builder $automatic) => $automatic->whereNull('reviewer_id')->where('review_note', self::AUTOMATIC_APPROVAL)));
    }

    public static function version(object $row): string
    {
        return hash('sha256', json_encode([$row->id, $row->status, $row->image_sha256, $row->thumbnail_sha256], JSON_THROW_ON_ERROR));
    }
}
