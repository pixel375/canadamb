<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ProfessionalProfileReadiness
{
    // A separate review inventory, never an executable production allowlist.
    public const PROPOSALS = [
        'review-agent-migrations/2026_12_05_000034_create_real_estate_agent_profiles' => [
            'real_estate_agent_profiles', 'agent_profiles',
            ['user_id', 'registered_name', 'brokerage_name', 'designation', 'registration_reference', 'approved_registration_key', 'approval_generation', 'business_email', 'business_phone', 'registration_expires_on', 'status', 'reviewer_id', 'registry_checked_at', 'business_email_confirmed_at', 'recheck_at', 'revision', 'created_at', 'updated_at'],
            [['user_id'], ['approved_registration_key']],
            [['user_id', 'users', 'id'], ['reviewer_id', 'users', 'id']],
        ],
        'review-business-migrations/2026_12_06_000035_create_business_verifications' => [
            'business_verifications', 'business_verification',
            ['id', 'application_key', 'business_id', 'user_id', 'claim_id', 'contact_name', 'contact_role', 'business_email', 'authority_evidence', 'reviewer_id', 'confirmed_at', 'invalidated_at', 'profile_version', 'created_at'],
            [['id'], ['application_key'], ['claim_id']],
            [['business_id', 'businesses', 'id'], ['user_id', 'users', 'id'], ['claim_id', 'business_claims', 'id'], ['reviewer_id', 'users', 'id']],
        ],
        'review-profile-migrations/2026_12_06_000036_create_member_profile_preferences' => [
            'member_profile_preferences', 'member_profiles',
            ['user_id', 'biography', 'hide_all', 'marketplace', 'discussions', 'businesses', 'active_properties', 'sold_properties', 'revision', 'updated_at'],
            [['user_id']], [['user_id', 'users', 'id']],
        ],
        'review-avatar-migrations/2026_12_06_000037_create_member_avatars' => [
            'member_avatars', 'member_avatars',
            ['user_id', 'image_path', 'thumbnail_path', 'thumbnail_sha256', 'generation', 'updated_at'],
            [['user_id'], ['image_path'], ['thumbnail_path']], [['user_id', 'users', 'id']],
        ],
        'review-portfolio-migrations/2026_12_06_000038_create_agent_property_links' => [
            'agent_property_links', 'agent_portfolios',
            ['property_listing_id', 'user_id', 'approval_generation', 'publication_approved_at', 'publication_authority_reference', 'generation', 'sold_at', 'show_sold'],
            [['property_listing_id']], [['property_listing_id', 'property_publications', 'property_listing_id'], ['user_id', 'users', 'id']],
        ],
        'review-publication-migrations/2026_12_06_000039_create_property_automatic_publications' => [
            'property_automatic_publications', 'property_publication_lifecycle',
            ['property_listing_id', 'owner_id', 'publication_approved_at', 'authority_reference', 'authority_audit_id', 'policy_revision_id'],
            [['property_listing_id'], ['authority_reference'], ['authority_audit_id']],
            [['property_listing_id', 'property_publications', 'property_listing_id'], ['owner_id', 'users', 'id'], ['authority_audit_id', 'audit_logs', 'id'], ['policy_revision_id', 'configuration_revisions', 'id']],
        ],
        'review-publication-migrations/2026_12_06_000040_create_property_publication_history' => [
            'property_publication_history', 'property_publication_lifecycle',
            ['id', 'property_listing_id', 'owner_id', 'reviewer_id', 'retired_at', 'reason', 'record'],
            [['id']], [['property_listing_id', 'property_listings', 'id'], ['owner_id', 'users', 'id'], ['reviewer_id', 'users', 'id']],
        ],
        'review-property-report-migrations/2026_12_06_000041_extend_content_report_generations' => [
            'content_reports', 'real_estate_public_listings',
            ['target_generation', 'property_evidence'],
            [['reporter_id', 'target_type', 'target_id', 'target_generation']], [],
        ],
    ];

    public static function inspect(): array
    {
        $historyTable = config('database.migrations.table', 'migrations');
        $history = Schema::hasTable($historyTable) ? DB::table($historyTable)->pluck('migration')->all() : [];
        $rows = [];
        $files = [];
        $blockers = [];
        $ready = [];
        $reportTransition = ['state' => 'Baseline not installed', 'legacy_unique' => false, 'generation_unique' => false, 'generation_columns' => false, 'recorded' => false];
        foreach (self::PROPOSALS as $path => [$table, $flag, $columns, $unique, $foreign]) {
            $name = basename($path);
            $file = database_path($path.'.php');
            $digest = is_file($file) && ! is_link($file) ? hash_file('sha256', $file) : false;
            $files[$path] = $digest;
            $recorded = in_array($name, $history, true);
            $available = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
            $indexes = $available === [] ? [] : Schema::getIndexes($table);
            $hasUnique = fn (array $key) => collect($indexes)->contains(fn ($index) => ($index['unique'] || $index['primary']) && $index['columns'] === $key);
            $extension = $table === 'content_reports';
            $present = $extension ? array_intersect($columns, $available) !== [] || $hasUnique($unique[0]) : $available !== [];
            if ($extension) {
                $legacy = $hasUnique(['reporter_id', 'target_type', 'target_id']);
                $generation = $hasUnique($unique[0]);
                $bothColumns = array_diff($columns, $available) === [];
                $state = match (true) {
                    $available === [] && ! $recorded => 'Baseline not installed',
                    $legacy && ! $present && ! $recorded => 'Legacy schema intact',
                    $recorded && $bothColumns && $generation && ! $legacy => 'Generation schema recorded',
                    default => 'Partial or unexpected transition — stop',
                };
                $reportTransition = ['state' => $state, 'legacy_unique' => $legacy, 'generation_unique' => $generation,
                    'generation_columns' => $bothColumns, 'recorded' => $recorded];
                if ($state === 'Partial or unexpected transition — stop') {
                    $blockers[] = 'Content-report index transition incomplete; reconcile before any migration or rollback.';
                }
            }
            $problems = [];
            if (! $digest) {
                $blockers[] = 'Missing or unreadable review proposal: '.$name;
            }
            if (is_file(database_path('migrations/'.$name.'.php')) || is_file(database_path('proposed-migrations/'.$name.'.php'))) {
                $blockers[] = 'Review proposal duplicated outside its review directory: '.$name;
            }
            if (array_diff($columns, $available) !== []) {
                $problems[] = 'Missing required columns: '.$table;
            }
            foreach ($unique as $key) {
                if (! $hasUnique($key)) {
                    $problems[] = 'Missing unique key: '.$table.' ('.implode(', ', $key).')';
                }
            }
            if ($extension && $hasUnique(['reporter_id', 'target_type', 'target_id'])) {
                $problems[] = 'Legacy three-column report uniqueness still present.';
            }
            $references = $available === [] || $foreign === [] ? [] : Schema::getForeignKeys($table);
            foreach ($foreign as [$column, $target, $targetColumn]) {
                if (! collect($references)->contains(fn ($key) => $key['columns'] === [$column] && $key['foreign_table'] === $target
                    && $key['foreign_columns'] === [$targetColumn] && strtolower($key['on_delete'] ?? '') === 'restrict')) {
                    $problems[] = 'Missing or incorrect restrictive foreign key: '.$table.'.'.$column;
                }
            }
            $complete = $recorded && $problems === [] && (bool) $digest;
            $drift = ($recorded || $present) && ! $complete;
            if ($drift) {
                $blockers[] = 'Professional-profile schema drift: '.$name;
            }
            if (count(array_keys($history, $name, true)) > 1) {
                $blockers[] = 'Duplicate professional-profile migration history: '.$name;
            }
            $configured = (bool) config('network.'.$flag);
            $ready[$flag] = ($ready[$flag] ?? true) && $complete;
            $rows[$name] = ['table' => $table, 'flag' => $flag, 'configured' => $configured, 'recorded' => $recorded,
                'schema_ready' => $complete, 'drift' => $drift, 'problems' => $recorded || $present ? $problems : []];
        }

        foreach (glob(database_path('review-*-migrations/*.php')) ?: [] as $file) {
            $relative = basename(dirname($file)).'/'.basename($file, '.php');
            if (! array_key_exists($relative, self::PROPOSALS)) {
                $blockers[] = 'Unclassified professional-profile proposal: '.$relative;
            }
        }

        $prerequisites = [
            'legacy_content_reports' => Schema::hasColumns('content_reports', ['reporter_id', 'target_type', 'target_id']),
            'property_snapshots' => Schema::hasColumns('property_publications', ['property_listing_id', 'authority_reference', 'approved_at']) && Schema::hasTable('property_publication_photos'),
            'business_claims' => Schema::hasTable('business_claims') && Schema::hasTable('business_memberships'),
            'authority_audit_and_policy' => Schema::hasTable('audit_logs') && Schema::hasTable('configuration_revisions'),
        ];
        $dependencies = [
            'agent_profiles' => [],
            'business_verification' => ['business_claims'],
            'member_profiles' => [],
            'member_avatars' => ['member_profiles'],
            'agent_portfolios' => ['agent_profiles', 'property_snapshots'],
            'property_publication_lifecycle' => ['property_snapshots', 'authority_audit_and_policy'],
            'real_estate_public_listings' => ['legacy_content_reports', 'property_snapshots', 'property_publication_lifecycle', 'agent_portfolios'],
        ];
        $flags = [];
        foreach ($dependencies as $flag => $required) {
            $configured = (bool) config('network.'.$flag);
            $missing = array_values(array_filter($required, fn ($dependency) => ! ($prerequisites[$dependency] ?? (($flags[$dependency]['dependencies_ready'] ?? false) && ($flags[$dependency]['configured'] ?? false)))));
            $flags[$flag] = ['configured' => $configured, 'schema_ready' => $ready[$flag] ?? false,
                'dependencies_ready' => ($ready[$flag] ?? false) && $missing === [], 'missing_dependencies' => $missing];
            if ($configured && ! $flags[$flag]['dependencies_ready']) {
                $blockers[] = 'Professional-profile configuration mismatch: '.$flag;
            }
        }

        return [
            'mode' => 'Review only; not a production activation manifest.',
            'proposal_count' => count(self::PROPOSALS),
            'manifest_sha256' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR)),
            'migrations' => $rows,
            'prerequisites' => $prerequisites,
            'report_index_transition' => $reportTransition,
            'flags' => $flags,
            'schema_ready' => collect($rows)->every(fn ($row) => $row['schema_ready']),
            'blockers' => array_values(array_unique($blockers)),
            'production_activation_authorized' => false,
            'production_guard_note' => 'The frozen production manifest excludes all eight proposals. Proposal 000041 replaces legacy report uniqueness; a separately reviewed guard transition is required.',
        ];
    }
}
