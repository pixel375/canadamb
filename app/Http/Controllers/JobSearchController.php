<?php

namespace App\Http\Controllers;

use App\Models\JobSearch;
use App\Models\User;
use App\Support\BoundedPages;
use App\Support\JobBoard;
use App\Support\JobSearches;
use App\Support\LocationScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JobSearchController extends Controller
{
    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        // Publication timestamps have second precision. Keep the in-flight second new.
        $cutoff = now()->startOfSecond()->subSecond()->timestamp;
        $items = $this->owned($request)->latest('id')->get();
        $counts = $items->mapWithKeys(fn (JobSearch $item) => [$item->id => $item->alerts ? JobSearches::newMatches($item, $site)->count() : 0]);

        return response()->view('jobs.searches', compact('items', 'counts', 'cutoff'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request)
    {
        $this->owned($request);
        $site = $request->attributes->get('site');
        $data = $request->validate(JobBoard::searchRules($site) + ['name' => 'required|string|max:80', 'alerts' => 'nullable|boolean']);
        $filters = $this->normalizedFilters($request, $data);
        $key = hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));
        DB::transaction(function () use ($request, $site, $data, $filters, $key) {
            User::lockForUpdate()->findOrFail($request->user()->id);
            $owned = JobSearch::where('user_id', $request->user()->id);
            if ((clone $owned)->where('site_id', $site->id)->where('filter_key', $key)->exists()) {
                throw ValidationException::withMessages(['name' => 'You already saved these filters on this portal.']);
            }
            if ($owned->count() >= 10) {
                throw ValidationException::withMessages(['name' => 'You can save up to ten searches across the network.']);
            }
            JobSearch::create([
                'user_id' => $request->user()->id, 'site_id' => $site->id, 'name' => $data['name'],
                'filters' => $filters, 'filter_key' => $key, 'alerts' => (bool) ($data['alerts'] ?? false), 'checked_at' => now(),
            ]);
        }, attempts: 3);

        return $this->done();
    }

    public function show(Request $request, int $search)
    {
        $item = $this->owned($request)->findOrFail($search);
        BoundedPages::validate($request);
        $site = $request->attributes->get('site');
        $filters = $request->validate(['view' => 'nullable|in:new,all']);
        $onlyNew = $item->alerts && ($filters['view'] ?? 'new') === 'new';
        $query = $onlyNew ? JobSearches::newMatches($item, $site) : JobSearches::matching($item, $site);
        $cutoff = now()->startOfSecond()->subSecond();
        $jobs = $query->latest('published_at')->latest('id')->paginate(18)->appends($filters + LocationScope::detailParams());

        return response()->view('jobs.search-matches', compact('item', 'jobs', 'onlyNew', 'cutoff'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function edit(Request $request, int $search)
    {
        $item = $this->owned($request)->findOrFail($search);

        return response()->view('jobs.edit-search', compact('item'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function revise(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            User::lockForUpdate()->findOrFail($request->user()->id);
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            if (! hash_equals($item->editVersion(), $version)) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $data = $request->validate(JobBoard::searchRules($request->attributes->get('site')) + ['name' => 'required|string|max:80']);
            $filters = $this->normalizedFilters($request, $data);
            $key = hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));
            if ($this->owned($request)->where('id', '!=', $search)->where('filter_key', $key)->exists()) {
                throw ValidationException::withMessages(['name' => 'You already saved these filters on this portal.']);
            }
            if ($item->filter_key !== $key) {
                $item->checked_at = now();
            }
            $item->fill(['name' => $data['name'], 'filters' => $filters, 'filter_key' => $key])->save();
        }, attempts: 3);

        return $this->done();
    }

    public function preferences(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            $data = $request->validate(['name' => 'required|string|max:80', 'alerts' => 'required|boolean', 'version' => 'required|string|size:64']);
            if (! hash_equals($item->editVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $alerts = (bool) $data['alerts'];
            if ($alerts !== $item->alerts) {
                $item->checked_at = now();
            }
            $item->fill(['name' => $data['name'], 'alerts' => $alerts])->save();
        }, attempts: 3);

        return $this->done();
    }

    public function read(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            abort_unless($item->alerts, 409);
            $data = $request->validate(['version' => 'required|string|size:64', 'cutoff' => 'required|integer|min:0|max:'.now()->subSecond()->timestamp]);
            if (! hash_equals($item->editVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $cutoff = Carbon::createFromTimestamp((int) $data['cutoff'], config('app.timezone'));
            if ($cutoff->greaterThan($item->checked_at)) {
                $item->forceFill(['checked_at' => $cutoff])->save();
            }
        }, attempts: 3);

        return $this->done();
    }

    public function readSelected(Request $request)
    {
        $this->owned($request);
        $data = $request->validate([
            'searches' => 'required|array|list|min:1|max:10', 'searches.*' => 'required|integer|distinct|min:1',
            'versions' => 'required|array|max:10', 'versions.*' => 'required|string|size:64',
            'cutoff' => 'required|integer|min:0|max:'.now()->subSecond()->timestamp, 'confirm_read' => 'accepted',
        ]);
        $cutoff = Carbon::createFromTimestamp((int) $data['cutoff'], config('app.timezone'));
        DB::transaction(function () use ($request, $data, $cutoff) {
            $items = $this->owned($request)->whereIn('id', $data['searches'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['searches']), 404);
            foreach ($items as $item) {
                if (! $item->alerts || ! isset($data['versions'][$item->id]) || ! hash_equals($item->editVersion(), $data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['searches' => 'A selected search changed or alerts are paused. Reload before continuing.']);
                }
            }
            foreach ($items as $item) {
                if ($cutoff->greaterThan($item->checked_at)) {
                    $item->forceFill(['checked_at' => $cutoff])->save();
                }
            }
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/job-searches'))->with('status', 'Selected job searches marked checked through the displayed cutoff. Later matches remain new.');
    }

    public function destroy(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            $data = $request->validate(['version' => 'required|string|size:64']);
            if (! hash_equals($item->editVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $item->delete();
        }, attempts: 3);

        return $this->done();
    }

    private function normalizedFilters(Request $request, array $data): array
    {
        $site = $request->attributes->get('site');
        $filters = array_intersect_key($data, JobBoard::searchRules($site));
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        if (isset($filters['minimum_pay'])) {
            $filters['minimum_pay'] = number_format((float) $filters['minimum_pay'], 2, '.', '');
        }
        $filters = JobBoard::normalizeRadius($site, $filters);
        ksort($filters);

        return $filters;
    }

    private function owned(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless(JobSearches::enabled($site), 404);

        return JobSearch::where('user_id', $request->user()->id)->where('site_id', $site->id);
    }

    private function done()
    {
        return redirect(LocationScope::detailUrl('/account/job-searches'))->with('status', 'Saved job searches updated.');
    }
}
