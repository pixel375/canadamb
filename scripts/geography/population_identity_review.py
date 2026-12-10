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

from population_review import POPULATION_TABLES, eligible_boundary_names, name_key

SETTLEMENT_TERMS = {
    "City", "Town", "Village", "Community", "Northern Community",
    "Urban Community", "Locality", "Hamlet", "Settlement",
}
AREA_TERMS = {
    "Local Urban District", "Rural Municipality", "Local Government District",
    "First Nation Administrative Location", "Indian Reserve",
}
REQUIRED = ("CGNDB ID", "Geographical Name", "Generic Term", "Province - Territory")


def cgn_names(source):
    """Index only importer-supported Manitoba feature classes; do not emit raw labels."""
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


def main(root):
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
    # No raw place names or identifiers in logs, no import or approval.
    print(json.dumps({"cgn_archive_sha256": checksum,
                      "eligible_census_geography_rows": len(rows),
                      "cgn_supported_records": len(records), "exact_name_review": counts},
                     sort_keys=True))


if __name__ == "__main__":
    if len(sys.argv) != 2:
        raise SystemExit("Usage: population_identity_review.py SOURCE_DIRECTORY")
    main(Path(sys.argv[1]))
