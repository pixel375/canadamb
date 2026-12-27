# Security

Validate the request host against configured domains before session handling. Trust only explicitly configured proxy addresses and omit forwarded host from proxy headers. Keep CSRF validation on browser write routes and use exact same-origin requests. Laravel Blade escapes user-provided content. Marketplace photos are validated, decoded and re-encoded as WebP before storage. Public photo delivery checks listing visibility and geographic scope.

Use independent host-only sessions and Passport PKCE for cross-domain sign-in. Use HTTPS, database sessions, secure cookies and private key files on the host. Use Laravel's hashed password storage and Fortify rate limiting. Keep account credentials, claims and messages private. Review relevant auditing, retention and account controls before promoting the system to production.

Current launch gates include SMTP verification, abuse and privacy policy work, account lifecycle controls and plan-specific hosting verification. Optional backup and restore work is not a release prerequisite.

## Section M implementation review

Existing authorization and session controls remain unchanged. Regression coverage is organized across prelaunch host gates, verified account and role checks, CSRF browser writes, PKCE SSO, scoped ownership, private evidence access, uploads/re-encoding, staged schema and exact-release checks. Public prelaunch install metadata exemption now accepts GET/HEAD only and only successful metadata may be publicly cached; account/auth/policy responses use restrictive cache/referrer and indexing headers. The read-only candidate assessment reports booleans and aggregate counts, not secrets. CI composer/npm audits remain mandatory. This is source/automated regression review, not an independent penetration test or guarantee of no vulnerabilities. Real host transport, mail, permissions, secrets rotation, incident procedure and load capacity remain final acceptance. See LAUNCH_OPERATIONS.md.

QC: independent production-default-off public registration and indexing switches prevent accidentally opening both when removing the preview gate. Private release preflight rejects an enabled public switch; current authorized password-protected test signup setting is untouched. External audit checks anonymous registration, draft policy and sitemap denial and robots disallow-all. No production secret changes.

Independent closeout: member profiles remain browsable but explicitly noindex via HTTP and HTML, and filtered discovery receives HTTP noindex in addition to existing meta rules. Public unfiltered landing pages remain eligible only when indexing is approved. Tests cover both domains, profile omission from sitemap and unfiltered discovery. This is a targeted privacy/SEO decision, not a claim that noindex is access control or that all security acceptance is complete.

DEV-12: public JSON discovery API responses remain available to clients when authorized but explicitly use noindex, nofollow, private/no-store and no-referrer headers on both domains. Public HTML landing pages retain their existing independent indexing gate. No API authentication or access restrictions changed; these response directives are not authorization controls.

Authentication form validation excludes reset tokens and preview passwords from flashed old input, in addition to the existing password, weather credential and honeypot exclusions. The normal reset token route and OAuth continuation flow are unchanged. This is targeted session-data minimization, not a change to credential lifetime or mail delivery.

### General contact form

The Contact page retains its email link on both portals. Online delivery requires an active, verified Turnstile Contact action and the existing Hostinger SMTP configuration. The receiving address comes from the portal's configured contact email with the network address as a fallback.

The deployment default for `CANADAMB_CONTACT_FORM_MAIL_ENABLED` is false. After approving the receiving inbox and verifying Turnstile on both portals, the owner can enable the flag in the protected Hostinger environment, refresh Laravel's configuration cache, and test one authorized message per portal. Use a monitored inbox. The form validates a reply address, accepts plain text only, and uses that address as Reply-To while keeping the configured sender. It does not reply automatically or retain a database copy of the message. The visitor can recover non-secret input after a failed submission.
