<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Identity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetPassword implements ResetsUserPasswords
{
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => Identity::passwordRules(),
        ])->validate();

        DB::transaction(function () use ($user, $input) {
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (AccountRestrictions::blocked($current->id)) {
                throw ValidationException::withMessages(['email' => 'Unable to reset this account. Contact support if you need help.']);
            }
            $current->forceFill(['password' => $input['password']])->save();
            Identity::revoke($current);
        });
    }
}
