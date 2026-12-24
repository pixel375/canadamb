<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\Identity;
use App\Support\OwnerNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AccountRestrictionController extends Controller
{
    public function moderate(Request $request, int $member)
    {
        $data = $request->validate([
            'member_action' => 'required|in:warn,active,suspended,banned',
            'warning_version' => 'required_if:member_action,warn|nullable|string|size:64',
            'access_version' => 'required_unless:member_action,warn|nullable|string|size:64',
        ]);
        $request->merge([
            'version' => $data['member_action'] === 'warn' ? $data['warning_version'] : $data['access_version'],
            'status' => $data['member_action'], 'confirm_change' => '1',
        ]);

        return $data['member_action'] === 'warn' ? $this->warn($request, $member) : $this->update($request, $member);
    }

    public function warn(Request $request, int $member)
    {
        abort_unless(AccountRestrictions::enabled() && OwnerNotifications::enabled(), 404);
        DB::transaction(function () use ($request, $member) {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'super_admin' && $actor->hasVerifiedEmail() && $actor->id !== $member && ! AccountRestrictions::blocked($actor->id), 403);
            $target = User::lockForUpdate()->findOrFail($member);
            abort_unless($target->role === 'member' && ! AccountRestrictions::blocked($target->id, lock: true), 403);
            $data = $request->validate(['reason' => 'required|in:spam,abuse,fraud,security,review', 'version' => 'required|string|size:64', 'current_password' => 'required|string|max:72', 'confirm_change' => 'accepted']);
            if (strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $actor->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            if (! hash_equals(AccountRestrictions::warningVersion($member), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'Warning history changed. Reload before issuing another warning.']);
            }
            OwnerNotifications::record($target->id, 'account', $target->id, 'warned');
            Audit::record('user.warning-issued', $actor->id, context: ['member' => $member, 'reason' => $data['reason']]);
        }, attempts: 3);

        return redirect('/admin/members?reference='.$member)->with('status', 'Member warning recorded without restricting access.');
    }

    public function update(Request $request, int $member)
    {
        abort_unless(AccountRestrictions::enabled(), 404);
        DB::transaction(function () use ($request, $member) {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'super_admin' && $actor->hasVerifiedEmail() && $actor->id !== $member && ! AccountRestrictions::blocked($actor->id), 403);
            $target = User::lockForUpdate()->findOrFail($member);
            abort_unless($target->role === 'member', 403);
            $data = $request->validate([
                'status' => 'required|in:active,suspended,banned',
                'reason' => 'required|in:spam,abuse,fraud,security,review',
                'version' => 'required|string|size:64',
                'current_password' => 'required|string|max:72',
                'confirm_change' => 'accepted',
            ]);
            if (strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $actor->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            $record = DB::table('account_restrictions')->where('user_id', $member)->lockForUpdate()->first();
            if (! hash_equals(AccountRestrictions::version($record, (int) $target->session_version), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'Account status changed. Reload the member page.']);
            }
            if (($record->status ?? 'active') === $data['status']) {
                return;
            }
            DB::table('account_restrictions')->updateOrInsert(['user_id' => $member], [
                'status' => $data['status'], 'reason' => $data['reason'], 'updated_by' => $actor->id, 'updated_at' => now(),
            ]);
            // Restoring a member must not silently restore delegated moderator authority.
            // Enforce revocation even when the local moderator feature switch is off.
            if ($data['status'] !== 'active' && Schema::hasTable('local_moderators') && DB::table('local_moderators')->where('user_id', $member)->delete()) {
                Audit::record('user.local-moderator-changed', $actor->id, context: ['member' => $member, 'location' => null, 'cause' => 'access-restricted']);
            }
            Identity::revoke($target);
            Password::broker()->deleteToken($target);
            if ($data['status'] === 'active') {
                OwnerNotifications::record($target->id, 'account', $target->id, 'restored');
            }
            Audit::record('user.access-changed', $actor->id, context: ['member' => $member, 'status' => $data['status'], 'reason' => $data['reason']]);
        }, attempts: 3);

        return redirect('/admin/members?reference='.$member)->with('status', 'Account access updated.');
    }
}
