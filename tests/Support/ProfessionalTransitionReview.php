<?php

namespace Tests\Support;

use App\Support\ProfessionalProfileReadiness;
use App\Support\StagedActivationPlan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ProfessionalTransitionReview
{
    // Test-only trust anchor obtained from the exact reviewed Git tree.
    // No owner approval, production credential, command or deployment entry point.
    public const REVIEWED_COMMIT = '6ba2dcc78078c5f2db0c5f392f557d14959b5a72';

    private const BLOBS = [
        'review-agent-migrations/2026_12_05_000034_create_real_estate_agent_profiles' => '0fc8d20bfb3f5d891aed69a937e192aa049b1717',
        'review-business-migrations/2026_12_06_000035_create_business_verifications' => 'd4f613798229b066e4a24763e349705dcc545d71',
        'review-profile-migrations/2026_12_06_000036_create_member_profile_preferences' => 'a36f9fc2a613b2cc22c6c8f8bf68f4c040562ed3',
        'review-avatar-migrations/2026_12_06_000037_create_member_avatars' => '92f053d45b531e8bc3fd741043641caea9327d0b',
        'review-portfolio-migrations/2026_12_06_000038_create_agent_property_links' => 'f98b4de20070d3d2c5b9803e704fd5a05b778391',
        'review-publication-migrations/2026_12_06_000039_create_property_automatic_publications' => 'c50bf67f93c9f093e24765d44c84fd495db39189',
        'review-publication-migrations/2026_12_06_000040_create_property_publication_history' => 'f8e6740f6fc4a6948c77e5b4c98ac5200b3125a0',
        'review-property-report-migrations/2026_12_06_000041_extend_content_report_generations' => '6b54f66ce785d98e15009cb8923c43f9f4b6b9ca',
    ];

    public static function manifest(): array
    {
        if (array_keys(self::BLOBS) !== array_keys(ProfessionalProfileReadiness::PROPOSALS)) {
            throw new RuntimeException('Review membership changed.');
        }
        $manifest = [];
        foreach (self::BLOBS as $path => $blob) {
            $file = database_path($path.'.php');
            $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;
            if ($bytes === false || ! hash_equals($blob, sha1('blob '.strlen($bytes)."\0".$bytes))) {
                throw new RuntimeException('Review file differs from pinned commit.');
            }
            $manifest[$path] = hash('sha256', $bytes);
        }

        return $manifest;
    }

    public static function history(): array
    {
        return DB::table('migrations')->orderBy('id')->get(['id', 'migration', 'batch'])->map(fn ($row) => [
            'id' => (int) $row->id, 'migration' => $row->migration, 'batch' => (int) $row->batch,
        ])->all();
    }

    public static function fingerprint(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    // Simulated receipt validation. The trusted receipt is supplied by the test,
    // not by the request being examined. No production signing or receipt store.
    public static function assess(?array $trusted, ?array $presented, array $baseline, bool $consumed, string $phase): array
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('Test-only transition rehearsal.');
        }
        $problems = [];
        $manifest = self::manifest();
        $expected = [
            'scope' => 'isolated-schema-review',
            'commit' => self::REVIEWED_COMMIT,
            'manifest_sha256' => self::fingerprint($manifest),
            'baseline_sha256' => self::fingerprint($baseline),
        ];
        if (! $trusted || ! $presented || $trusted !== $presented
            || array_intersect_key($trusted, $expected) !== $expected
            || ! is_string($trusted['nonce'] ?? null) || $trusted['nonce'] === '') {
            $problems[] = 'Missing or mismatched review approval.';
        }
        if ($consumed && $phase === 'before') {
            $problems[] = 'Review receipt already consumed.';
        }
        if (! $consumed && $phase === 'after') {
            $problems[] = 'Transition receipt not consumed.';
        }
        if (! in_array($phase, ['before', 'after'], true)) {
            $problems[] = 'Unknown review phase.';
        }

        $review = ProfessionalProfileReadiness::inspect();
        $history = self::history();
        $baseNames = array_column($baseline, 'migration');
        $reviewNames = array_map('basename', array_keys($manifest));
        $actualNames = array_column($history, 'migration');
        $expectedNames = $phase === 'after' ? array_merge($baseNames, $reviewNames) : $baseNames;
        if ($actualNames !== $expectedNames || array_slice($history, 0, count($baseline)) !== $baseline
            || count($actualNames) !== count(array_unique($actualNames))) {
            $problems[] = 'Incomplete, unexpected or reordered migration history.';
        }
        if ($phase === 'after') {
            $expectedBatch = max(array_column($baseline, 'batch')) + 1;
            foreach (array_slice($history, count($baseline)) as $row) {
                if ($row['batch'] !== $expectedBatch) {
                    $problems[] = 'Unexpected review migration batch.';
                    break;
                }
            }
        }
        $expectedState = $phase === 'after' ? 'Generation schema recorded' : 'Legacy schema intact';
        if ($review['report_index_transition']['state'] !== $expectedState
            || ($phase === 'after' && ! $review['schema_ready'])
            || ($phase === 'before' && collect($review['migrations'])->contains(fn ($row) => $row['recorded'] || $row['drift']))
            || $review['blockers'] !== [] || in_array(false, $review['prerequisites'], true)) {
            $problems[] = 'Schema or dependency state incompatible with review phase.';
        }
        if (! config('network.prelaunch') || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || collect($review['flags'])->contains(fn ($flag) => $flag['configured'])) {
            $problems[] = 'Private review switches not preserved.';
        }
        $guard = StagedActivationPlan::inspect()['blockers'];
        sort($guard);
        $expectedGuard = $phase === 'after' ? ['Schema or activation mismatch: content_reports', 'Unrecognized recorded migration; reconcile history'] : [];
        sort($expectedGuard);
        if ($guard !== $expectedGuard) {
            $problems[] = 'Frozen production guard differs from expected compatibility state.';
        }

        return ['review_compatible' => $problems === [], 'problems' => $problems, 'production_authorized' => false,
            'ordinary_guard_accepts' => $guard === []];
    }

    // Fixture-only reconciliation of archived references against the underlying
    // evidence. No historical JSON or private identifiers are emitted.
    public static function historicalEvidenceProblems(object $history): array
    {
        $record = json_decode($history->record, true, flags: JSON_THROW_ON_ERROR);
        $automatic = $record['automatic'] ?? null;
        if (! is_array($automatic)) {
            return [];
        }
        $problems = [];
        $audit = DB::table('audit_logs')->where('id', $automatic['authority_audit_id'] ?? null)->first();
        $context = $audit ? json_decode($audit->context, true, flags: JSON_THROW_ON_ERROR) : [];
        if (! $audit || $audit->action !== 'property-publication.authority-confirmed'
            || (int) $audit->actor_id !== (int) $history->owner_id
            || (int) ($context['property'] ?? 0) !== (int) $history->property_listing_id
            || ($context['reference'] ?? null) !== ($automatic['authority_reference'] ?? null)
            || ($record['snapshot']['authority_reference'] ?? null) !== ($automatic['authority_reference'] ?? null)) {
            $problems[] = 'Historical authority evidence missing or mismatched.';
        }
        if (! DB::table('configuration_revisions')->where('id', $automatic['policy_revision_id'] ?? null)->exists()) {
            $problems[] = 'Historical policy revision missing.';
        }

        return $problems;
    }
}
