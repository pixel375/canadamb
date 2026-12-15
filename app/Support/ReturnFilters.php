<?php

namespace App\Support;

use Illuminate\Http\Request;

final class ReturnFilters
{
    public static function validated(Request $request, array $rules): array
    {
        $nested = ['return_filters' => 'nullable|array'];
        foreach ($rules as $key => $rule) {
            $nested['return_filters.'.$key] = $rule;
        }
        $data = $request->validate($nested);
        $allowed = array_intersect_key($data['return_filters'] ?? [], $rules);

        return array_filter($allowed, fn ($value) => $value !== null && $value !== '');
    }

    public static function url(string $path, array $filters): string
    {
        return $path.($filters ? '?'.http_build_query($filters, '', '&', PHP_QUERY_RFC3986) : '');
    }
}
