<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Support\OgContentImages;
use App\Support\OgFallbackImages;
use App\Support\OgImageRenderer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class OgImageController extends Controller
{
    public function __construct(
        private readonly OgContentImages $content,
        private readonly OgImageRenderer $renderer,
    ) {}

    public function content(Request $request, string $kind, int $id, string $version): BinaryFileResponse
    {
        return $this->image($request, $version, fn (Site $site) => $this->content->source($site, $kind, $id));
    }

    public function fallback(Request $request, string $section, string $version): BinaryFileResponse
    {
        return $this->image($request, $version, fn (Site $site) => OgFallbackImages::source($site, $section));
    }

    private function image(Request $request, string $version, Closure $select): BinaryFileResponse
    {
        $site = $request->attributes->get('site');
        $source = $select($site);
        abort_if($source === null, 404);
        $image = $this->renderer->render($source, $version);
        abort_if($image === null, 404);

        // Rendering a cache miss can outlast a moderation or replacement request.
        $current = $site->fresh(['domain', 'location']);
        abort_unless($current?->status === 'active' && $current->domain?->host === $request->getHost()
            && $select($current) === $source && hash_equals($version, $this->renderer->version($source) ?? ''), 404);

        return response()->file($image, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
