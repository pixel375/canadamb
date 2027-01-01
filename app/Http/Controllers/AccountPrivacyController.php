<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\LocationScope;
use App\Support\ModerationAccess;
use App\Support\PrivacyImpact;
use App\Support\PrivacyRequests;
use App\Support\ReturnFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountPrivacyController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(PrivacyRequests::enabled(), 404);
        BoundedPages::validate($request);
        $filters = $request->validate($this->memberFilters());
        $owned = DB::table('account_privacy_requests')->where('user_id', $request->user()->id);
        $openCount = (clone $owned)->whereIn('status', ['pending', 'in-review'])->count();
        $items = $owned->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->when($filters['reference'] ?? null, fn ($query, $reference) => $query->where('id', $reference))
            ->latest('id')->paginate(20, ['id', 'kind', 'status', 'created_at', 'updated_at'])->appends($filters + LocationScope::detailParams());

        $responses = PrivacyRequests::initialResponses($items->pluck('id')->map(fn ($id) => (int) $id)->all());

        return response()->view('account.privacy-requests', compact('items', 'filters', 'openCount', 'responses'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request)
    {
        abort_unless(PrivacyRequests::enabled(), 404);
        $data = $request->validate(['kind' => 'required|in:deletion,data-review', 'current_password' => 'required|string|max:72', 'confirm_request' => 'accepted']);
        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $this->confirmPassword($user, $data['current_password']);
            if (DB::table('account_privacy_requests')->where('user_id', $user->id)->where('kind', $data['kind'])->whereIn('status', ['pending', 'in-review'])->exists()) {
                throw ValidationException::withMessages(['kind' => 'A request of this type is already open.']);
            }
            $id = DB::table('account_privacy_requests')->insertGetId([
                'user_id' => $user->id, 'kind' => $data['kind'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record('user.privacy-requested', $user->id, context: ['request' => $id, 'kind' => $data['kind']]);
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/privacy-requests'))->with('status', 'Your request was received. No account data has been deleted.');
    }

    public function withdraw(Request $request, int $privacy)
    {
        abort_unless(PrivacyRequests::enabled(), 404);
        $filters = ReturnFilters::validated($request, $this->memberFilters());
        DB::transaction(function () use ($request, $privacy) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $item = DB::table('account_privacy_requests')->where('user_id', $user->id)->where('id', $privacy)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($item->status, ['pending', 'in-review'], true), 409);
            $data = $request->validate(['current_password' => 'required|string|max:72']);
            $this->confirmPassword($user, $data['current_password']);
            DB::table('account_privacy_requests')->where('id', $privacy)->update(['status' => 'withdrawn', 'updated_at' => now()]);
            Audit::record('user.privacy-withdrawn', $user->id, context: ['request' => $privacy]);
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/privacy-requests', $filters, $filters ? '#privacy-history' : ''))->with('status', 'Request withdrawn.');
    }

    private function memberFilters(): array
    {
        return ['status' => 'nullable|in:pending,in-review,withdrawn,responded', 'kind' => 'nullable|in:deletion,data-review', 'reference' => 'nullable|integer|min:1'];
    }

    public function queue(Request $request)
    {
        abort_unless(PrivacyRequests::enabled(), 404);
        BoundedPages::validate($request);
        $filters = $request->validate([
            'status' => 'nullable|in:pending,in-review,withdrawn,responded', 'kind' => 'nullable|in:deletion,data-review',
            'reference' => 'nullable|integer|min:1', 'response' => 'nullable|in:waiting,recorded',
        ]);
        $eligible = DB::table('account_privacy_requests')->whereNotNull('user_id');
        $matching = (clone $eligible)->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->when($filters['reference'] ?? null, fn ($query, $reference) => $query->where('id', $reference));
        $open = (clone $matching)->whereIn('status', ['pending', 'in-review']);
        $waiting = PrivacyRequests::withInitialResponse(clone $open, false)->count();
        $acknowledged = PrivacyRequests::withInitialResponse(clone $open, true)->count();
        if (($filters['response'] ?? null) === 'waiting') {
            PrivacyRequests::withInitialResponse($matching->whereIn('status', ['pending', 'in-review']), false);
        } elseif (($filters['response'] ?? null) === 'recorded') {
            PrivacyRequests::withInitialResponse($matching, true);
        }
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $items = $matching->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status),
            fn ($query) => $query->whereIn('status', ['pending', 'in-review']))
            ->orderBy('id')->paginate(20)->appends($filters);

        $responses = PrivacyRequests::initialResponses($items->pluck('id')->map(fn ($id) => (int) $id)->all());

        return response()->view('admin.privacy-requests', compact('items', 'filters', 'counts', 'waiting', 'acknowledged', 'responses'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function inspect(Request $request, int $privacy)
    {
        abort_unless(PrivacyRequests::enabled(), 404);
        $returnFilters = $this->queueReturnFilters($request, keepPage: true);
        $inspection = DB::transaction(function () use ($request, $privacy) {
            $reviewer = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($reviewer->role === 'super_admin' && $reviewer->hasVerifiedEmail() && ! AccountRestrictions::blocked($reviewer->id, lock: true), 403);
            $target = DB::table('account_privacy_requests')->whereNotNull('user_id')
                ->whereIn('status', ['pending', 'in-review'])->where('id', $privacy)->lockForUpdate()->firstOrFail();
            $counts = PrivacyImpact::counts((int) $target->user_id);
            Audit::record('user.privacy-impact-inspected', $reviewer->id, context: ['request' => $target->id]);

            return ['reference' => $target->id, 'counts' => $counts, 'erasure_plan' => $target->kind === 'deletion' ? PrivacyImpact::erasurePlan($counts, (int) $target->user_id) : null];
        }, attempts: 3);

        $returnUrl = $this->queueReturnPath($returnFilters ?: ['reference' => $privacy]);

        return response()->view('admin.privacy-impact', compact('inspection', 'returnUrl'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $privacy)
    {
        abort_unless(PrivacyRequests::enabled(), 404);
        $returnFilters = $this->queueReturnFilters($request);
        DB::transaction(function () use ($request, $privacy) {
            $reviewer = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($reviewer->role === 'super_admin' && $reviewer->hasVerifiedEmail() && ! AccountRestrictions::blocked($reviewer->id, lock: true), 403);
            $item = DB::table('account_privacy_requests')->where('id', $privacy)->lockForUpdate()->firstOrFail();
            ModerationAccess::authorizeSubmissionReview($reviewer->id, (int) $item->user_id === $reviewer->id, 'privacy-request', $privacy);
            abort_unless($item->user_id && in_array($item->status, ['pending', 'in-review'], true), 409);
            $data = $request->validate(['note' => 'required|string|min:10|max:1000', 'current_password' => 'required|string|max:72', 'version' => 'required|string|size:64', 'decision' => 'nullable|in:review,initial-response,responded', 'confirm_response' => 'accepted_if:decision,responded,initial-response', 'confirm_identity' => 'accepted_if:decision,initial-response']);
            $this->confirmPassword($reviewer, $data['current_password']);
            if (! hash_equals(PrivacyRequests::reviewVersion($item), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This request changed. Reload the review queue before saving.']);
            }
            $decision = $data['decision'] ?? 'review';
            $responded = $decision === 'responded';
            $initial = $decision === 'initial-response';
            if ($initial && PrivacyRequests::withInitialResponse(DB::table('account_privacy_requests')->where('id', $privacy), true)->exists()) {
                throw ValidationException::withMessages(['decision' => 'An initial response is already recorded. Reload the review queue.']);
            }
            if ($responded && ($item->kind !== 'data-review' || $item->status !== 'in-review')) {
                throw ValidationException::withMessages(['decision' => 'Only a data-review request already in review can be closed after a verified response.']);
            }
            if (! $responded && ! $initial && $item->status === 'in-review' && (int) $item->reviewer_id === $reviewer->id && $item->review_note === $data['note']) {
                return;
            }
            DB::table('account_privacy_requests')->where('id', $privacy)->update([
                'status' => $responded ? 'responded' : 'in-review', 'reviewer_id' => $request->user()->id, 'review_note' => $data['note'],
                'reviewed_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record(match ($decision) {
                'initial-response' => PrivacyRequests::INITIAL_RESPONSE,
                'responded' => 'user.privacy-response-recorded',
                default => 'user.privacy-review-started',
            }, $request->user()->id, context: ['request' => $privacy]);
        }, attempts: 3);

        return redirect($this->queueReturnPath($returnFilters))->with('status', 'Review recorded. No account data has been deleted.');
    }

    private function queueReturnFilters(Request $request, bool $keepPage = false): array
    {
        $rules = [
            'status' => 'nullable|in:pending,in-review,withdrawn,responded',
            'kind' => 'nullable|in:deletion,data-review',
            'reference' => 'nullable|integer|min:1', 'response' => 'nullable|in:waiting,recorded',
            'page' => 'nullable|integer|min:1|max:1000000',
        ];
        $nested = ['return_filters' => 'nullable|array'];
        foreach ($rules as $key => $rule) {
            $nested['return_filters.'.$key] = $rule;
        }
        $filters = array_intersect_key($request->validate($nested)['return_filters'] ?? [], $rules);
        if (! $keepPage) {
            unset($filters['page']);
        }

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    private function queueReturnPath(array $filters): string
    {
        $query = http_build_query($filters, '', '&', PHP_QUERY_RFC3986);

        return '/admin/privacy-requests'.($query === '' ? '' : '?'.$query);
    }

    private function confirmPassword(User $user, string $password): void
    {
        if (strlen($password) > 72 || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }
    }
}
