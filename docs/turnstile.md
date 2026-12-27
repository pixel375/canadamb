# Turnstile on CanadaMB and BrandonMB

Turnstile starts off. The network owner sets the public key, master switch and protected form groups in **Global settings**. Changes publish immediately across both websites. Existing access, validation, moderation and rate limits still apply.

## Prepare and test

1. In the owner's Cloudflare account, create a Managed Turnstile widget for the exact hostnames canadamb.ca and brandonmb.ca.
2. Set CANADAMB_TURNSTILE_SECRET_KEY in the protected Hostinger Laravel environment. Refresh the deployment's Laravel configuration cache after changing an environment value.
3. In Global settings, enter the widget's public site key and save with **Enable verification** unchecked.
4. Use the owner-only test links in the settings panel. Sign in as the network owner on both websites, submit both tests, then reload Global settings. Each result is valid for 24 hours for that key pair.
5. Select the groups to protect, check **Enable verification** and save. Visit a protected form on each host and verify that it submits with a fresh challenge. Contact also requires its independent mail settings and send limits.

The real owner tests require the trusted hostname and assigned action in the Siteverify response. Cloudflare dummy keys return a placeholder hostname and omit the action. Automated tests use official dummy keys with fake Siteverify responses. [Cloudflare test keys](https://developers.cloudflare.com/turnstile/troubleshooting/testing/)

## Pause protection or rotate credentials

Use the master switch in Global settings for a network-wide pause. If administration is unavailable, set CANADAMB_TURNSTILE_FORCE_OFF=true in the protected hosting environment and refresh the Laravel configuration cache. The hosting override pauses enforcement on both sites, including the send form for contact. Owner test pages remain available to verify credentials during the pause.

For rotation, pause enforcement, install the replacement secret in the protected environment, and save the public site key with verification off. Complete both owner tests with the replacement pair before re-enabling the selected groups. Remove any hosting override and refresh the Laravel configuration cache when the sites are ready to enforce.
