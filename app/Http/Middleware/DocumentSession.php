<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Cache\Factory;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;

class DocumentSession extends StartSession
{
    public function __construct(SessionManager $manager, Factory $cache)
    {
        parent::__construct($manager, fn () => $cache);
    }

    protected function storeCurrentUrl(Request $request, $session)
    {
        $destination = $request->header('Sec-Fetch-Dest');
        $mode = $request->header('Sec-Fetch-Mode');
        if ($request->expectsJson() || ($destination !== null && ! in_array($destination, ['document', 'iframe'], true))
            || ($mode !== null && $mode !== 'navigate')
            // Resource requests may omit Fetch Metadata (older clients and direct downloads).
            // Never let a credential-bearing OAuth callback or a media response replace navigation history.
            || $request->is('auth/callback', 'sw.js', 'app.webmanifest', 'pwa/icon/*', 'robots.txt', 'sitemap.xml', 'local-weather/*',
                'branding/header.png', 'branding/favicon.png', 'users/*/avatar', 'admin/theme/branding/*.png',
                'account/activity-counts', 'marketplace/*/photo/*', 'marketplace/*/thumbnail/*', 'real-estate/*/photo/*',
                'businesses/*/media/*', 'account/messages/*/attachments/*', 'account/messages/*/documents/*',
                'account/properties/*/media/*', 'admin/properties/*/media/*', 'account/businesses/*/media/*',
                'admin/business-media/*', 'account/businesses/*/advertising/export')) {
            return;
        }
        parent::storeCurrentUrl($request, $session);
    }
}
