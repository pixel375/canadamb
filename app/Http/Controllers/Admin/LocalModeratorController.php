<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\LocalModeration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LocalModeratorController extends Controller
{
    public function update(Request $request, int $member)
    {
        abort_unless(LocalModeration::enabled(), 404);
        DB::transaction(function () use ($request, $member) {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'super_admin' && $actor->hasVerifiedEmail() && $actor->id !== $member && ! AccountRestrictions::blocked($actor->id, lock: true), 403);
            $target = User::lockForUpdate()->findOrFail($member);
            abort_unless($target->role === 'member', 403);
            $current = DB::table('local_moderators')->where('user_id', $member)->lockForUpdate()->first();
            $data = $request->validate(['location_id' => ['present', 'nullable', 'integer', Rule::exists(Location::class, 'id')->where('province', 'MB')->where('selectable', true)], 'version' => 'required|string|size:64', 'current_password' => 'required|string|max:72', 'confirm_change' => 'accepted']);
            if (strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $actor->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            if (! hash_equals(LocalModeration::version($member, $current), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'Assignment changed. Reload before saving.']);
            }
            $location = isset($data['location_id']) ? (int) $data['location_id'] : null;
            abort_if($location !== null && (! $target->hasVerifiedEmail() || AccountRestrictions::blocked($member, lock: true)), 403);
            if (($current ? (int) $current->location_id : null) === $location) {
                return;
            }
            if ($location === null) {
                DB::table('local_moderators')->where('user_id', $member)->delete();
            } else {
                DB::table('local_moderators')->updateOrInsert(['user_id' => $member], ['location_id' => $location, 'updated_by' => $actor->id, 'updated_at' => now()]);
            }
            Audit::record('user.local-moderator-changed', $actor->id, context: ['member' => $member, 'location' => $location]);
        }, attempts: 3);

        return redirect('/admin/members?reference='.$member)->with('status', 'Community moderator assignment updated.');
    }
}
