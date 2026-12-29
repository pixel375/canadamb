<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PwaController;
use App\Models\Site;
use App\Support\Audit;
use App\Support\ListingPhotos;
use App\Support\NetworkSettings;
use App\Support\OgFallbackImages;
use App\Support\OgImageRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class OgImageController extends Controller
{
    public function __construct(private readonly OgImageRenderer $renderer) {}

    public function index(Request $request): RedirectResponse
    {
        Gate::authorize('manage-theme');

        return redirect()->route('admin.og-images.site', ['site' => $request->attributes->get('site')]);
    }

    public function edit(Site $site): View
    {
        $this->authorizeSite($site);
        $sites = Site::with('domain')->where('status', 'active')->whereHas('domain')
            ->orderByRaw("CASE WHEN code = 'network' THEN 0 ELSE 1 END")->orderBy('name')->get();
        $configured = [];
        foreach (array_keys(OgFallbackImages::SECTIONS) as $section) {
            $configured[$section] = OgFallbackImages::source($site, $section) !== null;
        }

        return view('admin.og-images', [
            'managed' => $site,
            'sites' => $sites,
            'sections' => OgFallbackImages::SECTIONS,
            'configured' => $configured,
        ]);
    }

    public function update(Request $request, Site $site, ListingPhotos $photos): RedirectResponse
    {
        $this->authorizeSite($site);
        $data = $request->validate([
            'section' => ['required', 'string', Rule::in(array_keys(OgFallbackImages::SECTIONS))],
            'operation' => 'required|in:save,remove',
            'slot_version' => 'required|string|size:64',
            'photo' => 'exclude_if:operation,remove|required|file|max:5120|mimes:jpg,jpeg,png,webp|image',
        ]);
        $section = $data['section'];
        $label = OgFallbackImages::SECTIONS[$section];
        $uploaded = [];
        try {
            if ($data['operation'] === 'save') {
                $uploaded = $photos->store([$data['photo']], OgFallbackImages::DIRECTORY, OgFallbackImages::DISK);
                $source = Storage::disk(OgFallbackImages::DISK)->path($uploaded[0]['image_path']);
                $version = $this->renderer->version($source);
                if ($version === null || $this->renderer->render($source, $version) === null) {
                    throw ValidationException::withMessages(['photo' => 'The sharing preview could not be generated. Choose another image or try again.']);
                }
            }

            $previous = DB::transaction(function () use ($request, $site, $data, $section, $uploaded) {
                $locked = Site::lockForUpdate()->findOrFail($site->id);
                abort_unless($locked->status === 'active', 404);
                if (! hash_equals(OgFallbackImages::slotVersion($locked, $section), $data['slot_version'])) {
                    throw ValidationException::withMessages(['slot_version' => 'This fallback changed. Review the current image before saving again.']);
                }

                $previous = OgFallbackImages::storedPath($locked, $section);
                $current = $uploaded[0]['image_path'] ?? null;
                if ($previous === $current) {
                    return null;
                }

                $overrides = $locked->overrides ?? [];
                $images = $overrides[OgFallbackImages::KEY] ?? [];
                $images = is_array($images) ? $images : [];
                if ($current === null) {
                    unset($images[$section]);
                } else {
                    $images[$section] = $current;
                }
                if ($images === []) {
                    unset($overrides[OgFallbackImages::KEY]);
                } else {
                    $overrides[OgFallbackImages::KEY] = $images;
                }
                $locked->update(['overrides' => $overrides]);
                Audit::record('site.og-image', $request->user()->id, $locked->id, [
                    'section' => $section,
                    'operation' => $data['operation'],
                ]);

                return $previous;
            }, attempts: 3);
        } catch (Throwable $exception) {
            $photos->delete($uploaded, OgFallbackImages::DISK, OgFallbackImages::DIRECTORY);

            throw $exception;
        }

        if ($previous !== null) {
            $photos->delete([['image_path' => $previous]], OgFallbackImages::DISK, OgFallbackImages::DIRECTORY);
        }

        return redirect()->route('admin.og-images.site', ['site' => $site])
            ->with('status', $label.($data['operation'] === 'remove' ? ' fallback removed.' : ' fallback saved.'));
    }

    public function preview(Site $site, string $section, NetworkSettings $settings, PwaController $pwa): Response
    {
        $this->authorizeSite($site);
        abort_unless(isset(OgFallbackImages::SECTIONS[$section]), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

        foreach ($section === 'main' ? ['main'] : [$section, 'main'] as $slot) {
            $source = OgFallbackImages::source($site, $slot);
            $version = $source === null ? null : $this->renderer->version($source);
            $preview = $version === null ? null : $this->renderer->render($source, $version);
            if ($preview !== null) {
                return response()->file($preview, $headers + ['Content-Type' => 'image/jpeg']);
            }
        }

        return $pwa->socialLogoForSite($site, $settings)->withHeaders($headers);
    }

    private function authorizeSite(Site $site): void
    {
        Gate::authorize('manage-theme');
        abort_unless($site->status === 'active' && $site->domain !== null, 404);
    }
}
