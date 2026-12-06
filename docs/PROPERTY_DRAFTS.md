# Private property drafts

Enable CANADAMB_PROPERTY_DRAFTS_ENABLED only in an environment authorized to collect private property information. The flag defaults to false. Verified members can create and manage their own sale or rental drafts. The shared location checks constrain Brandon submissions to Brandon. Drafts may contain structured price, room counts, floor area, acreage, year, rental details, an address, a legal land description, and a private photo gallery.

Submitting a draft allows network administrators to request changes or mark it reviewed. Every decision remains private. Property records and photos are outside public pages, public storage, and sitemaps. A change to Marketplace media storage has no effect on the private property disk.

Before enabling any public property advertising, review the intended publishing, verification, consent, and payment flows against current Manitoba law and record the applicable approvals. Paid property promotions and agent subscriptions have no implementation in this release. [Manitoba Real Estate Services Act](https://web2.gov.mb.ca/laws/statutes/ccsm/_pdf.php?cap=R21)


## Public Real Estate browse shell (November 2026)

`/real-estate` is a public, responsive taxonomy and filter page on enabled Marketplace portals. Visitors can explore sale and rental types and geographic browsing controls. Public detail and photo routes are implemented but **fail closed** by default: `CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS=false` means no property records, private addresses, legal land descriptions, drafts, photos or owner data can be retrieved through them, even when a draft has been marked reviewed. Public records require an explicit `published` status (not available through any current owner/admin endpoint), the separate deployment flag, the complete proposed 000028 schema and a current, independently reviewed public snapshot. Approved image IDs, paths and exact bytes must match their SHA-256 digests. See [publication gate](PROPERTY_PUBLICATION_GATE.md).

The private workflows support version-bound edits, submissions and independent reviews, retained-photo ordering and removal, and withdrawal to draft without losing photos. Reviewers cannot inspect or approve their own property drafts. The public publication gate remains unchanged. No publication action, paid promotions, public seller contact, syndication, or listing importer has been enabled. The public browse shell is not a claim that the advertisement channel has launched.

Before implementing any publishing action or turning on the flag, obtain documented regulatory/legal assessment for Manitoba's Real Estate Services Act, appropriate owner/authorized-agent written advertising consent, brokerage registration/identity verification and mandatory ad disclosures, compliance moderation, address/privacy policy, expiry/takedown mechanisms, and secure media review. No unreviewed draft should be promoted by changing its status manually.

Relevant law: https://web2.gov.mb.ca/laws/statutes/ccsm/r021.php?lang=en (notably sections 35-37).


## Private authorization and review checkpoints (audit-backed release)

When the property draft feature is enabled, an authenticated owner or authorized representative must declare their capacity and confirm the property owner's authority before submitting a private draft for review. The system saves a timestamped `property-draft.authority-declared` event in the existing append-only `audit_logs` table with the submitter account, property ID, declaration version, capacity and stable content fingerprint. The latest lifecycle event must be the matching declaration; review tokens include the latest event ID to distinguish identical content resubmitted in the same second. This is a **self-declaration, not verification of written advertising consent**.

A reviewer must check the four explicit authority, seller-role, property-detail and media/privacy questions to record `property-draft.review`. The existing private `reviewed` state does **not** mean published or regulator-approved. Reviewers can request corrections even after a private review. Editing a returned draft triggers `property-draft.revised`; archiving triggers `property-draft.withdrawn`, with the existing state transition ensuring the draft disappears from the owner's active draft list. All events remain private.

This phase intentionally uses the pre-existing audit table; **no production schema changes** and no deployment migration approval are needed. More detailed brokerage/registration fields, formal expiry dates and a verified publication lifecycle have been designed but are deferred until a separately approved production database migration. Their code history exists in commit `73ea4e9a29bcee6a3468db0d0c3cc7b5d1f4e69f` and must not be treated as deployed.

No admin or member endpoint can set a property's public `published` status; the independent `CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS` flag is disabled. This review workflow does not permit any real property advertisement.

[Manitoba Real Estate Services Act](https://web2.gov.mb.ca/laws/statutes/ccsm/r021.php?lang=en) · [MFSA real estate advertising guidance](https://themfsa.ca/wp-content/uploads/2025/10/Advertising-under-The-Real-Estate-Services-Act.pdf)

## Section G staged publication and discovery (2026-11-30)
The proposed 000028 tables separate approved public snapshots from draft fields and whitelist reviewed photo IDs, exact storage paths and approved image/thumbnail SHA-256 digests. The existing public flag also requires both tables, a separate published state, an independent approval reference, current non-revoked expiry, a selectable Manitoba location and brokerage/registration references for agent/brokerage snapshots. No write endpoint assigns public status or creates approval records. Public reads, gallery, recommendations and sitemap use the same gate. Synthetic test approvals are not real consent. Future approval/takedown/renewal endpoints must be separately reviewed and tested, including atomic creation/revocation and private media/retention handling. The separate 000029 proposal adds private portal-specific bookmarks and reusable searches; it depends on the public flag and has its own disabled flag. No email/push delivery or external contact is enabled.

## Owner-directed revision — 2026-12-05 Winnipeg

Mandatory manual review of every listing is superseded by default automatic publication after legal/authority/media/privacy checks, admin-selectable manual moderation. Agent profiles and business ownership claims always need independent verification. Existing read gate remains unchanged until a separately reviewed snapshot provenance/lifecycle and agent eligibility dependency are implemented. See PROFESSIONAL_PROFILES_PLAN.md. No public exposure or migration authorized.
