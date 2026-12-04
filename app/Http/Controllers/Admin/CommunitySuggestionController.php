<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BoundedPages;
use App\Support\CommunitySuggestions;
use App\Support\CustomCommunities;
use Illuminate\Http\Request;

class CommunitySuggestionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(CommunitySuggestions::enabled(), 404);
        BoundedPages::validate($request);

        return response()->view('admin.community-suggestions', [
            'suggestions' => CustomCommunities::ranked()->paginate(25),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $suggestion)
    {
        abort_unless(CommunitySuggestions::enabled(), 404);
        $request->validate(['action' => 'required|in:add']);
        CustomCommunities::promote($request->user(), $suggestion);

        return redirect('/admin/community-suggestions')->with('status', 'Community added to the dropdown.');
    }
}
