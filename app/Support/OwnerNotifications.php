<?php

namespace App\Support;

use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class OwnerNotifications
{
    private const TARGETS = [
        'account' => ['users', 'id', null, '/account/settings'],
        'listing' => ['listings', 'user_id', 'marketplace', '/account/listings'],
        'discussion' => ['community_threads', 'author_id', 'community', '/account/discussions'],
        'reply' => ['community_replies', 'author_id', 'community', '/account/replies'],
        'event' => ['community_events', 'author_id', 'events', '/account/events'],
        'job' => ['job_postings', 'author_id', 'jobs', '/account/businesses'],
        'business-profile' => ['businesses', null, 'businesses', '/account/businesses'],
        'business-profile-edit' => ['businesses', null, 'businesses', '/account/businesses'],
        'member-profile' => ['users', 'id', null, '/account/settings'],
        'business-update' => ['business_updates', 'author_id', 'businesses', '/account/businesses'],
        'business-claim' => ['business_claims', 'user_id', 'businesses', '/account/businesses'],
        'property' => ['property_listings', 'owner_id', 'real-estate', '/account/properties'],
    ];

    public static function enabled(): bool
    {
        return (bool) config('network.owner_notifications') && Schema::hasTable('owner_notifications');
    }

    // Only call inside the transaction performing a locked status transition.
    // No user-supplied title, moderator identity, private reason or body is copied.
    public static function record(?int $member, string $kind, int $target, string $decision): void
    {
        if (! $member || ! self::enabled()) {
            return;
        }
        if (! isset(self::TARGETS[$kind]) || ! in_array($decision, ['approved', 'rejected', 'removed', 'expired', 'reviewed', 'changes_requested', 'superseded', 'restored', 'warned', 'suspended', 'banned'], true)
            || ($kind === 'account') !== in_array($decision, ['restored', 'warned', 'suspended', 'banned'], true) || ($kind === 'account' && $member !== $target)) {
            throw new \InvalidArgumentException('Unsupported owner notification.');
        }
        $event = DB::table('owner_notifications')->insertGetId([
            'user_id' => $member, 'kind' => $kind, 'target_id' => $target, 'decision' => $decision, 'created_at' => now(),
        ]);
        TransactionalEmail::record('owner', $event, $member);
    }

    public static function visible(User $user, Site $site): Builder
    {
        $modules = app(NetworkSettings::class)->forSite($site)['modules'];

        return DB::table('owner_notifications as alert')->where('alert.user_id', $user->id)
            ->where(function (Builder $query) use ($site, $modules, $user) {
                $query->whereRaw('1 = 0');
                foreach (ReportNotices::KINDS as $kind) {
                    $eligible = ReportNotices::eligible($user, $kind);
                    if ($eligible) {
                        $query->orWhere(fn (Builder $notice) => $notice->where('alert.kind', $kind)
                            ->whereIn('alert.target_id', $eligible->select(ReportNotices::key($kind))));
                    }
                }
                foreach (self::TARGETS as $kind => [$table, $owner, $module]) {
                    if (! in_array($kind, ['account', 'member-profile'], true) && ($kind === 'property' ? ! config('network.property_drafts') : ! ($modules[$module] ?? false))) {
                        continue;
                    }
                    $query->orWhere(function (Builder $type) use ($site, $kind, $table, $owner) {
                        $type->where('alert.kind', $kind)->whereExists(function (Builder $target) use ($site, $kind, $table, $owner) {
                            $target->selectRaw('1')->from($table.' as target')
                                ->whereColumn('target.id', 'alert.target_id');
                            if ($owner !== null) {
                                $target->whereColumn('target.'.$owner, 'alert.user_id');
                            }
                            if (in_array($kind, ['business-profile', 'business-profile-edit'], true)) {
                                $target->whereExists(fn (Builder $membership) => $membership->selectRaw('1')->from('business_memberships as membership')
                                    ->whereColumn('membership.business_id', 'target.id')->whereColumn('membership.user_id', 'alert.user_id')
                                    ->whereIn('membership.role', $kind === 'business-profile' ? ['owner'] : ['owner', 'manager', 'editor']));
                            }
                            if ($kind === 'reply') {
                                $target->join('community_threads as parent', 'parent.id', '=', 'target.thread_id');
                            }
                            if (in_array($kind, ['job', 'business-update'], true)) {
                                $target->join('business_locations as branch', 'branch.id', '=', 'target.business_location_id')
                                    ->whereExists(fn (Builder $membership) => $membership->selectRaw('1')->from('business_memberships as membership')
                                        ->whereColumn('membership.business_id', 'branch.business_id')
                                        ->whereColumn('membership.user_id', 'alert.user_id')
                                        ->whereIn('membership.role', $kind === 'job' ? ['owner', 'manager'] : ['owner', 'manager', 'editor']));
                            }
                            if (in_array($kind, ['business-claim', 'business-profile', 'business-profile-edit'], true)) {
                                // Claim history belongs to the claimant; profile history requires current ownership.
                                if ($site->location_id !== null) {
                                    $target->whereExists(fn (Builder $branch) => $branch->selectRaw('1')->from('business_locations')
                                        ->whereColumn('business_locations.business_id', $kind === 'business-claim' ? 'target.business_id' : 'target.id')->where('location_id', $site->location_id));
                                }
                            } elseif (! in_array($kind, ['account', 'member-profile'], true) && $site->location_id !== null) {
                                $locationTable = match ($kind) {
                                    'reply' => 'parent', 'job', 'business-update' => 'branch', default => 'target',
                                };
                                $target->where($locationTable.'.location_id', $site->location_id);
                            }
                        });
                    });
                }
            });
    }

    public static function recordDestinations(iterable $alerts): array
    {
        $alerts = collect($alerts);
        $result = [];
        foreach ($alerts as $alert) {
            if ($details = ReportNotices::details($alert)) {
                $result[$alert->id] = $details['target'];
            }
        }
        foreach (['job' => 'job_postings', 'business-update' => 'business_updates'] as $kind => $table) {
            $ids = $alerts->where('kind', $kind)->pluck('target_id');
            if ($ids->isEmpty()) {
                continue;
            }
            $businesses = DB::table($table.' as record')->join('business_locations as branch', 'branch.id', '=', 'record.business_location_id')
                ->whereIn('record.id', $ids)->pluck('branch.business_id', 'record.id');
            foreach ($alerts->where('kind', $kind) as $alert) {
                if (isset($businesses[$alert->target_id])) {
                    $result[$alert->id] = self::destination($kind, (int) $alert->target_id, (int) $businesses[$alert->target_id]);
                }
            }
        }

        $replies = $alerts->where('kind', 'reply')->where('decision', 'approved');
        if ($replies->isNotEmpty()) {
            $published = DB::table('community_replies as reply')->join('community_threads as thread', 'thread.id', '=', 'reply.thread_id')
                ->whereIn('reply.id', $replies->pluck('target_id'))->where('reply.status', 'approved')->where('thread.status', 'approved')->pluck('reply.thread_id', 'reply.id');
            foreach ($replies as $alert) {
                if (isset($published[$alert->target_id])) {
                    $result[$alert->id] = '/community/'.$published[$alert->target_id].'/replies/'.$alert->target_id;
                }
            }
        }

        $properties = $alerts->where('kind', 'property');
        if ($properties->isNotEmpty()) {
            $statuses = DB::table('property_listings')->whereIn('id', $properties->pluck('target_id'))->pluck('status', 'id');
            foreach ($properties as $alert) {
                $status = $statuses[$alert->target_id] ?? null;
                if ($status === 'archived') {
                    $result[$alert->id] = '/account/properties/history?reference='.$alert->target_id;
                } elseif (in_array($status, ['draft', 'submitted', 'changes_requested', 'reviewed'], true)) {
                    $result[$alert->id] = '/account/properties/'.$alert->target_id;
                }
            }
        }

        return $result;
    }

    public static function destination(string $kind, ?int $target = null, ?int $business = null): string
    {
        if (in_array($kind, ReportNotices::KINDS, true)) {
            return '/admin';
        }
        $base = self::TARGETS[$kind][3];
        if ($target === null) {
            return $base;
        }

        return match ($kind) {
            'listing' => $base.'?reference='.$target,
            'discussion', 'reply', 'event' => $base.'?reference='.$target,
            'business-profile', 'business-profile-edit' => $base.'/'.$target,
            'business-claim' => $base.'?claim_reference='.$target,
            'job', 'business-update' => $business ? $base.'/'.$business.($kind === 'job' ? '/jobs' : '/updates').'?reference='.$target : $base,
            default => $base,
        };
    }

    // Destinations are generated only from authorized owner records, not request URLs.
    public static function scopedDestination(string $destination): string
    {
        $query = http_build_query(LocationScope::detailParams(), '', '&', PHP_QUERY_RFC3986);

        return $query === '' ? $destination : $destination.(str_contains($destination, '?') ? '&' : '?').$query;
    }

    public static function description(string $kind, string $decision): string
    {
        if (in_array($kind, ReportNotices::KINDS, true)) {
            return 'New report for moderation.';
        }
        $subject = match ($kind) {
            'account' => 'account access',
            'listing' => 'Marketplace listing',
            'discussion' => 'discussion',
            'reply' => 'comment',
            'event' => 'event',
            'job' => 'job posting',
            'business-profile', 'business-profile-edit' => 'business profile',
            'member-profile' => 'member profile change',
            'business-update' => 'business update',
            'business-claim' => 'business ownership claim',
            'property' => 'private property draft',
        };

        return match ($decision) {
            'restored' => 'Your account access was restored.',
            'suspended' => 'Your account access was suspended.',
            'banned' => 'Your account access was banned.',
            'warned' => 'A moderator issued a warning on your account. Review the community rules or contact support for clarification.',
            'approved' => 'Your '.$subject.' was approved.',
            'rejected' => 'Your '.$subject.' was not approved.',
            'removed' => 'Your '.$subject.' was removed.',
            'expired' => 'Your '.$subject.' expired.',
            'reviewed' => 'Your '.$subject.' was reviewed. This is not publication approval.',
            'changes_requested' => 'Changes were requested for your '.$subject.'.',
            'superseded' => 'Your '.$subject.' is no longer pending.',
        };
    }
}
