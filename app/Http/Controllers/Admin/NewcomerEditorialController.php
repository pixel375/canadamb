<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\NewcomerContactReview;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class NewcomerEditorialController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:current,expired,invalid']);
        $countries = collect(config('newcomers.countries'))->map(fn ($record) => $record + ['review' => NewcomerContactReview::inspect($record)]);
        $counts = $countries->countBy('review.status');
        $term = Str::lower(trim($filters['q'] ?? ''));
        $countries = $countries->filter(fn ($country) => ($term === '' || Str::contains(Str::lower($country['name'].' '.$country['code'].' '.$country['aliases']), $term))
            && (! isset($filters['status']) || $filters['status'] === $country['review']['status']));
        $sources = config('newcomers.sources');
        $pathways = config('newcomers.pathways');

        return response()->view('admin.newcomers', compact('countries', 'counts', 'filters', 'sources', 'pathways'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }
}
