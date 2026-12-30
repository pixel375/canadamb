<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\NewsSource;
use App\Support\HomepagePreferences;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\NetworkUrl;
use App\Support\News;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NewsController extends Controller
{
    public function index(Request $request, News $news, bool $editorPreview = false)
    {
        $site = $request->attributes->get('site');
        abort_unless($news->enabled($site), 404);
        if ($news->comingSoon() && ! $editorPreview) {
            return response()->view('news.coming-soon')->header('X-Robots-Tag', 'noindex');
        }
        $filter = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => ['nullable', Rule::in(array_keys(News::CATEGORIES))],
            'source' => 'nullable|integer|min:1',
            'period' => 'nullable|in:7,30,90',
            'location' => ['nullable', 'string', 'max:100', LocationScope::filterRule()],
        ]);
        $place = LocationScope::forBrowsing($site, $filter['location'] ?? null);
        $places = $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect();
        $visible = $news->forPortal($site, $place?->id, $editorPreview);
        $sources = NewsSource::whereIn('id', (clone $visible)->reorder()->select('source_id'))
            ->orderBy('name')->get(['id', 'name']);
        $matching = $visible
            ->when(filled($filter['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filter['q'], ['title', 'body']))
            ->when($filter['source'] ?? null, fn ($query, $source) => $query->where('source_id', $source))
            ->when($filter['period'] ?? null, fn ($query, $period) => $query->where('published_at', '>=', now()->subDays((int) $period)));
        $categoryCounts = (clone $matching)->reorder()->selectRaw('category, COUNT(*) as total')->groupBy('category')->pluck('total', 'category');
        // The topic counts already reflect the same source, date, location
        // and keyword filters as the article list. Avoid recounting them.
        $total = isset($filter['category']) ? (int) ($categoryCounts[$filter['category']] ?? 0) : (int) $categoryCounts->sum();
        $items = $matching->when($filter['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->paginate(18, total: $total)->appends(LocationScope::preserveAll($filter));

        $indexPath = $editorPreview ? '/admin/news/preview' : '/news';
        $response = response()->view('news.index', compact('items', 'filter', 'place', 'places', 'sources', 'categoryCounts', 'indexPath'));

        return $editorPreview ? $response->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex') : $response;
    }

    public function preview(Request $request, News $news)
    {
        return $this->index($request, $news, editorPreview: true);
    }

    public function show(Request $request, int $article, News $news)
    {
        $site = $request->attributes->get('site');
        abort_unless($news->enabled($site), 404);
        $editorPreview = $news->comingSoon() && $request->user()?->can('manage-news') === true;
        $item = $news->forPortal($site, editorPreview: $editorPreview)->findOrFail($article);
        $owner = $news->canonicalSite($item);
        $canonical = NetworkUrl::to($owner, '/news/'.$item->id);

        $related = HomepagePreferences::shows($request->user(), 'news')
            ? $news->forPortal($site, editorPreview: $editorPreview)->where('location_id', $item->location_id)
                ->where('category', $item->category)->whereKeyNot($item->id)->limit(4)->get()
            : collect();

        $response = response()->view('news.show', compact('item', 'canonical', 'related'));

        return $editorPreview ? $response->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex') : $response;
    }

    public function ingest(Request $request, News $news)
    {
        abort_unless($request->attributes->get('site')->isNetwork(), 404);
        $secret = (string) config('network.news_ingest_token');
        abort_unless(strlen($secret) >= 32 && hash_equals($secret, (string) $request->bearerToken()), 401);
        $draft = $news->intake($request->validate($news->rules()));

        return response()->json(['id' => $draft->id, 'status' => $draft->status], $draft->wasRecentlyCreated ? 201 : 200);
    }
}
