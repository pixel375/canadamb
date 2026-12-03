<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PublicationCommunity
{
    public static function available(Request $request): bool
    {
        return ! $request->is('api/*') && $request->attributes->get('site')?->isNetwork()
            && $request->user()?->hasVerifiedEmail() && CommunitySuggestions::enabled();
    }

    public static function rules(Request $request, bool $required = false): array
    {
        if ($request->isMethod('POST') && $request->input('location_id') === 'other-rural' && self::available($request)) {
            return ['required', 'in:other-rural'];
        }

        return [$required ? 'required' : 'nullable', 'integer'];
    }

    public static function resolve(Request $request, mixed $value): ?int
    {
        if ($value !== 'other-rural') {
            return $value === null ? null : (int) $value;
        }
        abort_unless($request->isMethod('POST') && self::available($request), 403);

        return CustomCommunities::useName($request->user(), $request->input('custom_community'))->id;
    }
}
