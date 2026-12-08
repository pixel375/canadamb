<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StagedFeatures
{
    // Inspect columns and selected integrity constraints; not a full schema or data audit.
    private const COLUMNS = [
        'local_moderators' => ['user_id', 'location_id', 'updated_by', 'updated_at'],
        'business_profile_media' => ['id', 'business_id', 'author_id', 'reviewer_id', 'kind', 'image_path', 'thumbnail_path', 'image_sha256', 'thumbnail_sha256', 'status', 'review_note', 'created_at', 'updated_at'],
        'advertising_campaigns' => ['id', 'business_id', 'site_id', 'author_id', 'reviewer_id', 'placement', 'title', 'body', 'starts_on', 'weeks', 'estimated_cents', 'rate_revision_id', 'status', 'review_note', 'reviewed_at', 'created_at', 'updated_at'],
        'business_entitlements' => ['id', 'business_id', 'granted_by', 'product', 'starts_on', 'ends_on', 'revoked_at', 'created_at', 'updated_at'],
        'commercial_payment_attempts' => ['id', 'campaign_id', 'reference', 'provider', 'provider_session_id', 'amount_cents', 'currency', 'status', 'settled_at', 'created_at', 'updated_at'],
        'commercial_payment_events' => ['id', 'attempt_id', 'provider_event_id', 'event_type', 'payload_sha256', 'outcome', 'created_at'],
        'content_reports' => ['id', 'reporter_id', 'site_id', 'target_type', 'target_id', 'reason', 'explanation', 'status', 'reviewer_id', 'review_note', 'resolved_at', 'created_at', 'updated_at'],
        'community_event_discussions' => ['event_id', 'thread_id'],
        'event_series_occurrences' => ['event_id', 'series_key', 'position', 'original_count', 'frequency'],
        'user_signup_locations' => ['user_id', 'location_id', 'created_at'],
        'account_restrictions' => ['user_id', 'status', 'reason', 'updated_by', 'updated_at'],
        'community_reply_links' => ['reply_id', 'parent_reply_id'],
        'owner_notifications' => ['id', 'user_id', 'kind', 'target_id', 'decision', 'read_at', 'created_at'],
        'push_devices' => ['id', 'user_id', 'site_id', 'endpoint_hash', 'subscription', 'created_at', 'updated_at'],
        'push_delivery_states' => ['device_id', 'message_cursor', 'discussion_cursor', 'owner_cursor', 'next_check_at', 'attempts', 'accepted_count', 'last_accepted_at', 'last_result', 'updated_at'],
        'broadcast_consents' => ['user_id', 'opted_in', 'updated_at'],
        'direct_message_preferences' => ['user_id', 'member_messages', 'official_messages', 'updated_at'],
        'announcements' => ['id', 'author_id', 'confirmation_hash', 'title', 'body', 'audience', 'recipient_count', 'created_at'],
        'announcement_receipts' => ['id', 'announcement_id', 'user_id', 'read_at', 'created_at'],
        'business_access_requests' => ['id', 'business_id', 'requester_id', 'recipient_id', 'kind', 'status', 'expires_at', 'reviewer_id', 'review_note', 'created_at', 'updated_at'],
        'business_disputes' => ['id', 'business_id', 'claimant_id', 'site_id', 'contact_email', 'explanation', 'status', 'reviewer_id', 'review_note', 'reviewed_at', 'created_at', 'updated_at'],
        'business_change_requests' => ['id', 'business_id', 'requester_id', 'branch_id', 'location_id', 'kind', 'value', 'previous_value', 'status', 'reviewer_id', 'review_note', 'reviewed_at', 'created_at', 'updated_at'],
        'job_searches' => ['id', 'user_id', 'site_id', 'name', 'filters', 'filter_key', 'alerts', 'checked_at', 'created_at', 'updated_at'],
        'message_attachments' => ['id', 'message_id', 'image_path', 'thumbnail_path', 'created_at', 'updated_at'],
        'message_documents' => ['id', 'message_id', 'content', 'bytes', 'sha256', 'created_at'],
        'business_inquiry_settings' => ['business_id', 'owner_id', 'business_inquiries', 'job_inquiries', 'updated_at'],
        'account_privacy_requests' => ['id', 'user_id', 'kind', 'status', 'reviewer_id', 'review_note', 'reviewed_at', 'created_at', 'updated_at'],
        'notification_preferences' => ['user_id', 'discussion_replies', 'job_summary', 'updated_at'],
        'news_candidate_reviews' => ['candidate_id', 'reviewer_id', 'dismissed', 'reason', 'updated_at'],
        'marketplace_searches' => ['id', 'user_id', 'site_id', 'name', 'filters', 'filter_key', 'created_at', 'updated_at'],
        'property_saved_items' => ['id', 'user_id', 'site_id', 'kind', 'item_key', 'property_listing_id', 'name', 'filters', 'created_at'],
        'property_publications' => ['property_listing_id', 'reviewer_id', 'location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents', 'bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'available_on', 'pets_allowed', 'brokerage_name', 'authority_reference', 'registration_reference', 'approved_at', 'expires_at', 'revoked_at'],
        'property_publication_photos' => ['property_listing_id', 'property_photo_id', 'image_path', 'thumbnail_path', 'image_sha256', 'thumbnail_sha256'],
    ];

    private const UNIQUE_KEYS = [
        'local_moderators' => [['user_id']],
        'business_profile_media' => [['id']],
        'advertising_campaigns' => [['id']],
        'business_entitlements' => [['id']],
        'commercial_payment_attempts' => [['id'], ['campaign_id'], ['reference'], ['provider_session_id']],
        'commercial_payment_events' => [['id'], ['provider_event_id']],
        'content_reports' => [['id'], ['reporter_id', 'target_type', 'target_id']],
        'community_event_discussions' => [['event_id'], ['thread_id']],
        'event_series_occurrences' => [['event_id'], ['series_key', 'position']],
        'user_signup_locations' => [['user_id']],
        'account_restrictions' => [['user_id']],
        'community_reply_links' => [['reply_id']],
        'owner_notifications' => [['id']],
        'push_devices' => [['id'], ['endpoint_hash']],
        'push_delivery_states' => [['device_id']],
        'broadcast_consents' => [['user_id']],
        'direct_message_preferences' => [['user_id']],
        'announcements' => [['id'], ['confirmation_hash']],
        'announcement_receipts' => [['id'], ['announcement_id', 'user_id']],
        'business_access_requests' => [['id']],
        'business_disputes' => [['id']],
        'business_change_requests' => [['id']],
        'job_searches' => [['id'], ['user_id', 'site_id', 'filter_key']],
        'conversations' => [['inquiry_key']],
        'message_attachments' => [['id'], ['message_id'], ['image_path'], ['thumbnail_path']],
        'message_documents' => [['id'], ['message_id']],
        'business_inquiry_settings' => [['business_id']],
        'account_privacy_requests' => [['id']],
        'notification_preferences' => [['user_id']],
        'news_candidate_reviews' => [['candidate_id']],
        'marketplace_searches' => [['id'], ['user_id', 'site_id', 'filter_key']],
        'property_saved_items' => [['id'], ['user_id', 'site_id', 'kind', 'item_key']],
        'property_publications' => [['property_listing_id']],
        'property_publication_photos' => [['property_listing_id', 'property_photo_id']],
    ];

    public const DEFINITIONS = [
        ['2026_11_30_000031_create_local_moderators', 'Community-scoped moderators', 'local_moderation', ['local_moderators'], [], [], 'Central-only discussion, reply and event review; one assigned Manitoba community; no private evidence or network settings.'],
        ['2026_11_30_000030_create_business_profile_media', 'Reviewed business profile media', 'business_profile_media', ['business_profile_media'], [], [], 'Review image rights, public visibility and private retention before activation.'],
        ['2026_11_30_000029_create_property_saved_items', 'Saved properties and searches', 'property_saves', ['property_saved_items'], [], ['real_estate_public_listings'], 'Private per-portal bookmarks and reusable filters only; no notification delivery.'],
        ['2026_11_30_000028_create_property_publication_snapshots', 'Property publication snapshots', 'real_estate_public_listings', ['property_publications', 'property_publication_photos'], [], [], 'Read-only approved snapshots and expiry/revocation gate; no publication endpoint or legal approval. Keep disabled.'],
        ['2026_11_29_000027_add_marketplace_search_alerts', 'Marketplace saved-search alerts', 'marketplace_search_alerts', [], ['marketplace_searches' => ['alerts', 'checked_at']], ['marketplace_searches'], 'Optional on-demand match counts; no scheduled email or push. Existing searches remain opted out.'],
        ['2026_11_29_000026_create_account_restrictions', 'Member access restrictions', 'account_restrictions', ['account_restrictions'], [], [], 'Reversible member-only restrictions, session revocation and independent review; no content deletion.'],
        ['2026_11_27_000025_create_event_series_occurrences', 'Persistent recurring event series', 'event_series_identity', ['event_series_occurrences'], [], [], 'New repeated submissions only; historical occurrences are never inferred or grouped by title.'],
        ['2026_11_27_000024_create_push_delivery_states', 'Generic Web Push activity delivery', 'push_delivery', ['push_delivery_states'], [], ['push_devices'], 'Separate default-off sender; empty payload, provider allowlist, bounded retries and no sends during prelaunch.'],
        ['2026_11_27_000023_add_event_date_only', 'Date-only event schedule', 'event_date_only', [], ['community_events' => ['date_only']], [], 'Existing timed events preserved; date-only bounds use local calendar days and exclusive end.'],
        ['2026_11_27_000022_create_message_documents', 'Private plain-text attachments', 'message_documents', ['message_documents'], [], [], 'UTF-8 .txt only, bounded private database storage, no inline execution; richer formats require reviewed malware scanning.'],
        ['2026_11_26_000021_create_direct_message_preferences', 'Direct and official member messaging', 'direct_messaging', ['direct_message_preferences'], ['conversations' => ['direct_kind']], ['extended_messaging'], 'Separate default-off opt-ins; participant-only history and audited official initiation.'],
        ['2026_11_26_000020_create_announcements', 'In-site announcement delivery', 'announcement_delivery', ['announcements', 'announcement_receipts'], [], ['broadcast_previews'], 'Explicit confirmation, consent recheck, bounded atomic delivery; disabled during prelaunch.'],
        ['2026_11_26_000019_create_broadcast_consents', 'Broadcast audience preview', 'broadcast_previews', ['broadcast_consents'], [], [], 'Separate optional in-site announcements consent; previews only, no sends.'],
        ['2026_11_26_000018_create_push_devices', 'Web Push device registration', 'push_devices', ['push_devices'], [], [], 'Opt-in registry only; no sender, external delivery or unsolicited prompts.'],
        ['2026_11_26_000017_create_owner_notifications', 'Owner status notifications', 'owner_notifications', ['owner_notifications'], [], [], 'Private moderation and expiry alerts; review retention before activation.'],
        ['2026_11_26_000016_create_community_reply_links', 'Replies to comments', 'reply_links', ['community_reply_links'], [], [], 'Public-only parent references and moderation-scoped notification delivery.'],
        ['2026_11_26_000015_create_user_signup_locations', 'Registration locations', 'signup_locations', ['user_signup_locations'], [], [], 'Public community only; consent and existing-account handling; central verification remains required.'],
        ['2026_11_24_000001_create_commercial_planning_tables', 'Commercial planning', 'commercial_planning_records', ['advertising_campaigns', 'business_entitlements'], [], [], 'Review commercial retention and campaign approval.'],
        ['2026_11_24_000002_create_test_payment_ledger', 'Test payment ledger', 'commercial_test_checkout', ['commercial_payment_attempts', 'commercial_payment_events'], [], ['commercial_planning_records'], 'Test-only; no live charges or entitlements.'],
        ['2026_11_24_000003_create_content_reports', 'Content reporting', 'content_reports', ['content_reports'], [], [], 'Review moderation staffing and retention.'],
        ['2026_11_24_000004_link_event_discussions', 'Event discussions', 'event_discussions', ['community_event_discussions'], [], [], 'Verify linked moderation and cancellation.'],
        ['2026_11_24_000005_create_business_access_requests', 'Business invitations and transfer', 'business_access_requests', ['business_access_requests'], [], [], 'Review owner transfer and access policy.'],
        ['2026_11_24_000006_create_business_disputes', 'Ownership disputes', 'business_disputes', ['business_disputes'], [], [], 'Intake and triage only.'],
        ['2026_11_24_000007_create_business_change_requests', 'Business changes', 'business_changes', ['business_change_requests'], [], [], 'Independent address and contact review.'],
        ['2026_11_25_000008_create_job_searches', 'Saved job searches', 'job_searches', ['job_searches'], [], [], 'In-app on-demand alerts only.'],
        ['2026_11_25_000009_extend_conversations_for_inquiries', 'Extended messaging', 'extended_messaging', [], ['conversations' => ['inquiry_key', 'inquiry_business_id', 'inquiry_job_id', 'inquiry_title', 'buyer_archived_at', 'seller_archived_at']], [], 'Existing-table alteration; review rollback and participant privacy.'],
        ['2026_11_25_000010_create_message_attachments_and_inquiry_settings', 'Private photo attachments', 'message_attachments', ['message_attachments', 'business_inquiry_settings'], [], [], 'Review retention, orphan inventory and private backups.'],
        ['2026_11_25_000010_create_message_attachments_and_inquiry_settings', 'Business inquiry controls', 'business_inquiry_controls', ['message_attachments', 'business_inquiry_settings'], [], ['extended_messaging'], 'Owner-bound consent; depends on extended messaging.'],
        ['2026_11_25_000011_create_account_privacy_requests', 'Account privacy requests', 'privacy_requests', ['account_privacy_requests'], [], [], 'Intake only; verified fulfillment and retention required.'],
        ['2026_11_25_000012_create_notification_preferences', 'Notification preferences', 'notification_preferences', ['notification_preferences'], [], [], 'In-app preferences, no email or push delivery.'],
        ['2026_11_25_000014_create_marketplace_searches', 'Saved Marketplace searches', 'marketplace_searches', ['marketplace_searches'], [], [], 'Private portal-specific searches; no external alerts.'],
        ['2026_11_25_000013_create_news_candidate_reviews', 'News candidate reviews', 'news_candidate_review', ['news_candidate_reviews'], [], [], 'Candidate triage; no automated publication.'],
    ];

    // Frozen K01 membership: future proposals are not automatically included.
    public const CORE_IDS = [
        '000003', '000004', '000005', '000006', '000007', '000008', '000009', '000010',
        '000011', '000012', '000013', '000014', '000015', '000016', '000017', '000018',
        '000019', '000020', '000021', '000022', '000023', '000024', '000025', '000026',
        '000027', '000028', '000029', '000030', '000031',
    ];

    public const COMMERCIAL_IDS = ['000001', '000002'];

    private const FOREIGN_KEYS = [
        'advertising_campaigns' => [
            ['business_id', 'businesses', 'id', 'restrict'],
            ['site_id', 'sites', 'id', 'restrict'],
            ['author_id', 'users', 'id', 'set null'],
            ['reviewer_id', 'users', 'id', 'set null'],
            ['rate_revision_id', 'configuration_revisions', 'id', 'restrict'],
        ],
        'business_entitlements' => [
            ['business_id', 'businesses', 'id', 'restrict'],
            ['granted_by', 'users', 'id', 'set null'],
        ],
        'commercial_payment_attempts' => [
            ['campaign_id', 'advertising_campaigns', 'id', 'restrict'],
        ],
        'commercial_payment_events' => [
            ['attempt_id', 'commercial_payment_attempts', 'id', 'restrict'],
        ],
        'community_event_discussions' => [
            ['event_id', 'community_events', 'id', 'cascade'],
            ['thread_id', 'community_threads', 'id', 'cascade'],
        ],
        'business_access_requests' => [
            ['business_id', 'businesses', 'id', 'restrict'],
            ['requester_id', 'users', 'id', 'set null'],
            ['recipient_id', 'users', 'id', 'set null'],
            ['reviewer_id', 'users', 'id', 'set null'],
        ],
        'business_disputes' => [
            ['business_id', 'businesses', 'id', 'restrict'],
            ['claimant_id', 'users', 'id', 'set null'],
            ['site_id', 'sites', 'id', 'restrict'],
            ['reviewer_id', 'users', 'id', 'set null'],
        ],
        'business_change_requests' => [
            ['business_id', 'businesses', 'id', 'restrict'],
            ['requester_id', 'users', 'id', 'set null'],
            ['branch_id', 'business_locations', 'id', 'restrict'],
            ['location_id', 'locations', 'id', 'restrict'],
            ['reviewer_id', 'users', 'id', 'set null'],
        ],
        'job_searches' => [
            ['user_id', 'users', 'id', 'cascade'],
            ['site_id', 'sites', 'id', 'cascade'],
        ],
        'message_attachments' => [
            ['message_id', 'messages', 'id', 'cascade'],
        ],
        'business_inquiry_settings' => [
            ['business_id', 'businesses', 'id', 'cascade'],
            ['owner_id', 'users', 'id', 'cascade'],
        ],
        'account_privacy_requests' => [
            ['user_id', 'users', 'id', 'set null'],
            ['reviewer_id', 'users', 'id', 'set null'],
        ],
        'notification_preferences' => [
            ['user_id', 'users', 'id', 'cascade'],
        ],
        'news_candidate_reviews' => [
            ['candidate_id', 'news_feed_candidates', 'id', 'cascade'],
            ['reviewer_id', 'users', 'id', 'set null'],
        ],
        'marketplace_searches' => [
            ['user_id', 'users', 'id', 'cascade'],
            ['site_id', 'sites', 'id', 'cascade'],
        ],
        'user_signup_locations' => [
            ['user_id', 'users', 'id', 'cascade'],
            ['location_id', 'locations', 'id', 'restrict'],
        ],
        'community_reply_links' => [
            ['reply_id', 'community_replies', 'id', 'cascade'],
            ['parent_reply_id', 'community_replies', 'id', 'cascade'],
        ],
        'owner_notifications' => [
            ['user_id', 'users', 'id', 'cascade'],
        ],
        'push_devices' => [
            ['user_id', 'users', 'id', 'cascade'],
            ['site_id', 'sites', 'id', 'cascade'],
        ],
        'broadcast_consents' => [
            ['user_id', 'users', 'id', 'cascade'],
        ],
        'announcements' => [
            ['author_id', 'users', 'id', 'set null'],
        ],
        'announcement_receipts' => [
            ['announcement_id', 'announcements', 'id', 'cascade'],
            ['user_id', 'users', 'id', 'cascade'],
        ],
        'direct_message_preferences' => [
            ['user_id', 'users', 'id', 'cascade'],
        ],
        'message_documents' => [
            ['message_id', 'messages', 'id', 'cascade'],
        ],
        'push_delivery_states' => [
            ['device_id', 'push_devices', 'id', 'cascade'],
        ],
        'event_series_occurrences' => [
            ['event_id', 'community_events', 'id', 'cascade'],
        ],
        'property_publications' => [
            ['property_listing_id', 'property_listings', 'id', 'restrict'],
            ['reviewer_id', 'users', 'id', 'set null'],
            ['location_id', 'locations', 'id', 'restrict'],
        ],
        'property_publication_photos' => [
            ['property_listing_id', 'property_publications', 'property_listing_id', 'restrict'],
            ['property_photo_id', 'property_photos', 'id', 'restrict'],
        ],
        'property_saved_items' => [
            ['user_id', 'users', 'id', 'cascade'],
            ['site_id', 'sites', 'id', 'cascade'],
            ['property_listing_id', 'property_listings', 'id', 'cascade'],
        ],
        'business_profile_media' => [
            ['business_id', 'businesses', 'id', 'restrict'],
            ['author_id', 'users', 'id', 'set null'],
            ['reviewer_id', 'users', 'id', 'set null'],
        ],
        'conversations' => [
            ['listing_id', 'listings', 'id', 'restrict'],
            ['inquiry_business_id', 'businesses', 'id', 'restrict'],
            ['inquiry_job_id', 'job_postings', 'id', 'restrict'],
        ],
        'local_moderators' => [
            ['user_id', 'users', 'id', 'restrict'],
            ['location_id', 'locations', 'id', 'restrict'],
            ['updated_by', 'users', 'id', 'set null'],
        ],
        'account_restrictions' => [
            ['user_id', 'users', 'id', 'restrict'],
            ['updated_by', 'users', 'id', 'set null'],
        ],
        'content_reports' => [
            ['reporter_id', 'users', 'id', 'set null'],
            ['site_id', 'sites', 'id', 'restrict'],
            ['reviewer_id', 'users', 'id', 'set null'],
        ],
    ];

    public static function group(string $migration): string
    {
        $id = explode('_', $migration)[3] ?? '';

        return match (true) {
            in_array($id, self::CORE_IDS, true) => 'core',
            in_array($id, self::COMMERCIAL_IDS, true) => 'commercial',
            default => 'unclassified',
        };
    }

    public static function inspect(): array
    {
        $migrationTable = config('database.migrations.table', 'migrations');
        $history = Schema::hasTable($migrationTable) ? DB::table($migrationTable)->pluck('migration')->all() : [];
        $rows = [];
        foreach (self::DEFINITIONS as [$migration, $label, $flag, $tables, $columns, $dependencies, $note]) {
            $checks = [];
            $problems = [];
            foreach ($tables as $table) {
                $exists = Schema::hasTable($table);
                $checks[] = $exists;
                if (! $exists) {
                    $problems[] = 'Missing table: '.$table;

                    continue;
                }
                $columns[$table] = self::COLUMNS[$table];
            }
            foreach ($columns as $table => $names) {
                $available = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
                foreach ($names as $name) {
                    $exists = in_array($name, $available, true);
                    $checks[] = $exists;
                    if (! $exists) {
                        $problems[] = 'Missing column: '.$table.'.'.$name;
                    }
                }
                if ($available === []) {
                    continue;
                }
                // Only inspect constraints on tables that exist. In the
                // conversation extension, a pre-existing listing_id is not
                // proof that the new migration was applied.
                $keys = Schema::getIndexes($table);
                $expectedUnique = self::UNIQUE_KEYS[$table] ?? [];
                if ($table === 'content_reports' && app()->isProduction() && MemberProfileRelease::approved(MemberProfileRelease::PROPERTY_PREVIEW)
                    && in_array(MemberProfileRelease::names(MemberProfileRelease::PROPERTY_PREVIEW)[0], $history, true)) {
                    $expectedUnique = [['id'], ['reporter_id', 'target_type', 'target_id', 'target_generation']];
                }
                foreach ($expectedUnique as $key) {
                    $found = collect($keys)->contains(fn ($index) => ($index['unique'] || $index['primary']) && $index['columns'] === $key);
                    if (! $found) {
                        $problems[] = 'Missing unique key: '.$table.' ('.implode(', ', $key).')';
                    }
                }
                // The extended-messaging migration owns the conversation foreign keys.
                $foreignKeys = self::FOREIGN_KEYS[$table] ?? [];
                if ($table === 'conversations' && $flag !== 'extended_messaging') {
                    $foreignKeys = [];
                }
                if ($foreignKeys !== []) {
                    $actual = Schema::getForeignKeys($table);
                    foreach ($foreignKeys as [$column, $foreignTable, $foreignColumn, $onDelete]) {
                        $found = collect($actual)->contains(fn ($key) => $key['columns'] === [$column]
                            && $key['foreign_table'] === $foreignTable && $key['foreign_columns'] === [$foreignColumn]
                            && strtolower($key['on_delete'] ?? '') === $onDelete);
                        if (! $found) {
                            $problems[] = 'Missing or incorrect foreign key: '.$table.'.'.$column;
                        }
                    }
                }
                if ($table === 'conversations' && $flag === 'extended_messaging' && in_array('inquiry_key', $available, true)) {
                    $listing = collect(Schema::getColumns($table))->firstWhere('name', 'listing_id');
                    if (! ($listing['nullable'] ?? false)) {
                        $problems[] = 'Conversation listing_id must be nullable.';
                    }
                }
            }
            $complete = $problems === [] && ! in_array(false, $checks, true);
            $present = in_array(true, $checks, true);
            // MariaDB DDL may fail after making listing_id nullable, before adding columns.
            if ($flag === 'extended_messaging' && Schema::hasTable('conversations')) {
                $listing = collect(Schema::getColumns('conversations'))->firstWhere('name', 'listing_id');
                if ($listing['nullable'] ?? false) {
                    $present = true;
                }
            }
            $recorded = in_array($migration, $history, true);
            $rows[$flag] = [
                'label' => $label, 'migration' => $migration, 'configured' => (bool) config('network.'.$flag),
                'group' => self::group($migration), 'recorded' => $recorded,
                'schema_ready' => $complete && $recorded, 'drift' => ($recorded || $present) && ! ($complete && $recorded),
                'ready' => $complete && $recorded,
                'state' => match (true) {
                    $complete && $recorded => 'Recorded schema present',
                    $recorded => 'Recorded but incomplete schema',
                    $present => 'Unrecorded or partial schema',
                    default => 'Not applied',
                },
                'dependencies' => $dependencies, 'note' => $note, 'problems' => $present || $recorded ? $problems : [],
            ];
        }
        // Resolve transitive dependencies before reporting them.
        for ($pass = 0; $pass < count($rows); $pass++) {
            $changed = false;
            foreach (self::DEFINITIONS as [, , $flag, , , $dependencies]) {
                foreach ($dependencies as $dependency) {
                    if (! isset($rows[$dependency]) || ! $rows[$dependency]['ready'] || ! $rows[$dependency]['configured']) {
                        if ($rows[$flag]['ready']) {
                            $rows[$flag]['ready'] = false;
                            $changed = true;
                        }
                    }
                }
            }
            if (! $changed) {
                break;
            }
        }
        foreach (self::DEFINITIONS as [, , $flag, , , $dependencies]) {
            foreach ($dependencies as $dependency) {
                if (! isset($rows[$dependency]) || ! $rows[$dependency]['ready'] || ! $rows[$dependency]['configured']) {
                    $rows[$flag]['ready'] = false;
                    $rows[$flag]['problems'][] = 'Dependency not ready: '.($rows[$dependency]['label'] ?? $dependency);
                    if ($rows[$flag]['configured']) {
                        $rows[$flag]['state'] .= '; dependency not ready';
                    }
                }
            }
        }

        return $rows;
    }
}
