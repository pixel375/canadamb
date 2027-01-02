<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PropertyDraftController;
use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\KeywordSearch;
use App\Support\OwnerNotifications;
use App\Support\PropertyPublishing;
use App\Support\PublicProperties;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PropertyReviewController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(config('network.property_drafts'), 404);
        BoundedPages::validate($request);
        $filters = $request->validate($this->filterRules());
        $matching = $this->reviewable($request)
            ->when($filters['location'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('id', $id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']));
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $items = $matching->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'submitted' THEN 0 ELSE 1 END")->latest('id')->paginate(20, total: $total)->appends($filters);

        $places = Location::selectable()->orderBy('name')->get(['id', 'name']);

        $displayed = PublicProperties::visible($request->attributes->get('site'))->whereKey($items->getCollection()->modelKeys())->pluck('id')->flip();
        $statuses = PropertyPublishing::hasWorkspacePublications() ? ['submitted', 'reviewed', 'changes_requested', 'published', 'sold', 'rented', 'withdrawn'] : ['submitted', 'reviewed'];

        return response()->view('admin.properties', compact('items', 'filters', 'counts', 'places', 'statuses', 'displayed'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request, int $property)
    {
        $item = $this->reviewable($request)->with('photos')->findOrFail($property);

        $authority = $item->status === 'submitted' ? $this->declaration($item) : null;
        $publicationRequest = PropertyPublishing::enabled($request->attributes->get('site')) ? PropertyPublishing::consent($item) : null;

        $displayed = $item->status === 'published' && PublicProperties::visible($request->attributes->get('site'))->whereKey($item->id)->exists();

        return response()->view('properties.show', ['item' => $item, 'review' => true, 'displayed' => $displayed, 'authority' => $authority, 'publicationRequest' => $publicationRequest, 'reviewReturnFilters' => $this->returnFilters($request)])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function media(Request $request, int $property, int $photo)
    {
        return PropertyDraftController::privatePhoto($this->reviewable($request)->findOrFail($property), $photo, $request->query('size') === 'full');
    }

    public function update(Request $request, int $property)
    {
        abort_unless(config('network.property_drafts'), 404);
        $filters = DB::transaction(function () use ($request, $property) {
            $reviewer = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($reviewer->hasVerifiedEmail() && $reviewer->can('manage-network') && ! AccountRestrictions::blocked($reviewer->id, lock: true), 403);
            $item = $this->reviewable($request)->lockForUpdate()->findOrFail($property);
            abort_unless(in_array($item->status, ['submitted', 'reviewed'], true), 409);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            abort_unless(hash_equals($item->contentVersion(), $version), 409, 'Draft changed. Reload before reviewing.');
            $data = $request->validate(['action' => 'required|in:review,request-changes', 'note' => 'required|string|min:10|max:1200']);
            $filters = $this->returnFilters($request);
            if ($data['action'] === 'review') {
                abort_unless($this->declaration($item) !== null, 409, 'A current authority declaration is required. Request changes and ask the owner to resubmit.');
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

    private function declaration(PropertyListing $item): ?object
    {
        $record = $item->latestLifecycleEvent();
        if (! $record || $record->action !== 'property-draft.authority-declared' || (int) $record->actor_id !== (int) $item->owner_id) {
            return null;
        }
        $context = json_decode($record->context, true);
        if (($context['version'] ?? null) !== 1 || ! in_array($context['capacity'] ?? null, ['owner', 'authorized-agent'], true)
            || ! is_string($context['content_sha256'] ?? null) || ! hash_equals($item->contentFingerprint(), $context['content_sha256'])) {
            return null;
        }

        return (object) ['capacity' => $context['capacity'], 'created_at' => $record->created_at];
    }

    private function filterRules(string $prefix = ''): array
    {
        return [$prefix.'status' => PropertyPublishing::hasWorkspacePublications() ? 'nullable|in:submitted,reviewed,changes_requested,published,sold,rented,withdrawn' : 'nullable|in:submitted,reviewed', $prefix.'q' => 'nullable|string|max:100', $prefix.'location' => 'nullable|integer|exists:locations,id', $prefix.'reference' => 'nullable|integer|min:1'];
    }

    private function returnFilters(Request $request): array
    {
        $data = $request->validate(['return_filters' => 'nullable|array'] + $this->filterRules('return_filters.') + ['return_filters.page' => 'nullable|integer|min:1|max:9999999']);
        $allowed = array_intersect_key($data['return_filters'] ?? [], $this->filterRules() + ['page' => true]);

        return array_filter($allowed, fn ($value) => $value !== null && $value !== '');
    }

    private function reviewable(Request $request): Builder
    {
        abort_unless(config('network.property_drafts'), 404);

        return PropertyListing::with('location')->whereIn('status', PropertyPublishing::hasWorkspacePublications() ? ['submitted', 'reviewed', 'changes_requested', 'published', 'sold', 'rented', 'withdrawn'] : ['submitted', 'reviewed']);
    }
}
