<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Audit;
use App\Support\Identity;
use App\Support\LaunchTerms;
use App\Support\MemberIps;
use App\Support\NetworkSettings;
use App\Support\SignupLocations;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateUser implements CreatesNewUsers
{
    public function create(array $input): User
    {
        // Optional trap for indiscriminate form-filling bots; never store its value.
        if (array_key_exists('contact_confirmation', $input) && ! in_array($input['contact_confirmation'], [null, ''], true)) {
            throw ValidationException::withMessages(['name' => 'Unable to submit this registration. Reload the form and try again.']);
        }
        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower(trim($input['email']));
        }
        $data = Validator::make($input, [
            'name' => Identity::displayNameRules(),
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => Identity::passwordRules(),
            'terms_accepted' => ['accepted'],
            'terms_version' => ['required', 'string', Rule::in([LaunchTerms::VERSION])],
        ], [
            'terms_accepted.accepted' => 'Confirm you are 18 or older and agree to the Terms of Service.',
            'terms_version.in' => 'The terms have changed. Review the current terms and try again.',
        ])->validate();

        if (User::whereRaw('LOWER(email) = ?', [$data['email']])->exists()) {
            throw ValidationException::withMessages(['email' => 'Unable to register with this email. Try signing in or recovering your account.']);
        }

        try {
            return DB::transaction(function () use ($data, $input) {
                $site = request()->attributes->get('site');
                $custom = SignupLocations::customRegistration($input, $site);
                $location = $custom ? null : SignupLocations::forRegistration($input, $site);
                $user = User::create(Arr::only($data, ['name', 'email', 'password']));
                MemberIps::registered($user->id, request()->ip());
                Audit::record(LaunchTerms::ACCEPTED_ACTION, $user->id, $site?->id, ['version' => LaunchTerms::VERSION]);
                if ($custom) {
                    SignupLocations::recordCustomRegistration($user, $input);
                } elseif ($location !== null) {
                    DB::table('user_signup_locations')->insert(['user_id' => $user->id, 'location_id' => $location, 'created_at' => now()]);
                }
                if (config('network.prelaunch')) {
                    $action = app(NetworkSettings::class)->privateRegistrationEnabled()
                        ? 'identity.private.registered'
                        : 'identity.prelaunch.registered';
                    Audit::record($action, $user->id);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Unable to register with this email. Try signing in or recovering your account.']);
        }
    }
}
