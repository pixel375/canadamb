import csv
import hashlib
import json
import re
import subprocess
import sys
from importlib.metadata import version as package_version
from collections import Counter
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import urlsplit
from urllib.request import urlopen

RELEASE = "2026-12-16.0"
SOURCE = f"s3://overturemaps-us-west-2/release/{RELEASE}/theme=places/type=place/*.parquet"
ISSUE = "https://github.com/pixel375/canadamb/issues/36#issuecomment-8237060261"
ATTRIBUTION = "https://docs.overturemaps.org/attribution/#places"
NOTICE = "https://opensource.foursquare.com/places-notice-txt/"
BOXES = {"brandon": (-100.08, 49.78, -99.82, 49.93), "virden": (-100.98, 49.81, -100.88, 49.89)}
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
    if any(re.search(r"(government|military|school|daycare|church|religious|cemetery|parking|transit|public_park|landmark|residen|home_based|mailbox|vending_machine|clubhouse|shopping_center|shopping_mall)", label or "") for label in labels):
        return ""
    if any(re.search(r"(farm_supply|agricultur)", label or "") for label in labels):
        return "agriculture"
    if any(re.search(r"(construction|plumbing|electrician|roofing|carpentry|contractor)", label or "") for label in labels):
        return "trades"
    if labels & {"gas_station", "car_dealer", "pharmacy", "drugstore"}:
        return "retail"
    return CATEGORIES.get(branches[0] if branches else "", "")

def evidence(city, address, name, category_key):
    if re.search(r"\b(p\s*o\s*box|rr\s*\d|rural\s*route|apartment|residence|home.based)\b", address, re.I):
        return ""
    for premise, trade, reference in PREMISES[city]:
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
    cli = Path(sys.executable).with_name("overturemaps")
    rows = []
    counts = {}
    with TemporaryDirectory(prefix="overture-review-") as directory:
        for city, bounds in BOXES.items():
            target = Path(directory) / f"{city}.geojsonseq"
            print(f"Downloading {city} Places for {RELEASE}", flush=True)
            result = subprocess.run(
                [str(cli), "download", "--bbox=" + ",".join(map(str, bounds)),
                 "--type=place", "--release", RELEASE, "-f", "geojsonseq", "-o", str(target)],
                timeout=130, check=True, capture_output=True, text=True,
            )
            if not target.exists():
                raise SystemExit(f"The official client did not create an extract for {city}: {result.stderr.strip()}")
            start = len(rows)
            with target.open(encoding="utf-8") as fp:
                for line in fp:
                    record = line.lstrip("\x1e").strip()
                    if not record:
                        continue
                    if len(rows) >= 8000:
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
                        lon, lat,
                    ))
            counts[city] = len(rows) - start
    return rows, counts

try:
    rows, downloaded_counts = read_places()
except subprocess.CalledProcessError as error:
    raise SystemExit(f"Overture Places download failed ({error.returncode}): {(error.stderr or error.stdout or '').strip()}") from error

stats = {city: Counter() for city in BOXES}
unmatched = 0
qualified = []
for oid, version, name, basic, primary, hierarchy, confidence, status, addresses, websites, phones, raw_sources, lon, lat in rows:
    addresses = addresses or []
    localities = {clean(a.get("locality")).lower() for a in addresses} & BOXES.keys()
    if len(localities) != 1:
        unmatched += 1
        continue
    city = next(iter(localities))
    xmin, ymin, xmax, ymax = BOXES[city]
    if not (xmin <= lon <= xmax and ymin <= lat <= ymax):
        unmatched += 1
        continue
    counts = stats[city]
    counts["matched_locality"] += 1
    name = clean(name)
    website, phone = public_website(websites), public_phone(phones)
    counts["has_name"] += bool(name)
    counts["has_taxonomy"] += bool(primary)
    counts["has_website"] += bool(website)
    counts["has_phone"] += bool(phone)
    counts["has_operating_status"] += bool(status)
    counts["source_open"] += status == "open"
    counts["source_closed"] += status in {"permanently_closed", "temporarily_closed"}
    counts["confidence_085"] += confidence is not None and confidence >= .85
    canonical = {
        re.split(r",\s*(?:Brandon|Virden)\b", clean(a.get("freeform")), maxsplit=1, flags=re.I)[0]
        for a in addresses
        if clean(a.get("locality")).lower() == city and clean(a.get("country")).upper() == "CA"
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
    if status in {"permanently_closed", "temporarily_closed"}:
        reason = "closed"
    elif status != "open":
        reason = "operating_status_unknown"
    elif confidence is None or confidence < .85:
        reason = "low_or_missing_confidence"
    elif not oid or not name or len(name) > 140 or not name[0].isalnum() or not re.match(r"^\d", address) or len(address) > 255 or not (website or phone):
        reason = "incomplete_or_conflicting"
    elif not cat:
        reason = "outside_directory_scope"
    elif not proof:
        reason = "commercial_premises_unconfirmed"
    elif not rights:
        reason = "unresolved_source_terms"
    else:
        qualified.append({
            "external_key": oid, "name": name, "category": cat, "location": city, "address": address,
            "website": website, "phone": phone, "operating_status": status, "confidence": confidence,
            "source_release": RELEASE, "source_version": version, "primary_taxonomy": primary, "basic_category": basic,
            "licenses_by_dataset": json.dumps(rights, ensure_ascii=False), "sources": raw_sources,
            "commercial_evidence_url": proof, "source_reference": ATTRIBUTION,
        })
        continue
    counts["held_" + reason] += 1

pool = {city: [] for city in BOXES}
seen_ids, seen_titles, seen_phones = set(), set(), set()
for row in sorted(qualified, key=lambda r: (-r["confidence"], not bool(r["website"] and r["phone"]), r["external_key"])):
    city, address = row["location"], street(row["address"])
    title = (city, address, key(row["name"]))
    phone = (city, address, row["phone"])
    if row["external_key"] in seen_ids or title in seen_titles or (row["phone"] and phone in seen_phones):
        stats[city]["held_duplicate"] += 1
        continue
    seen_ids.add(row["external_key"])
    seen_titles.add(title)
    if row["phone"]:
        seen_phones.add(phone)
    pool[city].append(row)

selected = [
    pool[city][idx] for idx in range(max(map(len, pool.values()), default=0))
    for city in BOXES if idx < len(pool[city])
][:100]
out = Path("overture-review")
out.mkdir()
write_csv(out / "brandon-virden-review-only.csv", FIELDS, selected)
write_csv(out / "provenance.csv", ["external_key", "name", "location", "operating_status", "confidence", "source_release",
          "source_version", "primary_taxonomy", "basic_category", "licenses_by_dataset", "sources",
          "commercial_evidence_url", "source_reference"], selected)
summary = {
    "release": RELEASE, "bounds_lon_lat": BOXES, "source": SOURCE,
    "official_client_version": package_version("overturemaps"),
    "places_in_bounds": len(rows), "places_by_bounding_box": downloaded_counts,
    "ambiguous_or_missing_target_locality": unmatched,
    "source_completeness_and_holds": {city: dict(stats[city]) for city in BOXES},
    "eligible_before_cap": {city: len(values) for city, values in pool.items()},
    "eligible_contact_completeness": {city: {"website": sum(bool(r["website"]) for r in values),
        "phone": sum(bool(r["phone"]) for r in values), "both": sum(bool(r["website"] and r["phone"]) for r in values)}
        for city, values in pool.items()},
    "csv_rows": len(selected), "csv_rows_by_location": dict(Counter(r["location"] for r in selected)),
    "csv_rows_by_category": dict(Counter(r["category"] for r in selected)),
    "licenses_in_csv": sorted({term for r in selected for term in json.loads(r["licenses_by_dataset"]).values()}),
    "csv_sha256": hashlib.sha256((out / "brandon-virden-review-only.csv").read_bytes()).hexdigest(),
}
(out / "summary.json").write_text(json.dumps(summary, indent=2) + "\n")
print(json.dumps(summary, indent=2))
readme = f"""# Overture Maps Places review only

Overture Maps Foundation, overturemaps.org. Release {RELEASE}, accessed 2026-12-30 (Bogotá).
Source: {SOURCE}
Downloaded with the official Overture Maps Python client ({package_version('overturemaps')}).
Provider attribution and terms: {ATTRIBUTION}.
Premises references support commercial-address screening only. The Overture status and confidence are source claims.
This packet is a filtered, recategorized and deduplicated transformation for review. No non-Places Overture data was used.
The two bounding boxes are search windows. A single Canadian address with a Manitoba region or Manitoba postal code and an exact matched locality is required.
The commercial filter uses reviewed storefront addresses and identifiable venues in documented commercial premises. Unconfirmed venues are held without exposing their raw addresses.
Provenance is keyed by the exact Overture ID in external_key. Hours, descriptions, images, emails and branch grouping are intentionally blank.
Compare against current directory records and reconcile branches and provider-specific notices before approving a separate import.
"""
(out / "README.md").write_text(readme, encoding="utf-8")
notices = {
    "Apache-2.0": {"Foursquare-NOTICE.html": NOTICE, "Apache-2.0.txt": "https://www.apache.org/licenses/LICENSE-2.0.txt"},
    "CDLA-Permissive-2.0": {"CDLA-Permissive-2.0.html": "https://cdla.dev/permissive-2-0/"},
    "CC0-1.0": {"CC0-1.0.html": "https://creativecommons.org/publicdomain/zero/1.0/legalcode"},
}
for term in summary["licenses_in_csv"]:
    for filename, url in notices[term].items():
        with urlopen(url, timeout=15) as resource:
            (out / filename).write_bytes(resource.read(500_000))
