<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AccountRestrictions;
use App\Support\AgentProfiles;
use App\Support\BoundedPages;
use App\Support\KeywordSearch;
use App\Support\ReturnFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AgentProfileReviewController extends Controller
{
    public function index(Request $request)
    {
        $this->guard($request);
        BoundedPages::validate($request);
        $filters = $request->validate($this->searchRules() + ['status' => ['nullable', Rule::in(['pending', 'approved', 'withdrawn', 'declined', 'revoked'])]]);
        $status = $filters['status'] ?? 'pending';
        $matching = DB::table('real_estate_agent_profiles')
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('user_id', $id));
        foreach (KeywordSearch::patterns($filters['q'] ?? '') as $pattern) {
            $matching->where(fn ($query) => $query->whereRaw("LOWER(registered_name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(brokerage_name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(registration_reference) LIKE ? ESCAPE '!'", [$pattern]));
        }
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $profiles = $matching->where('status', $status)->orderByDesc('updated_at')->orderBy('user_id')->paginate(20)->appends($filters);

        return response()->view('admin.agent-profiles', compact('profiles', 'status', 'filters', 'counts'))->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $member)
    {
        $this->guard($request);
        $data = $request->validate([
            'version' => 'required|string|size:64',
            'action' => 'required|in:approve,decline,revoke,reopen',
            'return_status' => ['nullable', Rule::in(['pending', 'approved', 'withdrawn', 'declined', 'revoked'])],
            'registry_confirmed' => 'exclude_unless:action,approve|required|accepted',
            'email_confirmed' => 'exclude_unless:action,approve|required|accepted',
        ]);
        $filters = ReturnFilters::validated($request, $this->searchRules() + ['page' => 'nullable|integer|min:1|max:9999999']);
        if ($data['action'] === 'approve') {
            AgentProfiles::approve($request->user(), $member, $data['version'], true, true);
        } else {
            AgentProfiles::reviewStatus($request->user(), $member, $data['version'], $data['action']);
        }

        $status = $data['return_status'] ?? 'pending';

        return redirect(ReturnFilters::url('/admin/agent-profiles', ($status === 'pending' ? [] : ['status' => $status]) + $filters))->with('status', 'Agent review saved.');
    }

    private function searchRules(): array
    {
        return ['q' => 'nullable|string|max:100', 'reference' => 'nullable|integer|min:1'];
    }

    private function guard(Request $request): void
    {
        abort_unless(AgentProfiles::enabled() && $request->attributes->get('site')->isNetwork(), 404);
        abort_if(AccountRestrictions::blocked($request->user()->id), 403);
    }
}
