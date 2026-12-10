<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\NetworkBranding;
use App\Support\NetworkSettings;
use App\Support\Themes;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ThemeController extends Controller
{
    public function edit(NetworkSettings $settings)
    {
        $state = $settings->state();
        $theme = $settings->revision($state->draft_id ?? $state->published_id);
        $warnings = [];
        foreach ($theme['palette'] as $mode => $tokens) {
            foreach ([['text', 'page'], ['text', 'card'], ['muted', 'card'], ['link', 'page'], ['button_text', 'button']] as [$text, $surface]) {
                if (Themes::contrast($tokens[$text], $tokens[$surface]) < 4.5) {
                    $warnings[] = ucfirst($mode).' · '.Themes::TOKENS[$text].' on '.strtolower(Themes::TOKENS[$surface]).' has contrast below 4.5:1.';
                }
            }
        }

        return view('admin.theme', [
            'state' => $state, 'theme' => $theme, 'warnings' => $warnings,
            'tokens' => Themes::TOKENS, 'presets' => Themes::LABELS,
            'palettes' => array_map(Themes::preset(...), array_keys(Themes::LABELS)),
        ]);
    }

    public function draft(Request $request, NetworkSettings $settings)
    {
        $rules = ['configuration_version' => 'nullable|string|size:64', 'preset' => ['required', Rule::in(array_keys(Themes::LABELS))]];
        if ($request->input('preset') === 'custom') {
            foreach (['light', 'dark'] as $mode) {
                foreach (Themes::TOKENS as $token => $label) {
                    $rules["palette.$mode.$token"] = ['required', 'string', 'regex:/^#[a-fA-F0-9]{6}$/D'];
                }
            }
        }
        $data = $request->validate($rules);
        $palette = $data['palette'] ?? Themes::preset($data['preset']);
        $settings->saveDraft($request->user()->id, fn (array $current) => array_replace($current, [
            'preset' => $data['preset'], 'palette' => $palette,
        ]), $data['configuration_version'] ?? null);

        return redirect('/admin/theme')->with('status', 'Theme draft saved.');
    }

    public function branding(Request $request, NetworkSettings $settings)
    {
        $data = $request->validate([
            'configuration_version' => 'required|string|size:64',
            'branding_action' => 'required|in:upload,reset',
            'header_logo' => 'required_if:branding_action,upload|nullable|file|mimes:png|max:4096',
        ]);
        $hash = $data['branding_action'] === 'upload' ? NetworkBranding::storeHeader($request->file('header_logo')) : null;
        $settings->saveDraft($request->user()->id, function (array $current) use ($hash) {
            if ($hash === null) {
                unset($current['header_logo']);
            } else {
                $current['header_logo'] = $hash;
            }

            return $current;
        }, $data['configuration_version']);

        return redirect('/admin/theme')->with('status', 'Logo draft saved. Review and publish the configuration to apply it.');
    }

    public function brandingPreview(NetworkSettings $settings)
    {
        $state = $settings->state();
        $draft = $settings->revision($state->draft_id ?? $state->published_id);
        $bytes = NetworkBranding::readHeader($draft['header_logo'] ?? null);
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function iconBranding(Request $request, NetworkSettings $settings)
    {
        $data = $request->validate([
            'configuration_version' => 'required|string|size:64',
            'branding_action' => 'required|in:upload,reset',
            'icon_master' => 'required_if:branding_action,upload|nullable|file|mimes:png|max:4096',
            'icon_background' => ['required_if:branding_action,upload', 'nullable', 'string', 'regex:/^#[a-fA-F0-9]{6}$/D'],
        ]);
        $hash = $data['branding_action'] === 'upload' ? NetworkBranding::storeIcon($request->file('icon_master')) : null;
        $settings->saveDraft($request->user()->id, function (array $current) use ($hash, $data) {
            if ($hash === null) {
                unset($current['icon_master'], $current['icon_background']);
            } else {
                $current['icon_master'] = $hash;
                $current['icon_background'] = strtoupper($data['icon_background']);
            }

            return $current;
        }, $data['configuration_version']);

        return redirect('/admin/theme')->with('status', 'App icon draft saved. Review and publish the configuration to apply it.');
    }

    public function iconPreview(Request $request, NetworkSettings $settings)
    {
        $state = $settings->state();
        $draft = $settings->revision($state->draft_id ?? $state->published_id);
        $bytes = NetworkBranding::iconBytes($draft, 192, $request->query('maskable') === '1');
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function publish(Request $request, NetworkSettings $settings)
    {
        $data = $request->validate(['configuration_version' => 'nullable|string|size:64']);
        $settings->publish($request->user()->id, expected: $data['configuration_version'] ?? null);

        return redirect('/admin/theme')->with('status', 'Theme published across the network.');
    }

    public function rollback(Request $request, NetworkSettings $settings)
    {
        $data = $request->validate(['configuration_version' => 'nullable|string|size:64']);
        $settings->publish($request->user()->id, rollback: true, expected: $data['configuration_version'] ?? null);

        return redirect('/admin/theme')->with('status', 'Previous published configuration restored.');
    }
}
