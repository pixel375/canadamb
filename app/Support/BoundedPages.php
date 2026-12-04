<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class BoundedPages
{
    // Match the existing public discovery bound before Laravel calculates an
    // offset. Validate only real paginator names, not arbitrary form fields.
    public static function validate(Request $request, string ...$names): void
    {
        foreach ($names ?: ['page'] as $name) {
            $value = $request->query($name);
            if ($value !== null && $value !== '' && (! is_string($value) || ! preg_match('/^[1-9][0-9]{0,6}$/D', $value))) {
                throw ValidationException::withMessages([$name => 'Choose a valid results page.']);
            }
        }
    }
}
