<?php

namespace App\Support;

use App\Models\Business;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class JobApplications
{
    public static function enabled(): bool
    {
        return Schema::hasColumns('job_postings', ['application_email', 'application_messaging']);
    }

    public static function input(Request $request): array
    {
        // Earlier forms and clients supplied a single website.
        if (! $request->hasAny(['application_options', 'application_methods'])) {
            return ['apply_url' => self::websiteInput($request)];
        }

        if (! self::enabled()) {
            throw ValidationException::withMessages(['application_methods' => 'Application options are unavailable. Reload the job form.']);
        }

        $methods = $request->validate([
            'application_options' => 'sometimes|in:1',
            'application_methods' => 'required|array|list|max:3',
            'application_methods.*' => ['required', 'string', 'distinct:strict', Rule::in(['messaging', 'email', 'website'])],
        ], ['application_methods.required' => 'Choose at least one application method.'])['application_methods'];

        return [
            'apply_url' => in_array('website', $methods, true) ? self::websiteInput($request) : '',
            'application_email' => in_array('email', $methods, true)
                ? $request->validate(['application_email' => 'required|string|email:rfc|max:254'])['application_email'] : null,
            'application_messaging' => in_array('messaging', $methods, true),
        ];
    }

    public static function website(?string $url): ?string
    {
        if (! filled($url) || Validator::make(['url' => $url], ['url' => 'url:https|max:1024'])->fails()) {
            return null;
        }

        return parse_url($url, PHP_URL_USER) === null && parse_url($url, PHP_URL_PASS) === null ? $url : null;
    }

    public static function email(JobPosting $job, Business $business): ?string
    {
        $email = $job->application_email;
        if (! filled($email) || Validator::make(['email' => $email], ['email' => 'email:rfc|max:254'])->fails()) {
            return null;
        }

        return $business->members()->whereRaw('LOWER(users.email) = ?', [mb_strtolower($email)])->exists() ? null : $email;
    }

    public static function recipient(Business $business): ?int
    {
        $member = BusinessInquirySettings::recipient($business, true);
        if ($member === null || ! User::whereKey($member)->whereNotNull('email_verified_at')->exists()
            || AccountRestrictions::blocked($member)) {
            return null;
        }

        return $member;
    }

    public static function usable(JobPosting $job, Business $business): bool
    {
        return self::website($job->apply_url) !== null || self::email($job, $business) !== null
            || ($job->application_messaging === true && self::recipient($business) !== null);
    }

    public static function validate(JobPosting $job, Business $business): void
    {
        if ($job->application_email !== null && self::email($job, $business) === null) {
            throw ValidationException::withMessages(['application_email' => 'Enter a recruitment email address separate from a business member’s sign-in email.']);
        }
        if ($job->application_messaging === true && self::recipient($business) === null) {
            throw ValidationException::withMessages(['application_methods' => 'CanadaMB messaging requires an eligible business owner who accepts job inquiries.']);
        }
        if ($job->application_email === null && $job->application_messaging !== true && self::website($job->apply_url) === null) {
            throw ValidationException::withMessages(['application_methods' => 'Choose at least one application method.']);
        }
    }

    public static function sameDestination(Builder $query, JobPosting $job): Builder
    {
        $query->where('apply_url', $job->apply_url);
        if ($job->apply_url !== '') {
            return $query;
        }

        return $job->application_email === null
            ? $query->whereNull('application_email')
            : $query->whereRaw('LOWER(application_email) = ?', [mb_strtolower($job->application_email)]);
    }

    private static function websiteInput(Request $request): string
    {
        $input = $request->validate(['apply_url' => 'required|string|url:https|max:1024'])['apply_url'];
        if (self::website($input) === null) {
            throw ValidationException::withMessages(['apply_url' => 'Use a direct employer application URL without embedded credentials.']);
        }

        return $input;
    }
}
