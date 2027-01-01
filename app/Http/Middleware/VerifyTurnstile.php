<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ContactController;
use App\Models\CommunityReply;
use App\Models\Site;
use App\Support\BrowseReturn;
use App\Support\Community;
use App\Support\LocationScope;
use App\Support\NetworkUrl;
use App\Support\ReplyLinks;
use App\Support\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class VerifyTurnstile
{
    public function __construct(private readonly Turnstile $turnstile) {}

    public function handle(Request $request, Closure $next, string $action): Response
    {
        $token = Turnstile::takeToken($request);
        if (! $this->turnstile->active($action) || $this->turnstile->verify($request, $action, $token)) {
            return $next($request);
        }

        $message = $this->turnstile->ready() ? Turnstile::RETRY_MESSAGE : Turnstile::UNAVAILABLE_MESSAGE;

        if ($action === 'contact' && ! $request->expectsJson()) {
            return ContactController::recover($request, [Turnstile::ERROR => $message]);
        }

        throw ValidationException::withMessages([Turnstile::ERROR => $message])->redirectTo($this->returnPath($request, $action));
    }

    private function returnPath(Request $request, string $action): string
    {
        $parameter = fn (string $key): string => rawurlencode((string) $request->route()?->originalParameter($key));
        $business = '/account/businesses/'.$parameter('business');
        $property = $parameter('property');
        $site = $request->attributes->get('site');

        if ($action === 'reset-password') {
            $token = $request->input('token');
            if (! is_string($token) || ! ctype_alnum($token) || strlen($token) > 255) {
                return '/forgot-password';
            }

            $email = $request->input('email');
            $query = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
                ? '?'.http_build_query(['email' => $email], '', '&', PHP_QUERY_RFC3986) : '';

            return '/reset-password/'.$token.$query;
        }
        $fallback = match ($action) {
            'register', 'login', 'forgot-password' => '/'.$action,
            'marketplace-create' => '/marketplace/new',
            'marketplace-report' => '/marketplace/'.$parameter('listing'),
            'property-create' => '/account/properties/new',
            'property-submit' => $property === '' ? '/account/properties' : '/account/properties/'.$property,
            'business-create' => '/account/businesses/new',
            'business-claim' => '/businesses/'.$parameter('slug'),
            'business-update' => $business.'/updates',
            'job-create' => $business.'/jobs',
            'discussion-create' => '/community/new',
            'discussion-reply' => $this->replyPath($request, $parameter('thread')),
            'event-create' => $site instanceof Site && app(Community::class)->enabled($site, 'community')
                ? '/community/new?type=event' : '/events/new',
            'content-report' => '/account/report/'.$parameter('type').'/'.$parameter('target'),
            'contact' => '/contact#send-message',
        };

        if (! $site instanceof Site || in_array($action, ['contact', 'discussion-reply'], true)) {
            return $fallback;
        }
        $candidate = $request->headers->get('referer') ?? $request->session()->previousUrl();
        $previous = NetworkUrl::pathOn($site, $candidate);
        $path = parse_url($previous ?? '', PHP_URL_PATH);
        if ($action === 'event-create' && $path === '/community/new') {
            parse_str(parse_url($previous, PHP_URL_QUERY) ?? '', $query);

            return ($query['type'] ?? null) === 'event' ? $previous : $fallback;
        }
        if ($action === 'discussion-create' && $path === '/community/new') {
            parse_str(parse_url($previous, PHP_URL_QUERY) ?? '', $query);

            return ($query['type'] ?? null) === 'event' ? $fallback : $previous;
        }
        $allowed = $path === $fallback || match ($action) {
            'property-create' => preg_match('~\A/account/properties/[0-9]+/duplicate\z~', $path ?: '') === 1,
            'property-submit' => $property !== '' && $path === $fallback.'/edit',
            'job-create' => preg_match('~\A'.$business.'/jobs/[0-9]+/duplicate\z~', $path ?: '') === 1,
            'business-update' => $path === $business,
            'business-claim' => $path === $fallback.'/claim-locations',
            default => false,
        };

        return $allowed ? $previous : $fallback;
    }

    private function replyPath(Request $request, string $thread): string
    {
        $page = filter_var($request->input('reply_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 100000]]);
        $parent = filter_var($request->input('parent_reply_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $params = $page === false ? [] : ['page' => $page];
        if ($parent !== false && ReplyLinks::enabled()
            && CommunityReply::whereKey($parent)->where('thread_id', $thread)->where('status', 'approved')->exists()) {
            $params['reply_to'] = $parent;
        }

        return LocationScope::detailUrl('/community/'.$thread, $params + BrowseReturn::read($request, 'from_discussions'), '#reply-composer');
    }
}
