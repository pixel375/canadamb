<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PrivacyImpact
{
    private const RECORDS = [
        'Marketplace listings' => ['listings', 'user_id'],
        'Member profile preferences' => ['member_profile_preferences', 'user_id'],
        'Member profile pictures' => ['member_avatars', 'user_id'],
        'Pending profile changes' => [ProfilePublicationReviews::TABLE, 'author_id'],
        'Saved properties and searches' => ['property_saved_items', 'user_id'],
        'Property records' => ['property_listings', 'owner_id'],
        'Property publication approvals as reviewer' => ['property_publications', 'reviewer_id'],
        'Automatic property publication records' => ['property_automatic_publications', 'owner_id'],
        'Retired property publications' => ['property_publication_history', 'owner_id'],
        'Retired property approvals as reviewer' => ['property_publication_history', 'reviewer_id'],
        'Real estate agent application' => ['real_estate_agent_profiles', 'user_id'],
        'Agent property associations' => ['agent_property_links', 'user_id'],
        'Agent applications reviewed' => ['real_estate_agent_profiles', 'reviewer_id'],
        'Business memberships' => ['business_memberships', 'user_id'],
        'Business claims' => ['business_claims', 'user_id'],
        'Business verification applications' => ['business_verifications', 'user_id'],
        'Business verifications reviewed' => ['business_verifications', 'reviewer_id'],
        'Business profile media' => ['business_profile_media', 'author_id'],
        'Business media reviewed' => ['business_profile_media', 'reviewer_id'],
        'Business updates' => ['business_updates', 'author_id'],
        'Jobs authored' => ['job_postings', 'author_id'],
        'Discussions authored' => ['community_threads', 'author_id'],
        'Replies authored' => ['community_replies', 'author_id'],
        'Events authored' => ['community_events', 'author_id'],
        'Messages sent' => ['messages', 'sender_id'],
        'Listing reports' => ['listing_reports', 'reporter_id'],
        'Content reports' => ['content_reports', 'reporter_id'],
        'Business disputes' => ['business_disputes', 'claimant_id'],
        'Business change requests' => ['business_change_requests', 'requester_id'],
        'Saved Marketplace searches' => ['marketplace_searches', 'user_id'],
        'Saved job searches' => ['job_searches', 'user_id'],
        'Privacy requests' => ['account_privacy_requests', 'user_id'],
        'Signup community' => ['user_signup_locations', 'user_id'],
        'Local moderator assignment' => ['local_moderators', 'user_id'],
        'Account access restriction' => ['account_restrictions', 'user_id'],
        'Saved listings' => ['listing_favourites', 'user_id'],
        'Saved jobs' => ['job_posting_bookmarks', 'user_id'],
        'Followed discussions' => ['community_thread_follows', 'user_id'],
        'Discussion notifications' => ['community_notifications', 'user_id'],
        'Email preferences' => ['member_email_preferences', 'user_id'],
        'Transactional email delivery records' => ['transactional_email_events', 'user_id'],
        'Weather preferences' => ['member_weather_preferences', 'user_id'],
        'Notification preferences' => ['notification_preferences', 'user_id'],
        'Owner submission notifications' => ['owner_notifications', 'user_id'],
        'Push device registrations' => ['push_devices', 'user_id'],
        'Announcement consent' => ['broadcast_consents', 'user_id'],
        'Direct messaging preferences' => ['direct_message_preferences', 'user_id'],
        'Announcement receipts' => ['announcement_receipts', 'user_id'],
        'Announcements authored as operator' => ['announcements', 'author_id'],
        'Blocked members' => ['user_blocks', 'user_id'],
        'Blocked by other members' => ['user_blocks', 'blocked_id'],
        'Commercial trials granted as operator' => ['business_entitlements', 'granted_by'],
        'Content reports reviewed as operator' => ['content_reports', 'reviewer_id'],
        'Privacy requests reviewed as operator' => ['account_privacy_requests', 'reviewer_id'],
        'Advertising requests authored' => ['advertising_campaigns', 'author_id'],
        'Business inquiry preferences' => ['business_inquiry_settings', 'owner_id'],
        'Sessions' => ['sessions', 'user_id'],
        'OAuth access tokens' => ['oauth_access_tokens', 'user_id'],
        'OAuth authorization codes' => ['oauth_auth_codes', 'user_id'],
        'OAuth device authorization codes' => ['oauth_device_codes', 'user_id'],
        'Business access requests reviewed' => ['business_access_requests', 'reviewer_id'],
        'Business disputes reviewed' => ['business_disputes', 'reviewer_id'],
        'Business changes reviewed' => ['business_change_requests', 'reviewer_id'],
        'Account restrictions updated as operator' => ['account_restrictions', 'updated_by'],
        'Local moderator assignments updated as operator' => ['local_moderators', 'updated_by'],
        'News articles edited' => ['news_articles', 'editor_id'],
        'News revisions edited' => ['news_revisions', 'editor_id'],
        'Configuration revisions as actor' => ['configuration_revisions', 'actor_id'],
        'Audit events as actor' => ['audit_logs', 'actor_id'],
    ];

    public static function counts(int $member): array
    {
        $counts = [];
        foreach (self::RECORDS as $label => [$table, $column]) {
            $counts[$label] = Schema::hasTable($table) && Schema::hasColumn($table, $column)
                ? DB::table($table)->where($column, $member)->count() : null;
        }
        $counts['OAuth refresh tokens linked to member access tokens'] = Schema::hasTable('oauth_refresh_tokens') && Schema::hasTable('oauth_access_tokens')
            ? DB::table('oauth_refresh_tokens')->join('oauth_access_tokens', 'oauth_access_tokens.id', '=', 'oauth_refresh_tokens.access_token_id')
                ->where('oauth_access_tokens.user_id', $member)->count() : null;
        $counts['Password reset records'] = Schema::hasTable('password_reset_tokens')
            ? DB::table('password_reset_tokens')->join('users', 'users.email', '=', 'password_reset_tokens.email')->where('users.id', $member)->count() : null;
        $counts['Business ownership memberships'] = DB::table('business_memberships')->where('user_id', $member)->where('role', 'owner')->count();
        $counts['Shared conversations'] = DB::table('conversations')->where(fn ($query) => $query->where('buyer_id', $member)->orWhere('seller_id', $member))->count();
        $counts['Business access requests'] = Schema::hasTable('business_access_requests')
            ? DB::table('business_access_requests')->where(fn ($query) => $query->where('requester_id', $member)->orWhere('recipient_id', $member))->count() : null;
        $counts['Sent photo attachments'] = Schema::hasTable('message_attachments')
            ? DB::table('message_attachments')->join('messages', 'messages.id', '=', 'message_attachments.message_id')->where('messages.sender_id', $member)->count() : null;

        $counts['Received photo attachments'] = Schema::hasTable('message_attachments')
            ? DB::table('message_attachments')->join('messages', 'messages.id', '=', 'message_attachments.message_id')
                ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('messages.sender_id', '!=', $member)->where(fn ($query) => $query->where('conversations.buyer_id', $member)->orWhere('conversations.seller_id', $member))->count() : null;

        $counts['Sent text attachments'] = Schema::hasTable('message_documents')
            ? DB::table('message_documents')->join('messages', 'messages.id', '=', 'message_documents.message_id')->where('messages.sender_id', $member)->count() : null;
        $counts['Received text attachments'] = Schema::hasTable('message_documents')
            ? DB::table('message_documents')->join('messages', 'messages.id', '=', 'message_documents.message_id')
                ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('messages.sender_id', '!=', $member)->where(fn ($query) => $query->where('conversations.buyer_id', $member)->orWhere('conversations.seller_id', $member))->count() : null;

        $counts['Listing photos'] = DB::table('listing_media')->join('listings', 'listings.id', '=', 'listing_media.listing_id')->where('listings.user_id', $member)->count();
        $counts['Discussion photos'] = Schema::hasTable('community_thread_photos')
            ? DB::table('community_thread_photos')->join('community_threads', 'community_threads.id', '=', 'community_thread_photos.thread_id')->where('community_threads.author_id', $member)->count() : 0;
        $counts['Private property photos'] = DB::table('property_photos')->join('property_listings', 'property_listings.id', '=', 'property_photos.property_listing_id')->where('property_listings.owner_id', $member)->count();

        return $counts;
    }

    public static function erasurePlan(array $counts, int $member): array
    {
        // These are review categories, not executable dispositions. Counts
        // overlap (for example, membership and ownership), so never sum them.
        $categories = [
            'Credentials and private preferences — review revocation' => [
                'Sessions', 'OAuth access tokens', 'OAuth authorization codes', 'OAuth device authorization codes', 'OAuth refresh tokens linked to member access tokens', 'Password reset records',
                'Notification preferences', 'Email preferences', 'Weather preferences', 'Push device registrations', 'Announcement consent', 'Direct messaging preferences', 'Saved properties and searches', 'Saved Marketplace searches', 'Saved job searches', 'Saved listings', 'Saved jobs', 'Followed discussions', 'Signup community',
            ],
            'Member profile visibility and personal media — review minimization' => [
                'Member profile preferences', 'Member profile pictures',
            ],
            'Public authorship and media — review removal or anonymized attribution' => [
                'Marketplace listings', 'Listing photos', 'Property records', 'Private property photos', 'Business profile media', 'Business updates', 'Jobs authored', 'Discussions authored', 'Discussion photos', 'Replies authored', 'Events authored',
            ],
            'Professional identity and ownership evidence — preserve pending review' => [
                'Real estate agent application', 'Agent applications reviewed', 'Business verification applications', 'Business verifications reviewed',
                'Agent property associations', 'Property publication approvals as reviewer', 'Automatic property publication records', 'Retired property publications', 'Retired property approvals as reviewer',
            ],
            'Shared records and ownership — resolve before erasure' => [
                'Business memberships', 'Business ownership memberships', 'Business claims', 'Business access requests', 'Business disputes', 'Business change requests', 'Business inquiry preferences', 'Shared conversations', 'Messages sent', 'Sent photo attachments', 'Received photo attachments', 'Sent text attachments', 'Received text attachments', 'Blocked members', 'Blocked by other members',
            ],
        ];
        $groups = [];
        $remaining = $counts;
        foreach ($categories as $label => $records) {
            $groups[$label] = array_intersect_key($remaining, array_flip($records));
            $remaining = array_diff_key($remaining, array_flip($records));
        }
        $groups['Evidence, operator history and other records — review retention'] = $remaining;

        $mapped = array_map(fn ($record) => implode('.', $record), self::RECORDS);
        $mapped = array_merge($mapped, ['conversations.buyer_id', 'conversations.seller_id', 'business_access_requests.requester_id', 'business_access_requests.recipient_id']);
        $unknown = [];
        $schema = DB::connection()->getDriverName() === 'sqlite' ? 'main' : DB::connection()->getDatabaseName();
        $tables = Schema::getTables($schema);
        $schemaComplete = count($tables) <= 200;
        foreach (array_slice($tables, 0, 200) as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                if ($key['foreign_table'] !== 'users') {
                    continue;
                }
                foreach ($key['columns'] as $column) {
                    $reference = $table['name'].'.'.$column;
                    if (! in_array($reference, $mapped, true)) {
                        $unknown[] = $reference;
                    }
                }
            }
        }
        $unknown = array_values(array_unique($unknown));
        sort($unknown);

        return [
            'groups' => $groups,
            'unknown_references' => $unknown,
            'schema_scan_complete' => $schemaComplete,
            'execution_allowed' => false,
            'property_evidence' => PrivacyPropertyEvidence::inspect($member),
            'required_reviews' => [
                'Verify requester identity, approved privacy policy and applicable retention or legal holds.',
                'Resolve business ownership, shared records, public content and media; preserve other participants’ rights.',
                'Anonymized public attribution or personal media minimization is a review option, not approval; retain privacy choices until a safe disposition is agreed.',
                'Preserve verification, publication, report and linked authority/policy evidence until independent retention and legal-hold review; do not rewrite historical evidence as public attribution.',
                'Review unmapped and indirect references, non-FK records, external providers, files and backups.',
                'Require an approved isolated restoration and erasure rehearsal, including prevention of account resurrection.',
                'Require a separately authorized fulfillment procedure. This application cannot execute it.',
            ],
        ];
    }
}
