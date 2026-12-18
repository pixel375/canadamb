<?php

namespace App\Http\Controllers;

use App\Models\CommunityEvent;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\CalendarExport;
use App\Support\Community;
use App\Support\CommunityRadius;
use App\Support\EventDiscussions;
use App\Support\EventSchedule;
use App\Support\EventSeries;
use App\Support\EventSeriesIdentity;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\NetworkUrl;
use App\Support\PublicationCommunity;
use App\Support\PublicationPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommunityEventController extends Controller
{
    public function __construct(private readonly Community $community) {}

    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        [$filters, $place, $query, $radiusDistances] = $this->publicSelection($request);
        $places = $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect();
        $month = isset($filters['month']) ? CarbonImmutable::createFromFormat('!Y-m', $filters['month'], 'America/Winnipeg') : null;
        $calendar = [];
        $agenda = [];
        if ($month) {
            $nextMonth = $month->addMonth();
            $this->community->overlapping($query, $month, $nextMonth);
            foreach ((clone $query)->toBase()->select(['starts_at', 'ends_at', 'id', 'title', 'venue'])->orderBy('starts_at')->orderBy('id')->cursor() as $result) {
                $start = CarbonImmutable::parse($result->starts_at, 'UTC')->setTimezone('America/Winnipeg')->startOfDay();
                $last = $result->ends_at
                    ? CarbonImmutable::parse($result->ends_at, 'UTC')->subSecond()->setTimezone('America/Winnipeg')->startOfDay()
                    : $start;
                for ($day = $start->max($month); $day->lt($nextMonth) && $day->lte($last); $day = $day->addDay()) {
                    $date = $day->toDateString();
                    $calendar[$date] = ($calendar[$date] ?? 0) + 1;
                    if (count($agenda[$date] ?? []) < 5) {
                        $agenda[$date][] = $result;
                    }
                }
            }
        }
        if (isset($filters['day'])) {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $filters['day'], 'America/Winnipeg');
            if ($month && $day->format('Y-m') !== $month->format('Y-m')) {
                throw ValidationException::withMessages(['day' => 'Choose a day within the selected month.']);
            }
            $this->community->overlapping($query, $day, $day->addDay());
        }
        // Calendar and export remain chronological. Only the list can be sorted by distance.
        if (($filters['sort'] ?? null) === 'nearest' && ($order = CommunityRadius::nearestOrder($radiusDistances)) !== null) {
            $query->orderByRaw($order);
        }
        $items = $query->orderBy('starts_at')->orderBy('id')->paginate(24)->appends(LocationScope::preserveAll($filters));

        $discussionIds = EventDiscussions::publicThreadsForEvents($site, $items->pluck('id')->all());

        $returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        if ($site->isNetwork() && ($place || $request->query->has('location'))) {
            $returnFilters['location'] = $place?->slug ?? '';
        }
        if ($items->currentPage() > 1) {
            $returnFilters['page'] = $items->currentPage();
        }

        return view('community.events', compact('items', 'filters', 'month', 'calendar', 'agenda', 'place', 'places', 'discussionIds', 'returnFilters'));
    }

    private function publicSelection(Request $request): array
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        $filters = $request->validate($this->publicBrowseRules($site->isNetwork()));
        $place = ! $site->isNetwork() ? $site->location : ($request->query->has('location')
            ? LocationScope::forBrowsing($site, $filters['location'] ?? null)
            : LocationScope::preferred($site, $request->cookie(LocationScope::PREFERENCE_COOKIE)));
        $radiusIds = null;
        $radiusDistances = [];
        if (isset($filters['radius'])) {
            if (CommunityRadius::point($place) === null) {
                throw ValidationException::withMessages(['radius' => 'Choose a community with known coordinates to search by distance.']);
            }
            $filters['radius'] = (int) $filters['radius'];
            $filters['location'] = $place->slug;
            $radiusDistances = CommunityRadius::distances($place, $filters['radius']);
            $radiusIds = array_keys($radiusDistances);
        } elseif (($filters['sort'] ?? null) === 'nearest') {
            unset($filters['sort']);
        }
        $query = $this->community->upcoming($this->community->events($radiusIds === null ? $place?->id : null))
            ->when($radiusIds !== null, fn ($query) => $query->whereIntegerInRaw('location_id', $radiusIds))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body', 'venue', 'organizer']))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category));

        if (isset($filters['period'])) {
            $today = CarbonImmutable::now('America/Winnipeg')->startOfDay();
            [$from, $until] = match ($filters['period']) {
                'today' => [$today, $today->addDay()],
                'week' => [$today, $today->addDays(7)],
                'month' => [$today, $today->addDays(30)],
                'weekend' => [$today->isSunday() ? $today->subDay() : $today->addDays(6 - $today->dayOfWeekIso), $today->isSunday() ? $today->addDay() : $today->addDays(8 - $today->dayOfWeekIso)],
            };
            $this->community->overlapping($query, $from, $until);
        }

        return [$filters, $place, $query, $radiusDistances];
    }

    private function publicBrowseRules(bool $network): array
    {
        $rules = [
            'month' => 'nullable|date_format:Y-m',
            'day' => 'nullable|date_format:Y-m-d',
            'period' => 'nullable|in:today,week,weekend,month',
            'sort' => 'nullable|in:upcoming,nearest',
            'q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(Community::EVENTS))],
        ];
        if ($network) {
            $rules['location'] = ['nullable', 'string', 'max:100', LocationScope::filterRule()];
            $rules['radius'] = ['nullable', 'integer', Rule::in(CommunityRadius::OPTIONS)];
        }

        return $rules;
    }

    // Only validated discovery parameters can construct a same-portal return.
    // A stale or invalid selection falls back to the normal Events page.
    private function browseReturn(Request $request): ?string
    {
        $site = $request->attributes->get('site');
        $input = $request->query->all()['from_events'] ?? null;
        if (! is_array($input)) {
            return null;
        }
        $validator = Validator::make($input, $this->publicBrowseRules($site->isNetwork()) + ['page' => 'nullable|integer|min:1|max:9999999']);
        if ($validator->fails()) {
            return null;
        }
        $filters = $validator->validated();
        if (isset($filters['radius']) && CommunityRadius::point(LocationScope::forBrowsing($site, $filters['location'] ?? null)) === null) {
            return null;
        }
        if (($filters['sort'] ?? null) === 'nearest' && ! isset($filters['radius'])) {
            unset($filters['sort']);
        }
        if (isset($filters['day'], $filters['month']) && substr($filters['day'], 0, 7) !== $filters['month']) {
            return null;
        }
        if ($site->isNetwork() && array_key_exists('location', $filters)) {
            $filters['location'] ??= '';
        }

        return '/events'.($filters ? '?'.http_build_query($filters, '', '&', PHP_QUERY_RFC3986) : '');
    }

    public function calendarSelection(Request $request)
    {
        [$filters, , $query] = $this->publicSelection($request);
        if (isset($filters['month'])) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $filters['month'], 'America/Winnipeg');
            $this->community->overlapping($query, $month, $month->addMonth());
        }
        if (isset($filters['day'])) {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $filters['day'], 'America/Winnipeg');
            if (isset($filters['month']) && $day->format('Y-m') !== $filters['month']) {
                throw ValidationException::withMessages(['day' => 'Choose a day within the selected month.']);
            }
            $this->community->overlapping($query, $day, $day->addDay());
        }
        $events = $query->orderBy('starts_at')->orderBy('id')->limit(50)->get();

        return response(CalendarExport::events($events), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Disposition' => 'attachment; filename="canadamb-events.ics"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function show(Request $request, int $event)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        $item = $this->community->events($site->location_id)->whereIn('status', ['approved', 'cancelled'])->findOrFail($event);
        $canonical = NetworkUrl::to($this->community->canonicalSite($item, 'events'), '/events/'.$item->id);

        $discussion = EventDiscussions::publicThread($site, $item);

        $related = $this->community->upcoming($this->community->events($item->location_id))
            ->whereKeyNot($item->id)->where('category', $item->category)->orderBy('starts_at')->orderBy('id')->limit(4)->get();

        $seriesAvailable = EventSeriesIdentity::hasMultipleApprovedOccurrences($item);
        $ownerSeries = auth()->id() === $item->author_id && EventSeriesIdentity::enabled()
            ? (EventSeriesIdentity::forEvents([$item->id])[$item->id] ?? null) : null;

        $browseReturn = $this->browseReturn($request);

        return view('community.event', compact('item', 'canonical', 'discussion', 'related', 'seriesAvailable', 'browseReturn', 'ownerSeries'));
    }

    public function seriesCalendar(Request $request, int $event)
    {
        $site = $request->attributes->get('site');
        abort_unless(EventSeriesIdentity::enabled() && $this->community->enabled($site, 'events'), 404);
        $item = $this->community->events($site->location_id)->where('status', 'approved')->findOrFail($event);
        $events = EventSeriesIdentity::approvedOccurrences($item);
        abort_unless($events->count() > 1, 404);

        return response(CalendarExport::events($events, $this->calendarReminder($request)), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Disposition' => 'attachment; filename="canadamb-series-'.$item->id.'.ics"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function calendarFile(Request $request, int $event)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        $item = $this->community->events($site->location_id)->where('status', 'approved')->findOrFail($event);

        return response(CalendarExport::event($item, $this->calendarReminder($request)), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Disposition' => 'attachment; filename="canadamb-event-'.$item->id.'.ics"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function calendarReminder(Request $request): ?int
    {
        $value = $request->query->all()['reminder'] ?? null;
        abort_unless($value === null || in_array($value, ['60', '1440'], true), 422);

        return $value === null ? null : (int) $value;
    }

    public function create(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);

        $filters = $request->validate(['reuse' => 'nullable|integer|min:1', 'location' => 'nullable|string|max:150']);
        if ($this->community->enabled($site, 'community')) {
            if ($site->isNetwork() && $request->query->has('location')) {
                $filters['location'] = $filters['location'] ?? '';
            }

            return redirect('/community/new?'.http_build_query(['type' => 'event'] + $filters));
        }
        $source = isset($filters['reuse']) ? $this->community->events($site->location_id)
            ->where('author_id', $request->user()->id)->findOrFail($filters['reuse']) : null;

        return view('community.new-event', [
            'source' => $source,
            'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'suggestedLocation' => $source?->location ?? LocationScope::currentBrowsing($site),
        ]);
    }

    public function store(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        EventSchedule::normalize($request);
        $data = $request->validate([
            'title' => 'required|string|max:140', 'body' => 'required|string|min:10|max:5000',
            'category' => ['required', Rule::in(array_keys(Community::EVENTS))], 'location_id' => PublicationCommunity::rules($request),
            'organizer' => 'required|string|max:150', 'venue' => 'required|string|max:180', 'event_url' => 'nullable|url:https|max:1024',
            ...EventSchedule::rules(),
        ]);
        $repeat = $request->validate([
            'repeat' => 'nullable|in:none,weekly,biweekly',
            'occurrences' => 'nullable|integer|min:2|max:8',
        ]);
        $frequency = $repeat['repeat'] ?? 'none';
        $count = $frequency === 'none' ? 1 : (int) ($repeat['occurrences'] ?? 2);
        abort_unless($count === 1 || config('network.recurring_events'), 404);
        $data['location_id'] = LocationScope::forPublication($site, PublicationCommunity::resolve($request, $data['location_id'] ?? null));
        $dates = EventSeries::dates($this->community, $data['starts_at'], $data['ends_at'] ?? null, $frequency, $count);
        if (! EventSchedule::upcoming($dates[0])) {
            throw ValidationException::withMessages(['starts_at' => 'Choose an upcoming date within the next year.']);
        }
        $autoApprove = PublicationPolicy::allows('events', $request->user(), $data['location_id']);
        DB::transaction(function () use ($request, $site, $data, $dates, $count, $frequency, $autoApprove) {
            $author = $request->user()->id;
            User::lockForUpdate()->findOrFail($author);
            if (! $autoApprove) {
                $pending = CommunityEvent::where('author_id', $author)->where('status', 'pending')->count();
                if ($pending + $count > 24) {
                    throw ValidationException::withMessages(['starts_at' => 'You can have up to 24 pending event submissions.']);
                }
            }
            $seriesKey = EventSeriesIdentity::newKey($count);
            foreach ($dates as $index => $date) {
                $eventData = array_replace($data, $date);
                if (CommunityEvent::where('author_id', $author)->where('location_id', $data['location_id'])
                    ->where('title', $data['title'])->where('starts_at', $date['starts_at'])->whereIn('status', ['pending', 'approved'])->exists()) {
                    throw ValidationException::withMessages(['starts_at' => 'An occurrence already exists. No events were submitted.']);
                }
                $event = CommunityEvent::create($eventData + ['author_id' => $author]);
                EventSeriesIdentity::record($event->id, $seriesKey, $index + 1, $count, $frequency);
                Audit::record('community.event.submitted', $author, context: ['event' => $event->id]);
                if ($autoApprove) {
                    $event->forceFill(['status' => 'approved'])->save();
                    Audit::record('community.event.auto-approved', null, context: ['event' => $event->id]);
                }
                if (EventDiscussions::enabled() && $this->community->enabled($site, 'community')) {
                    EventDiscussions::create($event);
                }
            }
        }, attempts: 3);

        $status = $autoApprove
            ? ($count > 1 ? $count.' event occurrences published.' : 'Event published.')
            : ($count > 1 ? $count.' event occurrences submitted for individual review.' : 'Event submitted for review.');

        return redirect(LocationScope::detailUrl('/account/events'))->with('status', $status);
    }

    public function owned(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        BoundedPages::validate($request);
        $statuses = ['pending', 'approved', 'rejected', 'cancelled', 'withdrawn'];
        $filters = $request->validate($this->ownerFilterRules($request) + ['series' => 'nullable|uuid']);
        abort_if(isset($filters['series']) && ! EventSeriesIdentity::enabled(), 404);
        $owned = $this->community->events($site->location_id)->where('author_id', $request->user()->id);
        $places = Location::whereIn('id', (clone $owned)->select('location_id'))->orderBy('name')->get(['id', 'name']);
        $now = now('UTC');
        if (isset($filters['series'])) {
            $owned->whereIn('id', DB::table('event_series_occurrences')->where('series_key', $filters['series'])->select('event_id'));
            abort_unless((clone $owned)->exists(), 404);
        }
        $matching = $owned->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when($filters['location'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body', 'venue', 'organizer']))
            ->when(($filters['sort'] ?? null) === 'upcoming', fn ($query) => $query->where(fn ($dates) => $dates
                ->where('starts_at', '>=', $now)->orWhere('ends_at', '>', $now)))
            ->when(($filters['sort'] ?? null) === 'past', fn ($query) => $query->where(fn ($dates) => $dates
                ->where('ends_at', '<=', $now)->orWhere(fn ($instant) => $instant->whereNull('ends_at')->where('starts_at', '<', $now))));
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $items = $matching->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(($filters['sort'] ?? null) === 'upcoming', fn ($query) => $query->orderBy('starts_at')->orderBy('id'),
                fn ($query) => $query->orderByDesc('starts_at')->orderByDesc('id'))
            ->paginate(20, total: $total)->appends($filters + LocationScope::detailParams());

        $linked = EventDiscussions::linkedThreads($items->pluck('id')->all());

        $series = EventSeriesIdentity::forEvents($items->pluck('id')->all());

        return view('community.own-events', compact('items', 'statuses', 'filters', 'counts', 'linked', 'places', 'series'));
    }

    public function edit(Request $request, int $event)
    {
        $item = $this->ownedEvent($request)->findOrFail($event);
        $linkedThread = EventDiscussions::linkedThread($item);
        $this->ensureEditable($item, $linkedThread);
        $series = $request->validate(['series' => 'nullable|uuid'])['series'] ?? null;
        $this->checkSeriesSelection($series, [$item->id]);
        $returnFilters = $this->returnFilters($request);
        $returnUrl = $this->seriesReturn($series, $returnFilters);

        $occurrence = EventSeriesIdentity::enabled() ? (EventSeriesIdentity::forEvents([$item->id])[$item->id] ?? null) : null;

        return view('community.edit-event', compact('item', 'linkedThread', 'series', 'returnUrl', 'returnFilters', 'occurrence'));
    }

    public function update(Request $request, int $event)
    {
        [$returnUrl, $changed] = DB::transaction(function () use ($request, $event) {
            $author = $request->user()->id;
            User::lockForUpdate()->findOrFail($author);
            $item = $this->ownedEvent($request)->lockForUpdate()->findOrFail($event);
            $linkedThread = EventDiscussions::linkedThread($item, lock: true);
            $this->ensureEditable($item, $linkedThread);
            // Normalize a fresh copy on every transaction attempt.
            $input = clone $request;
            EventSchedule::normalize($input);
            $data = $input->validate([
                'title' => 'required|string|max:140', 'body' => 'required|string|min:10|max:5000',
                'category' => ['required', Rule::in(array_keys(Community::EVENTS))],
                'organizer' => 'required|string|max:150', 'venue' => 'required|string|max:180', 'event_url' => 'nullable|url:https|max:1024',
                ...EventSchedule::rules(),
                'version' => 'required|string|size:64', 'thread_version' => 'nullable|string|size:64', 'series' => 'nullable|uuid',
            ]);
            $date = EventSeries::dates($this->community, $data['starts_at'], $data['ends_at'] ?? null, 'none', 1)[0];
            if (! EventSchedule::upcoming($date)) {
                throw ValidationException::withMessages(['starts_at' => 'Choose an upcoming date within the next year.']);
            }
            $this->checkSeriesSelection($data['series'] ?? null, [$item->id]);
            $this->checkVersion($item, $data['version']);
            $returnUrl = $this->seriesReturn($data['series'] ?? null, $this->returnFilters($request));
            if ($linkedThread && (! isset($data['thread_version']) || ! hash_equals($linkedThread->contentVersion(), $data['thread_version']))) {
                throw ValidationException::withMessages(['thread_version' => 'The linked discussion changed. Reload the event editor before saving.']);
            }
            $changes = array_replace(collect($data)->except(['version', 'thread_version', 'series'])->all(), $date, ['event_url' => $data['event_url'] ?? null]);
            $item->fill($changes);
            if (! $item->isDirty()) {
                return [$returnUrl, false];
            }
            if (CommunityEvent::where('author_id', $author)->where('location_id', $item->location_id)
                ->whereKeyNot($item->id)->where('title', $item->title)->where('starts_at', $item->starts_at)
                ->whereIn('status', ['pending', 'approved'])->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'An occurrence with this title and start time already exists.']);
            }
            if ($item->status !== 'pending'
                && CommunityEvent::where('author_id', $author)->where('status', 'pending')->count() >= 24) {
                throw ValidationException::withMessages(['starts_at' => 'You can have up to 24 pending event submissions.']);
            }
            $item->forceFill(['status' => 'pending'])->save();
            Audit::record('community.event.edited', $author, context: ['event' => $event]);
            if ($linkedThread && ($linkedThread->title !== $item->title || $linkedThread->body !== $item->body)) {
                $linkedThread->forceFill(['title' => $item->title, 'body' => $item->body, 'status' => 'pending', 'pinned' => false])->save();
                Audit::record('community.thread.edited', $author, context: ['thread' => $linkedThread->id, 'event' => $event]);
            }

            return [$returnUrl, true];
        }, attempts: 3);

        return redirect($returnUrl)->with('status', $changed ? 'Event submitted for review.' : 'No changes. Your event status is unchanged.');
    }

    private function ownedEvent(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);

        return $this->community->events($site->location_id)->where('author_id', $request->user()->id);
    }

    private function ensureEditable(CommunityEvent $item, ?CommunityThread $linkedThread): void
    {
        abort_if(! in_array($item->status, ['pending', 'approved', 'rejected'], true) || $item->scheduleStarted(), 409);
        abort_if($item->isDateOnly() && ! EventSchedule::available(), 409, 'Date-only event editing is currently unavailable.');
        abort_if($linkedThread && ! EventDiscussions::editable($item, $linkedThread), 409, 'The linked discussion cannot currently be edited.');
    }

    private function checkVersion(CommunityEvent $item, string $version): void
    {
        if (! hash_equals($item->contentVersion(), $version)) {
            throw ValidationException::withMessages(['version' => 'This event changed. Reload before continuing.']);
        }
    }

    public function cancel(Request $request, int $event)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        $returnUrl = DB::transaction(function () use ($event, $request, $site) {
            $item = $this->community->events($site->location_id)->where('author_id', $request->user()->id)->lockForUpdate()->findOrFail($event);
            abort_unless(in_array($item->status, ['pending', 'approved'], true), 409);
            abort_unless($item->canCancel(), 409, 'Past published events cannot be cancelled.');
            $data = $request->validate(['cancellation_note' => 'nullable|string|max:300', 'version' => 'required|string|size:64', 'series' => 'nullable|uuid']);
            $this->checkSeriesSelection($data['series'] ?? null, [$item->id]);
            $this->checkVersion($item, $data['version']);
            $returnUrl = $this->seriesReturn($data['series'] ?? null, $this->returnFilters($request));
            $this->cancelItem($item, $request->user()->id, $data['cancellation_note'] ?? null);

            return $returnUrl;
        });

        return redirect($returnUrl)->with('status', 'Event cancellation recorded.');
    }

    public function reviseSelected(Request $request)
    {
        abort_unless(config('network.recurring_events') && $this->community->enabled($request->attributes->get('site'), 'events'), 404);
        $data = $request->validate([
            'events' => 'required|array|list|min:1|max:8', 'events.*' => 'required|integer|distinct|min:1',
            'series' => 'nullable|uuid',
            'versions' => 'required|array|max:20', 'versions.*' => 'required|string|size:64',
            'field' => 'required|in:title,venue,organizer,event_url',
            'thread_versions' => 'sometimes|array|max:20', 'thread_versions.*' => 'required|string|size:64',
            'value' => ['required_unless:field,event_url', 'nullable', 'string', 'max:1024'],
            'confirm_update' => 'accepted',
        ]);
        $field = $data['field'];
        $value = $data['value'] ?? null;
        $request->validate(['value' => match ($field) {
            'title' => 'required|string|max:140',
            'venue' => 'required|string|max:180',
            'organizer' => 'required|string|max:150',
            default => 'nullable|url:https|max:1024',
        }]);
        $returnUrl = $this->seriesReturn($data['series'] ?? null, $this->returnFilters($request));
        $author = $request->user()->id;
        $changed = DB::transaction(function () use ($request, $data, $field, $value, $author) {
            User::lockForUpdate()->findOrFail($author);
            $items = $this->ownedEvent($request)->whereIn('id', $data['events'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['events']), 404);
            $this->checkSeriesSelection($data['series'] ?? null, $items->modelKeys());
            $threads = [];
            $proposed = [];
            foreach ($items as $item) {
                abort_unless(in_array($item->status, ['pending', 'approved', 'rejected'], true) && ! $item->scheduleStarted(), 409);
                if (! isset($data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['versions' => 'Reload the event list before updating selected events.']);
                }
                $this->checkVersion($item, $data['versions'][$item->id]);
                abort_if($item->isDateOnly() && ! EventSchedule::available(), 409, 'Date-only event editing is currently unavailable.');
                if ($field === 'title') {
                    $thread = EventDiscussions::linkedThread($item, lock: true);
                    $this->ensureEditable($item, $thread);
                    if ($thread && (! isset($data['thread_versions'][$item->id]) || ! hash_equals($thread->contentVersion(), $data['thread_versions'][$item->id]))) {
                        throw ValidationException::withMessages(['thread_versions' => 'A linked discussion changed. Reload before updating selected events.']);
                    }
                    $threads[$item->id] = $thread;
                    $key = json_encode([$item->location_id, $item->starts_at], JSON_THROW_ON_ERROR);
                    if (isset($proposed[$key]) || CommunityEvent::where('author_id', $author)->where('location_id', $item->location_id)
                        ->whereNotIn('id', $items->modelKeys())->where('title', $value)->where('starts_at', $item->starts_at)
                        ->whereIn('status', ['pending', 'approved'])->exists()) {
                        throw ValidationException::withMessages(['value' => 'The new title would duplicate an occurrence. No events changed.']);
                    }
                    $proposed[$key] = true;
                }
                $item->fill([$field => $value]);
            }
            $revisions = $items->filter(fn ($item) => $item->isDirty());
            $additional = $revisions->where('status', '!=', 'pending')->count();
            if ($additional && CommunityEvent::where('author_id', $author)->where('status', 'pending')->count() + $additional > 24) {
                throw ValidationException::withMessages(['events' => 'You can have up to 24 pending event submissions. No events changed.']);
            }
            foreach ($revisions as $item) {
                $item->forceFill(['status' => 'pending'])->save();
                Audit::record('community.event.edited', $author, context: ['event' => $item->id]);
                $thread = $threads[$item->id] ?? null;
                if ($thread && $thread->title !== $item->title) {
                    $thread->forceFill(['title' => $item->title, 'status' => 'pending', 'pinned' => false])->save();
                    Audit::record('community.thread.edited', $author, context: ['thread' => $thread->id, 'event' => $item->id]);
                }
            }

            return $revisions->count();
        }, attempts: 3);

        return redirect($returnUrl)->with('status', $changed === 0
            ? 'No changes. Selected event statuses are unchanged.'
            : $changed.' selected events updated. Changed events require moderation.');
    }

    public function shiftSelected(Request $request)
    {
        abort_unless(config('network.recurring_events') && $this->community->enabled($request->attributes->get('site'), 'events'), 404);
        $data = $request->validate([
            'events' => 'required|array|list|min:1|max:8', 'events.*' => 'required|integer|distinct|min:1',
            'series' => 'nullable|uuid',
            'versions' => 'required|array|max:20', 'versions.*' => 'required|string|size:64',
            'days' => 'required|integer|between:-30,30|not_in:0', 'confirm_shift' => 'accepted',
        ]);
        $returnUrl = $this->seriesReturn($data['series'] ?? null, $this->returnFilters($request));
        $author = $request->user()->id;
        DB::transaction(function () use ($request, $data, $author) {
            User::lockForUpdate()->findOrFail($author);
            $items = $this->ownedEvent($request)->whereIn('id', $data['events'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['events']), 404);
            $this->checkSeriesSelection($data['series'] ?? null, $items->modelKeys());
            $proposed = [];
            foreach ($items as $item) {
                abort_unless(in_array($item->status, ['pending', 'approved', 'rejected'], true) && ! $item->scheduleStarted(), 409);
                if (! isset($data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['versions' => 'Reload the event list before rescheduling.']);
                }
                $this->checkVersion($item, $data['versions'][$item->id]);
                abort_if($item->isDateOnly() && ! EventSchedule::available(), 409, 'Date-only event editing is currently unavailable.');
                $dates = EventSeries::shift($this->community, $item->startInput(), $item->endInput(), (int) $data['days']);
                $key = json_encode([$item->location_id, mb_strtolower($item->title), $dates['starts_at']], JSON_THROW_ON_ERROR);
                if (isset($proposed[$key]) || CommunityEvent::where('author_id', $author)->where('location_id', $item->location_id)
                    ->whereNotIn('id', $items->modelKeys())->where('title', $item->title)->where('starts_at', $dates['starts_at'])
                    ->whereIn('status', ['pending', 'approved'])->exists()) {
                    throw ValidationException::withMessages(['days' => 'A revised occurrence would duplicate another event. No events changed.']);
                }
                $proposed[$key] = true;
                $item->fill($dates);
            }
            if (CommunityEvent::where('author_id', $author)->where('status', 'pending')->count() + $items->where('status', '!=', 'pending')->count() > 24) {
                throw ValidationException::withMessages(['events' => 'You can have up to 24 pending event submissions. No events changed.']);
            }
            foreach ($items as $item) {
                $item->forceFill(['status' => 'pending'])->save();
                Audit::record('community.event.edited', $author, context: ['event' => $item->id]);
            }
        }, attempts: 3);

        return redirect($returnUrl)->with('status', count($data['events']).' selected events rescheduled for review.');
    }

    public function cancelSelected(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'events'), 404);
        $data = $request->validate([
            'events' => 'required|array|list|min:1|max:8', 'events.*' => 'required|integer|distinct|min:1',
            'series' => 'nullable|uuid',
            'confirm_cancel' => 'accepted', 'cancellation_note' => 'nullable|string|max:300',
            'versions' => 'required|array|max:20', 'versions.*' => 'required|string|size:64',
        ]);
        $returnUrl = $this->seriesReturn($data['series'] ?? null, $this->returnFilters($request));
        $author = $request->user()->id;
        DB::transaction(function () use ($site, $data, $author) {
            $items = $this->community->events($site->location_id)->where('author_id', $author)
                ->whereIn('id', $data['events'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['events']), 404);
            $this->checkSeriesSelection($data['series'] ?? null, $items->modelKeys());
            foreach ($items as $item) {
                abort_unless(in_array($item->status, ['pending', 'approved'], true), 409);
                abort_unless($item->canCancel(), 409, 'Past published events cannot be cancelled.');
                if (! isset($data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['versions' => 'Reload the event list before cancelling selected events.']);
                }
                $this->checkVersion($item, $data['versions'][$item->id]);
            }
            foreach ($items as $item) {
                $this->cancelItem($item, $author, $data['cancellation_note'] ?? null);
            }
        }, attempts: 3);

        return redirect($returnUrl)->with('status', count($data['events']).' selected event cancellations recorded.');
    }

    private function checkSeriesSelection(?string $series, array $ids): void
    {
        if ($series === null) {
            return;
        }
        abort_unless(EventSeriesIdentity::enabled(), 404);
        abort_unless(DB::table('event_series_occurrences')->where('series_key', $series)
            ->whereIn('event_id', $ids)->count() === count($ids), 404);
    }

    private function ownerFilterRules(Request $request): array
    {
        $rules = ['status' => 'nullable|in:pending,approved,rejected,cancelled,withdrawn', 'q' => 'nullable|string|max:100',
            'sort' => 'nullable|in:upcoming,recent,past', 'category' => ['nullable', Rule::in(array_keys(Community::EVENTS))],
            'reference' => 'nullable|integer|min:1'];
        if ($request->attributes->get('site')->isNetwork()) {
            $rules['location'] = 'nullable|integer|exists:locations,id';
        }

        return $rules;
    }

    private function returnFilters(Request $request): array
    {
        $rules = ['return_filters' => 'nullable|array'];
        foreach ($this->ownerFilterRules($request) as $key => $rule) {
            $rules['return_filters.'.$key] = $rule;
        }
        $data = $request->validate($rules);

        return array_intersect_key($data['return_filters'] ?? [], $this->ownerFilterRules($request));
    }

    private function seriesReturn(?string $series, array $filters = []): string
    {
        return LocationScope::detailUrl('/account/events', array_filter(['series' => $series] + $filters, fn ($value) => $value !== null && $value !== ''));
    }

    private function cancelItem(CommunityEvent $item, int $author, ?string $note): void
    {
        $status = $item->status === 'approved' ? 'cancelled' : 'withdrawn';
        $item->forceFill(['status' => $status, 'cancelled_at' => now(), 'cancellation_note' => $note])->save();
        Audit::record('community.event.'.$status, $author, context: ['event' => $item->id]);
    }
}
