<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AgentProfiles
{
    public const DESIGNATIONS = [
        'salesperson' => 'Real estate salesperson',
        'associate-broker' => 'Real estate associate broker',
        'broker' => 'Real estate broker',
    ];

    public static function enabled(): bool
    {
        return (bool) config('network.agent_profiles') && Schema::hasColumns('real_estate_agent_profiles', ['user_id', 'approval_generation']);
    }

    public static function submit(User $member, array $input, ?string $version = null): void
    {
        abort_unless(self::enabled(), 404);
        $data = Validator::make($input, [
            'registered_name' => 'required|string|max:180',
            'brokerage_name' => 'required|string|max:180',
            'designation' => ['required', Rule::in(array_keys(self::DESIGNATIONS))],
            'registration_reference' => 'required|string|max:120',
            'business_email' => 'required|string|email|max:254',
            'business_phone' => 'required|string|max:40',
            'registration_expires_on' => 'required|date_format:Y-m-d|after_or_equal:today',
        ])->validate();
        foreach (['registered_name', 'brokerage_name', 'registration_reference', 'business_phone'] as $field) {
            $data[$field] = trim($data[$field]);
            if ($data[$field] === '' || preg_match('/[\\x00-\\x1f\\x7f]/', $data[$field])) {
                throw ValidationException::withMessages([$field => 'Enter a valid value.']);
            }
        }
        $data['business_email'] = Str::lower($data['business_email']);

        DB::transaction(function () use ($member, $data, $version) {
            abort_unless(BusinessActors::eligible($member->id), 403);
            $profile = self::record($member->id, true);
            if ($profile) {
                abort_unless($version !== null && hash_equals(self::version($profile), $version), 409);
                // Revoked profiles require an administrator to reopen them.
                abort_unless(in_array($profile->status, ['pending', 'withdrawn', 'declined', 'approved'], true), 409);
                DB::table('real_estate_agent_profiles')->where('user_id', $member->id)->update($data + [
                    'status' => 'pending', 'approval_generation' => null, 'reviewer_id' => null, 'registry_checked_at' => null,
                    'business_email_confirmed_at' => null, 'recheck_at' => null,
                    'revision' => $profile->revision + 1, 'updated_at' => now(),
                ]);
            } else {
                abort_if($version !== null, 409);
                DB::table('real_estate_agent_profiles')->insert($data + [
                    'user_id' => $member->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            Audit::record('agent-profile.submitted', $member->id);
        }, attempts: 3);
    }

    public static function record(int $memberId, bool $lock = false): ?object
    {
        abort_unless(self::enabled(), 404);
        $query = DB::table('real_estate_agent_profiles')->where('user_id', $memberId);

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    public static function withdraw(User $member, string $version): void
    {
        DB::transaction(function () use ($member, $version) {
            abort_unless(BusinessActors::eligible($member->id), 403);
            $profile = self::record($member->id, true);
            abort_unless($profile && in_array($profile->status, ['pending', 'approved'], true)
                && hash_equals(self::version($profile), $version), 409);
            self::transition($profile, 'withdrawn');
            Audit::record('agent-profile.withdrawn', $member->id);
        }, attempts: 3);
    }

    public static function reviewStatus(User $reviewer, int $memberId, string $version, string $action): void
    {
        DB::transaction(function () use ($reviewer, $memberId, $version, $action) {
            BusinessActors::reviewer($reviewer->id);
            ModerationAccess::authorizeSubmissionReview($reviewer->id, $reviewer->id === $memberId, 'agent-profile', $memberId);
            $profile = self::record($memberId, true);
            abort_unless($profile && hash_equals(self::version($profile), $version), 409);
            $target = match (true) {
                $action === 'decline' && $profile->status === 'pending' => 'declined',
                $action === 'revoke' && in_array($profile->status, ['approved', 'pending'], true) => 'revoked',
                $action === 'reopen' && $profile->status === 'revoked' => 'pending',
                default => null,
            };
            abort_if($target === null, 409);
            self::transition($profile, $target);
            Audit::record('agent-profile.'.$action, $reviewer->id, context: ['member' => $memberId]);
        }, attempts: 3);
    }

    private static function transition(object $profile, string $status): void
    {
        DB::table('real_estate_agent_profiles')->where('user_id', $profile->user_id)->update([
            'status' => $status, 'approval_generation' => null, 'reviewer_id' => null, 'registry_checked_at' => null,
            'business_email_confirmed_at' => null, 'recheck_at' => null,
            'revision' => $profile->revision + 1, 'updated_at' => now(),
        ]);
    }

    public static function version(object $profile): string
    {
        return hash('sha256', json_encode((array) $profile, JSON_THROW_ON_ERROR));
    }

    // Records independent human checks; no automatic register or email verification.
    public static function approve(User $reviewer, int $memberId, string $version, bool $registryConfirmed, bool $businessEmailConfirmed): void
    {
        abort_unless(self::enabled(), 404);

        try {
            DB::transaction(function () use ($reviewer, $memberId, $version, $registryConfirmed, $businessEmailConfirmed) {
                abort_unless(BusinessActors::eligible($memberId), 403);
                BusinessActors::reviewer($reviewer->id);
                ModerationAccess::authorizeSubmissionReview($reviewer->id, $reviewer->id === $memberId, 'agent-profile', $memberId);
                $profile = DB::table('real_estate_agent_profiles')->where('user_id', $memberId)->lockForUpdate()->firstOrFail();
                abort_unless(in_array($profile->status, ['pending', 'approved'], true) && hash_equals(self::version($profile), $version), 409);
                if (! $registryConfirmed || ! $businessEmailConfirmed || $profile->registration_expires_on < now()->toDateString()) {
                    throw ValidationException::withMessages(['verification' => 'Confirm current registration and independently verified business email before approval.']);
                }
                $key = hash('sha256', Str::lower(preg_replace('/\\s+/u', '', $profile->registration_reference)));
                if (DB::table('real_estate_agent_profiles')->where('approved_registration_key', $key)->where('user_id', '!=', $memberId)->exists()) {
                    throw ValidationException::withMessages(['verification' => 'This registration is already associated with an approved profile.']);
                }
                $generation = $profile->status === 'approved' && $profile->recheck_at > now()->toDateTimeString()
                    && $profile->approval_generation ? $profile->approval_generation : Str::uuid()->toString();
                DB::table('real_estate_agent_profiles')->where('user_id', $memberId)->update([
                    'approval_generation' => $generation,
                    'status' => 'approved', 'reviewer_id' => $reviewer->id, 'approved_registration_key' => $key,
                    'registry_checked_at' => now(), 'business_email_confirmed_at' => now(),
                    'recheck_at' => now()->addDays(30), 'revision' => $profile->revision + 1, 'updated_at' => now(),
                ]);
                Audit::record('agent-profile.approved', $reviewer->id, context: ['member' => $memberId]);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['verification' => 'This registration is already associated with an approved profile.']);
        }
    }

    public static function approvedCard(int $memberId): ?array
    {
        if (! self::enabled() || AccountRestrictions::blocked($memberId) || ! User::find($memberId)?->hasVerifiedEmail()) {
            return null;
        }
        $profile = DB::table('real_estate_agent_profiles')->where('user_id', $memberId)
            ->where('status', 'approved')->whereNotNull('approved_registration_key')->whereNotNull('approval_generation')
            ->whereNotNull('registry_checked_at')->whereNotNull('business_email_confirmed_at')
            ->tap(fn ($query) => ModerationAccess::recordedReviewer($query, 'real_estate_agent_profiles.reviewer_id', 'real_estate_agent_profiles.user_id', 'agent-profile', 'real_estate_agent_profiles.user_id'))->where('registration_expires_on', '>=', now()->toDateString())
            ->where('recheck_at', '>', now())->first(['registered_name', 'brokerage_name', 'designation']);
        if (! $profile || ! isset(self::DESIGNATIONS[$profile->designation])) {
            return null;
        }

        return [
            'name' => $profile->registered_name,
            'brokerage' => $profile->brokerage_name,
            'designation' => self::DESIGNATIONS[$profile->designation],
        ];
    }
}
