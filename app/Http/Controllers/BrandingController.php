<?php

namespace App\Http\Controllers;

use App\Support\NetworkBranding;
use App\Support\NetworkSettings;
use Illuminate\Http\Response;

class BrandingController extends Controller
{
    public function favicon(NetworkSettings $settings): Response
    {
        $bytes = NetworkBranding::iconBytes($settings->published(), 32);
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function header(NetworkSettings $settings): Response
    {
        $bytes = NetworkBranding::readHeader($settings->published()['header_logo'] ?? null);
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
