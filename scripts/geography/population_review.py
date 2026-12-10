"""Count review candidates by census geography, not publishable settlements."""
import csv
import hashlib
import io
import json
import re
import sys
from pathlib import Path
from zipfile import ZipFile

TABLE_PATTERNS = {"98100011": r"2021S051146[0-9]{4}", "98100012": r"2021A000646[0-9]{4}"}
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
            required = ("REF_DATE", "DGUID", POPULATION)
            if any(header.count(field) != 1 for field in required):
                raise ValueError("Unexpected Statistics Canada census CSV header")
            year, key, population = (header.index(field) for field in required)
            if header[population + 1 : population + 2] != ["Symbols"]:
                raise ValueError("Expected population status column after population")
            counts = {}
            for row in rows:
                if not row or not any(row):
                    continue
                if row[year].strip() != "2021":
                    if len(row) < len(header):
                        continue  # Published archive has trailing footnote rows.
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


def review_table(source, table, boundary):
    ids = boundary_ids(table, boundary)
    counts = population_rows(source, table)
    result = dict(
        boundaries=len(ids), eligible=0, below_threshold=0,
        incomplete_or_unknown=0, missing_count_row=0, used_manitoba_part=0,
    )
    province_part_codes = {ident[-4:] for ident in counts if POP_PART.fullmatch(ident)}
    for ident in ids:
        record = counts.get(ident)
        if table == "98100011":
            if record is not None:
                result["used_manitoba_part"] += 1
            elif ident[-4:] not in province_part_codes:
                whole = f"2021S0510{ident[-4:]}"
                if POP_TOTAL.fullmatch(whole):
                    record = counts.get(whole)
        if record is None:
            result["missing_count_row"] += 1
            continue
        number, status = record
        if status not in {"", "r", "p"} or not re.fullmatch(r"[0-9]{1,9}", number):
            result["incomplete_or_unknown"] += 1
        elif int(number) >= THRESHOLD:
            result["eligible"] += 1
        else:
            result["below_threshold"] += 1
    return result


def main(root):
    results = {}
    for table in TABLE_PATTERNS:
        with (root / f"{table}.zip").open("rb") as source:
            source_sha = hashlib.file_digest(source, "sha256").hexdigest()
            source.seek(0)
            boundary_raw = (root / f"{table}.json").read_bytes()
            result = review_table(source, table, json.loads(boundary_raw))
            results[table] = {
                "census_archive_sha256": source_sha,
                "boundary_response_sha256": hashlib.sha256(boundary_raw).hexdigest(),
                **result,
            }
    print(json.dumps({"census_year": 2021, "province": "46", "minimum": THRESHOLD, "tables": results},
                     sort_keys=True))


if __name__ == "__main__":
    if len(sys.argv) != 2:
        raise SystemExit("Usage: population_review.py SOURCE_DIRECTORY")
    main(Path(sys.argv[1]))
