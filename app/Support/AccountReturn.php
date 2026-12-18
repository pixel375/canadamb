<?php

namespace App\Support;

use Illuminate\Http\Request;

final class AccountReturn
{
    // Only navigable pages; never authentication callbacks, downloads or action endpoints.
    public static function target(Request $request, mixed $value): ?string
    {
        $site = $request->attributes->get('site');
        if (! $site || ! is_string($value) || strlen($value) > 2048 || ! str_starts_with($value, '/')
            || preg_match('/[\x00-\x1f\x7f]/', rawurldecode($value))) {
            return null;
        }

        $target = NetworkUrl::pathOn($site, NetworkUrl::to($site, $value));
        if ($target === null) {
            return null;
        }
        $path = parse_url($target, PHP_URL_PATH);

        if (! is_string($path) || ! preg_match('~^(?:/|/(?:communities|business-updates)|/(?:marketplace|community|events)(?:/(?:new|[0-9]+))?|/(?:real-estate|jobs|news)(?:/[0-9]+)?|/businesses(?:/[a-zA-Z0-9-]+(?:/dispute)?)?|/users/[0-9]+|/account/(?:profile|settings|notifications|saved|saved-properties|saved-jobs|followed-discussions|agent-profile)|/account/(?:listings|discussions|replies|events)(?:/[0-9]+/(?:edit|duplicate|history))?|/account/properties(?:/new|/history|/[0-9]+(?:/edit|/duplicate)?)?|/account/messages(?:/[0-9]+|/member/[0-9]+/(?:member|official))?|/account/businesses(?:/new|/[0-9]+(?:/jobs(?:/[0-9]+/(?:edit|duplicate))?|/updates|/team|/verification|/changes|/media)?)?|/account/report/[a-z-]+/[0-9]+)$~D', $path)) {
            return null;
        }

        return $target;
    }

    public static function fromUrl(Request $request, mixed $url): ?string
    {
        $site = $request->attributes->get('site');

        return $site ? self::target($request, NetworkUrl::pathOn($site, $url)) : null;
    }

    public static function signIn(Request $request): string
    {
        $path = $request->attributes->get('site')->isNetwork() ? '/login' : '/auth/start';

        return $request->getRequestUri() === '/' ? $path : self::link($request, $path, 'return', $request->getRequestUri());
    }

    public static function terms(Request $request, mixed $target): string
    {
        return self::link($request, '/account/terms', 'continue', $target);
    }

    private static function link(Request $request, string $path, string $key, mixed $target): string
    {
        $target = self::target($request, $target);

        return $target === null ? $path : $path.'?'.http_build_query([$key => $target], '', '&', PHP_QUERY_RFC3986);
    }
}
