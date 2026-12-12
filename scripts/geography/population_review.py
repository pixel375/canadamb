"""Count review candidates by census geography, not publishable settlements."""
import csv
import hashlib
import io
import json
import re
import sys
import unicodedata
from collections import Counter
from pathlib import Path
from zipfile import ZipFile

TABLE_PATTERNS = {
    "98100011": r"2021S051146[0-9]{4}",
    "98100012": r"2021A000646[0-9]{4}",
    "98100002": r"2021A000546[0-9]{5}",
}
POPULATION_TABLES = ("98100011", "98100012")
SETTLEMENT_CSD_TYPES = {"CY", "T", "VL"}
# SGC 2021 subdivision 4621064 lists Flin Flon as a place name. This
# review-only evidence pairs two official boundaries, not application IDs.
CSD_NAME_VARIANT_EVIDENCE = {"2021A00054621064": "2021S0511460282"}
POP_TOTAL = re.compile(r"2021S0510[0-9]{4}")
POP_PART = re.compile(r"2021S0511[0-9]{6}")
POPULATION = "Population and dwelling counts (7): Population, 2021 [1]"
THRESHOLD = 2000


def population_rows(source, table):
    with ZipFile(source) as archive:
        members = [part for part in archive.infolist() if part.filename == f"{table}.csv"]
        if len(members) != 1 or not 0 < members[0].file_size <= 8_000_000:
            raise ValueError("Missing, duplicate or oversized census CSV")
        with archive.open(members[0]) as raw, io.TextIOWrapper(raw, encoding="utf-8-sig", newline="") as text:
            rows = csv.reader(text, strict=True)
            header = next(rows, [])
            population_label = POPULATION
            if table == "98100002":
                # The population/dwelling dimension is a different size from
                # the two other tables. Require a single exact 2021 measure.
                labels = [field for field in header if re.fullmatch(
                    r"(?:Population and dwelling counts \([0-9]+\): )?Population, 2021(?: \[[0-9]+\])?", field
                )]
                if len(labels) != 1:
                    hints = [field[:100] for field in header if "population" in field.casefold()][:4]
                    raise ValueError(f"Unexpected subdivision population column; measure hints {hints!r}")
                population_label = labels[0]
            required = ("REF_DATE", "DGUID", population_label)
            if any(header.count(field) != 1 for field in required):
                raise ValueError("Unexpected Statistics Canada census CSV header")
            year, key, population = (header.index(field) for field in required)
            if header[population + 1 : population + 2] != ["Symbols"]:
                raise ValueError("Expected population status column after population")
            def data_records():
                if table != "98100002":
                    yield from rows
                    return
                # The national CSD archive contains malformed quoting in some
                # geography records. Only skip it when the raw record and parsed
                # DGUID agree unambiguously that the row is an out-of-province CSD.
                for line_number, raw_line in enumerate(text, rows.line_num + 1):
                    try:
                        yield next(csv.reader([raw_line], strict=True))
                    except csv.Error as exc:
                        recovered = next(csv.reader([raw_line]))
                        ids_in_line = re.findall(r'(?:^|,)"?(2021A0005[0-9]{7})"?(?=,|$)', raw_line.rstrip())
                        if (
                            len(recovered) != len(header) or recovered[year].strip() != "2021"
                            or ids_in_line != [recovered[key]] or recovered[key].startswith("2021A000546")
                        ):
                            raise ValueError(f"Cannot verify malformed subdivision row {line_number}") from exc

            counts = {}
            for row in data_records():
                if not row or not any(row):
                    continue
                if row[year].strip() != "2021":
                    if len(row) < len(header):
                        if row[0].strip().strip(":").casefold() in {
                            "symbols", "notes", "footnotes", "end of table",
                        }:
                            break  # Free-form archive footer is not census data.
                        continue
                    raise ValueError("Unexpected census year")
                if len(row) != len(header):
                    raise ValueError("Unexpected census row width")
                ident = row[key].strip()
                if not ident.startswith("2021") or ident in counts:
                    raise ValueError("Duplicate census geography or invalid identifier")
                counts[ident] = (row[population].strip(), row[population + 1].strip())
    return counts


def boundary_ids(table, boundary):
    pattern = TABLE_PATTERNS[table]
    if not isinstance(boundary, dict) or boundary.get("exceededTransferLimit"):
        raise ValueError("Invalid or truncated Manitoba boundary response")
    features = boundary.get("features")
    if not isinstance(features, list) or not 0 < len(features) <= 2000:
        raise ValueError("No bounded Manitoba boundary result")
    ids = set()
    for feature in features:
        fields = feature.get("attributes", {})
        ident = fields.get("DGUID")
        if (
            fields.get("PRUID") != "46" or not isinstance(ident, str)
            or not re.fullmatch(pattern, ident) or ident in ids
        ):
            raise ValueError("Invalid or duplicate Manitoba boundary geography")
        ids.add(ident)
    return ids


def joined_counts(source, table, boundary):
    ids = boundary_ids(table, boundary)
    counts = population_rows(source, table)
    province_part_codes = {ident[-4:] for ident in counts if POP_PART.fullmatch(ident)}
    for ident in sorted(ids):
        record = counts.get(ident)
        used_manitoba_part = table == "98100011" and record is not None
        if table == "98100011" and record is None and ident[-4:] not in province_part_codes:
            whole = f"2021S0510{ident[-4:]}"
            if POP_TOTAL.fullmatch(whole):
                record = counts.get(whole)
        yield ident, record, used_manitoba_part


def known_count(record):
    number, status = record
    if status in {"", "r", "p"} and re.fullmatch(r"[0-9]{1,9}", number):
        return int(number)
    return None


def review_table(source, table, boundary):
    result = dict(
        boundaries=0, eligible=0, below_threshold=0,
        incomplete_or_unknown=0, missing_count_row=0, used_manitoba_part=0,
    )
    for _, record, used_manitoba_part in joined_counts(source, table, boundary):
        result["boundaries"] += 1
        result["used_manitoba_part"] += int(used_manitoba_part)
        if record is None:
            result["missing_count_row"] += 1
            continue
        count = known_count(record)
        if count is None:
            result["incomplete_or_unknown"] += 1
        elif count >= THRESHOLD:
            result["eligible"] += 1
        else:
            result["below_threshold"] += 1
    return result


def eligible_boundary_names(source, table, boundary):
    field = {"98100011": "PCNAME", "98100012": "DPLNAME"}[table]
    matches = []
    for ident, record, _ in joined_counts(source, table, boundary):
        count = known_count(record) if record is not None else None
        if count is not None and count >= THRESHOLD:
            matches.append(ident)
    names = {item["attributes"]["DGUID"]: item["attributes"].get(field)
             for item in boundary["features"]}
    for ident in matches:
        name = names[ident]
        if (not isinstance(name, str) or not name.strip() or len(name) > 100
                or any(unicodedata.category(char).startswith("C") for char in name)):
            raise ValueError("Invalid eligible boundary name")
    return [(ident, names[ident]) for ident in matches]


def name_key(name):
    return unicodedata.normalize("NFC", name.strip().casefold())


def starter_locations(source):
    # Parse the seed's declarative triples only. Fail closed if its format changes.
    block = re.search(
        r"foreach\s*\(\[\s*((?:\['[^'\n]+'[^\n]*?\],\s*)+)"
        r"\]\s+as\s+\[\$slug,\s*\$name,\s*\$type\]\)\s*\{\s*"
        r"Location::firstOrCreate\(\['slug'\s*=>\s*\$slug\]", source,
    )
    if block is None:
        raise ValueError("Starter location declarations not found")
    pattern = re.compile(r"\['([a-z0-9-]+)', '([^'\n]+)', '([a-z ]+)'\],")
    if pattern.sub("", block[1]).strip():
        raise ValueError("Unexpected starter location declarations")
    rows = pattern.findall(block[1])
    if (not rows or len({slug for slug, _, _ in rows}) != len(rows)
            or len({name_key(name) for _, name, _ in rows}) != len(rows)):
        raise ValueError("Missing or ambiguous starter locations")
    return {name: slug for slug, name, _ in rows}


def review_starter_overlap(candidates, seeds):
    metrics = dict(unique_seed_name_overlap_rows=0, ambiguous_seed_name_overlap_rows=0,
                   no_seed_name_overlap_rows=0)
    seed_keys = {name_key(name) for name in seeds}
    census_keys = Counter(name_key(name) for _, name in candidates)
    for _, name in candidates:
        key = name_key(name)
        if key not in seed_keys:
            metrics["no_seed_name_overlap_rows"] += 1
        elif census_keys[key] != 1:
            metrics["ambiguous_seed_name_overlap_rows"] += 1
        else:
            metrics["unique_seed_name_overlap_rows"] += 1
    return metrics


def review_subdivisions(source, boundary, other_geographies, public_review=False):
    ids = boundary_ids("98100002", boundary)
    rows = population_rows(source, "98100002")
    types = {}
    overlaps = dict(exact_name_seen_in_other_geographies=0, no_exact_name_seen_in_other_geographies=0)
    other_geographies = tuple(other_geographies)
    other_names = {name_key(name) for _, name in other_geographies}
    other_ids = {ident for ident, _ in other_geographies}
    documented_variants = 0
    public_rows = []
    for feature in boundary["features"]:
        fields = feature["attributes"]
        kind = fields.get("CSDTYPE")
        if not isinstance(kind, str) or not re.fullmatch(r"[A-ZÉ-]{1,3}", kind):
            raise ValueError("Invalid census subdivision type")
        metrics = types.setdefault(kind, dict(at_or_above_threshold=0, below_threshold=0,
                                            unknown_or_incomplete=0, missing_count_row=0))
        record = rows.get(fields["DGUID"])
        if record is None:
            metrics["missing_count_row"] += 1
            continue
        count = known_count(record)
        if count is None:
            metrics["unknown_or_incomplete"] += 1
        elif count < THRESHOLD:
            metrics["below_threshold"] += 1
        else:
            metrics["at_or_above_threshold"] += 1
            if public_review:
                label = fields.get("CSDNAME")
                if (not isinstance(label, str) or not label.strip() or len(label) > 100
                        or any(unicodedata.category(char).startswith("C") for char in label)):
                    raise ValueError("Invalid public subdivision label")
                related = sorted(ident for ident, name in other_geographies
                                 if name_key(name) == name_key(label))
                documented = CSD_NAME_VARIANT_EVIDENCE.get(fields["DGUID"])
                if documented in other_ids and documented not in related:
                    related.append(documented)
                decision = ("existing_centre_identity_review" if related else "settlement_identity_review") \
                    if kind in SETTLEMENT_CSD_TYPES else (
                        "first_nation_reserve_identity_review" if kind == "IRI" else "area_not_settlement_count")
                public_rows.append({"census_dguid": fields["DGUID"], "census_label": label,
                                    "census_type": kind, "population_2021": count,
                                    "related_centre_or_designated_place_ids": sorted(related),
                                    "decision": decision})
            if kind not in SETTLEMENT_CSD_TYPES:
                continue  # Not evidence that any one settlement in the area qualifies.
            name = fields.get("CSDNAME")
            if (not isinstance(name, str) or not name.strip() or len(name) > 100
                    or any(unicodedata.category(char).startswith("C") for char in name)):
                raise ValueError("Invalid eligible city, town or village name")
            group = "exact_name_seen_in_other_geographies" if name_key(name) in other_names \
                else "no_exact_name_seen_in_other_geographies"
            overlaps[group] += 1
            if (group == "no_exact_name_seen_in_other_geographies"
                    and CSD_NAME_VARIANT_EVIDENCE.get(fields["DGUID"]) in other_ids):
                documented_variants += 1
    result = {"boundaries": len(ids), "by_type": types, "city_town_village_rows": overlaps,
              "documented_city_name_variant_rows": documented_variants}
    if public_review:
        if len(public_rows) > 200:
            raise ValueError("Too many qualifying subdivision rows for bounded review")
        result["public_subdivision_review"] = sorted(public_rows, key=lambda row: row["census_dguid"])
    return result


def main(root, seed_file=None):
    results = {}
    candidates = []
    subdivision_table = "98100002"
    has_subdivisions = (root / f"{subdivision_table}.zip").exists()
    for table in POPULATION_TABLES:
        with (root / f"{table}.zip").open("rb") as source:
            source_sha = hashlib.file_digest(source, "sha256").hexdigest()
            source.seek(0)
            boundary_raw = (root / f"{table}.json").read_bytes()
            boundary = json.loads(boundary_raw)
            result = review_table(source, table, boundary)
            if seed_file is not None or has_subdivisions:
                source.seek(0)
                candidates.extend(eligible_boundary_names(source, table, boundary))
            results[table] = {
                "census_archive_sha256": source_sha,
                "boundary_response_sha256": hashlib.sha256(boundary_raw).hexdigest(),
                **result,
            }
    report = {"census_year": 2021, "province": "46", "minimum": THRESHOLD, "tables": results}
    if seed_file is not None:
        seed_bytes = seed_file.read_bytes()
        seeds = starter_locations(seed_bytes.decode("utf-8"))
        report["repository_starter_overlap"] = {
            "starter_seed_sha256": hashlib.sha256(seed_bytes).hexdigest(),
            "editorial_seed_rows": len(seeds),
            **review_starter_overlap(candidates, seeds),
        }
    if has_subdivisions:
        with (root / f"{subdivision_table}.zip").open("rb") as source:
            source_sha = hashlib.file_digest(source, "sha256").hexdigest()
            source.seek(0)
            boundary_raw = (root / f"{subdivision_table}.json").read_bytes()
            report["subdivisions"] = {
                "table": subdivision_table,
                "census_archive_sha256": source_sha,
                "boundary_response_sha256": hashlib.sha256(boundary_raw).hexdigest(),
                **review_subdivisions(source, json.loads(boundary_raw), candidates, public_review=True),
            }
    print(json.dumps(report, sort_keys=True))


if __name__ == "__main__":
    if len(sys.argv) not in {2, 3}:
        raise SystemExit("Usage: population_review.py SOURCE_DIRECTORY [EDITORIAL_SEED_FILE]")
    main(Path(sys.argv[1]), Path(sys.argv[2]) if len(sys.argv) == 3 else None)
