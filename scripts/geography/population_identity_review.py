"""Review census-to-CGN name candidates without accepting identities or writing locations."""
import csv
import hashlib
import io
import json
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path
from zipfile import ZipFile

from population_review import POPULATION_TABLES, eligible_boundary_names, name_key, starter_locations

SETTLEMENT_TERMS = {
    "City", "Town", "Village", "Community", "Northern Community",
    "Urban Community", "Locality", "Hamlet", "Settlement",
}
AREA_TERMS = {
    "Local Urban District", "Rural Municipality", "Local Government District",
    "First Nation Administrative Location", "Indian Reserve",
}
REQUIRED = ("CGNDB ID", "Geographical Name", "Generic Term", "Province - Territory")


def cgn_names(source, public_labels=None):
    """Index importer-supported Manitoba feature classes; optional official labels for bounded review."""
    with ZipFile(source) as archive:
        members = [member for member in archive.infolist()
                   if not member.is_dir() and member.filename.lower().endswith(".csv")]
        if len(members) != 1 or not 0 < members[0].file_size <= 15_000_000:
            raise ValueError("Unexpected CGN archive layout")
        with archive.open(members[0]) as raw, io.TextIOWrapper(raw, encoding="utf-8-sig", newline="") as text:
            reader = csv.DictReader(text, strict=True)
            header = reader.fieldnames or []
            if len(set(header)) != len(header) or not set(REQUIRED) <= set(header):
                raise ValueError("Unexpected CGN header")
            records = {}
            for row in reader:
                if None in row or any(value is None for value in row.values()):
                    raise ValueError("Unexpected CGN row width")
                if row["Province - Territory"] != "Manitoba":
                    continue
                term = row["Generic Term"]
                if term not in SETTLEMENT_TERMS | AREA_TERMS:
                    continue
                ident, name = row["CGNDB ID"], row["Geographical Name"]
                if not re.fullmatch(r"[A-Z0-9]{5}", ident) or not name.strip() or len(name) > 150:
                    raise ValueError("Invalid CGN record")
                record = (name_key(name), term)
                if ident in records and records[ident] != record:
                    raise ValueError("Conflicting CGN identifier")
                records[ident] = record
                if public_labels is not None:
                    label = name.strip()
                    if any(ord(char) < 32 or ord(char) == 127 for char in label):
                        raise ValueError("Control character in public place label")
                    if ident in public_labels and public_labels[ident] != label:
                        raise ValueError("Conflicting public place label")
                    public_labels[ident] = label
    if not records:
        raise ValueError("No supported Manitoba records")
    return records


def identity_review(census, cgn):
    """Exact name candidates only. One match is not verified geographic identity."""
    index = defaultdict(list)
    for ident, (key, term) in cgn.items():
        index[key].append((ident, term))
    counts = Counter()
    rows = []
    for dguid, name in census:
        candidates = index[name_key(name)]
        settlements = sorted(ident for ident, term in candidates if term in SETTLEMENT_TERMS)
        areas = sorted(ident for ident, term in candidates if term in AREA_TERMS)
        if len(settlements) == 1 and not areas:
            status = "single_settlement_name_candidate"
        elif settlements:
            status = "ambiguous_or_cross_class_name"
        elif areas:
            status = "area_name_only"
        else:
            status = "unmatched"
        counts[status] += 1
        rows.append({"census_dguid": dguid, "status": status,
                     "settlement_candidate_ids": settlements, "area_candidate_ids": areas,
                     "decision": "unreviewed"})
    return rows, dict(sorted(counts.items()))


def importer_starters(source):
    """Read the existing explicit PHP mapping, never infer it from similar names."""
    block = re.search(r"private const STARTERS = \[(.*?)\];", source, re.S)
    if block is None:
        raise ValueError("Importer starter mapping missing")
    pattern = re.compile(r"'([A-Z0-9]{5})'\s*=>\s*'([a-z0-9-]+)'\s*,")
    pairs = pattern.findall(block[1])
    if (pattern.sub("", block[1]).strip() or not pairs
            or len({key for key, _ in pairs}) != len(pairs)
            or len({slug for _, slug in pairs}) != len(pairs)):
        raise ValueError("Invalid or duplicate importer starter mapping")
    return dict(pairs)


def starter_reconciliation(census, rows, cgn, seeds, mapping):
    """Report source consistency and possible overlap, not numeric live IDs or approval."""
    if set(mapping.values()) != set(seeds.values()):
        raise ValueError("Importer mapping and editorial seed inventory differ")
    names_by_slug = {slug: name_key(name) for name, slug in seeds.items()}
    ids_by_name = {names_by_slug[slug]: ident for ident, slug in mapping.items()}
    checks = Counter()
    for ident, slug in mapping.items():
        record = cgn.get(ident)
        if record is None:
            checks["source_id_missing"] += 1
        elif record[1] not in SETTLEMENT_TERMS:
            checks["source_class_requires_review"] += 1
        elif record[0] != names_by_slug[slug]:
            checks["source_name_requires_review"] += 1
        else:
            checks["source_id_name_class_consistent"] += 1
    matches = Counter()
    for (_, name), row in zip(census, rows, strict=True):
        expected = ids_by_name.get(name_key(name))
        candidates = row["settlement_candidate_ids"]
        existing = sorted(set(candidates) & mapping.keys())
        if expected is not None:
            if candidates == [expected] and not row["area_candidate_ids"]:
                status = "starter_name_and_single_mapped_id"
            elif expected in candidates:
                status = "starter_mapping_with_ambiguity"
            else:
                status = "starter_name_mapping_not_in_settlement_candidates"
        elif existing:
            status = "mapped_id_without_matching_starter_name"
        elif row["status"] == "single_settlement_name_candidate":
            status = "single_candidate_without_starter_mapping"
        else:
            status = "unresolved_without_starter_mapping"
        matches[status] += 1
    return {"mapped_starter_records": len(mapping), "source_consistency": dict(sorted(checks.items())),
            "census_overlap": dict(sorted(matches.items()))}


def main(root, seed_file, importer_file):
    census = []
    for table in POPULATION_TABLES:
        with (root / f"{table}.zip").open("rb") as source:
            boundary = json.loads((root / f"{table}.json").read_bytes())
            census.extend(eligible_boundary_names(source, table, boundary))
    with (root / "cgn.zip").open("rb") as source:
        checksum = hashlib.file_digest(source, "sha256").hexdigest()
        source.seek(0)
        records = cgn_names(source)
    rows, counts = identity_review(census, records)
    seed_bytes = seed_file.read_bytes()
    importer_bytes = importer_file.read_bytes()
    starters = starter_reconciliation(census, rows, records, starter_locations(seed_bytes.decode("utf-8")),
                                      importer_starters(importer_bytes.decode("utf-8")))
    # No raw place names or identifiers in logs, no import or approval.
    print(json.dumps({"cgn_archive_sha256": checksum,
                      "eligible_census_geography_rows": len(rows),
                      "cgn_supported_records": len(records), "exact_name_review": counts,
                      "starter_seed_sha256": hashlib.sha256(seed_bytes).hexdigest(),
                      "importer_source_sha256": hashlib.sha256(importer_bytes).hexdigest(),
                      "starter_reconciliation": starters},
                     sort_keys=True))


if __name__ == "__main__":
    if len(sys.argv) != 4:
        raise SystemExit("Usage: population_identity_review.py SOURCE_DIRECTORY SEED_FILE IMPORTER_FILE")
    main(*(Path(arg) for arg in sys.argv[1:]))
