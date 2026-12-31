<?php

namespace App\Support;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class ProfilePublicationReviews
{
    public const TABLE = 'profile_publication_reviews';

    public const LABELS = [
        'business' => 'Business profile',
        'branch' => 'Business location',
        'biography' => 'Member biography',
        'avatar' => 'Member photo',
    ];

    public static function pending(string $kind, int $subjectId)
    {
        return DB::table(self::TABLE)->where('kind', $kind)->where('subject_id', $subjectId);
    }

    public static function reviewQueue()
    {
        return DB::table(self::TABLE);
    }

    // Writers lock the subject before replacing or cancelling a submission.
    public static function queue(string $kind, int $subjectId, int $author, string $version, array $payload): void
    {
        self::discard($kind, $subjectId);
        $id = DB::table(self::TABLE)->insertGetId([
            'kind' => $kind, 'subject_id' => $subjectId, 'author_id' => $author,
            'version' => $version, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
        Audit::record('publication.profile-submitted', $author, context: ['kind' => $kind, 'review' => $id, 'subject' => $subjectId]);
    }

    public static function discard(string $kind, int $subjectId): bool
    {
        $query = self::pending($kind, $subjectId);
        $review = $kind === 'avatar' ? (clone $query)->first() : null;
        $deleted = $query->delete();
        if ($deleted && $review) {
            $photo = self::payload($review);
            DB::afterCommit(fn () => MemberAvatars::cleanup((object) $photo));
        }

        return $deleted > 0;
    }

    public static function payload(object $review): array
    {
        return json_decode($review->payload, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function biographyVersion(?string $text): string
    {
        return hash('sha256', (string) $text);
    }

    public static function saveBusiness(Business $business, int $author): void
    {
        $changedEmail = $business->isDirty('public_email');
        $business->save();
        if ($changedEmail) {
            BusinessChanges::invalidateContact($business->id);
        }
        Audit::record('business.profile-updated', $author, context: ['business' => $business->id]);
    }

    public static function saveBranch(BusinessLocation $branch, int $author): void
    {
        $branch->save();
        Audit::record('business.location-updated', $author, context: ['business' => $branch->business_id, 'branch' => $branch->id]);
    }

    public static function decide(int $id, User $reviewer, string $decision): void
    {
        DB::transaction(function () use ($id, $reviewer, $decision) {
            $initial = DB::table(self::TABLE)->where('id', $id)->firstOrFail();
            $businessId = match ($initial->kind) {
                'business' => $initial->subject_id,
                'branch' => BusinessLocation::findOrFail($initial->subject_id)->business_id,
                default => null,
            };
            $business = $businessId ? Business::lockForUpdate()->findOrFail($businessId) : null;
            if (! $business) {
                User::lockForUpdate()->findOrFail($initial->subject_id);
            }
            $review = DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->firstOrFail();
            $author = (int) $review->author_id;
            BusinessActors::reviewer($reviewer->id);
            ModerationAccess::authorizeSubmissionReview($reviewer->id, $author === $reviewer->id || $business?->members()->whereKey($reviewer->id)->exists(), 'profile-publication-review', $id);

            if ($decision === 'approved') {
                abort_unless(BusinessActors::eligible($author), 409);
                $payload = self::payload($review);
                if ($review->kind === 'branch') {
                    $branch = $business->openLocations()->lockForUpdate()->findOrFail($review->subject_id);
                    abort_unless($business->status === 'active' && BusinessActors::currentMember($business, $author, ['owner', 'manager'])
                        && hash_equals($branch->detailsVersion(), $review->version), 409);
                    self::saveBranch($branch->fill($payload), $author);
                } elseif ($business) {
                    abort_unless($business->status === 'active' && BusinessActors::currentMember($business, $author, ['owner', 'manager', 'editor'])
                        && hash_equals($business->profileVersion(), $review->version), 409);
                    self::saveBusiness($business->fill($payload), $author);
                } elseif ($review->kind === 'avatar') {
                    MemberAvatars::approve($author, $review->version, $payload);
                } else {
                    $previous = MemberProfiles::preferences($author, true);
                    abort_unless(MemberProfiles::enabled() && hash_equals(self::biographyVersion($previous['biography']), $review->version), 409);
                    DB::table('member_profile_preferences')->where('user_id', $author)->update([
                        'biography' => $payload['biography'], 'revision' => $previous['revision'] + 1, 'updated_at' => now(),
                    ]);
                }
            }
            self::discard($review->kind, (int) $review->subject_id);
            OwnerNotifications::record($author, $business ? 'business-profile-edit' : 'member-profile', $business?->id ?? (int) $review->subject_id, $decision);
            Audit::record('publication.profile-'.$decision, $reviewer->id, context: ['review' => $id, 'kind' => $review->kind, 'subject' => (int) $review->subject_id]);
        }, attempts: 3);
    }

    public static function photo(int $id)
    {
        $review = self::reviewQueue()->where('kind', 'avatar')->where('id', $id)->firstOrFail();
        $photo = self::payload($review);
        $path = $photo['thumbnail_path'];
        abort_unless(ListingPhotos::readablePath('local', MemberAvatars::DIRECTORY, $path, true), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
