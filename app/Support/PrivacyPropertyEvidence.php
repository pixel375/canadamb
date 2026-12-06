<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PrivacyPropertyEvidence
{
    private const LIMIT = 200;

    // Aggregate review only. No evidence content, identity, paths, reference
    // values or record IDs are returned. Missing or truncated scans are not clearance.
    public static function inspect(int $member): array
    {
        $counts = [
            'Current property publication records involving account' => null,
            'Current automatic authority records involving account' => null,
            'Historical publications involving account (scanned)' => null,
            'Historical agent associations involving account (scanned)' => null,
            'Historical authority audit references involving account (scanned)' => null,
            'Historical policy references involving account (scanned)' => null,
            'Historical evidence with missing or mismatched references (scanned)' => null,
            'Property reports involving account (scanned)' => null,
            'Pending property reports involving account (scanned)' => null,
            'Reports matching a current publication generation (scanned)' => null,
            'Reports matching a retired publication generation (scanned)' => null,
            'Reports without a reconciled generation or captured evidence (scanned)' => null,
        ];
        $warnings = [];
        $historyTruncated = false;
        $reportsTruncated = false;
        $snapshots = Schema::hasColumns('property_publications', ['property_listing_id', 'reviewer_id', 'authority_reference', 'approved_at'])
            && Schema::hasColumns('property_listings', ['id', 'owner_id']);
        if ($snapshots) {
            $counts['Current property publication records involving account'] = DB::table('property_publications as publication')
                ->join('property_listings as property', 'property.id', '=', 'publication.property_listing_id')
                ->where(fn ($query) => $query->where('property.owner_id', $member)->orWhere('publication.reviewer_id', $member))->count();
        }
        $authorityReady = Schema::hasColumns('audit_logs', ['id', 'actor_id', 'action', 'context'])
            && Schema::hasColumns('configuration_revisions', ['id', 'actor_id']);
        if ($authorityReady && Schema::hasColumns('property_automatic_publications', ['owner_id', 'authority_audit_id', 'policy_revision_id'])) {
            $counts['Current automatic authority records involving account'] = DB::table('property_automatic_publications as automatic')
                ->leftJoin('audit_logs as audit', 'audit.id', '=', 'automatic.authority_audit_id')
                ->leftJoin('configuration_revisions as policy', 'policy.id', '=', 'automatic.policy_revision_id')
                ->where(fn ($query) => $query->where('automatic.owner_id', $member)->orWhere('audit.actor_id', $member)->orWhere('policy.actor_id', $member))->count();
        }

        $generations = [];
        if ($authorityReady && Schema::hasColumns('property_publication_history', ['id', 'property_listing_id', 'owner_id', 'reviewer_id', 'record'])) {
            $rows = DB::table('property_publication_history')->orderBy('id')->limit(self::LIMIT + 1)->get();
            $historyTruncated = $rows->count() > self::LIMIT;
            $rows = $rows->take(self::LIMIT);
            $decoded = $rows->map(fn ($row) => json_decode($row->record, true));
            $auditIds = $decoded->map(fn ($record) => $record['automatic']['authority_audit_id'] ?? null)->filter(fn ($id) => self::positiveId($id))->unique()->values();
            $policyIds = $decoded->map(fn ($record) => $record['automatic']['policy_revision_id'] ?? null)->filter(fn ($id) => self::positiveId($id))->unique()->values();
            $audits = DB::table('audit_logs')->whereIn('id', $auditIds)->get(['id', 'actor_id', 'action', 'context'])->keyBy('id');
            $policies = DB::table('configuration_revisions')->whereIn('id', $policyIds)->get(['id', 'actor_id'])->keyBy('id');
            foreach (['Historical publications involving account (scanned)', 'Historical agent associations involving account (scanned)',
                'Historical authority audit references involving account (scanned)', 'Historical policy references involving account (scanned)',
                'Historical evidence with missing or mismatched references (scanned)'] as $label) {
                $counts[$label] = 0;
            }
            $unreadable = false;
            foreach ($rows as $index => $row) {
                $record = $decoded[$index];
                $snapshot = $record['snapshot'] ?? null;
                $automatic = $record['automatic'] ?? null;
                $agent = $record['agent'] ?? null;
                $validSnapshot = is_array($snapshot) && is_string($snapshot['authority_reference'] ?? null)
                    && $snapshot['authority_reference'] !== '' && is_string($snapshot['approved_at'] ?? null);
                if ($validSnapshot) {
                    $generations[$row->property_listing_id][ContentReports::propertyGeneration((object) $snapshot)] = true;
                } else {
                    $unreadable = true;
                }
                $audit = is_array($automatic) && self::positiveId($automatic['authority_audit_id'] ?? null) ? $audits->get($automatic['authority_audit_id']) : null;
                $policy = is_array($automatic) && self::positiveId($automatic['policy_revision_id'] ?? null) ? $policies->get($automatic['policy_revision_id']) : null;
                $agentRelated = self::isMember($agent['user_id'] ?? null, $member);
                $related = self::isMember($row->owner_id, $member) || self::isMember($row->reviewer_id, $member)
                    || self::isMember($snapshot['reviewer_id'] ?? null, $member) || self::isMember($automatic['owner_id'] ?? null, $member)
                    || $agentRelated || self::isMember($audit?->actor_id, $member) || self::isMember($policy?->actor_id, $member);
                if (! $related) {
                    continue;
                }
                $counts['Historical publications involving account (scanned)']++;
                if ($agentRelated) {
                    $counts['Historical agent associations involving account (scanned)']++;
                }
                $invalid = ! $validSnapshot || ! is_array($record) || ! array_key_exists('automatic', $record);
                if ($automatic !== null) {
                    $counts['Historical authority audit references involving account (scanned)']++;
                    $counts['Historical policy references involving account (scanned)']++;
                    $context = $audit ? json_decode($audit->context ?? '', true) : null;
                    $invalid = $invalid || ! is_array($automatic) || ! $audit || ! $policy
                        || $audit->action !== 'property-publication.authority-confirmed'
                        || ! self::isMember($audit->actor_id, (int) $row->owner_id)
                        || ! self::isMember($automatic['owner_id'] ?? null, (int) $row->owner_id)
                        || (int) ($context['property'] ?? 0) !== (int) $row->property_listing_id
                        || ($context['reference'] ?? null) !== ($automatic['authority_reference'] ?? null)
                        || ($snapshot['authority_reference'] ?? null) !== ($automatic['authority_reference'] ?? null);
                }
                if ($invalid) {
                    $counts['Historical evidence with missing or mismatched references (scanned)']++;
                }
            }
            if ($unreadable) {
                $warnings[] = 'Some scanned historical publication records have unreadable or incomplete snapshots; review separately.';
            }
        } elseif (Schema::hasTable('property_publication_history')) {
            $warnings[] = 'Historical publication schema or authority dependencies incomplete; reconciliation unavailable.';
        }

        $reportBase = Schema::hasColumns('content_reports', ['id', 'target_type', 'target_id', 'reporter_id', 'reviewer_id', 'status'])
            && Schema::hasColumns('property_listings', ['id', 'owner_id']);
        $reportGeneration = Schema::hasColumns('content_reports', ['target_generation', 'property_evidence']);
        if ($reportBase) {
            $query = DB::table('content_reports as report')->leftJoin('property_listings as property', 'property.id', '=', 'report.target_id')
                ->where('report.target_type', 'property')->where(fn ($query) => $query->where('report.reporter_id', $member)
                    ->orWhere('report.reviewer_id', $member)->orWhere('property.owner_id', $member));
            $columns = ['report.id', 'report.target_id', 'report.status'];
            if ($reportGeneration) {
                $query->select($columns)->addSelect('report.target_generation')
                    ->selectRaw('CASE WHEN report.property_evidence IS NULL THEN 0 ELSE 1 END AS has_evidence');
            } else {
                $query->select($columns);
            }
            $reports = $query->orderBy('report.id')->limit(self::LIMIT + 1)->get();
            $reportsTruncated = $reports->count() > self::LIMIT;
            $reports = $reports->take(self::LIMIT);
            $counts['Property reports involving account (scanned)'] = $reports->count();
            $counts['Pending property reports involving account (scanned)'] = $reports->where('status', 'pending')->count();
            if ($reportGeneration && $snapshots) {
                $current = DB::table('property_publications')->whereIn('property_listing_id', $reports->pluck('target_id')->unique())
                    ->get(['property_listing_id', 'authority_reference', 'approved_at'])->keyBy('property_listing_id');
                foreach (['Reports matching a current publication generation (scanned)', 'Reports matching a retired publication generation (scanned)',
                    'Reports without a reconciled generation or captured evidence (scanned)'] as $label) {
                    $counts[$label] = 0;
                }
                foreach ($reports as $report) {
                    $publication = $current->get($report->target_id);
                    if ((bool) $report->has_evidence && $report->target_generation !== '') {
                        if ($publication && hash_equals(ContentReports::propertyGeneration($publication), $report->target_generation)) {
                            $counts['Reports matching a current publication generation (scanned)']++;

                            continue;
                        }
                        if (isset($generations[$report->target_id][$report->target_generation])) {
                            $counts['Reports matching a retired publication generation (scanned)']++;

                            continue;
                        }
                    }
                    $counts['Reports without a reconciled generation or captured evidence (scanned)']++;
                }
            } elseif ($reports->isNotEmpty()) {
                $warnings[] = 'Property reports exist without complete generation or snapshot schema; preserve and review legacy evidence.';
            }
        } elseif (Schema::hasTable('content_reports')) {
            $warnings[] = 'Property-report relationship scan unavailable; required columns missing.';
        }
        if ($historyTruncated || $reportsTruncated) {
            $warnings[] = 'Evidence scan limit reached; counts are partial and require further reconciliation.';
        }
        if (($counts['Historical evidence with missing or mismatched references (scanned)'] ?? 0) > 0
            || ($counts['Reports without a reconciled generation or captured evidence (scanned)'] ?? 0) > 0) {
            $warnings[] = 'Unreconciled evidence requires preservation and independent review.';
        }

        return ['counts' => $counts, 'history_truncated' => $historyTruncated, 'reports_truncated' => $reportsTruncated,
            'scan_limit' => self::LIMIT, 'warnings' => $warnings, 'retention_clearance' => false];
    }

    private static function positiveId(mixed $value): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value > 0;
    }

    private static function isMember(mixed $value, int $member): bool
    {
        return self::positiveId($value) && (int) $value === $member;
    }
}
