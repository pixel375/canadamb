import csv
import hashlib
import json
import re
import sys
from http.client import HTTPException
from importlib.metadata import version as package_version
from collections import Counter
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import urlsplit
from urllib.request import urlopen

from overturemaps.cli import cli

RELEASE = "2026-12-16.0"
SOURCE = f"s3://overturemaps-us-west-2/release/{RELEASE}/theme=places/type=place/*.parquet"
ISSUE = "https://github.com/pixel375/canadamb/issues/36#issuecomment-8237060261"
ATTRIBUTION = "https://docs.overturemaps.org/attribution/#places"
NOTICE = "https://opensource.foursquare.com/places-notice-txt/"
DEFAULT_BOXES = {"brandon": (-100.08, 49.78, -99.82, 49.93), "virden": (-100.98, 49.81, -100.88, 49.89)}
SCOPE = json.loads(Path(sys.argv[1]).read_text()) if len(sys.argv) == 2 else {}
BOXES = SCOPE.get("bounds_lon_lat", DEFAULT_BOXES)
WINDOW_LOCALITIES = {window: SCOPE.get("window_localities", {}).get(window, window) for window in BOXES}
EXCLUDED_ID_FILE = SCOPE.get("excluded_ids_file")
EXCLUDED_IDS = set(Path(sys.argv[1]).with_name(EXCLUDED_ID_FILE).read_text().splitlines()) if EXCLUDED_ID_FILE else set()
PRIORITISE_WEBSITES = SCOPE.get("prioritise_business_websites", False)
MINIMUM_CONFIDENCE = SCOPE.get("minimum_confidence", .85)
ALLOW_MISSING_CONTACT = SCOPE.get("allow_missing_contact", False)
CANDIDATE_CAP = SCOPE.get("candidate_cap", 500)
SCAN_CAP = SCOPE.get("scan_cap", 8000)
FILE_PREFIX = SCOPE.get("file_prefix", "brandon-virden")
LOCALITY_SUFFIX = re.compile(r",\s*(?:" + "|".join(re.escape(city.replace("-", " ")) for city in sorted(set(WINDOW_LOCALITIES.values()))) + r")\b", re.I)
GROUPS = ("review_ready", "needs_verification")
CLOSED_STATUSES = {"permanently_closed", "temporarily_closed", "closed"}
CATEGORIES = {
    "shopping": "retail", "food_and_drink": "food", "services_and_business": "services",
    "services_and_businesses": "services", "lifestyle_services": "services",
    "health_care": "health", "sports_and_recreation": "arts", "arts_and_entertainment": "arts",
    "travel_and_transportation": "services", "lodging": "other",
}
LICENSES = dict.fromkeys(("meta", "microsoft", "pinmeto", "krick", "renderseo", "dac",
                         "brightquery", "birdeye", "uberall", "opentravel"), "CDLA-Permissive-2.0")
LICENSES.update({"alltheplaces": "CC0-1.0", "foursquare": "Apache-2.0"})
FIELDS = "external_key,name,category,location,address,website,business_key,phone,public_email,description,hours,logo,cover,image".split(",")
# Only addresses independently documented as commercial, and corroboration references
# only. All business fields in the import CSV still come from Overture.
PREMISES = {
    "brandon": [
        ("1570 18th Street", "", "https://shoppersmallbrandon.com/pages/shoppersmall-contact-us/"),
        ("1300 18th Street", "", "https://www.collierscanada.com/en-ca/properties/keystone-village-shopping-centre-for-lease/can-1300-18th-street-brandon-manitoba-canada/can2001055"),
        ("903 18th Street North", "walmart", ISSUE), ("1655 18th Street", "canadian tire", ISSUE),
        ("1020 18th Street", "home hardware", ISSUE), ("3409 Victoria Avenue", "sobeys", ISSUE),
        ("29C 10th Street", "chez angela", ISSUE),
    ],
    "virden": [
        ("298 6th Avenue South", "home", ISSUE), ("512 King Street East", "hi way", ISSUE),
        ("320 Frontage Road West", "jay", ISSUE), ("444 6th Avenue South", "central hotel", ISSUE),
        ("333 7th Avenue South", "super thrifty", "https://www.superthrifty.com/locations/virden-super-thrifty/"),
        ("250 Princess Street West", "co op", "https://www.virden.ca/p/grocery-stores"),
        ("310 King Street East", "virden drugs", "https://www.virden.ca/p/grocery-stores"),
        ("173 King Street East", "virden ford", "https://www.virden.ca/p/business-directory"),
        ("170 Nelson Street West", "eyecare", "https://www.virden.ca/p/business-directory"),
        ("322 7th Avenue South", "westland", "https://www.virden.ca/p/business-directory"),
        ("340 King Street East", "dollar store", "https://www.virden.ca/p/business-directory"),
        ("239 Nelson Street West", "chinese restaurant", "https://www.virden.ca/p/business-directory"),
        ("210 Frontage Road East", "watersports", "https://www.virden.ca/p/business-directory"),
        ("340 Frontage Road West", "a w", "https://www.virden.ca/p/business-directory"),
    ],
}

def clean(value):
    return " ".join((value or "").split())

def key(value):
    return " ".join(re.findall(r"[^\W_]+", value.casefold()))

def street(value):
    value = re.sub(r"^(?:(?:unit|suite|shop|store|#)\s*[\w-]+\s*[,–-]?\s+|\d{1,3}\s*[-–]\s*(?=\d{3,}\b))", "", value.casefold())
    value = re.sub(r"\b(\d+)(st|nd|rd|th)\b", r"\1", value)
    value = key(value)
    for long, short in {"street": "st", "avenue": "ave", "road": "rd", "north": "n",
                        "south": "s", "east": "e", "west": "w"}.items():
        value = re.sub(r"\b" + long + r"\b", short, value)
    return value

def public_website(values):
    for raw in values or []:
        try:
            parsed = urlsplit(raw)
            host = parsed.hostname or ""
            if parsed.scheme in {"https", "http"} and "." in host and not parsed.username and len(raw) <= 255 \
                    and not any(host == x or host.endswith("." + x) for x in ("facebook.com", "instagram.com", "linkedin.com", "x.com", "linktr.ee")):
                return raw
        except ValueError:
            continue
    return ""

def public_phone(values):
    for raw in values or []:
        digits = re.sub(r"\D", "", raw)
        if len(digits) == 11 and digits.startswith("1"):
            digits = digits[1:]
        if re.fullmatch(r"(?:204|431|584|800|833|844|855|866|877|888)\d{7}", digits):
            return f"{digits[:3]}-{digits[3:6]}-{digits[6:]}"
    return ""

def category(branches, primary, basic):
    labels = {primary, basic, *branches}
    if any(re.search(r"(government|military|school|daycare|church|religious|cemetery|parking|transit|public_park|landmark|mailbox|vending_machine|clubhouse|shopping_center|shopping_mall)", label or "") for label in labels):
        return ""
    if any(re.search(r"(farm_supply|agricultur)", label or "") for label in labels):
        return "agriculture"
    if any(re.search(r"(construction|plumbing|electrician|roofing|carpentry|contractor)", label or "") for label in labels):
        return "trades"
    if labels & {"gas_station", "car_dealer", "pharmacy", "drugstore"}:
        return "retail"
    return CATEGORIES.get(branches[0] if branches else "", "")

def residential(address, labels):
    if re.search(r"\b(apartment|apt\.?\s*[#\d]|(?:private|personal)\s+residence|residential(?:\s+address|\s+unit)|home[\s-]based)\b", address, re.I):
        return True
    return any(re.search(r"(^|_)(residen(?:ce|tial)|apartments?|condominium|housing|home_based)(_|$)", label or "")
               for label in labels)

def evidence(city, address, name, category_key):
    for premise, trade, reference in PREMISES.get(city, []):
        if street(address) == street(premise) and (trade in key(name) if trade else category_key in {"retail", "food", "services", "health", "arts"}):
            return reference
    return ""

def known_license(row):
    values = {}
    for src in row:
        raw = re.sub(r"[^a-z0-9]", "", (src.get("dataset") or "").lower())
        if raw == "overture":
            continue
        term = LICENSES.get(raw)
        if not term:
            return {}
        values[src["dataset"]] = term
    return values

def write_csv(path, keys, records):
    with path.open("w", encoding="utf-8", newline="") as fp:
        writer = csv.DictWriter(fp, fieldnames=keys, extrasaction="ignore", quoting=csv.QUOTE_ALL)
        writer.writeheader()
        writer.writerows(records)

def read_places():
    rows = []
    counts = {}
    with TemporaryDirectory(prefix="overture-review-") as directory:
        for city, bounds in BOXES.items():
            target = Path(directory) / f"{city}.geojsonseq"
            print(f"Downloading {city} Places for {RELEASE}", flush=True)
            # Keep the official client's release catalogue and index cached between boxes.
            cli.main(args=[
                "download", "--bbox=" + ",".join(map(str, bounds)), "--type=place",
                "--release", RELEASE, "-f", "geojsonseq", "-o", str(target),
            ], standalone_mode=False)
            if not target.exists():
                raise SystemExit(f"The official client did not create an extract for {city}.")
            start = len(rows)
            with target.open(encoding="utf-8") as fp:
                for line in fp:
                    record = line.lstrip("\x1e").strip()
                    if not record:
                        continue
                    if len(rows) >= SCAN_CAP:
                        raise SystemExit("Local scan exceeded its bounded row cap. No partial total was reported.")
                    feature = json.loads(record)
                    props = feature["properties"]
                    lon, lat = feature["geometry"]["coordinates"][:2]
                    names = props.get("names") or {}
                    taxonomy = props.get("taxonomy") or {}
                    rows.append((
                        feature.get("id") or props.get("id"), props.get("version"), names.get("primary"),
                        props.get("basic_category"), taxonomy.get("primary"), taxonomy.get("hierarchy"),
                        props.get("confidence"), props.get("operating_status"), props.get("addresses"),
                        props.get("websites"), props.get("phones"), json.dumps(props.get("sources") or []),
                        lon, lat, city,
                    ))
            counts[city] = len(rows) - start
    return rows, counts

rows, downloaded_counts = read_places()

stats = {city: Counter() for city in BOXES}
unmatched = 0
qualified = []
for oid, version, name, basic, primary, hierarchy, confidence, status, addresses, websites, phones, raw_sources, lon, lat, window in rows:
    addresses = addresses or []
    city = WINDOW_LOCALITIES[window]
    localities = {key(clean(a.get("locality"))).replace(" ", "-") for a in addresses} & set(WINDOW_LOCALITIES.values())
    if localities != {city}:
        unmatched += 1
        continue
    xmin, ymin, xmax, ymax = BOXES[window]
    if not (xmin <= lon <= xmax and ymin <= lat <= ymax):
        unmatched += 1
        continue
    counts = stats[window]
    counts["matched_locality"] += 1
    name = clean(name)
    website, phone = public_website(websites), public_phone(phones)
    counts["has_name"] += bool(name)
    counts["has_taxonomy"] += bool(primary)
    counts["has_website"] += bool(website)
    counts["has_phone"] += bool(phone)
    counts["has_operating_status"] += bool(status)
    counts["source_open"] += status == "open"
    counts["source_closed"] += status in CLOSED_STATUSES
    counts["confidence_085"] += confidence is not None and confidence >= .85
    canonical = {
        LOCALITY_SUFFIX.split(clean(a.get("freeform")), maxsplit=1)[0]
        for a in addresses
        if key(clean(a.get("locality"))).replace(" ", "-") == city and clean(a.get("country")).upper() == "CA"
        and (clean(a.get("region")).upper() in {"MB", "CA-MB", "MANITOBA"}
             or (not clean(a.get("region")) and re.fullmatch(r"R\d[A-Z] ?\d[A-Z]\d", clean(a.get("postcode")).upper())))
        and a.get("freeform")
    }
    counts["has_manitoba_street_address"] += len(canonical) == 1
    address = next(iter(canonical)) if len(canonical) == 1 else ""
    cat = category(hierarchy or [], primary, basic)
    proof = evidence(city, address, name, cat)
    sources = json.loads(raw_sources or "[]")
    rights = known_license(sources)
    if oid in EXCLUDED_IDS:
        reason = "previously_reviewed_source_id"
    elif status in CLOSED_STATUSES:
        reason = "explicitly_closed"
    elif confidence is None or confidence < MINIMUM_CONFIDENCE or confidence > 1:
        reason = "low_or_invalid_confidence"
    elif not oid or not name or not name.isprintable() or len(name) > 140 or not name[0].isalnum():
        reason = "missing_source_identity_or_name"
    elif residential(address, [primary, basic, *(hierarchy or [])]):
        reason = "known_or_explicit_residential"
    elif (not re.match(r"^\d+[a-z]?\s+.*[a-z]", street(address)) or len(address) > 255
          or not address.isprintable() or re.search(r"\b(p[.\s]*o[.\s]*box|rr\s*\d|rural\s+route)\b", address, re.I)):
        reason = "missing_invalid_or_conflicting_street_address"
    elif not cat:
        reason = "outside_directory_scope"
    elif not ALLOW_MISSING_CONTACT and not (website or phone):
        reason = "missing_business_contact"
    elif not rights:
        reason = "unresolved_source_terms"
    else:
        reported_open = status == "open"
        qualified.append({
            "external_key": oid, "name": name, "category": cat, "location": city, "address": address,
            "review_area": window, "website": website, "phone": phone, "operating_status": status or "", "confidence": confidence,
            "source_release": RELEASE, "source_version": version, "primary_taxonomy": primary, "basic_category": basic,
            "licenses_by_dataset": json.dumps(rights, ensure_ascii=False), "sources": raw_sources,
            "commercial_evidence_url": proof, "source_reference": ATTRIBUTION,
            "verification_status": "review_ready" if proof and reported_open else "needs_verification",
            "premises_verification": "corroborated" if proof else "needs_verification",
            "operations_verification": "overture_reports_open" if reported_open else "needs_verification",
        })
        continue
    counts["rejected_" + reason] += 1

pool = {city: [] for city in BOXES}
seen_ids, seen_titles, seen_phones = set(), set(), set()
for row in sorted(qualified, key=lambda r: (
    r["verification_status"] != "review_ready",
    not bool(r["website"]) if PRIORITISE_WEBSITES else False,
    -r["confidence"],
    not bool(r["website"] and r["phone"]),
    r["operations_verification"] != "overture_reports_open",
    r["external_key"],
)):
    city, address = row["location"], street(row["address"])
    window = row["review_area"]
    title = (city, address, key(row["name"]))
    phone = (city, address, row["phone"])
    if row["external_key"] in seen_ids or title in seen_titles or (row["phone"] and phone in seen_phones):
        stats[window]["rejected_duplicate"] += 1
        continue
    seen_ids.add(row["external_key"])
    seen_titles.add(title)
    if row["phone"]:
        seen_phones.add(phone)
    pool[window].append(row)

def interleave_localities(group):
    by_city = {city: [r for r in values if r["verification_status"] == group] for city, values in pool.items()}
    return [by_city[city][i] for i in range(max(map(len, by_city.values()), default=0))
            for city in BOXES if i < len(by_city[city])]

ready = interleave_localities("review_ready")
potential = interleave_localities("needs_verification")
selected = (ready + potential)[:CANDIDATE_CAP]
selected_groups = {group: [r for r in selected if r["verification_status"] == group] for group in GROUPS}
rejections = {
    city: {reason.removeprefix("rejected_"): count for reason, count in counts.items() if reason.startswith("rejected_")}
    for city, counts in stats.items()
}
assert len(rows) == unmatched + sum(len(pool[city]) + sum(rejections[city].values()) for city in BOXES)
assert len({r["external_key"] for r in selected}) == len(selected)

out = Path("overture-review")
out.mkdir()
verification_fields = ["review_area", "verification_status", "premises_verification", "operations_verification",
                       "operating_status", "confidence", "licenses_by_dataset", "commercial_evidence_url"]
files = {
    "review_ready": f"{FILE_PREFIX}-review-ready.csv",
    "needs_verification": f"{FILE_PREFIX}-needs-verification.csv",
}
write_csv(out / files["review_ready"], FIELDS, selected_groups["review_ready"])
write_csv(out / files["needs_verification"], FIELDS + verification_fields, selected_groups["needs_verification"])
write_csv(out / "provenance.csv", ["external_key", "name", "location", *verification_fields,
          "source_release", "source_version", "primary_taxonomy", "basic_category", "sources", "source_reference"], selected)

def group_counts(records):
    return {group: sum(r["verification_status"] == group for r in records) for group in GROUPS}

summary = {
    "release": RELEASE, "bounds_lon_lat": BOXES, "source": SOURCE,
    "official_client_version": package_version("overturemaps"),
    "minimum_existence_confidence": MINIMUM_CONFIDENCE,
    "allow_missing_contact_in_candidate_pool": ALLOW_MISSING_CONTACT,
    "places_in_bounds": len(rows), "places_by_bounding_box": downloaded_counts,
    "ambiguous_or_missing_target_locality": unmatched,
    "source_completeness": {city: {field: value for field, value in counts.items() if not field.startswith("rejected_")}
                            for city, counts in stats.items()},
    "rejections_by_locality_before_cap": rejections,
    "eligible_before_cap": len(ready) + len(potential),
    "eligible_by_locality_and_group_before_cap": {city: group_counts(values) for city, values in pool.items()},
    "eligible_contact_completeness": {city: {"website": sum(bool(r["website"]) for r in values),
        "phone": sum(bool(r["phone"]) for r in values), "both": sum(bool(r["website"] and r["phone"]) for r in values)}
        for city, values in pool.items()},
    "candidate_cap": CANDIDATE_CAP, "csv_rows": len(selected),
    "csv_rows_by_locality_and_group": {city: group_counts([r for r in selected if r["review_area"] == city]) for city in BOXES},
    "csv_rows_by_category": dict(Counter(r["category"] for r in selected)),
    "verification_needed_in_csv": {field: sum(r[field] == "needs_verification" for r in selected)
        for field in ("premises_verification", "operations_verification")},
    "licenses_in_csv": sorted({term for r in selected for term in json.loads(r["licenses_by_dataset"]).values()}),
    "csv_sha256": {file: hashlib.sha256((out / file).read_bytes()).hexdigest() for file in files.values()},
}
(out / "summary.json").write_text(json.dumps(summary, indent=2) + "\n")
print(json.dumps(summary, indent=2))
readme = f"""# Overture Maps Places review only

Overture Maps Foundation, overturemaps.org. Release {RELEASE}, accessed 2026-12-30 (Bogotá).
Source: {SOURCE}
Downloaded with the official Overture Maps Python client ({package_version('overturemaps')}).
Provider attribution and terms: {ATTRIBUTION}.
The review-ready CSV preserves the importer header. Each row has a corroborated commercial premise and is reported open in the Overture release. The separate verification CSV adds review fields and is unsuitable as direct importer input. Neither group has been approved for import.
This packet is a filtered, recategorized and deduplicated transformation for review. No non-Places Overture data was used.
The bounding boxes are search windows. A single Canadian address with a Manitoba region or Manitoba postal code and an exact matched locality is required.
This extraction uses a {MINIMUM_CONFIDENCE} existence-confidence cutoff and a plausible commercial category. Missing source phone and website are {"allowed for candidate review" if ALLOW_MISSING_CONTACT else "excluded"}. It excludes explicitly closed and residential records, conflicting or incomplete records, unresolved licenses and duplicate IDs or likely duplicate locations.
A missing operating status or missing commercial-premises corroboration sends a candidate to the verification CSV. These fields need independent review. The status from Overture does not establish operating hours or guarantee continued activity.
The two CSVs share a {CANDIDATE_CAP}-row cap. Review-ready records come first and the remaining candidates are ranked by confidence and contact completeness with candidates interleaved across localities.
Provenance is keyed by the exact Overture ID in external_key. Hours, descriptions, images, emails and branch grouping are intentionally blank.
Compare against current directory records and reconcile branches and provider-specific notices before approving a separate import.
See licence-documents.json for every applicable licence document and its source URL. Resolve any unavailable documents before a production import.
"""
(out / "README.md").write_text(readme, encoding="utf-8")
notices = {
    "Apache-2.0": {"Foursquare-NOTICE.html": NOTICE, "Apache-2.0.txt": "https://www.apache.org/licenses/LICENSE-2.0.txt"},
    "CDLA-Permissive-2.0": {"CDLA-Permissive-2.0.html": "https://cdla.dev/permissive-2-0/"},
    "CC0-1.0": {"CC0-1.0.html": "https://creativecommons.org/publicdomain/zero/1.0/legalcode"},
}
documents = []
for term in summary["licenses_in_csv"]:
    for filename, url in notices[term].items():
        document = {"licence": term, "filename": filename, "source_url": url}
        try:
            with urlopen(url, timeout=6) as resource:
                content = resource.read(500_001)
            if not content or len(content) > 500_000:
                raise OSError("Empty or oversized licence document")
        except (OSError, HTTPException) as error:
            document.update(status="unavailable", review_before_production_import=True, error=str(error))
            print(f"Licence document unavailable for review: {filename} ({error})", flush=True)
        else:
            (out / filename).write_bytes(content)
            document.update(status="downloaded", review_before_production_import=False)
        documents.append(document)

(out / "licence-documents.json").write_text(json.dumps({
    "attribution_url": ATTRIBUTION,
    "documents": documents,
}, indent=2) + "\n", encoding="utf-8")

