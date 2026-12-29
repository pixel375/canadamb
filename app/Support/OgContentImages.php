<?php

namespace App\Support;

use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class OgContentImages
{
    public function source(Site $site, string $kind, int $id): ?string
    {
        if ($site->status !== 'active' || $id < 1) {
            return null;
        }

        return match ($kind) {
            'marketplace' => $this->marketplace($site, $id),
            'real-estate' => $this->property($site, $id),
            'discussions' => $this->discussion($site, $id),
            'businesses' => $this->business($site, $id),
            // News, communities and events currently have no approved content photos.
            default => null,
        };
    }

    private function marketplace(Site $site, int $id): ?string
    {
        $marketplace = app(Marketplace::class);
        if (! $marketplace->enabled($site)) {
            return null;
        }

        $listing = $marketplace->visible($site)->setEagerLoads([])
            ->where('published_at', '<=', now())->find($id, ['id', 'user_id']);
        if (! $listing || AccountRestrictions::blocked($listing->user_id)) {
            return null;
        }

        $cover = $listing->media()->orderBy('id')->value('image_path');

        return $this->localImage(config('network.media_disk'), 'listings', $cover);
    }

    private function property(Site $site, int $id): ?string
    {
        // The private property preview has no shareable content photos.
        if (! config('network.real_estate_public_listings')) {
            return null;
        }

        $property = PublicProperties::visible($site)->find($id);
        if (! $property) {
            return null;
        }

        $photos = $property->photos();
        PublicProperties::approvedPhotos($photos);
        $cover = $photos->orderBy('id')->first();
        if (! $cover) {
            return null;
        }

        $digest = DB::table('property_publication_photos')->where([
            'property_listing_id' => $id,
            'property_photo_id' => $cover->id,
            'image_path' => $cover->image_path,
            'thumbnail_path' => $cover->thumbnail_path,
        ])->value('image_sha256');

        return is_string($digest) ? $this->localImage('local', 'property-drafts', $cover->image_path, $digest) : null;
    }

    private function discussion(Site $site, int $id): ?string
    {
        $community = app(Community::class);
        if (! $community->enabled($site, 'community')) {
            return null;
        }

        $thread = $community->threads($site->location_id)->setEagerLoads([])
            ->whereNotNull('author_id')->find($id);
        if (! $thread || AccountRestrictions::blocked($thread->author_id)) {
            return null;
        }

        foreach ($thread->photos()->orderBy('id')->get() as $photo) {
            $image = $this->localImage(DiscussionPhotos::DISK, DiscussionPhotos::DIRECTORY, $photo->image_path);
            if ($image !== null) {
                return $image;
            }
        }

        return null;
    }

    private function business(Site $site, int $id): ?string
    {
        $directory = app(BusinessDirectory::class);
        if (! $directory->enabled($site) || ! $directory->visible($site)->whereKey($id)->exists()) {
            return null;
        }

        $media = BusinessMedia::approved($id)->groupBy('kind');
        foreach (['cover', 'logo', 'gallery'] as $kind) {
            foreach ($media->get($kind, []) as $photo) {
                if ($photo->author_id === null || AccountRestrictions::blocked($photo->author_id)) {
                    continue;
                }

                $image = $this->localImage('local', 'business-media', $photo->image_path, $photo->image_sha256);
                if ($image !== null) {
                    return $image;
                }
            }
        }

        return null;
    }

    private function localImage(string $disk, string $directory, ?string $path, ?string $expectedHash = null): ?string
    {
        if ($path === null || ! ListingPhotos::readablePath($disk, $directory, $path, false)) {
            return null;
        }

        $file = Storage::disk($disk)->path($path);
        clearstatcache(true, $file);
        $size = @filesize($file);
        if ($size === false || $size < 1 || $size > 8 * 1024 * 1024) {
            return null;
        }

        $dimensions = @getimagesize($file);
        if (! $dimensions || $dimensions[2] !== IMAGETYPE_WEBP
            || $dimensions[0] < 1 || $dimensions[1] < 1 || max($dimensions[0], $dimensions[1]) > 1600) {
            return null;
        }

        if ($expectedHash !== null) {
            $actualHash = @hash_file('sha256', $file);
            if (! is_string($actualHash) || ! hash_equals($expectedHash, $actualHash)) {
                return null;
            }
        }

        return $file;
    }
}
