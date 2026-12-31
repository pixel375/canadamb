<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommunityEvent;
use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\KeywordSearch;
use App\Support\LocalModeration;
use App\Support\ModerationAccess;
use App\Support\OwnerNotifications;
use App\Support\ReplyPublication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunityModerationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['status' => 'nullable|in:pending,approved,cancelled,rejected,withdrawn,removed', 'q' => 'nullable|string|max:100',
            'location' => 'nullable|integer|exists:locations,id', 'kind' => 'required_with:reference|nullable|in:threads,replies,events',
            'reference' => 'nullable|integer|min:1']);
        $location = $filters['location'] ?? null;
        $reviewer = $request->user();
        $ownSubmissions = ModerationAccess::ownSubmissions($reviewer);
        $scope = LocalModeration::scope($reviewer);
        abort_if($scope !== null && $location !== null && (int) $location !== $scope, 403);
        BoundedPages::validate($request, 'threads', 'replies', 'events');
        $location = $scope ?? $location;
        if ($scope !== null) {
            $filters['location'] = $scope;
        }
        $threads = CommunityThread::query()->when(! $ownSubmissions, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer->id)))->whereIn('status', ['pending', 'approved', 'rejected', 'withdrawn'])
            ->when($location, fn ($query, $id) => $query->where('location_id', $id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']));
        $replies = CommunityReply::query()->when(! $ownSubmissions, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer->id)))->whereIn('status', CommunityReply::WORKSPACE_STATUSES)
            ->where(fn ($query) => $query->whereIn('status', ['rejected', 'withdrawn', CommunityReply::STATUS_REMOVED])
                ->orWhereHas('thread', fn ($thread) => $thread->where('status', 'approved')))
            ->when($location, fn ($query, $id) => $query->whereHas('thread', fn ($thread) => $thread->where('location_id', $id)))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['body']));
        $events = CommunityEvent::query()->when(! $ownSubmissions, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer->id)))->whereIn('status', ['pending', 'approved', 'cancelled', 'rejected', 'withdrawn'])
            ->when($location, fn ($query, $id) => $query->where('location_id', $id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body', 'venue']));
        $counts = collect();
        $totals = [];
        $status = $filters['status'] ?? null;
        foreach (['threads' => $threads, 'replies' => $replies, 'events' => $events] as $name => $query) {
            if (filled($filters['kind'] ?? null) && $filters['kind'] !== $name) {
                $query->whereRaw('1 = 0');
            }
            if (isset($filters['reference'])) {
                $query->whereKey($filters['reference']);
            }
            $breakdown = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $totals[$name] = $status === null ? (int) $breakdown->sum() : (int) ($breakdown[$status] ?? 0);
            foreach ($breakdown as $key => $count) {
                $counts[$key] = ($counts[$key] ?? 0) + $count;
            }
        }
        $pages = [];
        foreach (['threads', 'replies', 'events'] as $name) {
            $page = filter_var($request->query($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
            if ($page !== false) {
                $pages[$name] = $page;
            }
        }

        return view('admin.community', [
            'filters' => $filters, 'counts' => $counts, 'localScope' => $scope, 'pages' => $pages, 'places' => Location::selectable()->when($scope !== null, fn ($query) => $query->whereKey($scope))->orderBy('name')->get(['id', 'name']),
            'threads' => $threads->when($status, fn ($query) => $query->where('status', $status))->with(['location', 'author', 'photos'])
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")->latest('id')->paginate(15, pageName: 'threads', total: $totals['threads'])->appends($filters + array_diff_key($pages, ['threads' => true]))->fragment('threads'),
            'replies' => $replies->when($status, fn ($query) => $query->where('status', $status))->with(['thread', 'author'])->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")->latest('id')->paginate(15, pageName: 'replies', total: $totals['replies'])->appends($filters + array_diff_key($pages, ['replies' => true]))->fragment('replies'),
            'events' => $events->when($status, fn ($query) => $query->where('status', $status))->with('location')
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")->latest('id')->paginate(15, pageName: 'events', total: $totals['events'])->appends($filters + array_diff_key($pages, ['events' => true]))->fragment('events'),
        ]);
    }

    public function threads(Request $request, int $thread)
    {
        if ($request->boolean('simple_review') && ! $request->filled('reason') && $request->input('action') === 'reject') {
            $request->merge(['reason' => 'Moderation decision.']);
        }
        $return = DB::transaction(function () use ($request, $thread) {
            $item = CommunityThread::lockForUpdate()->findOrFail($thread);
            LocalModeration::authorize($request->user()->id, $item->location_id, $item->author_id, 'discussion', $item->id);
            $data = $request->validate([
                'action' => 'required|in:approve,reject,pin,unpin,lock,unlock',
                'version' => 'required|string|size:64',
                'reason' => 'required_if:action,reject|nullable|string|max:300',
            ]);
            $return = $this->returnFilters($request, 'threads');
            if (! hash_equals($item->contentVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'The discussion changed. Reload the moderation queue before reviewing it.']);
            }
            $action = $data['action'];
            $changes = match ($action) {
                'approve' => ['status' => 'approved', 'last_activity_at' => now()],
                'reject' => ['status' => 'rejected'],
                'pin', 'unpin' => ['pinned' => $action === 'pin'],
                'lock', 'unlock' => ['locked' => $action === 'lock'],
            };
            abort_unless(match ($action) {
                'approve' => $item->status === 'pending',
                'reject' => in_array($item->status, ['pending', 'approved'], true),
                default => $item->status === 'approved',
            }, 409);
            $wasPublic = $item->status === 'approved';
            $item->forceFill($changes);
            if (! $item->isDirty()) {
                return $return;
            }
            $item->save();
            if (in_array($action, ['approve', 'reject'], true)) {
                OwnerNotifications::record($item->author_id, 'discussion', $item->id, $action === 'approve' ? 'approved' : ($wasPublic ? 'removed' : 'rejected'));
            }
            Audit::record('community.thread.'.$action, $request->user()->id, context: ['thread' => $thread, 'reason' => $data['reason'] ?? null]);

            return $return;
        }, attempts: 3);

        return $request->boolean('return_to_inbox') && $request->user()->can('manage-network') ? redirect('/admin')->with('status', 'Moderation decision saved.') : $this->done($return, 'threads');
    }

    public function replies(Request $request, int $reply)
    {
        if ($request->boolean('simple_review') && ! $request->filled('reason') && $request->input('action') === 'reject') {
            $request->merge(['reason' => 'Moderation decision.']);
        }
        $return = DB::transaction(function () use ($request, $reply) {
            $initial = CommunityReply::findOrFail($reply);
            $thread = CommunityThread::lockForUpdate()->findOrFail($initial->thread_id);
            $item = $thread->replies()->lockForUpdate()->findOrFail($reply);
            LocalModeration::authorize($request->user()->id, $thread->location_id, $item->author_id, 'reply', $item->id);
            $data = $request->validate(['action' => 'required|in:approve,reject', 'version' => 'required|string|size:64', 'reason' => 'required_if:action,reject|nullable|string|max:300']);
            $return = $this->returnFilters($request, 'replies');
            if (! hash_equals($item->contentVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'The reply changed. Reload the moderation queue before reviewing it.']);
            }
            $approval = $data['action'] === 'approve';
            abort_unless($approval ? $item->status === 'pending' : in_array($item->status, ['pending', 'approved'], true), 409);
            $wasPublic = $item->status === 'approved';
            if ($approval) {
                abort_unless($thread->status === 'approved', 409);
                ReplyPublication::approve($thread, $item);
            }
            if (! $approval) {
                $item->forceFill(['status' => 'rejected'])->save();
            }
            OwnerNotifications::record($item->author_id, 'reply', $item->id, $approval ? 'approved' : ($wasPublic ? 'removed' : 'rejected'));
            Audit::record('community.reply.'.$data['action'], $request->user()->id, context: ['reply' => $reply, 'reason' => $data['reason'] ?? null]);

            return $return;
        }, attempts: 3);

        return $request->boolean('return_to_inbox') && $request->user()->can('manage-network') ? redirect('/admin')->with('status', 'Moderation decision saved.') : $this->done($return, 'replies');
    }

    public function events(Request $request, int $event)
    {
        if ($request->boolean('simple_review') && ! $request->filled('reason') && $request->input('action') === 'reject') {
            $request->merge(['reason' => 'Moderation decision.']);
        }
        $return = DB::transaction(function () use ($request, $event) {
            $item = CommunityEvent::lockForUpdate()->findOrFail($event);
            LocalModeration::authorize($request->user()->id, $item->location_id, $item->author_id, 'event', $item->id);
            $data = $request->validate(['action' => 'required|in:approve,reject', 'version' => 'required|string|size:64', 'reason' => 'required_if:action,reject|nullable|string|max:300']);
            $return = $this->returnFilters($request, 'events');
            if (! hash_equals($item->contentVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'The event changed. Reload the moderation queue before reviewing it.']);
            }
            if ($data['action'] === 'approve') {
                abort_unless($item->status === 'pending', 409);
                abort_if(($item->localEnd() ?? $item->localStart())->isPast(), 409, 'This event has already ended.');
            } else {
                abort_unless(in_array($item->status, ['pending', 'approved', 'cancelled'], true), 409);
            }
            $wasPublic = in_array($item->status, ['approved', 'cancelled'], true);
            $item->forceFill(['status' => $data['action'] === 'approve' ? 'approved' : 'rejected'])->save();
            OwnerNotifications::record($item->author_id, 'event', $item->id, $data['action'] === 'approve' ? 'approved' : ($wasPublic ? 'removed' : 'rejected'));
            Audit::record('community.event.'.$data['action'], $request->user()->id, context: ['event' => $event, 'reason' => $data['reason'] ?? null]);

            return $return;
        }, attempts: 3);

        return $request->boolean('return_to_inbox') && $request->user()->can('manage-network') ? redirect('/admin')->with('status', 'Moderation decision saved.') : $this->done($return, 'events');
    }

    private function returnFilters(Request $request, string $section): array
    {
        $data = $request->validate([
            'return_filters' => 'sometimes|array:status,q,location,kind,reference,threads,replies,events',
            'return_filters.status' => 'nullable|in:pending,approved,cancelled,rejected,withdrawn,removed',
            'return_filters.q' => 'nullable|string|max:100',
            'return_filters.location' => 'nullable|integer|exists:locations,id',
            'return_filters.kind' => 'required_with:return_filters.reference|nullable|in:threads,replies,events',
            'return_filters.reference' => 'nullable|integer|min:1',
            'return_filters.threads' => 'nullable|integer|min:2',
            'return_filters.replies' => 'nullable|integer|min:2',
            'return_filters.events' => 'nullable|integer|min:2',
        ]);
        $filters = array_filter($data['return_filters'] ?? [], fn ($value) => $value !== null && $value !== '');
        $scope = LocalModeration::scope($request->user());
        abort_if($scope !== null && isset($filters['location']) && (int) $filters['location'] !== $scope, 403);
        if ($scope !== null) {
            $filters['location'] = $scope;
        }
        unset($filters[$section]);

        return $filters;
    }

    private function done(array $filters, string $section)
    {
        // Preserve existing plain POST clients while returning filtered forms to their queue section.
        return redirect('/admin/community'.($filters ? '?'.http_build_query($filters).'#'.$section : ''))->with('status', 'Moderation decision saved.');
    }
}
