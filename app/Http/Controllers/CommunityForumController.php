<?php

namespace App\Http\Controllers;

use App\Models\CommunityEvent;
use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BrowseReturn;
use App\Support\Community;
use App\Support\DiscussionPhotos;
use App\Support\EventDiscussions;
use App\Support\HomepagePreferences;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\NetworkUrl;
use App\Support\PublicationCommunity;
use App\Support\PublicationPolicy;
use App\Support\ReplyLinks;
use App\Support\ReplyPublication;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CommunityForumController extends Controller
{
    private const NOTIFICATION_PAGE_SIZE = 20;

    public function __construct(private readonly Community $community) {}

    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);
        $filters = $request->validate(BrowseReturn::discussionRules($site));
        $matching = $this->community->threads($site->location_id)
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->when($filters['location'] ?? null, fn ($query, $slug) => $query->whereHas('location', fn ($place) => $place->where('slug', $slug)));
        if (($filters['topics'] ?? null) === 'open') {
            $matching->where('locked', false);
        } elseif (($filters['topics'] ?? null) === 'unanswered') {
            $matching->where('locked', false)->whereDoesntHave('replies', fn ($query) => $query->where('status', 'approved'));
        } elseif (($filters['topics'] ?? null) === 'following') {
            abort_unless($request->user()?->hasVerifiedEmail(), 403);
            $matching->manuallyFollowedBy($request->user()->id);
        }
        if (isset($filters['activity'])) {
            $since = now()->subDays((int) $filters['activity']);
            $matching->where(fn ($query) => $query->where('last_activity_at', '>=', $since)
                ->orWhere(fn ($query) => $query->whereNull('last_activity_at')->where('created_at', '>=', $since)));
        }
        $categoryCounts = (clone $matching)->toBase()->select('category')->selectRaw('COUNT(*) as total')->groupBy('category')->pluck('total', 'category');
        $threads = $matching->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->orderByDesc('pinned');
        if (($filters['sort'] ?? null) === 'trending') {
            $threads->withCount(['replies as recent_replies_count' => fn ($query) => $query->where('status', 'approved')
                ->where('created_at', '>=', now()->subDays(7))->where('created_at', '<=', now())]);
        }
        match ($filters['sort'] ?? 'recent') {
            'newest' => $threads->latest('created_at'),
            'replies' => $threads->orderByDesc('replies_count')->orderByDesc('last_activity_at'),
            'trending' => $threads->orderByDesc('recent_replies_count')->orderByDesc('last_activity_at'),
            default => $threads->orderByDesc('last_activity_at'),
        };
        // Sorting and the display-only reply counts do not narrow this total.
        $total = isset($filters['category']) ? (int) ($categoryCounts[$filters['category']] ?? 0) : (int) $categoryCounts->sum();
        $threads = $threads->orderByDesc('id')->paginate(18, total: $total)->appends(LocationScope::preserveAll($filters));

        // The Discussions hub includes an optional, day-grouped event timeline.
        // No hidden or out-of-scope events are exposed.
        $eventsEnabled = $this->community->enabled($site, 'events');
        $eventDays = collect();
        $eventDiscussionIds = [];
        if ($eventsEnabled) {
            $start = now('UTC')->format('Y-m-d H:i:s');
            $until = now('America/Winnipeg')->addDays(60)->endOfDay()->utc()->format('Y-m-d H:i:s');
            $eventPlace = LocationScope::forBrowsing($site, $filters['location'] ?? null);
            $events = $this->community->events($eventPlace?->id)
                ->where('status', 'approved')->where('starts_at', '<=', $until)
                ->where(fn ($query) => $query->where('starts_at', '>=', $start)->orWhere('ends_at', '>', $start))
                ->orderBy('starts_at')->orderBy('id')->limit(60)->get();
            $eventDiscussionIds = EventDiscussions::publicThreadsForEvents($site, $events->modelKeys());
            $today = now('America/Winnipeg')->toDateString();
            $eventDays = $events->groupBy(fn (CommunityEvent $event) => max($today, $event->localStart()->toDateString()));
        }

        $places = $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect();

        $browseContext = BrowseReturn::capture($request, 'from_discussions', $filters, $threads->currentPage());

        return response()->view('community.forum', compact('browseContext', 'threads', 'filters', 'eventDays', 'eventsEnabled', 'places', 'categoryCounts', 'eventDiscussionIds'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function thread(Request $request, int $thread)
    {
        $item = $this->visible($request)->with('photos')->findOrFail($thread);
        BoundedPages::validate($request);
        $site = $request->attributes->get('site');
        $canonical = NetworkUrl::to($this->community->canonicalSite($item, 'community'), '/community/'.$item->id);

        $browseContext = BrowseReturn::read($request, 'from_discussions');
        $browseReturn = BrowseReturn::url($browseContext);
        $replies = ReplyLinks::displayReplies($item)->selectMemberContent(publishedOnly: true)
            ->addSelect(['legacy_removed' => ReplyLinks::publishedWithdrawal()->limit(1)])
            ->with('author')->oldest('id')->paginate(25)->appends($browseContext + LocationScope::detailParams());
        $replyLinksEnabled = ReplyLinks::enabled();
        $parents = ReplyLinks::publicParents($item, $replies->pluck('id')->all());
        $replyTo = null;
        if ($replyLinksEnabled && $request->filled('reply_to')) {
            $selection = $request->validate(['reply_to' => 'required|integer|min:1']);
            $replyTo = $item->replies()->where('status', 'approved')->with('author')->findOrFail($selection['reply_to']);
        }
        $member = $request->user();
        $isAuthor = $member && (int) $item->author_id === $member->id;
        $following = $member && ($isAuthor || DB::table('community_thread_follows')
            ->where(['thread_id' => $thread, 'user_id' => $member->id])->exists());

        $related = HomepagePreferences::shows($request->user(), 'community')
            ? $this->community->threads($site->location_id)->whereKeyNot($item->id)
                ->where('category', $item->category)
                ->when($item->location_id, fn ($query, $id) => $query->where('location_id', $id))
                ->orderByDesc('last_activity_at')->latest('id')->limit(3)->get()
            : collect();

        $event = EventDiscussions::publicEvent($site, $item);
        $eventReviewPending = ! $event && EventDiscussions::pendingReview($site, $item);
        $ownsDiscussion = $isAuthor && $member->hasVerifiedEmail();
        $hasManagedEventLink = $ownsDiscussion && EventDiscussions::eventIdsForThreads([$item->id]) !== [];
        $canManageEvents = $hasManagedEventLink && $this->community->enabled($site, 'events');

        return view('community.thread', compact('browseContext', 'browseReturn', 'item', 'canonical', 'replies', 'following', 'related', 'event', 'eventReviewPending', 'replyLinksEnabled', 'parents', 'replyTo', 'ownsDiscussion', 'hasManagedEventLink', 'canManageEvents'));
    }

    public function owned(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);
        BoundedPages::validate($request);
        $statuses = ['pending', 'approved', 'rejected', 'withdrawn'];
        $filters = $request->validate($this->workspaceFilterRules());
        $owned = CommunityThread::where('author_id', $request->user()->id)
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id));
        $owned->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category));
        $counts = (clone $owned)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $items = $owned->with(['location', 'photos:id,thread_id,position'])->withCount(['replies' => fn ($query) => $query->where('status', 'approved')])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status));
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $items->oldest('id'),
            'replies' => $items->orderByDesc('replies_count')->latest('id'),
            default => $items->latest('id'),
        };
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $items = $items->paginate(18, total: $total)->appends($filters + LocationScope::detailParams());

        $linkedEvents = EventDiscussions::eventIdsForThreads($items->pluck('id')->all());

        $terminalEventThreads = EventDiscussions::terminalEventThreads(array_keys($linkedEvents));

        return view('community.owned', compact('items', 'counts', 'statuses', 'filters', 'linkedEvents', 'terminalEventThreads'));
    }

    public function edit(Request $request, int $thread)
    {
        $item = $this->editableThread($request, $thread);
        $item->load('photos');
        $returnFilters = $this->workspaceReturnFilters($request);
        $returnPath = LocationScope::detailUrl('/account/discussions', $returnFilters ?: ['reference' => $item->id]);

        return view('community.edit-thread', compact('item', 'returnFilters', 'returnPath'));
    }

    public function update(Request $request, int $thread, DiscussionPhotos $photos)
    {
        $editable = $this->editableThread($request, $thread);
        $data = $request->validate([
            'title' => 'required|string|max:140', 'body' => 'required|string|min:10|max:5000',
            'category' => ['required', Rule::in(array_keys(Community::FORUMS))],
            'version' => 'required|string|size:64',
            'manage_photos' => ['sometimes', 'accepted'],
            'keep_photos' => ['sometimes', 'array', 'list', 'max:'.DiscussionPhotos::LIMIT],
            'keep_photos.*' => ['required', 'integer', 'min:1', 'distinct'],
        ] + DiscussionPhotos::rules());
        $this->checkThreadVersion($editable, $data['version']);
        $returnFilters = $this->workspaceReturnFilters($request);
        $keep = isset($data['manage_photos']) ? ($data['keep_photos'] ?? []) : null;
        $uploads = $photos->store($data['photos'] ?? []);

        try {
            [$message, $removed] = DB::transaction(function () use ($request, $thread, $data, $photos, $keep, $uploads) {
                $item = $this->editableThread($request, $thread, lock: true);
                $this->checkThreadVersion($item, $data['version']);
                $removed = $photos->update($item, $keep, $uploads);
                $item->fill(collect($data)->only(['title', 'body', 'category'])->all());
                if (! $item->isDirty() && $removed === [] && $uploads === []) {
                    return ['No changes. Your discussion status is unchanged.', []];
                }

                $approved = $item->status === 'approved'
                    && PublicationPolicy::allows('discussions', $request->user(), $item->location_id, 'edit');
                if (! $approved) {
                    $item->forceFill(['status' => 'pending', 'pinned' => false]);
                }
                $item->save();
                Audit::record('community.thread.edited', $request->user()->id, context: ['thread' => $thread]);

                return [$approved ? 'Discussion updated.' : 'Discussion submitted for review.', $removed];
            }, attempts: 3);
        } catch (Throwable $error) {
            $photos->delete($uploads);
            throw $error;
        }
        $photos->delete($removed);

        return redirect(LocationScope::detailUrl('/account/discussions', $returnFilters))->with('status', $message);
    }

    private function editableThread(Request $request, int $thread, bool $lock = false): CommunityThread
    {
        $item = $this->ownedThread($request)->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($thread);
        abort_if($item->locked || ! in_array($item->status, ['pending', 'approved', 'rejected'], true), 409);
        abort_if(EventDiscussions::eventIdsForThreads([$item->id]) !== [], 409, 'Edit official event details through My events.');

        return $item;
    }

    private function checkThreadVersion(CommunityThread $item, string $version): void
    {
        if (! hash_equals($item->contentVersion(), $version)) {
            throw ValidationException::withMessages(['version' => 'This discussion changed. Reload the editor before saving.']);
        }
    }

    public function withdraw(Request $request, int $thread)
    {
        $returnFilters = DB::transaction(function () use ($request, $thread) {
            $initial = $this->ownedThread($request)->findOrFail($thread);
            $linked = EventDiscussions::eventIdsForThreads([$initial->id]);
            // Event management acquires the event lock before the thread lock.
            $event = isset($linked[$initial->id]) ? CommunityEvent::lockForUpdate()->findOrFail($linked[$initial->id]) : null;
            $item = $this->ownedThread($request)->lockForUpdate()->findOrFail($thread);
            abort_if($item->locked || ! in_array($item->status, ['pending', 'approved', 'rejected'], true), 409);
            abort_if($event && (! in_array($event->status, ['cancelled', 'withdrawn'], true)
                || $event->author_id !== $item->author_id || $event->location_id !== $item->location_id), 409, 'Manage linked events through My events.');
            $data = $request->validate(['version' => 'required|string|size:64']);
            if (! hash_equals($item->contentVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'Discussion changed. Reload before deleting.']);
            }
            $returnFilters = $this->workspaceReturnFilters($request);
            $item->forceFill(['status' => 'withdrawn', 'pinned' => false])->save();
            Audit::record('community.thread.withdrawn', $request->user()->id, context: ['thread' => $thread]);

            return $returnFilters;
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/discussions', $returnFilters))->with('status', 'Discussion deleted.');
    }

    private function workspaceFilterRules(bool $replies = false): array
    {
        $rules = [
            'status' => ['nullable', Rule::in($replies ? CommunityReply::WORKSPACE_STATUSES : ['pending', 'approved', 'rejected', 'withdrawn'])],
            'q' => 'nullable|string|max:100',
        ];

        return $rules + ($replies
            ? ['sort' => 'nullable|in:newest,oldest', 'thread' => 'nullable|integer|min:1', 'reference' => 'nullable|integer|min:1']
            : ['category' => ['nullable', Rule::in(array_keys(Community::FORUMS))], 'sort' => 'nullable|in:newest,oldest,replies', 'reference' => 'nullable|integer|min:1']);
    }

    private function workspaceReturnFilters(Request $request, bool $replies = false): array
    {
        $allowed = $this->workspaceFilterRules($replies);
        $rules = ['return_filters' => 'nullable|array'];
        foreach ($allowed as $key => $rule) {
            $rules['return_filters.'.$key] = $rule;
        }
        $data = $request->validate($rules);

        return array_filter(array_intersect_key($data['return_filters'] ?? [], $allowed), fn ($value) => $value !== null && $value !== '');
    }

    private function ownedThread(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);

        return CommunityThread::where('author_id', $request->user()->id)
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id));
    }

    public function ownedReplies(Request $request)
    {
        $statuses = CommunityReply::WORKSPACE_STATUSES;
        $filters = $request->validate($this->workspaceFilterRules(replies: true));
        $owned = $this->ownedReplyQuery($request);
        BoundedPages::validate($request);
        $owned->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query->whereNotIn('status', CommunityReply::BODY_HIDDEN_STATUSES), $filters['q'], ['body']))
            ->when($filters['thread'] ?? null, fn ($query, $thread) => $query->where('thread_id', $thread)->whereHas('thread', fn ($parent) => $parent->where('status', 'approved')));
        $counts = (clone $owned)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $items = $owned->selectMemberContent()->with('thread:id,title,status,locked')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('id', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')->paginate(20, total: $total)->appends($filters + LocationScope::detailParams());

        return view('community.owned-replies', compact('items', 'counts', 'statuses', 'filters'));
    }

    public function editReply(Request $request, int $reply)
    {
        $item = $this->ownedReplyQuery($request)->with('thread')->findOrFail($reply);
        $this->ensureReplyEditable($item->thread, $item);

        $origin = $request->validate(['from' => 'nullable|in:discussion', 'page' => 'nullable|integer|min:1|max:100000']);
        $returnFilters = $this->workspaceReturnFilters($request, replies: true);
        if ($returnFilters) {
            $origin['return_filters'] = $returnFilters;
        }
        $returnPath = $this->replyReturnPath($item, $origin);

        $needsReview = ! $this->keepsReplyApproval($request, $item->thread, $item);

        return view('community.edit-reply', compact('item', 'origin', 'returnPath', 'returnFilters', 'needsReview'));
    }

    public function updateReply(Request $request, int $reply)
    {
        [$returnPath, $changed, $approved] = DB::transaction(function () use ($request, $reply) {
            $initial = $this->ownedReplyQuery($request)->findOrFail($reply);
            $thread = CommunityThread::lockForUpdate()->findOrFail($initial->thread_id);
            $item = $this->ownedReplyQuery($request)->lockForUpdate()->findOrFail($reply);
            $this->ensureReplyEditable($thread, $item);
            $data = $request->validate(['body' => 'required|string|min:5|max:3000', 'version' => 'required|string|size:64', 'from' => 'nullable|in:discussion', 'page' => 'nullable|integer|min:1|max:100000']);
            $this->checkReplyVersion($item, $data['version']);
            $data['return_filters'] = $this->workspaceReturnFilters($request, replies: true);
            $changed = $item->body !== $data['body'];
            if ($changed) {
                $approvedEdit = $this->keepsReplyApproval($request, $thread, $item);
                $item->forceFill(['body' => $data['body'], 'status' => $approvedEdit ? 'approved' : 'pending'])->save();
                Audit::record('community.reply.edited', $request->user()->id, context: ['reply' => $reply]);
            }

            return [$this->replyReturnPath($item, $data), $changed, $item->status === 'approved'];
        }, attempts: 3);

        return redirect($returnPath)->with('status', $changed ? ($approved ? 'Reply updated.' : 'Reply submitted for review.') : 'No changes. Your reply status is unchanged.');
    }

    private function keepsReplyApproval(Request $request, CommunityThread $thread, CommunityReply $reply): bool
    {
        return $reply->status === 'approved' && PublicationPolicy::allows('replies', $request->user(), $thread->location_id, 'edit');
    }

    private function replyReturnPath(CommunityReply $item, array $origin): string
    {
        if (($origin['from'] ?? null) !== 'discussion') {
            return LocationScope::detailUrl('/account/replies', $origin['return_filters'] ?? []);
        }
        $page = (int) ($origin['page'] ?? 1);

        return LocationScope::detailUrl('/community/'.$item->thread_id, $page > 1 ? ['page' => $page] : [], '#discussion-replies');
    }

    public function withdrawReply(Request $request, int $reply)
    {
        [$returnPath, $removed] = DB::transaction(function () use ($request, $reply) {
            $initial = $this->ownedReplyQuery($request)->findOrFail($reply);
            $thread = CommunityThread::lockForUpdate()->findOrFail($initial->thread_id);
            $item = $this->ownedReplyQuery($request)->lockForUpdate()->findOrFail($reply);
            $this->ensureReplyEditable($thread, $item);
            $data = $request->validate(['version' => 'required|string|size:64', 'from' => 'nullable|in:discussion', 'page' => 'nullable|integer|min:1|max:100000']);
            $this->checkReplyVersion($item, $data['version']);
            $data['return_filters'] = $this->workspaceReturnFilters($request, replies: true);
            $removed = $item->status === 'approved';
            $item->forceFill(['status' => $removed ? CommunityReply::STATUS_REMOVED : 'withdrawn'])->save();
            Audit::record($removed ? 'community.reply.removed' : 'community.reply.withdrawn', $request->user()->id, context: ['reply' => $reply]);

            return [$this->replyReturnPath($item, $data), $removed];
        }, attempts: 3);

        return redirect($returnPath)->with('status', $removed ? 'Comment removed.' : 'Reply deleted.');
    }

    private function ownedReplyQuery(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);

        return CommunityReply::where('author_id', $request->user()->id)
            ->whereHas('thread', fn ($query) => $query->when($site->location_id, fn ($thread, $id) => $thread->where('location_id', $id)));
    }

    private function ensureReplyEditable(CommunityThread $thread, CommunityReply $item): void
    {
        abort_if($thread->status !== 'approved' || $thread->locked || ! in_array($item->status, ['pending', 'approved', 'rejected'], true), 409);
    }

    private function checkReplyVersion(CommunityReply $item, string $version): void
    {
        if (! hash_equals($item->contentVersion(), $version)) {
            throw ValidationException::withMessages(['version' => 'This reply changed. Reload before saving.']);
        }
    }

    public function followed(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);
        BoundedPages::validate($request);

        $filters = $this->followFilters($request);
        $member = $request->user()->id;
        $threads = $this->community->threads($site->location_id)->manuallyFollowedBy($member)
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->orderByDesc('last_activity_at')->orderByDesc('id')
            ->paginate(18)->appends($filters + LocationScope::detailParams());
        $hidden = DB::table('community_thread_follows')->where('user_id', $member)
            ->whereIn('thread_id', $this->unavailableFollowIds($request))->count();

        return view('community.followed', compact('threads', 'filters', 'hidden'));
    }

    public function replyPermalink(Request $request, int $thread, int $reply)
    {
        $item = $this->visible($request)->findOrFail($thread);
        $target = ReplyLinks::displayReplies($item, includeUnattributed: false)->findOrFail($reply, ['id']);
        $position = ReplyLinks::displayReplies($item)->where('id', '<=', $target->id)->count();
        $page = (int) ceil($position / 25);
        $destination = NetworkUrl::to($request->attributes->get('site'), LocationScope::detailUrl('/community/'.$item->id, ($page > 1 ? ['page' => $page] : []) + BrowseReturn::read($request, 'from_discussions'), '#reply-'.$target->id));

        return redirect()->away($destination,
            302, ['Cache-Control' => 'no-store']);
    }

    public function create(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);

        $eventsEnabled = $this->community->enabled($site, 'events');
        $postType = $request->query('type') === 'event' ? 'event' : 'discussion';
        abort_if($postType === 'event' && ! $eventsEnabled, 404);

        $category = $request->query('category');
        $reuse = $request->validate(['reuse' => 'nullable|integer|min:1'])['reuse'] ?? null;
        abort_if($reuse && $postType !== 'event', 404);
        $source = $reuse ? $this->community->events($site->location_id)
            ->where('author_id', $request->user()->id)->findOrFail($reuse) : null;

        return view('community.new-thread', [
            'source' => $source,
            'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'eventsEnabled' => $eventsEnabled,
            'postType' => $postType,
            'suggestedLocation' => $source?->location ?? LocationScope::currentBrowsing($site),
            'suggestedCategory' => is_string($category) && array_key_exists($category, Community::FORUMS) ? $category : null,
        ]);
    }

    public function store(Request $request, DiscussionPhotos $photos)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);
        $data = $request->validate([
            'title' => 'required|string|max:140', 'body' => 'required|string|min:10|max:5000',
            'category' => ['required', Rule::in(array_keys(Community::FORUMS))], 'location_id' => PublicationCommunity::rules($request),
        ] + DiscussionPhotos::rules());
        $requested = PublicationCommunity::resolve($request, $data['location_id'] ?? null);
        $data['location_id'] = $site->isNetwork() && $requested === null ? null : LocationScope::forPublication($site, $requested);
        $uploads = $photos->store($data['photos'] ?? []);
        unset($data['photos']);

        try {
            $item = DB::transaction(function () use ($request, $data, $uploads) {
                $author = $request->user()->id;
                // Serialize submissions by the same member across network portals.
                User::lockForUpdate()->findOrFail($author);
                $duplicate = CommunityThread::where('author_id', $author)->where('location_id', $data['location_id'])
                    ->where('category', $data['category'])->where('title', $data['title'])->where('body', $data['body'])
                    ->whereIn('status', ['pending', 'approved'])->where('created_at', '>=', now()->subMinute())->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['title' => 'You recently submitted this same discussion. Check My discussions before trying again.']);
                }
                $item = CommunityThread::create($data + ['author_id' => $author]);
                if ($uploads !== []) {
                    $item->photos()->createMany($uploads);
                }
                if (PublicationPolicy::allows('discussions', $request->user(), $item->location_id)) {
                    $item->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
                    Audit::record('community.thread.auto-approved', null, context: ['thread' => $item->id]);
                }

                return $item;
            }, attempts: 3);
        } catch (Throwable $error) {
            $photos->delete($uploads);
            throw $error;
        }

        $destination = $item->category === Community::NEWCOMER_CATEGORY
            ? '/move-to-manitoba/discussions' : LocationScope::browseUrl($site, '/community', LocationScope::currentBrowsing($site));

        return redirect($destination)->with('status', $item->status === 'approved' ? 'Discussion published.' : 'Discussion submitted for review.');
    }

    public function reply(Request $request, int $thread)
    {
        [$reply, $hasParent, $page] = DB::transaction(function () use ($request, $thread) {
            $item = $this->visible($request)->lockForUpdate()->findOrFail($thread);
            abort_if($item->locked, 409, 'This discussion is locked.');
            $selection = $request->validate(['parent_reply_id' => 'nullable|integer|min:1']);
            $parent = null;
            if (isset($selection['parent_reply_id'])) {
                abort_unless(ReplyLinks::enabled(), 404);
                $parent = $item->replies()->where('status', 'approved')->lockForUpdate()->findOrFail($selection['parent_reply_id']);
            }
            $page = (int) ($request->validate(['reply_page' => 'nullable|integer|min:1|max:100000'])['reply_page'] ?? 1);
            // Recover the same composer and validated parent even without a Referer.
            try {
                $data = $request->validate(['body' => 'required|string|min:5|max:3000']);
                // The thread lock serializes submissions across all portals.
                $recent = $item->replies()->where('author_id', $request->user()->id)
                    ->where('body', $data['body'])->whereIn('status', ['pending', 'approved'])
                    ->where('created_at', '>=', now()->subMinute());
                ReplyLinks::sameDestination($recent, $parent?->id);
                if ($recent->exists()) {
                    throw ValidationException::withMessages(['body' => 'You recently submitted this same reply.']);
                }
            } catch (ValidationException $exception) {
                $params = ($page > 1 ? ['page' => $page] : []) + ($parent ? ['reply_to' => $parent->id] : []);
                throw $exception->redirectTo(LocationScope::detailUrl('/community/'.$thread, $params + BrowseReturn::read($request, 'from_discussions'), '#reply-composer'));
            }
            $reply = $item->replies()->create(['body' => $data['body'], 'author_id' => $request->user()->id]);
            if ($parent) {
                ReplyLinks::attach($reply, $parent);
            }
            if (PublicationPolicy::allows('replies', $request->user(), $item->location_id)) {
                ReplyPublication::approve($item, $reply);
                Audit::record('community.reply.auto-approved', null, context: ['reply' => $reply->id]);
            }

            return [$reply, $parent !== null, $page];
        }, attempts: 3);

        $linkedApproved = $hasParent && $reply->status === 'approved';
        $destination = $linkedApproved ? '/community/'.$thread.'/replies/'.$reply->id : '/community/'.$thread;
        $params = ! $linkedApproved && $page > 1 ? ['page' => $page] : [];

        return redirect(LocationScope::detailUrl($destination, $params + BrowseReturn::read($request, 'from_discussions'), $params ? '#discussion-replies' : ''))->with('status', $reply->status === 'approved' ? 'Reply published.' : 'Reply submitted for review.');
    }

    public function follow(Request $request, int $thread)
    {
        DB::transaction(function () use ($request, $thread) {
            $item = $this->visible($request)->lockForUpdate()->findOrFail($thread);
            $member = $request->user()->id;
            if ((int) $item->author_id !== $member) {
                DB::table('community_thread_follows')->insertOrIgnore(['thread_id' => $item->id, 'user_id' => $member]);
            }
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/community/'.$thread, BrowseReturn::read($request, 'from_discussions')))->with('status', 'You are following this discussion.');
    }

    public function unfollow(Request $request, int $thread)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);
        CommunityThread::manuallyFollowedBy($request->user()->id)
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))->findOrFail($thread);
        $returnToFollowing = $request->input('return_to') === 'following';
        $filters = $returnToFollowing ? $this->followFilters($request) : [];
        DB::table('community_thread_follows')->where(['thread_id' => $thread, 'user_id' => $request->user()->id])->delete();

        return redirect($returnToFollowing ? $this->followReturnPath($filters) : LocationScope::detailUrl('/community/'.$thread, BrowseReturn::read($request, 'from_discussions')))
            ->with('status', 'You stopped following this discussion.');
    }

    public function clearUnavailableFollows(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);
        $request->validate(['confirm_remove' => 'accepted']);
        $filters = $this->followFilters($request);
        $removed = DB::table('community_thread_follows')->where('user_id', $request->user()->id)
            ->whereIn('thread_id', $this->unavailableFollowIds($request))->delete();

        return redirect($this->followReturnPath($filters))->with('status', $removed.' unavailable discussion follows removed.');
    }

    private function followFilters(Request $request): array
    {
        return $request->validate(['q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(Community::FORUMS))]]);
    }

    private function followReturnPath(array $filters): string
    {
        return LocationScope::detailUrl('/account/followed-discussions', array_filter($filters, fn ($value) => $value !== null && $value !== ''));
    }

    private function unavailableFollowIds(Request $request)
    {
        $site = $request->attributes->get('site');

        return CommunityThread::notAuthoredBy($request->user()->id)->where('status', '!=', 'approved')
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))->select('id');
    }

    public function notifications(Request $request)
    {
        $filters = $request->validate(['view' => 'sometimes|in:all,unread,read', 'q' => 'nullable|string|max:100', 'period' => 'nullable|in:7,30,90']);
        $view = $filters['view'] ?? 'all';
        $unread = $this->visibleNotifications($request)->whereNull('notifications.read_at');
        BoundedPages::validate($request);
        $unreadCount = (clone $unread)->count();
        $readCutoff = $unread->max('notifications.id');
        $notifications = $this->matchingNotifications($request, $filters)->orderByRaw('CASE WHEN notifications.read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('notifications.id')
            ->paginate(self::NOTIFICATION_PAGE_SIZE, ['notifications.id', 'notifications.reply_id', 'notifications.read_at', 'notifications.created_at', 'threads.id as thread_id', 'threads.title', 'actors.name as actor_name'])
            ->appends($filters + LocationScope::detailParams());
        $directReplies = ReplyLinks::directNotificationIds($request->user()->id, $notifications->pluck('reply_id')->all());

        $eventThreads = EventDiscussions::publicThreadIds($request->attributes->get('site'), $notifications->pluck('thread_id')->all());

        return response()->view('community.notifications', compact('notifications', 'view', 'unreadCount', 'readCutoff', 'filters', 'directReplies', 'eventThreads'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function readNotification(Request $request, int $notification)
    {
        abort_unless($this->visibleNotifications($request)->where('notifications.id', $notification)->exists(), 404);
        $returnTo = $request->input('return_to');
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'period' => 'nullable|in:7,30,90', 'page' => 'nullable|integer|min:1']);
        DB::table('community_notifications')->where(['id' => $notification, 'user_id' => $request->user()->id])
            ->whereNull('read_at')->update(['read_at' => now()]);

        return in_array($returnTo, ['all', 'unread', 'read'], true)
            ? redirect($this->notificationReturnPath($this->clampNotificationPage($request, ['view' => $returnTo === 'all' ? null : $returnTo] + $filters)))
                ->with('status', 'Notification marked as read.')
            : redirect(LocationScope::detailUrl('/account/notifications'));
    }

    public function openNotification(Request $request, int $notification)
    {
        $target = DB::transaction(function () use ($request, $notification) {
            $item = $this->visibleNotifications($request)->where('notifications.id', $notification)
                ->select('notifications.id', 'notifications.reply_id', 'threads.id as thread_id')->lockForUpdate()->first();
            abort_unless($item, 404);
            DB::table('community_notifications')->where(['id' => $item->id, 'user_id' => $request->user()->id])
                ->whereNull('read_at')->update(['read_at' => now()]);

            return $item;
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/community/'.$target->thread_id.'/replies/'.$target->reply_id), 303, ['Cache-Control' => 'no-store']);
    }

    public function updateSelectedNotifications(Request $request)
    {
        $data = $request->validate([
            'notifications' => 'required|array|list|min:1|max:20',
            'notifications.*' => 'required|integer|distinct|min:1',
            'action' => 'required|in:read,unread',
            'view' => 'nullable|in:all,unread,read',
            'q' => 'nullable|string|max:100', 'period' => 'nullable|in:7,30,90', 'page' => 'nullable|integer|min:1',
        ]);
        DB::transaction(function () use ($request, $data) {
            $ids = $this->visibleNotifications($request)->whereIn('notifications.id', $data['notifications'])
                ->orderBy('notifications.id')->lockForUpdate()->pluck('notifications.id');
            abort_unless($ids->count() === count($data['notifications']), 404);
            $query = DB::table('community_notifications')->where('user_id', $request->user()->id)->whereIn('id', $ids);
            if ($data['action'] === 'read') {
                $query->whereNull('read_at')->update(['read_at' => now()]);
            } else {
                $query->whereNotNull('read_at')->update(['read_at' => null]);
            }
        }, attempts: 3);

        return redirect($this->notificationReturnPath($this->clampNotificationPage($request, ['view' => $data['view'] ?? 'all'] + $data)))
            ->with('status', 'Selected notifications marked '.$data['action'].'.');
    }

    public function readAllNotifications(Request $request)
    {
        // Only mark the current user's approved, visible replies on this portal.
        // Use bounded updates to avoid large SQL parameter lists.
        $visible = $this->visibleNotifications($request)->whereNull('notifications.read_at');
        $data = $request->validate(['cutoff' => 'required|integer|min:1', 'view' => 'nullable|in:all,unread,read',
            'q' => 'nullable|string|max:100', 'period' => 'nullable|in:7,30,90']);
        $latest = $data['cutoff'];
        if ($latest !== null) {
            $visible->where('notifications.id', '<=', $latest)->select('notifications.id as id')
                ->chunkById(250, function ($rows) use ($request) {
                    DB::table('community_notifications')->where('user_id', $request->user()->id)
                        ->whereIn('id', $rows->pluck('id')->all())->whereNull('read_at')
                        ->update(['read_at' => now()]);
                }, 'notifications.id', 'id');
        }

        return redirect($this->notificationReturnPath($data))
            ->with('status', 'All visible discussion notifications marked as read.');
    }

    private function matchingNotifications(Request $request, array $filters): Builder
    {
        $view = $filters['view'] ?? 'all';
        $matching = $this->visibleNotifications($request)
            ->when($view === 'unread', fn (Builder $query) => $query->whereNull('notifications.read_at'))
            ->when($view === 'read', fn (Builder $query) => $query->whereNotNull('notifications.read_at'))
            ->when($filters['period'] ?? null, fn ($query, $days) => $query->where('notifications.created_at', '>=', now()->subDays((int) $days)));
        foreach (KeywordSearch::patterns($filters['q'] ?? '') as $pattern) {
            $matching->whereRaw("LOWER(threads.title) LIKE ? ESCAPE '!'", [$pattern]);
        }

        return $matching;
    }

    private function clampNotificationPage(Request $request, array $filters): array
    {
        if (isset($filters['page'])) {
            $last = max(1, (int) ceil($this->matchingNotifications($request, $filters)->count() / self::NOTIFICATION_PAGE_SIZE));
            $page = min((int) $filters['page'], $last);
            unset($filters['page']);
            if ($page > 1) {
                $filters['page'] = $page;
            }
        }

        return $filters;
    }

    private function notificationReturnPath(array $data): string
    {
        $filters = array_intersect_key($data, array_flip(['view', 'q', 'period', 'page']));

        return LocationScope::detailUrl('/account/community-notifications', array_filter($filters, fn ($value) => $value !== null && $value !== ''));
    }

    private function visibleNotifications(Request $request): Builder
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);

        return DB::table('community_notifications as notifications')
            ->join('community_replies as replies', 'replies.id', '=', 'notifications.reply_id')
            ->join('community_threads as threads', 'threads.id', '=', 'replies.thread_id')
            ->join('users as actors', 'actors.id', '=', 'replies.author_id')
            ->where('threads.status', 'approved')->where('replies.status', 'approved')
            ->where('notifications.user_id', $request->user()->id)
            ->when($site->location_id, fn ($query, $id) => $query->where('threads.location_id', $id));
    }

    private function visible(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);

        return $this->community->threads($site->location_id);
    }
}
