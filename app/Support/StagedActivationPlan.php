<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StagedActivationPlan
{
    private const REVIEWED_EMAIL_MIGRATION = '2026_12_09_000042_create_transactional_email_tables';

    private const REVIEWED_EMAIL_BLOB = '382c75623bc1b0e46a2ad964632a96641699ef69';

    private const REVIEWED_WEATHER_MIGRATION = '2026_12_09_000043_create_member_weather_preferences';

    private const REVIEWED_WEATHER_BLOB = 'a6286958a2a18a014f5a20a09c5913d456f0d044';

    private const REVIEWED_CATEGORY_MIGRATION = '2026_12_10_000044_add_hunting_trapping_listing_category';

    private const REVIEWED_CATEGORY_BLOB = 'e9ffa7700b659e24aa446d4057e220b287669807';

    private const REVIEWED_FOOD_MIGRATION = '2026_12_13_000045_add_food_listing_category';

    private const REVIEWED_FOOD_BLOB = 'aa1321a9b6565f0545de76ac99de156f59c60102';

    private const REVIEWED_MEMBER_IP_MIGRATION = '2026_12_24_210000_create_member_ip_records_table';

    private const REVIEWED_MEMBER_IP_BLOB = '6efe76ad6261f6460e3effc09902a73390901ad6';

    private const REVIEWED_DISCUSSION_PHOTO_MIGRATION = '2026_12_28_230000_create_community_thread_photos_table';

    private const REVIEWED_DISCUSSION_PHOTO_BLOB = 'b2f658a833842efd3ea422b92b05263d54635ad4';

    private const REVIEWED_JOB_APPLICATION_MIGRATION = '2026_12_29_000001_add_job_application_methods';

    private const REVIEWED_JOB_APPLICATION_BLOB = 'a5ad9e00317997000839d38e2f78a848453f09f9';

    private const REVIEWED_PROFILE_REVIEW_MIGRATION = '2026_12_30_000002_create_profile_publication_reviews';

    private const REVIEWED_PROFILE_REVIEW_BLOB = 'd6a881e438056592d16064ca5835906ae6c4f74e';

    private const REVIEWED_HOMEPAGE_MIGRATION = '2026_12_30_000001_add_homepage_preferences_to_users';

    private const REVIEWED_HOMEPAGE_BLOB = '50757c4f1362be0545240c2a1d1a8b0251314c7f';

    private const REVIEWED_BUSINESS_LOCATION_MIGRATION = '2026_12_31_000001_add_business_location_ownership';

    private const REVIEWED_BUSINESS_LOCATION_BLOB = '936f1003fcb2d33fae4586127ffa1f7e060edd7d';

    public static function inspect(bool $reviewedEmailSchema = false, bool $reviewedWeatherSchema = false, bool $reviewedCategory = false, bool $reviewedMemberIp = false, bool $reviewedNewsSchema = false, bool $reviewedDiscussionPhotos = false, bool $reviewedJobApplications = false, bool $reviewedHomepage = false, bool $reviewedProfileReview = false, bool $reviewedBusinessLocation = false): array
    {
        $features = StagedFeatures::inspect();
        $review = OtherRuralSchema::inspect();
        $migrations = [];
        $blockers = $review['blockers'];
        $files = [];
        foreach (glob(database_path('proposed-migrations/*.php')) ?: [] as $path) {
            $name = basename($path, '.php');
            $digest = hash_file('sha256', $path);
            if ($digest === false) {
                $blockers[] = 'Unreadable proposal file: '.$name;
            }
            $files[$name] = $digest;
        }
        ksort($files);
        foreach ($features as $flag => $feature) {
            $name = $feature['migration'];
            $migrations[$name] ??= ['group' => $feature['group'], 'sha256' => $files[$name] ?? null, 'recorded' => $feature['recorded'], 'schema_ready' => true, 'drift' => false, 'flags' => []];
            $migrations[$name]['schema_ready'] = $migrations[$name]['schema_ready'] && $feature['schema_ready'];
            $migrations[$name]['drift'] = $migrations[$name]['drift'] || $feature['drift'];
            $migrations[$name]['flags'][$flag] = ['configured' => $feature['configured'], 'ready' => $feature['ready'], 'dependencies' => $feature['dependencies'], 'state' => $feature['state'], 'problems' => $feature['problems']];
            if ($feature['drift'] || ($feature['configured'] && ! $feature['ready'])) {
                $blockers[] = 'Schema or activation mismatch: '.$flag;
            }
            if ($feature['group'] === 'unclassified') {
                $blockers[] = 'Unclassified proposal: '.$name;
            }
        }
        ksort($migrations);
        foreach ($migrations as &$migration) {
            $migration['state'] = match (true) {
                $migration['schema_ready'] => 'Recorded schema present',
                $migration['recorded'] => 'Recorded but incomplete schema',
                $migration['drift'] => 'Unrecorded or partial schema',
                default => 'Not applied',
            };
        }
        unset($migration);
        $ids = array_map(fn ($name) => explode('_', $name)[3] ?? '', array_keys($migrations));
        $expected = array_merge(StagedFeatures::CORE_IDS, StagedFeatures::COMMERCIAL_IDS);
        sort($ids);
        sort($expected);
        if ($ids !== $expected) {
            $blockers[] = 'Proposal membership differs from the frozen Section K inventory';
        }
        foreach (array_diff(array_keys($files), array_keys($migrations)) as $unknown) {
            $blockers[] = 'Unreviewed proposal file: '.$unknown;
        }
        foreach (array_diff(array_keys($migrations), array_keys($files)) as $missing) {
            $blockers[] = 'Missing proposal file: '.$missing;
        }
        $table = config('database.migrations.table', 'migrations');
        $newsSchema = NewsAutomationSchema::inspect(
            Schema::hasTable($table) ? DB::table($table)->pluck('migration')->all() : [],
            $reviewedNewsSchema && ! $reviewedEmailSchema && ! $reviewedWeatherSchema && ! $reviewedCategory && ! $reviewedMemberIp,
        );
        if ($newsSchema['state'] === 'blocked') {
            $blockers[] = 'News automation schema or exact reviewed migration files differ';
        }
        $discussionPhotosRecorded = false;
        $jobApplicationsRecorded = false;
        $homepagePreferencesRecorded = false;
        $profileReviewRecorded = false;
        $businessLocationRecorded = false;
        if (! Schema::hasTable($table)) {
            $blockers[] = 'Missing migration history';
        } else {
            $history = DB::table($table)->pluck('migration')->all();
            if (count($history) !== count(array_unique($history))) {
                $blockers[] = 'Duplicate recorded migration; reconcile history';
            }
            $standard = array_map(fn ($path) => basename($path, '.php'), glob(database_path('migrations/*.php')) ?: []);
            $missingStandard = array_values(array_diff($standard, $history));
            $jobsOnly = $reviewedJobApplications && ! ($reviewedEmailSchema || $reviewedWeatherSchema || $reviewedCategory || $reviewedMemberIp || $reviewedNewsSchema || $reviewedDiscussionPhotos);
            $allowedPending = $reviewedJobApplications
                ? self::allowedPendingJobApplications($missingStandard, $jobsOnly)
                : (self::allowedPendingEmailSchema($missingStandard, $reviewedEmailSchema && ! $reviewedWeatherSchema && ! $reviewedCategory && ! $reviewedMemberIp)
                    || self::allowedPendingWeatherSchema($missingStandard, $reviewedWeatherSchema && ! $reviewedEmailSchema && ! $reviewedCategory && ! $reviewedMemberIp)
                    || self::allowedPendingCategory($missingStandard, $reviewedCategory && ! $reviewedEmailSchema && ! $reviewedWeatherSchema && ! $reviewedMemberIp)
                    || self::allowedPendingMemberIp($missingStandard, $reviewedMemberIp && ! $reviewedEmailSchema && ! $reviewedWeatherSchema && ! $reviewedCategory)
                    || ($newsSchema['state'] === 'reviewed_pending' && $missingStandard === array_keys(NewsAutomationSchema::MIGRATIONS))
                    || self::allowedPendingDiscussionPhotos($missingStandard, $reviewedDiscussionPhotos && ! $reviewedEmailSchema && ! $reviewedWeatherSchema && ! $reviewedCategory && ! $reviewedMemberIp && ! $reviewedNewsSchema));
            if ($reviewedHomepage) {
                $allowedPending = ! ($reviewedEmailSchema || $reviewedWeatherSchema || $reviewedCategory || $reviewedMemberIp
                    || $reviewedNewsSchema || $reviewedDiscussionPhotos || $reviewedJobApplications)
                    && self::allowedPendingHomepage($missingStandard);
            }
            if ($reviewedProfileReview) {
                $allowedPending = ! ($reviewedEmailSchema || $reviewedWeatherSchema || $reviewedCategory || $reviewedMemberIp
                    || $reviewedNewsSchema || $reviewedDiscussionPhotos || $reviewedJobApplications || $reviewedHomepage)
                    && self::allowedPendingProfileReview($missingStandard);
            }
            if ($reviewedBusinessLocation) {
                $allowedPending = ! ($reviewedEmailSchema || $reviewedWeatherSchema || $reviewedCategory || $reviewedMemberIp
                    || $reviewedNewsSchema || $reviewedDiscussionPhotos || $reviewedJobApplications || $reviewedHomepage || $reviewedProfileReview)
                    && self::allowedPendingBusinessLocation($missingStandard);
            }
            if ($missingStandard !== [] && ! $allowedPending) {
                $blockers[] = 'Standard migration history incomplete; reconcile before ordinary update';
            }
            if (in_array(self::REVIEWED_MEMBER_IP_MIGRATION, $history, true)
                && ! Schema::hasColumns('member_ip_records', ['user_id', 'registered_ip', 'last_ip'])) {
                $blockers[] = 'Recorded member IP schema is incomplete';
            }
            $discussionPhotosRecorded = in_array(self::REVIEWED_DISCUSSION_PHOTO_MIGRATION, $history, true);
            if ($discussionPhotosRecorded && (! Schema::hasColumns('community_thread_photos', ['id', 'thread_id', 'image_path', 'thumbnail_path', 'position'])
                || ! Schema::hasIndex('community_thread_photos', ['thread_id', 'position'], 'unique')
                || ! Schema::hasIndex('community_thread_photos', ['image_path'], 'unique')
                || ! Schema::hasIndex('community_thread_photos', ['thumbnail_path'], 'unique'))) {
                $blockers[] = 'Recorded discussion photo schema is incomplete';
            }
            $jobApplicationsRecorded = in_array(self::REVIEWED_JOB_APPLICATION_MIGRATION, $history, true);
            if ($jobApplicationsRecorded && ! Schema::hasColumns('job_postings', ['application_email', 'application_messaging'])) {
                $blockers[] = 'Recorded job application schema is incomplete';
            }
            $profileReviewRecorded = in_array(self::REVIEWED_PROFILE_REVIEW_MIGRATION, $history, true);
            if ($profileReviewRecorded && ! Schema::hasColumns('profile_publication_reviews', ['id', 'author_id', 'kind', 'subject_id', 'version', 'payload', 'created_at'])) {
                $blockers[] = 'Recorded profile publication review schema is incomplete';
            }
            $businessLocationRecorded = in_array(self::REVIEWED_BUSINESS_LOCATION_MIGRATION, $history, true);
            if ($businessLocationRecorded && (! Schema::hasColumn('businesses', 'consolidated_into_id')
                || ! Schema::hasColumns('business_locations', ['website', 'public_email', 'phone', 'hours'])
                || ! Schema::hasColumns('business_claims', ['branch_scope', 'awarded_business_id']))) {
                $blockers[] = 'Recorded business location schema is incomplete';
            }
            $homepagePreferencesRecorded = in_array(self::REVIEWED_HOMEPAGE_MIGRATION, $history, true);
            if ($homepagePreferencesRecorded && ! Schema::hasColumn('users', 'homepage_hidden_sections')) {
                $blockers[] = 'Recorded homepage preferences schema is incomplete';
            }
            if (array_intersect($standard, array_keys($migrations)) !== []) {
                $blockers[] = 'Proposed migration also present in standard directory; reviewed promotion required';
            }
            $known = array_merge(array_keys($migrations), array_keys(OtherRuralSchema::MIGRATIONS), $standard);
            if (app()->isProduction() && MemberProfileRelease::approved()) {
                $known = array_merge($known, MemberProfileRelease::recognizedNames());
                $blockers = array_merge($blockers, MemberProfileRelease::blockers());
            }
            if (array_diff($history, $known) !== []) {
                $blockers[] = 'Unrecognized recorded migration; reconcile history';
            }
        }
        if (config('network.commercial_trial_export') && ! ($features['commercial_planning_records']['configured'] && $features['commercial_planning_records']['ready'])) {
            $blockers[] = 'Commercial trial export requires recorded and enabled commercial planning';
        }

        return [
            'mode' => 'read-only; no approval or activation',
            'core_count' => count(array_filter($migrations, fn ($item) => $item['group'] === 'core')),
            'commercial_count' => count(array_filter($migrations, fn ($item) => $item['group'] === 'commercial')),
            'manifest_sha256' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR)),
            'migrations' => $migrations,
            'other_rural_review' => $review,
            'news_automation_schema' => $newsSchema,
            'discussion_photos_recorded' => $discussionPhotosRecorded,
            'job_applications_recorded' => $jobApplicationsRecorded,
            'homepage_preferences_recorded' => $homepagePreferencesRecorded,
            'profile_review_recorded' => $profileReviewRecorded,
            'business_location_recorded' => $businessLocationRecorded,
            'blockers' => array_values(array_unique($blockers)),
        ];
    }

    private static function allowedPendingEmailSchema(array $missing, bool $approved): bool
    {
        if (! $approved || $missing !== [self::REVIEWED_EMAIL_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || ! filled(config('network.prelaunch_password_hash'))
            || Schema::hasTable('member_email_preferences') || Schema::hasTable('transactional_email_events')) {
            return false;
        }

        $path = database_path('migrations/'.self::REVIEWED_EMAIL_MIGRATION.'.php');
        $source = is_file($path) && ! is_link($path) ? file_get_contents($path) : false;

        return $source !== false && hash_equals(self::REVIEWED_EMAIL_BLOB, sha1('blob '.strlen($source)."\0".$source));
    }

    private static function allowedPendingCategory(array $missing, bool $approved): bool
    {
        $reviewed = match ($missing) {
            [self::REVIEWED_CATEGORY_MIGRATION] => [self::REVIEWED_CATEGORY_MIGRATION, self::REVIEWED_CATEGORY_BLOB, 'hunting-trapping'],
            [self::REVIEWED_FOOD_MIGRATION] => [self::REVIEWED_FOOD_MIGRATION, self::REVIEWED_FOOD_BLOB, 'food'],
            default => null,
        };
        if (! $approved || $reviewed === null
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || ! Schema::hasColumns('listing_categories', ['slug', 'name'])
            || ! Schema::hasColumn('listings', 'category')
            || DB::table('listing_categories')->where('slug', $reviewed[2])->exists()) {
            return false;
        }

        $path = database_path('migrations/'.$reviewed[0].'.php');
        $source = is_file($path) && ! is_link($path) ? file_get_contents($path) : false;

        return $source !== false && hash_equals($reviewed[1], sha1('blob '.strlen($source)."\0".$source));
    }

    private static function allowedPendingMemberIp(array $missing, bool $approved): bool
    {
        if (! $approved || $missing !== [self::REVIEWED_MEMBER_IP_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || ! Schema::hasColumn('users', 'id') || Schema::hasTable('member_ip_records')) {
            return false;
        }

        $path = database_path('migrations/'.self::REVIEWED_MEMBER_IP_MIGRATION.'.php');
        $source = is_file($path) && ! is_link($path) ? file_get_contents($path) : false;

        return $source !== false && hash_equals(self::REVIEWED_MEMBER_IP_BLOB, sha1('blob '.strlen($source)."\0".$source));
    }

    private static function allowedPendingDiscussionPhotos(array $missing, bool $approved): bool
    {
        if (! $approved || $missing !== [self::REVIEWED_DISCUSSION_PHOTO_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || ! Schema::hasColumns('community_threads', ['id', 'author_id', 'status']) || Schema::hasTable('community_thread_photos')) {
            return false;
        }

        $path = database_path('migrations/'.self::REVIEWED_DISCUSSION_PHOTO_MIGRATION.'.php');
        $source = is_file($path) && ! is_link($path) ? file_get_contents($path) : false;

        return $source !== false && hash_equals(self::REVIEWED_DISCUSSION_PHOTO_BLOB, sha1('blob '.strlen($source)."\0".$source));
    }

    private static function allowedPendingJobApplications(array $missing, bool $approved): bool
    {
        if (! $approved || $missing !== [self::REVIEWED_JOB_APPLICATION_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || ! Schema::hasColumns('job_postings', ['id', 'apply_url'])
            || Schema::hasColumn('job_postings', 'application_email') || Schema::hasColumn('job_postings', 'application_messaging')) {
            return false;
        }

        $path = database_path('migrations/'.self::REVIEWED_JOB_APPLICATION_MIGRATION.'.php');
        $source = is_file($path) && ! is_link($path) ? file_get_contents($path) : false;

        return $source !== false && hash_equals(self::REVIEWED_JOB_APPLICATION_BLOB, sha1('blob '.strlen($source)."\0".$source));
    }

    private static function allowedPendingWeatherSchema(array $missing, bool $approved): bool
    {
        if (! $approved || $missing !== [self::REVIEWED_WEATHER_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || Schema::hasTable('member_weather_preferences')) {
            return false;
        }

        $path = database_path('migrations/'.self::REVIEWED_WEATHER_MIGRATION.'.php');
        $source = is_file($path) && ! is_link($path) ? file_get_contents($path) : false;

        return $source !== false && hash_equals(self::REVIEWED_WEATHER_BLOB, sha1('blob '.strlen($source)."\0".$source));
    }

    private static function allowedPendingHomepage(array $missing): bool
    {
        if ($missing !== [self::REVIEWED_HOMEPAGE_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || ! Schema::hasColumn('users', 'id') || Schema::hasColumn('users', 'homepage_hidden_sections')) {
            return false;
        }

        $file = database_path('migrations/'.self::REVIEWED_HOMEPAGE_MIGRATION.'.php');
        $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;

        return is_string($bytes) && hash_equals(self::REVIEWED_HOMEPAGE_BLOB, sha1('blob '.strlen($bytes)."\0".$bytes));
    }

    private static function allowedPendingProfileReview(array $missing): bool
    {
        if ($missing !== [self::REVIEWED_PROFILE_REVIEW_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || ! Schema::hasColumn('users', 'id') || Schema::hasTable('profile_publication_reviews')) {
            return false;
        }

        $file = database_path('migrations/'.self::REVIEWED_PROFILE_REVIEW_MIGRATION.'.php');
        $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;

        return is_string($bytes) && hash_equals(self::REVIEWED_PROFILE_REVIEW_BLOB, sha1('blob '.strlen($bytes)."\0".$bytes));
    }

    private static function allowedPendingBusinessLocation(array $missing): bool
    {
        if ($missing !== [self::REVIEWED_BUSINESS_LOCATION_MIGRATION]
            || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') !== 'bcrypt'
            || ! Schema::hasColumns('businesses', ['id', 'status'])
            || ! Schema::hasColumns('business_locations', ['id', 'business_id', 'location_id', 'address', 'location_status'])
            || ! Schema::hasColumns('business_claims', ['id', 'business_id', 'status'])
            || Schema::hasColumn('businesses', 'consolidated_into_id')
            || array_intersect(Schema::getColumnListing('business_locations'), ['website', 'public_email', 'phone', 'hours'])
            || array_intersect(Schema::getColumnListing('business_claims'), ['branch_scope', 'awarded_business_id'])) {
            return false;
        }

        $file = database_path('migrations/'.self::REVIEWED_BUSINESS_LOCATION_MIGRATION.'.php');
        $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;

        return is_string($bytes) && hash_equals(self::REVIEWED_BUSINESS_LOCATION_BLOB, sha1('blob '.strlen($bytes)."\0".$bytes));
    }
}
