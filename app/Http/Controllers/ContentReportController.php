<?php

namespace App\Http\Controllers;

use App\Models\PropertyListing;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\ContentReports;
use App\Support\LocationScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ContentReportController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(ContentReports::enabled(), 404);
        BoundedPages::validate($request);
        $site = $request->attributes->get('site');
        $filters = $request->validate(['status' => 'nullable|in:pending,resolved',
            'type' => ['nullable', Rule::in(array_keys(ContentReports::TYPES))], 'reference' => 'nullable|integer|min:1']);
        $owned = DB::table('content_reports')->where('reporter_id', $request->user()->id)
            ->when(! $site->isNetwork(), fn ($query) => $query->where('site_id', $site->id))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('target_type', $type))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('id', $id));
        $counts = (clone $owned)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $items = $owned->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest('id')->paginate(20, ['id', 'target_type', 'target_id', 'reason', 'explanation', 'status', 'created_at', 'resolved_at'])->appends($filters + LocationScope::detailParams());

        // Only public targets are rechecked. Never load private message or
        // attachment evidence when rendering a member's report history.
        $publicPaths = [];
        foreach ($items as $item) {
            if (! in_array($item->target_type, ['discussion', 'reply', 'event', 'job', 'business'], true)) {
                continue;
            }
            try {
                $target = ContentReports::visible($site, $item->target_type, $item->target_id, $request->user()->id);
                $publicPaths[$item->id] = ContentReports::publicPath($item->target_type, $target);
            } catch (ModelNotFoundException|NotFoundHttpException) {
                // The report remains visible to its reporter after removal.
            }
        }

        return response()->view('account.content-reports', compact('items', 'filters', 'counts', 'publicPaths'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function create(Request $request, string $type, int $target)
    {
        [$item, $reported, $generation] = DB::transaction(function () use ($request, $type, $target) {
            if ($type === 'property') {
                abort_unless(ContentReports::propertyReportingEnabled(), 404);
                PropertyListing::lockForUpdate()->findOrFail($target);
            }
            $item = ContentReports::visible($request->attributes->get('site'), $type, $target, $request->user()->id);
            $generation = $type === 'property' ? ContentReports::propertyEvidence($target)['target_generation'] : null;
            $reported = DB::table('content_reports')->where(['reporter_id' => $request->user()->id, 'target_type' => $type, 'target_id' => $target])
                ->when($generation !== null, fn ($query) => $query->where('target_generation', $generation))->exists();

            return [$item, $reported, $generation];
        });

        $publicPath = ContentReports::publicPath($type, $item);

        return response()->view('account.report-content', compact('item', 'type', 'target', 'reported', 'generation', 'publicPath'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $type, int $target)
    {
        $site = $request->attributes->get('site');
        ContentReports::visible($site, $type, $target, $request->user()->id);
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(ContentReports::REASONS))], 'explanation' => 'required|string|min:10|max:1000']);
        $generation = $type === 'property' ? $request->validate(['generation' => 'required|string|size:64'])['generation'] : null;
        $created = DB::transaction(function () use ($request, $site, $type, $target, $data, $generation) {
            if ($type === 'property') {
                // Serialize report creation with withdrawal, renewal and editing.
                PropertyListing::lockForUpdate()->findOrFail($target);
            }
            ContentReports::visible($site, $type, $target, $request->user()->id);
            $evidence = $type === 'property' ? ContentReports::propertyEvidence($target) : [];
            abort_if($type === 'property' && ! hash_equals($evidence['target_generation'], $generation), 409, 'The advertisement changed. Reload before reporting.');
            $created = DB::table('content_reports')->insertOrIgnore($data + $evidence + [
                'reporter_id' => $request->user()->id, 'site_id' => $site->id, 'target_type' => $type,
                'target_id' => $target, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($created) {
                Audit::record('content.report-submitted', $request->user()->id, $site->id, ['type' => $type, 'target' => $target]);
            }

            return $created;
        });

        return redirect(LocationScope::detailUrl('/account/content-reports'))->with('status', $created ? 'Your report was submitted for review.' : 'You have already reported this content.');
    }
}
