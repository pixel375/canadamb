# Business directory reconciliation

The guarded v0.9.381 run matched all 399 approved source identifiers in production. The original batches contained 288 Brandon and Virden businesses and 111 businesses across six additional communities. Both CSVs were verified against the approved digests. The importer rehearsal found zero missing rows. The run published 398 existing pending profiles as active and unclaimed. One Virden profile was already active and was left untouched by the eligibility guard.

| Community | Matched approved rows | Published |
| --- | ---: | ---: |
| Brandon | 219 | 219 |
| Virden | 69 | 68 |
| Morden | 21 | 21 |
| Portage la Prairie | 21 | 21 |
| Selkirk | 25 | 25 |
| Steinbach | 12 | 12 |
| Winkler | 20 | 20 |
| Winnipeg | 12 | 12 |
| **Total** | **399** | **398** |

Publication preserved branch data, source attribution and unrelated profiles. The run verified that the published profiles were active and had no memberships or claims. Guest requests to both domains returned HTTP 403 before and after the run. [Guarded production receipt](https://github.com/pixel375/canadamb/actions/runs/53092042469/job/164405559163) · [Durable summary](production-receipt.json)

## Follow-up batch

The 29 follow-up rows were rehearsed against the actual production directory. The importer simulated 21 inserts and held eight for duplicate review. It retained zero rows. The [21-row CSV](follow-up-21-for-approval.csv) is ready for owner review with SHA-256 `6237ad175689bc0d79ffd41048dec6437e2d23e322cd05897c1161b3abd0cc89`. The six-community [review ledger](../overture-six-communities/review-ledger.csv) preserves the source evidence and 198 unresolved leads.

The [eight duplicate decisions](duplicate-review.csv) preserve seven distinct Liquor Mart storefronts for common-operator branch review. Manitoba Liquor & Lotteries identifies itself as the operator of Liquor Mart and Liquor Mart Express stores. The Portage West candidate has a different official street address from the East store. Hills Clinic Pharmacy is a separate business at Unit 103 of the Portage Clinic building. Its published phone differs from the clinic’s. Keep it separate and retain the address hold until an authorized administrator reviews the individual record. Source keys, branch proposals and evidence are in the ledger. [Manitoba Liquor & Lotteries](https://www.mbll.ca/content/about-us) · [Portage Clinic](https://portageclinic.com/about-us/) · [Pharmacy address and phone](https://www.pocketpills.com/pharmacy-near-me/portage-la-prairie/hills-clinic-pharmacy)

The owner approved the 21 follow-up rows in the next pass. See the [79-business import receipt](import-79.md) for the completed production publication.
