<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BoundedPages;
use App\Support\CommunitySuggestions;
use App\Support\CustomCommunities;
use App\Support\KeywordSearch;
use App\Support\ReturnFilters;
use Illuminate\Http\Request;

class CommunitySuggestionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(CommunitySuggestions::enabled(), 404);
        BoundedPages::validate($request);

        $filters = $request->validate($this->searchRules());
        $matching = CustomCommunities::ranked()
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('suggestion.id', $id));
        foreach (KeywordSearch::patterns($filters['q'] ?? '') as $pattern) {
            $matching->whereRaw("LOWER(suggestion.name) LIKE ? ESCAPE '!'", [$pattern]);
        }
        $suggestions = $matching->paginate(25)->appends($filters);

        return response()->view('admin.community-suggestions', compact('suggestions', 'filters'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $suggestion)
    {
        abort_unless(CommunitySuggestions::enabled(), 404);
        $request->validate(['action' => 'required|in:add']);
        $filters = ReturnFilters::validated($request, $this->searchRules() + ['page' => 'nullable|integer|min:1|max:9999999']);
        CustomCommunities::promote($request->user(), $suggestion);

        return redirect(ReturnFilters::url('/admin/community-suggestions', $filters))->with('status', 'Community added to the dropdown.');
    }

    private function searchRules(): array
    {
        return ['q' => 'nullable|string|max:100', 'reference' => 'nullable|integer|min:1'];
    }
}
