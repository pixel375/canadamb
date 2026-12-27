<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\NetworkSettings;
use App\Support\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TurnstileController extends Controller
{
    public function update(Request $request, NetworkSettings $settings, Turnstile $turnstile): RedirectResponse
    {
        Gate::authorize('manage-theme');

        try {
            $data = $request->validate([
                'configuration_version' => 'required|string|size:64',
                'turnstile_site_key' => 'nullable|string|max:128|regex:/\A[A-Za-z0-9_-]+\z/',
                'turnstile_enabled' => 'required|boolean',
                'turnstile_groups' => 'sometimes|array:'.implode(',', array_keys(Turnstile::GROUPS)),
                'turnstile_groups.*' => 'required|boolean',
            ]);
            $siteKey = $data['turnstile_site_key'] ?? '';
            $enabled = (bool) $data['turnstile_enabled'];
            $groups = array_fill_keys(array_keys(Turnstile::GROUPS), false);
            foreach ($data['turnstile_groups'] ?? [] as $group => $selected) {
                $groups[$group] = (bool) $selected;
            }

            $previous = $settings->published()['turnstile'] ?? [];
            $profile = $turnstile->credentialProfile($siteKey);
            $needsTests = ($previous['enabled'] ?? false) !== true || ($previous['profile'] ?? null) !== $profile
                || array_diff_key(array_filter($groups), array_filter($previous['groups'] ?? [])) !== [];
            if ($enabled && $needsTests && ($profile === null || in_array(false, $turnstile->verifiedHosts($siteKey), true))) {
                throw ValidationException::withMessages([
                    Turnstile::ERROR => 'Save the site key with verification turned off, then complete a verification test on both websites before enabling protection.',
                ]);
            }

            $settings->savePublished($request->user()->id, function (array $current) use ($siteKey, $enabled, $groups, $profile) {
                $current['turnstile'] = [
                    'site_key' => $siteKey,
                    'enabled' => $enabled,
                    'groups' => $groups,
                    'profile' => $enabled ? $profile : null,
                ];

                return $current;
            }, $data['configuration_version']);
        } catch (ValidationException $error) {
            throw $error->redirectTo('/admin/settings#turnstile');
        }

        return redirect('/admin/settings#turnstile')->with('status', 'Turnstile settings saved across the network.');
    }

    public function showTest(Request $request, Turnstile $turnstile): Response
    {
        Gate::authorize('manage-theme');
        $host = $turnstile->testHost($request);
        abort_if($host === null, 404);

        return response()->view('admin.turnstile-test', [
            'host' => $host,
            'configured' => $turnstile->credentialProfile($turnstile->siteKey()) !== null,
        ]);
    }

    public function test(Request $request, Turnstile $turnstile): RedirectResponse
    {
        Gate::authorize('manage-theme');
        $host = $turnstile->testHost($request);
        abort_if($host === null, 404);

        $token = Turnstile::takeToken($request);
        $destination = redirect(route('admin.turnstile.test.show', absolute: false));
        if (! $turnstile->verify($request, Turnstile::TEST_ACTION, $token) || ! $turnstile->recordHostTest($host)) {
            return $destination->withErrors([Turnstile::ERROR => 'Verification could not be confirmed for this website. Check the site key, hosting secret and Cloudflare hostname settings, then try again.']);
        }

        Audit::record('turnstile.host_verified', $request->user()->id, $request->attributes->get('site')->id, ['host' => $host]);

        return $destination->with('status', 'Verification confirmed for '.$host.'.');
    }
}
