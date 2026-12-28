# Turnstile on CanadaMB and BrandonMB

Turnstile starts off. The network owner can manage both portals from [Global settings](https://canadamb.ca/admin/settings#turnstile).

1. Create one Managed widget in Cloudflare. Add `canadamb.ca` and `brandonmb.ca` to its allowed hostnames. Keep the secret in the protected Hostinger environment as `CANADAMB_TURNSTILE_SECRET_KEY` and refresh the Laravel configuration cache. [Cloudflare hostname setup](https://developers.cloudflare.com/turnstile/additional-configuration/hostname-management/)
2. Enter the public site key in [Global settings](https://canadamb.ca/admin/settings#turnstile) and save with **Enable verification** unchecked.
3. Sign in as the owner on both portals. Complete the [CanadaMB test](https://canadamb.ca/admin/settings/turnstile/test) and the [BrandonMB test](https://brandonmb.ca/admin/settings/turnstile/test), then reload Global settings. Each proof is valid for 24 hours for that key pair.
4. Select the form groups, check **Enable verification** and save. Confirm that a protected form on each portal submits after a fresh challenge. The identity group covers registration, sign-in, requesting a password reset and setting a new password from the reset link. BrandonMB sign-in and recovery continue through CanadaMB.

To pause, clear **Enable verification** and save. If sign-in is unavailable, set `CANADAMB_TURNSTILE_FORCE_OFF=true` in protected hosting and refresh the Laravel configuration cache. The override pauses verification on both portals and temporarily pauses contact form delivery. The owner test pages remain available. To rotate the credentials, pause first, replace the secret and public key, test both sites, then re-enable verification and clear the hosting override.

Protected forms render the Cloudflare widget on load. If a visitor submits while a check is still running, the form waits for the result. Cloudflare refreshes expired challenges automatically.

GitHub Actions uses controlled browser callbacks, the visible Cloudflare dummy widget, synthetic Siteverify responses and an in-memory mail transport. The live owner tests use the real Cloudflare key pair. Cloudflare dummy validation omits the action and returns a placeholder hostname. [Cloudflare test keys](https://developers.cloudflare.com/turnstile/troubleshooting/testing/)

## Contact form delivery

Contact Us uses the portal support address, falling back to CanadaMB’s configured support inbox, with the visitor’s email in Reply-To. The application reuses the existing authenticated Hostinger profile at `smtp.hostinger.com:465` over SMTPS. [Hostinger SMTP settings](https://www.hostinger.com/support/1575756-how-to-get-email-account-configuration-details-for-hostinger-email/)

After the two Turnstile tests pass, enable the Contact form group. After approval for delivery, set `CANADAMB_CONTACT_FORM_MAIL_ENABLED=true` in the protected hosting environment and refresh Laravel's configuration cache. Delivery requires a valid challenge. Leave production delivery off until authorized to perform a controlled acceptance send to the configured support inbox. The direct support email is available while online delivery is off.
