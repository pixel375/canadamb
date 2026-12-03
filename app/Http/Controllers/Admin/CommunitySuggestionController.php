<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Support\CommunitySuggestions;
use Illuminate\Http\Request;

class CommunitySuggestionController extends Controller
{
    public function index()
    {
        abort_unless(CommunitySuggestions::enabled(), 404);

        return response()->view('admin.community-suggestions', [
            'suggestions' => CommunitySuggestions::ranked()->paginate(25),
            'locations' => Location::selectable()->orderBy('name')->orderBy('id')->get(['id', 'name', 'slug']),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $suggestion)
    {
        abort_unless(CommunitySuggestions::enabled(), 404);
        $data = $request->validate([
            'action' => 'required|in:add,link,reject',
            'location_id' => 'nullable|required_if:action,link|integer|min:1',
            'review_note' => 'required|string|min:12|max:1000',
            'confirm' => 'accepted',
        ]);
        CommunitySuggestions::review($request->user(), $suggestion, $data);

        return redirect('/admin/community-suggestions')->with('status', 'Community request reviewed.');
    }
}
