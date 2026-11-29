<?php

namespace App\Auth;

use App\Support\AccountRestrictions;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

class MemberUserProvider extends EloquentUserProvider
{
    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        return parent::validateCredentials($user, $credentials)
            && ! AccountRestrictions::blocked((int) $user->getAuthIdentifier());
    }
}
