<?php

namespace App\Support;

use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        $name = CommunitySuggestions::name($request->input('custom_community'));
        $result = CommunitySuggestions::submit($request->user(), $name);
        if ($result['location_id'] === null) {
            throw ValidationException::withMessages(['custom_community' => 'Community requested. Your post has not been saved or published. Choose an existing community or return after approval.']);
        }
        $location = Location::selectable()->findOrFail($result['location_id']);
        if (CommunitySuggestions::key($location->name) !== CommunitySuggestions::key($name)) {
            throw ValidationException::withMessages(['custom_community' => 'This name was linked to '.$location->name.'. Select that community explicitly to continue.']);
        }

        return $location->id;
    }
}
