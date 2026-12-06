<?php

namespace App\Support;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public static function version(object $application): string
    {
        return hash('sha256', json_encode((array) $application, JSON_THROW_ON_ERROR));
    }

    // Never bypass an already collected application by disabling the feature.
    // Caller holds business and (if relevant) claim locks, and verified reviewer authorization.
    public static function confirm(Request $request, Business $business, ?int $claim): void
    {
        $application = self::application($business->id, $claim, true);
        if (! self::enabled() && ! $application) {
            return;
        }
        if (! $application || $application->confirmed_at !== null || $application->invalidated_at !== null) {
            throw ValidationException::withMessages(['decision' => 'A current business verification application is required.']);
        }
        $data = $request->validate(['verification_version' => 'required|string|size:64',
            'business_email_confirmed' => 'accepted', 'business_authority_confirmed' => 'accepted']);
        abort_unless(hash_equals(self::version($application), $data['verification_version']), 409);
        abort_if((int) $application->user_id === $request->user()->id, 403);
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

    private static function key(int $business, ?int $claim): string
    {
        return $claim === null ? 'profile:'.$business : 'claim:'.$claim;
    }
}
