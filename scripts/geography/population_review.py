"""Read-only aggregate population review of the official 2021 GeoSuite ZIP.

Counts are source geographies, not unique settlements or import approvals.
"""
import csv
import hashlib
import io
import json
import re
import sys
from pathlib import Path
from zipfile import ZipFile

PROVINCE = "46"
THRESHOLD = 2000
MAX_TABLE = 8_000_000
MAX_HEADER = 16_384
TABLES = {
    "population_centres": (
        "popctrrapuid", "popctrrapdguid", "popctrrapop_2021", "popctrrair_2021", "popctrraclass",
    ),
    "designated_places": ("dpluid", "dpldguid", "dplpop_2021", "dplir_2021", None),
}


def table_columns(archive, member):
    with archive.open(member) as stream:
        header = stream.readline(MAX_HEADER)
    if not header.endswith((b"\r", b"\n")):
        return []
    return [
        field.strip().lower()
        for field in next(csv.reader([header.removeprefix(b"\xef\xbb\xbf").decode("cp1252")]))
    ]


def table_members(archive):
    matches = {kind: [] for kind in TABLES}
    for member in archive.infolist():
        if member.is_dir() or not member.filename.lower().endswith(".csv"):
            continue
        columns = table_columns(archive, member)
        for kind, fields in TABLES.items():
            required = {"pruid", *(field for field in fields if field is not None)}
            if required <= set(columns):
                if len(columns) != len(set(columns)) or member.file_size > MAX_TABLE:
                    raise ValueError(f"Duplicate columns or oversized table: {kind}")
                matches[kind].append((member, columns))
    if any(len(tables) != 1 for tables in matches.values()):
        raise ValueError("Expected exactly one GeoSuite CSV per geography type")
    return {kind: tables[0] for kind, tables in matches.items()}


def summarize(archive, table, fields):
    member, columns = table
    uid, dguid, pop, flag, population_class = fields
    result = dict(eligible=0, below_threshold=0, incomplete_or_unknown=0, excluded_rural=0)
    seen_uids, seen_dguids = set(), set()
    with archive.open(member) as binary, io.TextIOWrapper(binary, encoding="cp1252", newline="") as text:
        rows = csv.reader(text, strict=True)
        next(rows)
        for row in rows:
            if not row:
                continue
            if len(row) != len(columns):
                raise ValueError("Unexpected GeoSuite CSV row width")
            item = dict(zip(columns, map(str.strip, row)))
            if item["pruid"] != PROVINCE:
                continue
            if population_class and item[population_class] == "1":
                result["excluded_rural"] += 1
                continue
            ident, geography = item[uid], item[dguid]
            if not re.fullmatch(r"46[0-9]{4}", ident) or not geography.startswith("2021"):
                raise ValueError("Unexpected Manitoba 2021 geography identifier")
            if ident in seen_uids or geography in seen_dguids:
                raise ValueError("Duplicate Manitoba 2021 geography identifier")
            seen_uids.add(ident)
            seen_dguids.add(geography)
            population = item[pop]
            if (
                (population_class and item[population_class] not in {"2", "3", "4"})
                or item[flag] not in {"", "0"}
                or not re.fullmatch(r"[0-9]{1,9}", population)
            ):
                result["incomplete_or_unknown"] += 1
            elif int(population) >= THRESHOLD:
                result["eligible"] += 1
            else:
                result["below_threshold"] += 1
    if not seen_uids:
        raise ValueError("No Manitoba settlement geographies in source table")
    return result


def review(path):
    with Path(path).open("rb") as raw:
        checksum = hashlib.file_digest(raw, "sha256").hexdigest()
        raw.seek(0)
        with ZipFile(raw) as archive:
            tables = table_members(archive)
            counts = {
                kind: summarize(archive, tables[kind], fields)
                for kind, fields in TABLES.items()
            }
    return {
        "source_sha256": checksum,
        "census_year": 2021,
        "province": PROVINCE,
        "minimum_population": THRESHOLD,
        **counts,
    }


if __name__ == "__main__":
    if len(sys.argv) != 2:
        raise SystemExit("Usage: population_review.py GEOSUITE.zip")
    print(json.dumps(review(sys.argv[1]), sort_keys=True))
