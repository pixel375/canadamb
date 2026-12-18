<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountActivity;
use App\Support\Announcements;
use App\Support\Audit;
use App\Support\BroadcastConsent;
use App\Support\Community;
use App\Support\EventDiscussions;
use App\Support\JobSearches;
use App\Support\LocationScope;
use App\Support\NotificationPreferences;
use App\Support\OwnerNotifications;
use App\Support\PushDelivery;
use App\Support\PushDevices;
use App\Support\ReplyLinks;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AccountNotificationsController extends Controller
{
    private const PAGE_SIZE = 15;

    public function preferences(Request $request)
    {
        abort_unless(NotificationPreferences::enabled(), 404);
        $data = $request->validate([
            'discussion_replies' => 'required|boolean',
            'job_summary' => 'required|boolean',
            'version' => 'required|string|size:64',
        ]);
        DB::transaction(function () use ($request, $data) {
            $member = $request->user()->id;
            User::lockForUpdate()->findOrFail($member);
            $current = NotificationPreferences::forMember($member);
            if (! hash_equals(NotificationPreferences::version($current), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'Your notification preferences changed. Reload before saving.']);
            }
            $next = ['discussion_replies' => (bool) $data['discussion_replies'], 'job_summary' => (bool) $data['job_summary']];
            if ($next !== $current) {
                DB::table('notification_preferences')->updateOrInsert(['user_id' => $member], $next + ['updated_at' => now()]);
            }
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/notifications'))->with('status', 'Notification preferences saved across the network.');
    }

    public function counts(Request $request, AccountActivity $activity)
    {
        return response()->json($activity->counts($request->user(), $request->attributes->get('site')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function readOwnerAlert(Request $request, int $notification)
    {
        abort_unless(OwnerNotifications::enabled(), 404);
        $filters = DB::transaction(function () use ($request, $notification) {
            $query = OwnerNotifications::visible($request->user(), $request->attributes->get('site'))->where('alert.id', $notification);
            $alert = (clone $query)->lockForUpdate()->first();
            abort_unless($alert, 404);
            $filters = $this->viewFilters($request);
            if (! $alert->read_at) {
                DB::table('owner_notifications')->where('id', $notification)->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
            }

            if (($filters['submission_view'] ?? null) === 'unread' && isset($filters['updates'])) {
                $remaining = OwnerNotifications::visible($request->user(), $request->attributes->get('site'))->whereNull('alert.read_at')->count();
                $filters = $this->clampPage($filters, 'updates', $remaining);
            }

            return $filters;
        });

        return $this->returnToSection($filters, 'submission-updates');
    }

    public function openOwnerAlert(Request $request, int $notification)
    {
        abort_unless(OwnerNotifications::enabled(), 404);
        $destination = DB::transaction(function () use ($request, $notification) {
            $alert = OwnerNotifications::visible($request->user(), $request->attributes->get('site'))
                ->where('alert.id', $notification)->lockForUpdate()->first();
            abort_unless($alert, 404);
            $destination = OwnerNotifications::recordDestinations([$alert])[$alert->id]
                ?? OwnerNotifications::destination($alert->kind, (int) $alert->target_id);
            DB::table('owner_notifications')->where('id', $notification)->where('user_id', $request->user()->id)
                ->whereNull('read_at')->update(['read_at' => now()]);

            return $destination;
        });

        return redirect(OwnerNotifications::scopedDestination($destination), 303);
    }

    public function readAnnouncement(Request $request, int $receipt)
    {
        abort_unless(Announcements::enabled(), 404);
        abort_unless(Announcements::visible($request->user()->id)->where('receipt.id', $receipt)->exists(), 404);
        $filters = $this->viewFilters($request);
        DB::table('announcement_receipts')->where('id', $receipt)->where('user_id', $request->user()->id)
            ->whereNull('read_at')->update(['read_at' => now()]);

        if (($filters['announcement_view'] ?? null) === 'unread' && isset($filters['announcements'])) {
            $remaining = Announcements::visible($request->user()->id)->whereNull('receipt.read_at')->count();
            $filters = $this->clampPage($filters, 'announcements', $remaining);
        }

        if ($request->boolean('open')) {
            return redirect(LocationScope::detailUrl('/account/notifications/announcements/'.$receipt), 303);
        }

        return $this->returnToSection($filters, 'network-announcements');
    }

    public function announcement(Request $request, int $receipt)
    {
        abort_unless(Announcements::enabled(), 404);
        $item = Announcements::visible($request->user()->id)->where('receipt.id', $receipt)
            ->first(['announcement.title', 'announcement.body', 'receipt.created_at']);
        abort_unless($item, 404);

        return response()->view('account.announcement', compact('item'))->header('Cache-Control', 'private, no-store');
    }

    private function viewFilters(Request $request): array
    {
        return $request->validate(['submission_view' => 'nullable|in:all,unread', 'announcement_view' => 'nullable|in:all,unread',
            'updates' => 'nullable|integer|min:1|max:9999999', 'announcements' => 'nullable|integer|min:1|max:9999999']);
    }

    private function clampPage(array $filters, string $key, int $remaining): array
    {
        $page = min((int) $filters[$key], max(1, (int) ceil($remaining / self::PAGE_SIZE)));
        if ($page === 1) {
            unset($filters[$key]);
        } else {
            $filters[$key] = $page;
        }

        return $filters;
    }

    private function returnToSection(array $filters, string $section)
    {
        $params = array_filter($filters);

        return redirect(LocationScope::detailUrl('/account/notifications', $params, $params ? '#'.$section : ''));
    }

    public function announcementConsent(Request $request)
    {
        abort_unless(BroadcastConsent::enabled(), 404);
        $data = $request->validate(['opted_in' => 'required|boolean', 'version' => 'required|string|size:64']);
        $member = $request->user()->id;
        $next = (bool) $data['opted_in'];
        DB::transaction(function () use ($member, $next, $data) {
            User::lockForUpdate()->findOrFail($member);
            $current = BroadcastConsent::optedIn($member);
            if (! hash_equals(BroadcastConsent::version($current), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'Your announcement preference changed. Reload before saving.']);
            }
            if ($current !== $next) {
                DB::table('broadcast_consents')->updateOrInsert(['user_id' => $member], ['opted_in' => $next, 'updated_at' => now()]);
                Audit::record('broadcast.consent-changed', $member, context: ['opted_in' => $next]);
            }
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/notifications'))->with('status', 'Announcement preference saved.');
    }

    private function navigationFilters(Request $request): array
    {
        return $request->validate(['view' => 'nullable|in:all,unread', 'source' => 'nullable|in:reply,owner,announcement',
            'page' => 'nullable|integer|min:1|max:9999999']);
    }

    private function sources(Request $request): array
    {
        return array_filter([
            'reply' => app(Community::class)->enabled($request->attributes->get('site'), 'community') ? 'Discussion replies' : null,
            'owner' => OwnerNotifications::enabled() ? 'Submission updates' : null,
            'announcement' => Announcements::enabled() ? 'Announcements' : null,
        ]);
    }

    private function feedFilters(array $navigation, array $filters): array
    {
        return array_filter([
            'view' => ($navigation['view'] ?? null) === 'unread' ? 'unread' : null,
            'source' => $navigation['source'] ?? null,
        ] + array_intersect_key($filters, ['submission_view' => true, 'announcement_view' => true]));
    }

    public function readSelected(Request $request, AccountActivity $activity)
    {
        $navigation = $this->navigationFilters($request);
        $filters = $this->viewFilters($request);
        $data = $request->validate([
            'notices' => 'required|array|min:1|max:'.self::PAGE_SIZE,
            'notices.*' => ['required', 'string', 'distinct', 'regex:/^(reply|owner|announcement):[1-9][0-9]{0,17}$/D'],
        ]);
        $user = $request->user();
        $site = $request->attributes->get('site');
        $sources = $this->sources($request);
        $groups = [];
        foreach ($data['notices'] as $notice) {
            [$source, $id] = explode(':', $notice);
            abort_unless(isset($sources[$source]), 404);
            $groups[$source][] = $id;
        }

        DB::transaction(function () use ($activity, $user, $site, $groups) {
            // Use the same portal and recipient visibility as the feed, and
            // lock in stable source/id order. A rejected ID rolls back the batch.
            foreach (['reply', 'owner', 'announcement'] as $source) {
                if (! isset($groups[$source])) {
                    continue;
                }
                [$query, $column, $table] = match ($source) {
                    'reply' => [$activity->discussionNotifications($user, $site), 'notification.id', 'community_notifications'],
                    'owner' => [OwnerNotifications::visible($user, $site), 'alert.id', 'owner_notifications'],
                    'announcement' => [Announcements::visible($user->id), 'receipt.id', 'announcement_receipts'],
                };
                $ids = $groups[$source];
                $found = $query->whereIn($column, $ids)->orderBy($column)->lockForUpdate()->pluck($column);
                abort_unless($found->count() === count($ids), 404);
                DB::table($table)->where('user_id', $user->id)->whereIn('id', $ids)
                    ->whereNull('read_at')->update(['read_at' => now()]);
            }
        }, attempts: 3);

        $params = $this->feedFilters($navigation, $filters);
        if (($navigation['page'] ?? 1) > 1) {
            $remaining = $this->feedQuery($request, $activity, $sources, $navigation, $filters)?->count() ?? 0;
            $params = $this->clampPage($params + ['page' => $navigation['page']], 'page', $remaining);
        }

        return redirect(LocationScope::detailUrl('/account/notifications', $params))->with('status', 'Notifications marked as read.');
    }

    private function feedQuery(Request $request, AccountActivity $activity, array $sources, array $navigation, array $filters): ?Builder
    {
        $site = $request->attributes->get('site');
        $user = $request->user();
        $queries = [];
        if (isset($sources['reply'])) {
            $queries[] = $activity->discussionNotifications($user, $site)
                ->selectRaw("'reply' as source, notification.id, notification.created_at, notification.read_at, notification.reply_id as target_id, thread.id as thread_id, thread.title, actor.name as actor_name, NULL as kind, NULL as decision, NULL as body");
        }
        if (isset($sources['owner'])) {
            $queries[] = OwnerNotifications::visible($user, $site)
                ->selectRaw("'owner' as source, alert.id, alert.created_at, alert.read_at, alert.target_id, NULL as thread_id, NULL as title, NULL as actor_name, alert.kind, alert.decision, NULL as body");
        }
        if (isset($sources['announcement'])) {
            $queries[] = Announcements::visible($user->id)
                ->selectRaw("'announcement' as source, receipt.id, receipt.created_at, receipt.read_at, NULL as target_id, NULL as thread_id, announcement.title, NULL as actor_name, NULL as kind, NULL as decision, announcement.body");
        }
        if ($queries === []) {
            return null;
        }
        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return DB::query()->fromSub($union, 'activity')
            ->when(($navigation['view'] ?? null) === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($navigation['source'] ?? null, fn ($query, $source) => $query->where('source', $source))
            ->when(($filters['submission_view'] ?? null) === 'unread', fn ($query) => $query->where(fn ($type) => $type->where('source', '!=', 'owner')->orWhereNull('read_at')))
            ->when(($filters['announcement_view'] ?? null) === 'unread', fn ($query) => $query->where(fn ($type) => $type->where('source', '!=', 'announcement')->orWhereNull('read_at')));
    }

    public function index(Request $request, AccountActivity $activity)
    {
        $site = $request->attributes->get('site');
        $user = $request->user();
        $filters = $this->viewFilters($request);
        $navigation = $this->navigationFilters($request);
        $source = $navigation['source'] ?? null;
        $sourceOptions = $this->sources($request);
        $feedFilters = $this->feedFilters($navigation, $filters);
        $view = $navigation['view'] ?? 'all';
        $counts = $activity->counts($user, $site);
        // The layout displays these same counts. Share only this request's
        // read snapshot, never a cross-request cache of private activity.
        $request->attributes->set('notification_index_activity', [
            'member' => $user->id, 'site' => $site->id, 'counts' => $counts,
        ]);
        // Old notification links may still contain a section-specific page number.
        $legacyPage = isset($filters['announcement_view']) && ! isset($filters['submission_view'])
            ? ($filters['announcements'] ?? 1) : ($filters['updates'] ?? 1);
        $feed = $this->feedQuery($request, $activity, $sourceOptions, $navigation, $filters)
            ?->orderByDesc('created_at')->orderByDesc('id')->orderBy('source')
            ->paginate(self::PAGE_SIZE, ['*'], 'page', (int) ($navigation['page'] ?? $legacyPage))
            ->appends(['view' => $view] + $feedFilters + LocationScope::detailParams());
        $items = collect($feed?->items() ?? []);
        $replyItems = $items->where('source', 'reply');
        $ownerDestinations = OwnerNotifications::recordDestinations($items->where('source', 'owner'));
        $broadcast = BroadcastConsent::memberState($user->id);
        $broadcastEnabled = $broadcast['enabled'];
        $broadcastOptedIn = $broadcast['opted_in'];
        $push = PushDevices::registrationState($site);
        $pushEnabled = $push['enabled'];
        $pushKey = $push['key'];
        $pushDelivery = PushDelivery::available($site);
        $privatePushTest = $user->role === 'super_admin' && PushDelivery::privateTestAvailable($site);
        $pushDevices = $pushEnabled ? DB::table('push_devices')->join('sites', 'sites.id', '=', 'push_devices.site_id')
            ->where('push_devices.user_id', $user->id)->orderByDesc('push_devices.id')
            ->limit(10)->get(['push_devices.id', 'sites.name as site_name', 'push_devices.site_id', 'push_devices.created_at', 'push_devices.endpoint_hash']) : collect();
        $directReplies = ReplyLinks::directNotificationIds($user->id, $replyItems->pluck('target_id')->all());
        $eventThreads = EventDiscussions::publicThreadIds($site, $replyItems->pluck('thread_id')->all());
        $preferenceState = NotificationPreferences::memberState($user->id);
        $preferencesEnabled = $preferenceState['enabled'];
        $preferences = $preferenceState['preferences'];
        $jobSearchesEnabled = JobSearches::enabled($site);
        $jobAlertsEnabled = $jobSearchesEnabled && $preferences['job_summary'];
        $matchingSearches = $jobAlertsEnabled ? JobSearches::alertingSearchCount($user->id, $site) : 0;

        return response()->view('account.notifications', compact('counts', 'view', 'source', 'sourceOptions', 'feedFilters', 'feed', 'items', 'preferencesEnabled', 'preferences', 'jobSearchesEnabled', 'jobAlertsEnabled', 'matchingSearches', 'directReplies', 'eventThreads', 'ownerDestinations', 'pushEnabled', 'pushDelivery', 'pushKey', 'pushDevices', 'privatePushTest', 'broadcastEnabled', 'broadcastOptedIn'))
            ->header('Cache-Control', 'private, no-store');
    }
}
