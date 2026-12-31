<?php

namespace App\Support;

use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BusinessVerification
{
    public static function enabled(): bool
    {
        if (! config('network.business_verification')) {
            return false;
        }
        abort_unless(Schema::hasTable('business_verifications'), 503);

        return true;
    }

    public static function validate(Request $request, bool $newProfile): array
    {
        $rules = ['contact_name' => 'required|string|max:180', 'contact_role' => 'required|string|max:120',
            'authority_declaration' => 'accepted'];
        if ($newProfile) {
            $rules += ['business_email' => 'required|email|max:254', 'authority_evidence' => 'required|string|min:30|max:2400'];
        }
        $data = $request->validate($rules);
        unset($data['authority_declaration']);

        return $data;
    }

    // Called inside the existing business creation/claim transaction.
    public static function record(int $business, int $member, ?int $claim, array $data): void
    {
        abort_unless(self::enabled() && BusinessActors::eligible($member), 403);
        DB::table('business_verifications')->insert($data + [
            'application_key' => self::key($business, $claim), 'business_id' => $business,
            'user_id' => $member, 'claim_id' => $claim, 'created_at' => now(),
        ]);
        Audit::record('business.verification-submitted', $member, context: ['business' => $business, 'claim' => $claim]);
    }

    public static function application(int $business, ?int $claim, bool $lock = false): ?object
    {
        if (! Schema::hasTable('business_verifications')) {
            return null;
        }
        $query = DB::table('business_verifications')->where('application_key', self::key($business, $claim));

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    // Call under the business row lock, in the transaction changing ownership.
    // Preserve evidence, but never reuse confirmation from a previous owner term.
    public static function invalidateOwnership(int $business, ?int $currentClaim = null): void
    {
        if (! Schema::hasTable('business_verifications')) {
            return;
        }
        abort_unless(DB::transactionLevel() > 0 && Schema::hasColumn('business_verifications', 'invalidated_at'), 503);
        DB::table('business_verifications')->where('business_id', $business)->whereNull('invalidated_at')
            ->when($currentClaim !== null, fn ($query) => $query->where(fn ($prior) => $prior->whereNull('claim_id')->orWhere('claim_id', '!=', $currentClaim)))
            ->update(['invalidated_at' => now()]);
    }

    public static function moveClaim(int $business, int $claim): void
    {
        if (Schema::hasTable('business_verifications')) {
            DB::table('business_verifications')->where('claim_id', $claim)->update([
                'business_id' => $business, 'application_key' => self::key($business, $claim),
            ]);
        }
    }

    public static function version(object $application): string
    {
        return hash('sha256', json_encode((array) $application, JSON_THROW_ON_ERROR));
    }

    // Never bypass an already collected application by disabling the feature.
    // Caller holds business and (if relevant) claim locks, and verified reviewer authorization.
    public static function confirm(Request $request, Business $business, ?int $claim): void
    {
        $application = self::application($business->id, $claim, true);
        if (! $application && (! self::enabled() || ($claim === null && $business->isUnclaimedImport()))) {
            return;
        }
        if (! $application || $application->confirmed_at !== null || $application->invalidated_at !== null) {
            throw ValidationException::withMessages(['decision' => 'A current business verification application is required.']);
        }
        $data = $request->validate(['verification_version' => 'required|string|size:64',
            'business_email_confirmed' => 'accepted', 'business_authority_confirmed' => 'accepted']);
        abort_unless(hash_equals(self::version($application), $data['verification_version']), 409);
        ModerationAccess::authorizeSubmissionReview($request->user()->id, (int) $application->user_id === $request->user()->id, 'business-verification', (int) $application->id);
        abort_unless(BusinessActors::eligible((int) $application->user_id), 403);
        if ($claim === null) {
            abort_unless($business->members()->whereKey($application->user_id)->wherePivot('role', 'owner')->exists(), 409);
        } else {
            abort_unless(DB::table('business_claims')->where('id', $claim)->where('business_id', $business->id)
                ->where('user_id', $application->user_id)->where('contact_email', $application->business_email)->where('status', 'pending')->exists(), 409);
        }
        DB::table('business_verifications')->where('id', $application->id)->update([
            'reviewer_id' => $request->user()->id, 'confirmed_at' => now(),
        ]);
        Audit::record('business.verification-confirmed', $request->user()->id, context: ['business' => $business->id, 'claim' => $claim]);
    }

    public static function renewalEnabled(): bool
    {
        return self::enabled() && Schema::hasColumns('business_verifications', ['invalidated_at', 'profile_version']);
    }

    public static function mayPublishUpdates(Business $business): bool
    {
        // Active profiles have passed profile/claim approval; legacy claims may not have
        // a separate verification record. Keep the public verification badge independent.
        return $business->status === 'active' && $business->members()->wherePivot('role', 'owner')
            ->whereNotNull('users.email_verified_at')->pluck('users.id')->contains(fn ($id) => ! AccountRestrictions::blocked((int) $id));
    }

    public static function verifiedOwner(Business $business): bool
    {
        if (! Schema::hasColumns('business_verifications', ['invalidated_at', 'confirmed_at', 'reviewer_id'])) {
            return false;
        }

        return $business->members()->wherePivot('role', 'owner')->whereNotNull('users.email_verified_at')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('business_verifications')
                ->where('business_verifications.business_id', $business->id)->whereColumn('business_verifications.user_id', 'users.id')
                ->whereNull('invalidated_at')->whereNotNull('confirmed_at')->tap(fn ($query) => ModerationAccess::recordedReviewer($query, 'business_verifications.reviewer_id', 'business_verifications.user_id', 'business-verification', 'business_verifications.id')))
            ->pluck('users.id')->contains(fn ($id) => ! AccountRestrictions::blocked((int) $id));
    }

    public static function current(int $business, int $member): ?object
    {
        if (! Schema::hasColumns('business_verifications', ['invalidated_at', 'confirmed_at'])) {
            return null;
        }

        return DB::table('business_verifications')->where('business_id', $business)->where('user_id', $member)
            ->whereNull('invalidated_at')->whereNotNull('confirmed_at')->tap(fn ($query) => ModerationAccess::recordedReviewer($query, 'business_verifications.reviewer_id', 'business_verifications.user_id', 'business-verification', 'business_verifications.id'))->latest('id')->first();
    }

    public static function pendingRenewal(int $business, int $member, bool $lock = false): ?object
    {
        if (! Schema::hasColumns('business_verifications', ['invalidated_at', 'profile_version'])) {
            return null;
        }
        $query = DB::table('business_verifications')->where('business_id', $business)->where('user_id', $member)
            ->where('application_key', 'like', 'renewal:%')->whereNull('confirmed_at')->whereNull('invalidated_at')->latest('id');

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    public static function renew(User $member, int $business, string $version, array $data): void
    {
        abort_unless(self::renewalEnabled(), 404);
        DB::transaction(function () use ($member, $business, $version, $data) {
            $item = Business::lockForUpdate()->findOrFail($business);
            abort_unless($item->status === 'active' && $item->members()->whereKey($member->id)->wherePivot('role', 'owner')->exists(), 404);
            abort_unless(BusinessActors::eligible($member->id), 403);
            abort_unless($item->members()->wherePivot('role', 'owner')->count() === 1 && hash_equals($item->profileVersion(), $version), 409);
            abort_if(self::current($business, $member->id), 409);
            $pending = self::pendingRenewal($business, $member->id, true);
            if ($pending) {
                abort_if(hash_equals($pending->profile_version, $version), 409, 'An application is already waiting for review.');
                DB::table('business_verifications')->where('id', $pending->id)->update(['invalidated_at' => now()]);
            }
            $application = DB::table('business_verifications')->insertGetId($data + [
                'application_key' => 'renewal:'.Str::uuid()->toString(), 'business_id' => $business,
                'user_id' => $member->id, 'profile_version' => $version, 'created_at' => now(),
            ]);
            Audit::record('business.verification-renewal-submitted', $member->id, context: ['business' => $business, 'application' => $application]);
        }, attempts: 3);
    }

    public static function reviewRenewal(User $reviewer, int $application, string $version, bool $approve, string $note): void
    {
        // Pending evidence remains reviewable even when intake is disabled.
        abort_unless(Schema::hasColumns('business_verifications', ['invalidated_at', 'profile_version']), 404);
        DB::transaction(function () use ($reviewer, $application, $version, $approve, $note) {
            $initial = DB::table('business_verifications')->where('id', $application)->where('application_key', 'like', 'renewal:%')->firstOrFail();
            $business = Business::lockForUpdate()->findOrFail($initial->business_id);
            $row = DB::table('business_verifications')->where('id', $application)->lockForUpdate()->firstOrFail();
            BusinessActors::reviewer($reviewer->id);
            ModerationAccess::authorizeSubmissionReview($reviewer->id, (int) $row->user_id === $reviewer->id || $business->members()->whereKey($reviewer->id)->exists(), 'business-verification', $application);
            abort_unless($row->confirmed_at === null && $row->invalidated_at === null && hash_equals(self::version($row), $version), 409);
            if ($approve) {
                abort_unless($business->status === 'active' && $business->members()->wherePivot('role', 'owner')->count() === 1
                    && $business->members()->whereKey($row->user_id)->wherePivot('role', 'owner')->exists()
                    && BusinessActors::eligible((int) $row->user_id)
                    && hash_equals($business->profileVersion(), $row->profile_version)
                    && ! self::current($business->id, (int) $row->user_id), 409);
            }
            DB::table('business_verifications')->where('id', $application)->update([
                'reviewer_id' => $reviewer->id, 'confirmed_at' => $approve ? now() : null,
                'invalidated_at' => $approve ? null : now(),
            ]);
            Audit::record('business.verification-renewal-'.($approve ? 'confirmed' : 'rejected'), $reviewer->id,
                context: ['business' => $business->id, 'application' => $application, 'note' => $note]);
        }, attempts: 3);
    }

    public static function withdrawRenewal(User $member, int $business, string $version): void
    {
        abort_unless(Schema::hasColumns('business_verifications', ['invalidated_at', 'profile_version']), 404);
        DB::transaction(function () use ($member, $business, $version) {
            $item = Business::lockForUpdate()->findOrFail($business);
            abort_unless($item->members()->whereKey($member->id)->wherePivot('role', 'owner')->exists(), 404);
            $row = self::pendingRenewal($business, $member->id, true);
            abort_unless($row && hash_equals(self::version($row), $version), 409);
            DB::table('business_verifications')->where('id', $row->id)->update(['invalidated_at' => now()]);
            Audit::record('business.verification-renewal-withdrawn', $member->id, context: ['business' => $business, 'application' => $row->id]);
        }, attempts: 3);
    }

    private static function key(int $business, ?int $claim): string
    {
        return $claim === null ? 'profile:'.$business : 'claim:'.$claim;
    }
}
