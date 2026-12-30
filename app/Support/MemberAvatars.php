<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class MemberAvatars
{
    public const DIRECTORY = 'member-avatars';

    public static function enabled(): bool
    {
        return (bool) config('network.member_avatars') && MemberProfiles::enabled()
            && Schema::hasColumns('member_avatars', ['user_id', 'image_path', 'thumbnail_path', 'thumbnail_sha256', 'generation', 'updated_at']);
    }

    public static function stored(int $member): ?object
    {
        return Schema::hasTable('member_avatars') ? self::record($member) : null;
    }

    public static function record(int $member, bool $lock = false): ?object
    {
        $query = DB::table('member_avatars')->where('user_id', $member);

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    public static function version(?object $row): string
    {
        return hash('sha256', $row?->generation ?? 'no-picture');
    }

    public static function visible(User $member): ?object
    {
        if (! self::enabled() || ! $member->hasVerifiedEmail() || AccountRestrictions::blocked($member->id)) {
            return null;
        }
        $row = self::record($member->id);

        return $row && $row->thumbnail_path && $row->thumbnail_sha256 ? $row : null;
    }

    public static function response(User $member)
    {
        $row = self::visible($member);
        abort_unless($row && ListingPhotos::readablePath('local', self::DIRECTORY, $row->thumbnail_path, true), 404);
        $bytes = @file_get_contents(Storage::disk('local')->path($row->thumbnail_path), false, null, 0, 512 * 1024 + 1);
        abort_unless(is_string($bytes) && strlen($bytes) <= 512 * 1024 && hash_equals($row->thumbnail_sha256, hash('sha256', $bytes)), 404);

        return response($bytes, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
    }

    public static function replace(User $member, Request $request): bool
    {
        abort_unless(self::enabled(), 404);
        abort_unless($member->hasVerifiedEmail() && ! AccountRestrictions::blocked($member->id), 403);
        $data = $request->validate(['avatar_version' => 'required|string|size:64',
            'photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:5120']);
        $photos = app(ListingPhotos::class);
        $new = $photos->store([$data['photo']], self::DIRECTORY, 'local');
        try {
            $digest = hash_file('sha256', Storage::disk('local')->path($new[0]['thumbnail_path']));
            abort_unless(is_string($digest), 503);
            $published = DB::transaction(function () use ($member, $data, $new, $digest) {
                User::lockForUpdate()->findOrFail($member->id);
                abort_unless(BusinessActors::eligible($member->id), 403);
                $row = self::record($member->id, true);
                abort_unless(hash_equals(self::version($row), $data['avatar_version']), 409);
                $photo = [
                    'image_path' => $new[0]['image_path'], 'thumbnail_path' => $new[0]['thumbnail_path'],
                    'thumbnail_sha256' => $digest,
                ];
                if (! PublicationPolicy::allows('member_avatars', $member, null, $row?->image_path ? 'edit' : 'create')) {
                    ProfilePublicationReviews::queue('avatar', $member->id, $member->id, $data['avatar_version'], $photo);

                    return false;
                }
                ProfilePublicationReviews::discard('avatar', $member->id);
                self::publish($member->id, $photo, $row);

                return true;
            }, attempts: 3);
        } catch (Throwable $exception) {
            // Do not delete a file if commit outcome is ambiguous; inventory can
            // flag an unreferenced file for review later.
            try {
                $pending = ProfilePublicationReviews::pending('avatar', $member->id)->first();
                if (! DB::table('member_avatars')->where('image_path', $new[0]['image_path'])->exists()
                    && (! $pending || ProfilePublicationReviews::payload($pending)['image_path'] !== $new[0]['image_path'])) {
                    $photos->delete($new, 'local', self::DIRECTORY);
                }
            } catch (Throwable $cleanup) {
                report($cleanup);
            }
            throw $exception;
        }

        return $published;
    }

    public static function approve(int $member, string $version, array $photo): void
    {
        $current = self::record($member, true);
        abort_unless(self::enabled() && hash_equals(self::version($current), $version), 409);
        abort_unless(ListingPhotos::readablePath('local', self::DIRECTORY, $photo['image_path'], false)
            && ListingPhotos::readablePath('local', self::DIRECTORY, $photo['thumbnail_path'], true)
            && hash_equals($photo['thumbnail_sha256'], (string) hash_file('sha256', Storage::disk('local')->path($photo['thumbnail_path']))), 409);
        self::publish($member, $photo, $current);
    }

    private static function publish(int $member, array $photo, ?object $previous): void
    {
        DB::table('member_avatars')->updateOrInsert(['user_id' => $member], $photo + [
            'generation' => Str::uuid()->toString(), 'updated_at' => now(),
        ]);
        Audit::record('user.avatar-updated', $member);
        if ($previous) {
            DB::afterCommit(fn () => self::cleanup($previous));
        }
    }

    public static function remove(User $member, Request $request): void
    {
        // Removal remains available when uploads are disabled, provided the
        // previously collected record still exists.
        abort_unless(Schema::hasTable('member_avatars'), 404);
        $data = $request->validate(['avatar_version' => 'required|string|size:64']);
        $previous = DB::transaction(function () use ($member, $data) {
            User::lockForUpdate()->findOrFail($member->id);
            $row = self::record($member->id, true);
            abort_unless(hash_equals(self::version($row), $data['avatar_version']), 409);
            $cancelled = ProfilePublicationReviews::discard('avatar', $member->id);
            abort_unless($row || $cancelled, 409);
            if (! $row) {
                return null;
            }
            DB::table('member_avatars')->where('user_id', $member->id)->update([
                'image_path' => null, 'thumbnail_path' => null, 'thumbnail_sha256' => null,
                'generation' => Str::uuid()->toString(), 'updated_at' => now(),
            ]);
            Audit::record('user.avatar-removed', $member->id);

            return $row;
        }, attempts: 3);
        if ($previous) {
            self::cleanup($previous);
        }
    }

    public static function cleanup(object $row): void
    {
        // The reference change has already committed. Cleanup is best effort;
        // inventory can flag orphaned files without making a successful save fail.
        try {
            foreach (['image_path', 'thumbnail_path'] as $field) {
                $path = $row->{$field};
                if (is_string($path) && ! DB::table('member_avatars')->where('image_path', $path)->orWhere('thumbnail_path', $path)->exists()) {
                    app(ListingPhotos::class)->delete([[$field => $path]], 'local', self::DIRECTORY);
                }
            }
        } catch (Throwable $cleanup) {
            report($cleanup);
        }
    }
}
