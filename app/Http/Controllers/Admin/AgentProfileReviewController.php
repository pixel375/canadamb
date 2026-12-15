<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AccountRestrictions;
use App\Support\AgentProfiles;
use App\Support\BoundedPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AgentProfileReviewController extends Controller
{
    public function index(Request $request)
    {
        $this->guard($request);
        BoundedPages::validate($request);
        $status = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'withdrawn', 'declined', 'revoked'])]])['status'] ?? 'pending';

        return response()->view('admin.agent-profiles', [
            'profiles' => DB::table('real_estate_agent_profiles')->where('status', $status)->orderByDesc('updated_at')->orderBy('user_id')->paginate(20)->appends(['status' => $status]),
            'status' => $status,
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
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
        if ($data['action'] === 'approve') {
            AgentProfiles::approve($request->user(), $member, $data['version'], true, true);
        } else {
            AgentProfiles::reviewStatus($request->user(), $member, $data['version'], $data['action']);
        }

        $status = $data['return_status'] ?? 'pending';

        return redirect('/admin/agent-profiles'.($status === 'pending' ? '' : '?'.http_build_query(['status' => $status])))->with('status', 'Agent review saved.');
    }

    private function guard(Request $request): void
    {
        abort_unless(AgentProfiles::enabled() && $request->attributes->get('site')->isNetwork(), 404);
        abort_if(AccountRestrictions::blocked($request->user()->id), 403);
    }
}
