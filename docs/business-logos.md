# Business directory logos

Use an exact mark that identifies the listed business or its verified branch operator. Accept the business or rights holder's own file, an official brand asset whose terms permit this directory use, or a file supplied with explicit permission. Record the source URL, rights evidence, date and any attribution or restrictions. For a franchise, verify the logo applies to the listed location. Logos identify a listing without suggesting sponsorship or verification of ownership. Exclude stock images, storefront photos, generic monograms supplied by vendors and social thumbnails.

One authorized network administrator can stage and approve a batch. Confirm the logo identity and the rights for each selected image before approval. Remove disputed or no-longer-authorized images through the existing Business media review page. Owners and managers can replace or remove imported logos in their media page. Owner-uploaded and previously removed logos are skipped by enrichment.

## Optional domain matching

```sh
php artisan businesses:match-logos --admin=12 --limit=100
php artisan businesses:match-logos --admin=12 --limit=100 --lookup
```

The first command lists up to 100 distinct promotional domain candidates and counts profiles with a usable domain. The second queries Logo.dev using the server-side `LOGO_DEV_SECRET_KEY`. It reports direct matches, misses and uncertain identities without storing or publishing an image. Shared domains need branch-level confirmation. The command sends only normalized public domains and stops paid requests if the provider fails or denies access.

Logo.dev lists the square-logo endpoint at USD $0.02 per request. A 100-domain pass is up to USD $2 in API credits. Its free Community plan includes USD $5 in monthly API credits and requires attribution for commercial use. The provider permits self-hosting files retrieved through its API and offers temporary asset URLs. Use its API retrieval process for files and keep signed URLs and keys out of the review manifest. Logo.dev does not grant rights to third-party marks. Each logo still requires a recorded basis for directory reuse. CanadaMB displays Logo.dev credit when a logo from that provider appears. [Pricing](https://www.logo.dev/pricing) · [Logo endpoint](https://www.logo.dev/docs/api-reference/logos/get-a-logo) · [Provider terms](https://www.logo.dev/legal/terms)

## Stage and approve

Place rights-documented JPEG, PNG or WebP files in a private directory. Use the existing business profile ID. Use `official` or `logo.dev` as the provider and a durable HTTPS source page for each mark.

```csv
business_id,filename,provider,source_url,rights_reference
123,shop-logo.png,official,https://shop.example.com/media,2026-12-30 business directory permission on file
```

```sh
php artisan businesses:stage-logos /private/logos.csv --media-directory=/private/logos --admin=12 --dry-run
php artisan businesses:stage-logos /private/logos.csv --media-directory=/private/logos --admin=12
```

Open the batch link printed by the staging command or follow **Review logo batch** from Business media review. Select the cleared logos and choose **Approve selected logos**. The workflow rechecks existing media, business availability and the selected image version before publication. Images pass through the existing private business media processing. Publication keeps the business and branch IDs, directory source records and logo provenance. Affected businesses display initials when a logo is unavailable.
