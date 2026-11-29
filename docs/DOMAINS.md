# Domain routing

CanadaMB resolves the exact HTTP hostname against domains. CanadaMB.ca is provincial and owns /admin and the OAuth issuer. BrandonMB.ca is a local portal scoped to the Brandon location ID. Maintenance returns 503. Draft, disabled and unknown hosts return 404. Seeded Steinbach and Winnipeg entries are drafts. Virden can be configured from administration when needed.

Use an alias for Brandon on the CanadaMB Hostinger website. Keep the alias hostname intact through the hosting edge. Each apex needs trusted HTTPS. Full HTML caching at a CDN should stay off during launch verification. See [Hostinger deployment](DEPLOYMENT.md).

Local development uses two .localhost hostnames on one PHP process. The sample environment creates those hosts when seeding a fresh local database. Production seeding uses the actual apex hostnames.

## New portal checklist

Create a draft on CanadaMB Admin → Communities with the public name, Manitoba community, domain and description. Optional branding and module settings are collapsed by default. Existing location IDs and domain uniqueness are enforced; activation rechecks the community is still selectable. Preview before configuring the DNS alias and trusted HTTPS. Confirm DNS/TLS only after an external check, then activate to provision the local PKCE SSO client. Verify the exact hostname, local posting scope, mirrored approved content, disabled modules, canonical metadata, PWA identity and login/return flow. Do not create or activate Steinbach/Winnipeg/Virden production domains without owner approval. No DNS probing of arbitrary submitted domains or automatic hosting changes.
