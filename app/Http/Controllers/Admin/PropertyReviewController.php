<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PropertyDraftController;
use App\Models\Location;
use App\Models\PropertyListing;
use App\Support\Audit;
use App\Support\KeywordSearch;
use App\Support\OwnerNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PropertyReviewController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(config('network.property_drafts'), 404);
        $filters = $request->validate($this->filterRules());
        $matching = $this->reviewable($request)
            ->when($filters['location'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']));
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $items = $matching->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'submitted' THEN 0 ELSE 1 END")->latest('id')->paginate(20)->appends($filters);

        $places = Location::selectable()->orderBy('name')->get(['id', 'name']);

        return view('admin.properties', compact('items', 'filters', 'counts', 'places'));
    }

    public function show(Request $request, int $property)
    {
        $item = $this->reviewable($request)->with('photos')->findOrFail($property);

        return view('properties.show', ['item' => $item, 'review' => true, 'reviewReturnFilters' => $this->returnFilters($request)]);
    }

    public function media(Request $request, int $property, int $photo)
    {
        return PropertyDraftController::privatePhoto($this->reviewable($request)->findOrFail($property), $photo, $request->query('size') === 'full');
    }

    public function update(Request $request, int $property)
    {
        abort_unless(config('network.property_drafts'), 404);
        $filters = DB::transaction(function () use ($request, $property) {
            $item = $this->reviewable($request)->lockForUpdate()->findOrFail($property);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            abort_unless(hash_equals($item->contentVersion(), $version), 409, 'Draft changed. Reload before reviewing.');
            $data = $request->validate(['action' => 'required|in:review,request-changes', 'note' => 'required|string|min:10|max:1200']);
            $filters = $this->returnFilters($request);
            if ($data['action'] === 'review') {
                $request->validate([
                    'owner_authority_checked' => 'required|accepted',
                    'seller_role_checked' => 'required|accepted',
                    'property_details_checked' => 'required|accepted',
                    'media_checked' => 'required|accepted',
                ]);
            }
            abort_if($item->status === 'reviewed' && $data['action'] !== 'request-changes', 409);
            $item->forceFill([
                'status' => $data['action'] === 'review' ? 'reviewed' : 'changes_requested',
                'review_note' => $data['note'],
            ])->save();
            OwnerNotifications::record($item->owner_id, 'property', $item->id, $item->status);
            // A checklist records a human review, never publication permission.
            Audit::record('property-draft.'.$data['action'], $request->user()->id, context: [
                'property' => $item->id,
                'checklist_completed' => $data['action'] === 'review',
                'review_version' => 1,
                'content_sha256' => $version,
            ]);

            return $filters;
        });
        $query = http_build_query($filters, '', '&', PHP_QUERY_RFC3986);

        return redirect('/admin/properties'.($query === '' ? '' : '?'.$query))->with('status', 'Private review decision saved.');
    }

    private function filterRules(string $prefix = ''): array
    {
        return [$prefix.'status' => 'nullable|in:submitted,reviewed', $prefix.'q' => 'nullable|string|max:100', $prefix.'location' => 'nullable|integer|exists:locations,id'];
    }

    private function returnFilters(Request $request): array
    {
        $data = $request->validate(['return_filters' => 'nullable|array'] + $this->filterRules('return_filters.'));
        $allowed = array_intersect_key($data['return_filters'] ?? [], $this->filterRules());

        return array_filter($allowed, fn ($value) => $value !== null && $value !== '');
    }

    private function reviewable(Request $request): Builder
    {
        abort_unless(config('network.property_drafts'), 404);

        return PropertyListing::with('location')->whereIn('status', ['submitted', 'reviewed'])
            ->where('owner_id', '!=', $request->user()->id);
    }
}
