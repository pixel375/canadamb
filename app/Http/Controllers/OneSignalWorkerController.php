<?php

namespace App\Http\Controllers;

use App\Support\OneSignalIdentity;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class OneSignalWorkerController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(OneSignalIdentity::appId($request->getHost()), 404);
        $file = resource_path('onesignal/OneSignalSDKWorker.js');
        abort_unless(is_readable($file), 503);

        return response(file_get_contents($file), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
            'Service-Worker-Allowed' => OneSignalIdentity::SCOPE,
        ]);
    }
}
