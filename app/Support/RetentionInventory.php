<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RetentionInventory
{
    public static function inspect(int $days): array
    {
        $cutoff = now()->subDays($days);
        $counts = [];
        foreach ([
            'Resolved listing reports' => ['listing_reports', 'resolved_at', null, []],
            'Resolved content reports' => ['content_reports', 'resolved_at', 'status', ['resolved']],
            'Closed privacy requests' => ['account_privacy_requests', 'updated_at', 'status', ['withdrawn', 'responded']],
            'Read owner notifications' => ['owner_notifications', 'read_at', null, []],
            'Audit entries' => ['audit_logs', 'created_at', null, []],
        ] as $label => [$table, $date, $status, $states]) {
            $counts[$label] = Schema::hasColumns($table, array_filter([$date, $status]))
                ? DB::table($table)->whereNotNull($date)->where($date, '<', $cutoff)
                    ->when($status, fn ($query) => $query->whereIn($status, $states))->count()
                : null;
        }

        // Review-only inventory: neither old requests nor references to a
        // pending signup are automatically eligible for removal.
        $suggestions = Schema::hasColumns('community_suggestions', ['id', 'status', 'created_at', 'reviewed_at']);
        $members = Schema::hasColumns('community_suggestion_members', ['suggestion_id', 'user_id', 'created_at']);
        $signup = Schema::hasColumns('pending_signup_communities', ['user_id', 'suggestion_id', 'created_at']);
        $counts['Pending community suggestions'] = $suggestions
            ? DB::table('community_suggestions')->where('status', 'pending')->where('created_at', '<', $cutoff)->count() : null;
        $counts['Reviewed community suggestions'] = $suggestions
            ? DB::table('community_suggestions')->whereIn('status', ['approved', 'rejected'])->whereNotNull('reviewed_at')->where('reviewed_at', '<', $cutoff)->count() : null;
        $counts['Pending community suggestions without member or signup references'] = $suggestions && $members && $signup
            ? DB::table('community_suggestions')->where('status', 'pending')->where('created_at', '<', $cutoff)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('community_suggestion_members')->whereColumn('suggestion_id', 'community_suggestions.id'))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('pending_signup_communities')->whereColumn('suggestion_id', 'community_suggestions.id'))->count() : null;
        $counts['Community requests from unverified accounts'] = $members
            ? DB::table('community_suggestion_members as request')->join('users as member', 'member.id', '=', 'request.user_id')
                ->whereNull('member.email_verified_at')->where('request.created_at', '<', $cutoff)->count() : null;
        $counts['Pending signup community references'] = $signup
            ? DB::table('pending_signup_communities')->where('created_at', '<', $cutoff)->count() : null;

        // Missing evidence remains a preservation/reconciliation concern, not a deletion candidate.
        $counts['Pending private reports with missing participant evidence (all ages)'] = Schema::hasColumns('content_reports', ['target_type', 'target_id', 'reporter_id', 'status'])
            ? DB::table('content_reports')->where('status', 'pending')->whereIn('target_type', ['message', 'message-photo', 'message-document'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                    ->whereColumn('messages.id', 'content_reports.target_id')->whereColumn('messages.sender_id', '!=', 'content_reports.reporter_id')
                    ->where(fn ($participants) => $participants->whereColumn('conversations.buyer_id', 'content_reports.reporter_id')->orWhereColumn('conversations.seller_id', 'content_reports.reporter_id')))->count()
            : null;

        // These records may be evidence, not deletion candidates. Some
        // authority audit IDs are foreign keys; older revisions also retain IDs in JSON.
        $counts['Automatic property authority audit references (all ages)'] = Schema::hasColumns('property_automatic_publications', ['authority_audit_id'])
            ? DB::table('property_automatic_publications')->count() : null;
        $counts['Historical automatic property authority references (all ages)'] = Schema::hasColumns('property_publication_history', ['record'])
            ? DB::table('property_publication_history')->whereNotNull('record->automatic->authority_audit_id')->count() : null;
        $counts['Retired property approvals'] = Schema::hasColumns('property_publication_history', ['retired_at'])
            ? DB::table('property_publication_history')->where('retired_at', '<', $cutoff)->count() : null;
        $counts['Invalidated business verification evidence'] = Schema::hasColumns('business_verifications', ['invalidated_at'])
            ? DB::table('business_verifications')->whereNotNull('invalidated_at')->where('invalidated_at', '<', $cutoff)->count() : null;

        $counts['Property report evidence records'] = Schema::hasColumns('content_reports', ['target_generation', 'property_evidence'])
            ? DB::table('content_reports')->where('target_type', 'property')->whereNotNull('property_evidence')->where('created_at', '<', $cutoff)->count() : null;

        $counts['Pending property reports with captured evidence (all ages)'] = Schema::hasColumns('content_reports', ['target_type', 'status', 'target_generation', 'property_evidence'])
            ? DB::table('content_reports')->where('target_type', 'property')->where('status', 'pending')->whereNotNull('property_evidence')->count() : null;
        $counts['Pending property reports without captured evidence (all ages)'] = Schema::hasColumns('content_reports', ['target_type', 'status', 'target_generation', 'property_evidence'])
            ? DB::table('content_reports')->where('target_type', 'property')->where('status', 'pending')->whereNull('property_evidence')->count() : null;

        return $counts;
    }
}
