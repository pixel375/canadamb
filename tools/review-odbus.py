#!/usr/bin/env python3
"""Aggregate-only historical ODBus coverage review; no raw rows emitted."""
import csv
import hashlib
import io
import re
import sys
import zipfile
from pathlib import Path

MAX_ARCHIVE = 100_000_000
MAX_CSV = 500_000_000
MAX_ROWS = 1_000_000

class ReviewError(ValueError):
    """Fixed diagnostics only; never echo archive filenames, headers or rows."""


def normalized(value):
    return re.sub(r"[^a-z0-9]", "", value.casefold())

def inspect(path):
    if path.stat().st_size > MAX_ARCHIVE:
        raise ReviewError("Archive exceeds review limit")
    with zipfile.ZipFile(path) as archive:
        members = [m for m in archive.infolist() if not m.is_dir() and m.filename.lower().endswith(".csv") and "metadata" not in m.filename.lower() and "dictionary" not in m.filename.lower()]
        if not members or len(members) > 12 or sum(m.file_size for m in members) > MAX_CSV:
            raise ReviewError("CSV archive member count or total uncompressed size outside review limits")
        province_aliases = {"province", "provinceterritory", "pr", "prov", "provincename", "provincecode", "provinceterritoryname"}
        city_aliases = {"municipality", "municipalityname", "city", "cityname"}
        name_aliases = {"name", "businessname", "businesslegalname", "businessoperatingname"}
        candidates = []
        for member in members:
            try:
                with archive.open(member) as stream:
                    raw = stream.readline(65537)
                if len(raw) > 65536:
                    raise ReviewError("CSV header exceeds review limit")
                fields = {normalized(x) for x in next(csv.reader([raw.decode("utf-8-sig")], strict=True), [])}
            except (UnicodeError, csv.Error):
                raise ReviewError("CSV header encoding or syntax requires review") from None
            if fields & province_aliases and fields & city_aliases and fields & name_aliases:
                candidates.append(member)
        if len(candidates) != 1:
            raise ReviewError("Geographic business schema candidate count: " + str(len(candidates)) + " of " + str(len(members)) + "; do not combine overlapping files")
        with archive.open(candidates[0]) as stream, io.TextIOWrapper(stream, encoding="utf-8-sig", newline="") as text:
            reader = csv.reader(text, strict=True)
            header = [normalized(x) for x in next(reader, [])]
            if len(header) != len(set(header)):
                raise ReviewError("Ambiguous CSV header")
            def index(aliases, label):
                matches = [i for i, name in enumerate(header) if name in aliases]
                if len(matches) != 1:
                    raise ReviewError("Expected unique " + label + " column; matches: " + str(len(matches)))
                return matches[0]
            province = index(province_aliases, "province")
            municipality = index(city_aliases, "municipality")
            counts = {"total": 0, "manitoba": 0, "brandon_exact_municipality": 0, "manitoba_missing_municipality": 0}
            recognized_provinces = {"ab", "alberta", "bc", "britishcolumbia", "mb", "manitoba", "nb", "newbrunswick", "nl", "newfoundlandandlabrador", "ns", "novascotia", "nt", "northwestterritories", "nu", "nunavut", "on", "ontario", "pe", "princeedwardisland", "qc", "quebec", "sk", "saskatchewan", "yt", "yukon"}
            known = 0
            for row in reader:
                counts["total"] += 1
                if counts["total"] > MAX_ROWS or len(row) != len(header):
                    raise ReviewError("Invalid row shape or row limit exceeded")
                province_value = normalized(row[province])
                known += province_value in recognized_provinces
                if province_value not in {"mb", "manitoba"}:
                    continue
                counts["manitoba"] += 1
                city = normalized(row[municipality])
                if city == "brandon":
                    counts["brandon_exact_municipality"] += 1
                if not city:
                    counts["manitoba_missing_municipality"] += 1
            if not counts["total"] or known != counts["total"]:
                raise ReviewError("Unrecognized/missing province values: " + str(counts["total"] - known) + "; total rows: " + str(counts["total"]))
            # Zero Manitoba records is a meaningful result only when every
            # province value is recognized; never silently guess numeric codes.
    return counts

if __name__ == "__main__":
    try:
        path = Path(sys.argv[1])
        counts = inspect(path)
        with path.open("rb") as stream:
            print("Archive SHA-256:", hashlib.file_digest(stream, "sha256").hexdigest())
        for label, count in counts.items():
            print(f"{label}: {count}")
        print("Historical source counts only; no branch verification or import approval.")
    except ReviewError as exc:
        sys.exit("ODBus review required: " + str(exc) + ". No raw records emitted.")
    except (OSError, ValueError, UnicodeError, csv.Error, zipfile.BadZipFile, RuntimeError, IndexError):
        sys.exit("ODBus aggregate review failed; check archive schema/encoding/limits. No raw records emitted.")
