<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\Identity;
use App\Support\KeywordSearch;
use App\Support\PreviewAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class TestAccountController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(config('network.prelaunch'), 404);
        BoundedPages::validate($request);

        $filters = $request->validate(['status' => 'nullable|in:pending,verified,manual,all', 'q' => 'nullable|string|max:100', 'reference' => 'nullable|integer|min:1']);
        $eligible = PreviewAccounts::legacy();
        $manual = PreviewAccounts::manualVerificationOutstanding()->count();
        $pending = (clone $eligible)->whereNull('email_verified_at')->count();
        $verified = (clone $eligible)->whereNotNull('email_verified_at')->count();
        $accounts = $eligible->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))->when(($filters['status'] ?? '') === 'manual', fn ($query) => $query->whereIn('id', PreviewAccounts::manualVerificationOutstanding()->select('id')))
            ->when(($filters['status'] ?? 'pending') === 'verified', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->when(($filters['status'] ?? 'pending') === 'pending', fn ($query) => $query->whereNull('email_verified_at'))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['name', 'email']))
            ->latest('id')->paginate(25)->withQueryString();

        $manualIds = PreviewAccounts::manualVerificationOutstanding()->whereIn('id', $accounts->pluck('id'))->pluck('id')->all();

        return response()->view('admin.test-accounts', compact('accounts', 'filters', 'pending', 'verified', 'manual', 'manualIds'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function verify(Request $request, int $account)
    {
        abort_unless(config('network.prelaunch'), 404);
        $actor = $request->user();
        abort_if($actor->id === $account, 403);

        DB::transaction(function () use ($request, $account, $actor) {
            $user = PreviewAccounts::legacy()->lockForUpdate()->findOrFail($account);
            $data = $request->validate(['version' => 'required|string|size:64']);
            if (! hash_equals($user->testVerificationVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This test account changed. Reload and confirm the email address before verifying.']);
            }
            if ($user->hasVerifiedEmail()) {
                return;
            }
            $user->markEmailAsVerified();
            Audit::record('identity.prelaunch.verified', $actor->id, context: ['user_id' => $user->id]);
        }, attempts: 3);

        return redirect('/admin/test-accounts')->with('status', 'Test account verified.');
    }

    public function requireVerification(Request $request, int $account)
    {
        abort_unless(config('network.prelaunch'), 404);
        DB::transaction(function () use ($request, $account) {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'super_admin' && $actor->id !== $account && $actor->hasVerifiedEmail()
                && ! AccountRestrictions::blocked($actor->id, lock: true), 403);
            $target = PreviewAccounts::legacy()->lockForUpdate()->findOrFail($account);
            $data = $request->validate(['current_password' => 'required|string|max:72', 'confirm_reverification' => 'accepted',
                'version' => 'required|string|size:64']);
            if (strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $actor->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            if (! hash_equals(PreviewAccounts::version($target), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This account has changed. Reload and review it again.']);
            }
            abort_unless(PreviewAccounts::manualVerificationOutstanding()->whereKey($target->id)->exists(), 409);

            $target->forceFill(['email_verified_at' => null])->save();
            Identity::revoke($target);
            Password::broker()->deleteToken($target);
            Audit::record('identity.preview.reverification-required', $actor->id, context: ['user_id' => $target->id]);
        }, attempts: 3);

        return redirect('/admin/test-accounts?status=manual')->with('status', 'Real email verification is now required. The account was signed out across the network; its content was retained.');
    }
}
