<?php

namespace App\Support;

use App\Models\Business;
use Illuminate\Database\Eloquent\Builder as BusinessQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class BusinessMedia
{
    public const AUTOMATIC_APPROVAL = 'Published by policy';

    public const LOGO_STAGED = 'business.logo-staged';

    public static function enabled(): bool
    {
        return (bool) config('network.business_profile_media') && Schema::hasColumns('business_profile_media', ['id', 'business_id', 'author_id', 'reviewer_id', 'kind', 'image_path', 'thumbnail_path', 'image_sha256', 'thumbnail_sha256', 'status', 'review_note', 'created_at', 'updated_at']);
    }

    public static function reviewQueue()
    {
        return DB::table('business_profile_media');
    }

    public static function logoCandidates(?int $exceptMedia = null): BusinessQuery
    {
        return Business::where('status', 'active')
            ->whereHas('openLocations', fn ($branches) => $branches->whereNotNull('source_id')->whereNotNull('external_key'))
            ->whereNotExists(fn (Builder $media) => $media->selectRaw('1')->from('business_profile_media')
                ->whereColumn('business_profile_media.business_id', 'businesses.id')->where('kind', 'logo')
                ->whereIn('status', ['pending', 'approved', 'withdrawn'])
                ->when($exceptMedia !== null, fn ($query) => $query->where('id', '!=', $exceptMedia)));
    }

    public static function logoProvenance(?string $batch = null): Builder
    {
        return DB::table('audit_logs')->where('action', self::LOGO_STAGED)
            ->when($batch !== null, fn ($query) => $query->where('context->batch', $batch));
    }

    public static function logoBatch(Builder $media, string $batch): Builder
    {
        return $media->where('business_profile_media.kind', 'logo')
            ->whereExists(fn (Builder $query) => $query->selectRaw('1')->from('audit_logs as logo_provenance')
                ->where('logo_provenance.action', self::LOGO_STAGED)->where('logo_provenance.context->batch', $batch)
                ->whereColumn('logo_provenance.context->media', 'business_profile_media.id'));
    }

    public static function usesLogoDev(array $ids): bool
    {
        return $ids !== [] && self::logoProvenance()->where('context->provider', 'logo.dev')
            ->whereIn('context->media', $ids)->exists();
    }

    public static function initials(string $name): string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $name, $words);
        $letters = array_map(fn ($word) => mb_substr($word, 0, 1), array_slice($words[0], 0, 2));

        return $letters ? mb_strtoupper(implode('', $letters)) : '?';
    }

    public static function fileAttributes(array $paths): array
    {
        $disk = Storage::disk('local');
        $image = hash_file('sha256', $disk->path($paths['image_path']));
        $thumbnail = hash_file('sha256', $disk->path($paths['thumbnail_path']));
        if ($image === false || $thumbnail === false) {
            throw new RuntimeException('Could not verify stored business media.');
        }

        return array_intersect_key($paths, array_flip(['image_path', 'thumbnail_path']))
            + ['image_sha256' => $image, 'thumbnail_sha256' => $thumbnail];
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
            ->where(fn (Builder $query) => $query->where(fn (Builder $manual) => ModerationAccess::recordedReviewer($manual, 'business_profile_media.reviewer_id', 'business_profile_media.author_id', 'business-media', 'business_profile_media.id'))
                ->orWhere(fn (Builder $automatic) => $automatic->whereNull('reviewer_id')->where('review_note', self::AUTOMATIC_APPROVAL)));
    }

    public static function version(object $row): string
    {
        return hash('sha256', json_encode([$row->id, $row->status, $row->image_sha256, $row->thumbnail_sha256], JSON_THROW_ON_ERROR));
    }
}
