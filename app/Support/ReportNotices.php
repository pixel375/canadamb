<?php

namespace App\Support;

use App\Models\Business;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ReportNotices
{
    public const OWNERSHIP_KIND = 'admin-ownership';

    private const LEGACY_OWNERSHIP_KIND = 'admin-ownership-report';

    public const KINDS = ['admin-report', 'admin-listing-report', self::OWNERSHIP_KIND, self::LEGACY_OWNERSHIP_KIND];

    public static function eligible(User $user, string $kind): ?Builder
    {
        if (! in_array($user->role, ['super_admin', 'network_admin'], true) || ! $user->hasVerifiedEmail() || ! $user->can('manage-network')) {
            return null;
        }

        return match ($kind) {
            'admin-report' => ContentReports::enabled() ? ContentReports::reviewQueue($user->id) : null,
            'admin-listing-report' => DB::table('listing_reports')->join('listings', 'listings.id', '=', 'listing_reports.listing_id')
                ->where('listing_reports.reporter_id', '!=', $user->id)->where('listings.user_id', '!=', $user->id)->select('listing_reports.*'),
            self::OWNERSHIP_KIND, self::LEGACY_OWNERSHIP_KIND => BusinessDisputes::enabled() ? DB::table('business_disputes')->where('claimant_id', '!=', $user->id)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('business_memberships')->whereColumn('business_id', 'business_disputes.business_id')->where('user_id', $user->id)) : null,
            default => null,
        };
    }

    // Reports are one-way private in-site alerts, never an email containing
    // report details or a member-visible ticket. Call inside the submission transaction.
    public static function send(string $kind, int $id): void
    {
        if (! OwnerNotifications::enabled()) {
            return;
        }
        User::whereIn('role', ['super_admin', 'network_admin'])->whereNotNull('email_verified_at')->chunkById(100, function ($admins) use ($kind, $id) {
            foreach ($admins as $admin) {
                $query = self::eligible($admin, $kind);
                if ($query?->where(self::key($kind), $id)->exists()) {
                    DB::table('owner_notifications')->insert([
                        'user_id' => $admin->id, 'kind' => $kind, 'target_id' => $id, 'decision' => 'reported', 'created_at' => now(),
                    ]);
                }
            }
        });
    }

    public static function key(string $kind): string
    {
        return match ($kind) {
            'admin-report' => 'content_reports.id',
            'admin-listing-report' => 'listing_reports.id',
            self::OWNERSHIP_KIND, self::LEGACY_OWNERSHIP_KIND => 'business_disputes.id',
        };
    }

    public static function details(object $alert): ?array
    {
        if (! in_array($alert->kind, self::KINDS, true) || ! auth()->check()) {
            return null;
        }
        $query = self::eligible(auth()->user(), $alert->kind);
        $report = $query?->where(self::key($alert->kind), $alert->target_id)->first();
        if (! $report) {
            return null;
        }
        $reporter = User::whereKey($report->reporter_id ?? $report->claimant_id ?? null)->value('name') ?? 'Former member';
        $management = null;
        $live = null;
        $ownership = in_array($alert->kind, [self::OWNERSHIP_KIND, self::LEGACY_OWNERSHIP_KIND], true);
        if ($ownership) {
            $business = Business::find($report->business_id);
            $title = $business?->name ?? 'Business';
            $reason = 'Incorrect ownership';
            $management = '/admin/business-disputes?reference='.$report->id;
            $live = $business ? ContentReports::livePath('business', $business) : null;
        } elseif ($alert->kind === 'admin-listing-report') {
            $listing = Listing::find($report->listing_id);
            $title = $listing?->title ?? 'Marketplace listing';
            $reason = $report->reason;
            $management = '/admin/moderation?listing_reference='.$report->listing_id.'#listing-review-results';
            $live = $listing ? ContentReports::livePath('listing', $listing) : null;
        } else {
            $type = $report->target_type;
            $target = ContentReports::privateType($type) ? null : ContentReports::forReview($type, $report->target_id, $report);
            $title = $target ? ContentReports::label($target) : ContentReports::TYPES[$type];
            $reason = ContentReports::REASONS[$report->reason];
            $live = $target ? ContentReports::livePath($type, $target) : null;
            $management = $target ? ContentReports::relatedReviewPath($type, $target) : null;
            if (ContentReports::privateType($type)) {
                $management = '/admin/content-reports?reference='.$report->id;
            }
            if ($type === 'property' && $target && config('network.property_drafts')) {
                $management = '/admin/properties/'.$report->target_id;
            }
            $management ??= '/admin/content-reports?reference='.$report->id;
        }
        if (request()->attributes->get('site')?->isNetwork() === false) {
            $management = NetworkUrl::to(NetworkUrl::main(), $management);
        }

        return ['text' => $reporter.' reported '.$title.' — '.$reason, 'target' => $live ?? $management, 'management' => $management,
            'ownership' => $ownership];
    }
}
