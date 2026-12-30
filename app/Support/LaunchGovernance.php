<?php

namespace App\Support;

use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LaunchGovernance
{
    public const SUPPORT = 'support@canadamb.ca';

    // Owner-approved review targets, not automatic erasure or legal deadlines.
    public const RETENTION_TARGETS = [
        'Active account information' => 'While the account is active',
        'Published content' => 'Until removed or expired',
        'Removed content' => '30 days',
        'Security logs and notification history' => '90 days',
        'Closed moderation records' => '12 months',
        'Breach records where required' => 'At least 24 months',
    ];

    public static function primaryContactMatches(mixed $address): bool
    {
        return is_string($address) && strtolower(trim($address)) === self::SUPPORT;
    }

    public function inspect(): array
    {
        $main = Site::where('code', 'network')->first();
        $portals = Site::with('domain')->where('status', 'active')->get()->keyBy(fn (Site $site) => $site->domain?->host);
        $supportMatches = self::primaryContactMatches($main?->contact_email);
        $portalContacts = [];
        $push = [];
        foreach (PrivateOperationalMonitor::hosts() as $host) {
            $site = $portals->get($host);
            $portalContacts[$host] = $site !== null && self::primaryContactMatches($site->contact_email ?: $main?->contact_email);
            $push[$host] = $site !== null && OneSignalActivity::memberAvailable($site);
        }

        $open = null;
        $waiting = null;
        if (PrivacyRequests::enabled() && Schema::hasColumns('account_privacy_requests', ['status', 'user_id'])
            && Schema::hasColumns('audit_logs', ['action', 'context'])) {
            $eligible = DB::table('account_privacy_requests')->whereNotNull('user_id')->whereIn('status', ['pending', 'in-review']);
            $open = (clone $eligible)->count();
            $waiting = PrivacyRequests::withInitialResponse($eligible, false)->count();
        }
        $legacy = Schema::hasColumns('users', ['role', 'email_verified_at']) && Schema::hasColumns('audit_logs', ['id', 'actor_id', 'action', 'context'])
            ? PreviewAccounts::manualVerificationOutstanding()->count() : null;

        return [
            'release' => config('release.version'),
            'primary_privacy_contact_matches' => $supportMatches,
            'portal_support_contact_matches' => $portalContacts,
            'hostinger_authenticated_smtp' => PrivateMail::smtpReady(),
            'weatherapi_configured' => LocalWeather::configured(app(NetworkSettings::class)->published()),
            'onesignal_member_delivery' => $push,
            'privacy_open_requests' => $open,
            'privacy_waiting_initial_response' => $waiting,
            'legacy_preview_verification_outstanding' => $legacy,
            'retention_targets' => self::RETENTION_TARGETS,
            'automatic_erasure_authorized' => false,
            'provider_regions_and_contracts_verified' => false,
            'physical_acceptance_verified' => false,
            'launch_authorized' => false,
        ];
    }
}
