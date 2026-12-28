<?php

namespace App\Support;

use App\Models\CommunityThread;
use App\Models\CommunityThreadPhoto;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DiscussionPhotos
{
    public const DIRECTORY = 'discussion-photos';

    public const DISK = 'local';

    public const LIMIT = 5;

    public function __construct(private readonly ListingPhotos $images) {}

    public static function rules(): array
    {
        return [
            'photos' => ['sometimes', 'array', 'list', 'max:'.self::LIMIT],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
        ];
    }

    public function store(array $files): array
    {
        return $this->images->store($files, self::DIRECTORY, self::DISK);
    }

    public function delete(array $files): void
    {
        $this->images->delete($files, self::DISK, self::DIRECTORY);
    }

    // The caller holds the thread lock during the update.
    public function update(CommunityThread $thread, ?array $keep, array $uploads): array
    {
        if ($keep === null && $uploads === []) {
            return [];
        }
        $current = $thread->photos()->get()->keyBy('id');
        $keep = $keep === null ? $current->keys()->all() : array_map('intval', $keep);
        if (array_diff($keep, $current->keys()->all()) !== [] || count($keep) + count($uploads) > self::LIMIT) {
            throw ValidationException::withMessages(['photos' => 'Keep only photos from this discussion, with up to five photos total.']);
        }

        $removed = $current->except($keep);
        if ($removed->isNotEmpty()) {
            $thread->photos()->whereKey($removed->modelKeys())->delete();
            foreach ($current->only($keep)->values() as $position => $photo) {
                $photo->update(['position' => $position]);
            }
        }
        foreach ($uploads as $index => $photo) {
            $thread->photos()->create(array_replace($photo, ['position' => count($keep) + $index]));
        }

        return $removed->values()->toArray();
    }

    public function response(CommunityThreadPhoto $photo, bool $thumbnail): Response
    {
        $path = $thumbnail ? $photo->thumbnail_path : $photo->image_path;
        abort_unless(ListingPhotos::readablePath(self::DISK, self::DIRECTORY, $path, $thumbnail), 404);
        $bytes = @file_get_contents(Storage::disk(self::DISK)->path($path), false, null, 0, 8 * 1024 * 1024 + 1);
        abort_unless(is_string($bytes) && $bytes !== '' && strlen($bytes) <= 8 * 1024 * 1024, 404);

        // Re-check visibility on every fetch, including after moderation or withdrawal.
        return response($bytes, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store']);
    }
}
