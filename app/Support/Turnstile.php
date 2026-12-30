<?php

namespace App\Support;

use App\Models\Site;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;
use Throwable;

final class Turnstile
{
    public const FIELD = 'cf-turnstile-response';

    public const ERROR = 'turnstile';

    public const TEST_ACTION = 'owner-test';

    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const RETRY_MESSAGE = 'Verification could not be completed. Please submit again to retry.';

    public const UNAVAILABLE_MESSAGE = 'Verification is temporarily unavailable. Please try again later.';

    public const GROUPS = [
        'identity' => 'Sign-up, sign-in and password recovery',
        'listings' => 'Marketplace and real estate submissions',
        'business' => 'Business submissions, claims, updates and job postings',
        'community' => 'Discussions, replies and events',
        'contact' => 'Contact form',
        'reports' => 'Content and Marketplace reports',
    ];

    private const ACTIONS = [
        'register' => 'identity',
        'login' => 'identity',
        'forgot-password' => 'identity',
        'reset-password' => 'identity',
        'marketplace-create' => 'listings',
        'property-create' => 'listings',
        'property-submit' => 'listings',
        'business-create' => 'business',
        'business-claim' => 'business',
        'business-update' => 'business',
        'job-create' => 'business',
        'discussion-create' => 'community',
        'discussion-reply' => 'community',
        'event-create' => 'community',
        'contact' => 'contact',
        'content-report' => 'reports',
        'marketplace-report' => 'reports',
    ];

    public function __construct(private readonly NetworkSettings $settings) {}

    public function forcedOff(): bool
    {
        return filter_var(config('turnstile.force_off'), FILTER_VALIDATE_BOOLEAN);
    }

    public function active(string $action): bool
    {
        $group = self::ACTIONS[$action] ?? throw new LogicException('Unknown Turnstile action.');
        if ($this->forcedOff()) {
            return false;
        }
        $published = $this->settings->published()['turnstile'] ?? [];

        return ($published['enabled'] ?? false) === true && ($published['groups'][$group] ?? false) === true;
    }

    public function siteKey(): string
    {
        return $this->settings->published()['turnstile']['site_key'] ?? '';
    }

    private function secretKey(): ?string
    {
        $secret = config('turnstile.secret_key');

        return is_string($secret) && preg_match('/\A[A-Za-z0-9_-]{1,256}\z/', $secret) === 1 ? $secret : null;
    }

    public function credentialProfile(string $siteKey): ?string
    {
        $secret = $this->secretKey();
        if ($secret === null || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $siteKey) !== 1) {
            return null;
        }
        if (app()->isProduction() && (preg_match('/\A[123]x0{20}[A-Z]{2}\z/', $siteKey) || preg_match('/\A[123]x0{31}AA\z/', $secret))) {
            return null;
        }

        return hash_hmac('sha256', $siteKey."\0".$secret, (string) config('app.key'));
    }

    public function ready(): bool
    {
        $published = $this->settings->published()['turnstile'] ?? [];
        $profile = $this->credentialProfile($published['site_key'] ?? '');

        return $profile !== null && hash_equals($profile, (string) ($published['profile'] ?? ''));
    }

    public function testSites(): Collection
    {
        return ActivePortals::sites();
    }

    public function testHost(Request $request): ?string
    {
        $host = $this->trustedHost($request);

        return $host !== null && $request->attributes->get('site')->status === 'active' ? $host : null;
    }

    private function trustedHost(Request $request): ?string
    {
        $site = $request->attributes->get('site');
        if (! $site instanceof Site || ! $site->relationLoaded('domain')) {
            return null;
        }

        return $site->domain?->host === $request->getHost() ? $site->domain->host : null;
    }

    public static function takeToken(Request $request): mixed
    {
        $body = $request->isJson() ? $request->json() : $request->request;
        $token = $body->all()[self::FIELD] ?? null;
        $body->remove(self::FIELD);
        $request->query->remove(self::FIELD);

        return $token;
    }

    public function verify(Request $request, string $action, #[SensitiveParameter] mixed $token): bool
    {
        $ownerTest = $action === self::TEST_ACTION;
        $host = $ownerTest ? $this->testHost($request) : $this->trustedHost($request);
        if ($host === null || ! is_string($token) || $token === '' || strlen($token) > 2048
            || ! ($ownerTest ? $this->credentialProfile($this->siteKey()) !== null : $this->ready())) {
            return false;
        }

        try {
            $payload = [
                'secret' => $this->secretKey(),
                'response' => $token,
                'idempotency_key' => (string) Str::uuid(),
            ];
            // Siteverify can redeem a token before a connection fails. Reuse
            // the same key when retrying that verification once.
            $response = $this->requestVerification($payload);
            if ($response === null || $response->serverError() || in_array('internal-error', (array) $response->json('error-codes'), true)) {
                $response = $this->requestVerification($payload);
            }

            if ($response === null || ! $response->ok() || $response->json('success') !== true
                || $response->json('hostname') !== $host || $response->json('action') !== $action) {
                return false;
            }

            // Siteverify replay detection is eventually consistent. All portals
            // use the same atomic database cache entry across requests and workers.
            return Cache::store('database')->add('turnstile:redeemed:'.hash('sha256', $token), true, 300);
        } catch (Throwable) {
            // Transport and cache failures must stop enforcement without exposing request data.
            return false;
        }
    }

    private function requestVerification(#[SensitiveParameter] array $payload): ?Response
    {
        try {
            return Http::asForm()->acceptJson()->withoutRedirecting()
                ->connectTimeout(2)->timeout(4)->post(self::VERIFY_URL, $payload);
        } catch (ConnectionException) {
            return null;
        }
    }

    public function verifiedHosts(string $siteKey): array
    {
        $verified = $this->testSites()->mapWithKeys(fn (Site $site) => [$site->domain->host => false])->all();
        $profile = $this->credentialProfile($siteKey);
        if ($profile === null) {
            return $verified;
        }

        try {
            foreach (array_keys($verified) as $host) {
                $verified[$host] = Cache::store('database')->get($this->proofKey($host, $profile)) === true;
            }
        } catch (Throwable) {
            return array_fill_keys(array_keys($verified), false);
        }

        return $verified;
    }

    public function recordHostTest(string $host): bool
    {
        $profile = $this->credentialProfile($this->siteKey());
        if ($profile === null || ! $this->testSites()->contains(fn (Site $site) => $site->domain->host === $host)) {
            return false;
        }

        try {
            return Cache::store('database')->put($this->proofKey($host, $profile), true, now()->addDay());
        } catch (Throwable) {
            return false;
        }
    }

    private function proofKey(string $host, string $profile): string
    {
        return 'turnstile:host-verified:'.$host.':'.$profile;
    }
}
