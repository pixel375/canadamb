#!/usr/bin/env python3
"""Aggregate-only historical ODBus coverage review; no raw rows emitted."""
import csv
import hashlib
import io
import re
import sys
import unicodedata
import zipfile
from pathlib import Path

MAX_ARCHIVE = 100_000_000
MAX_CSV = 500_000_000
MAX_ROWS = 1_000_000

class ReviewError(ValueError):
    """Fixed diagnostics only; never echo archive filenames, headers or rows."""


def normalized(value):
    value = unicodedata.normalize("NFKD", value.casefold())
    return re.sub(r"[^a-z0-9]", "", value)

def inspect(path):
    if path.stat().st_size > MAX_ARCHIVE:
        raise ReviewError("Archive exceeds review limit")
    with zipfile.ZipFile(path) as archive:
        members = [m for m in archive.infolist() if not m.is_dir() and m.filename.lower().endswith(".csv") and "metadata" not in m.filename.lower() and "dictionary" not in m.filename.lower()]
        if not members or len(members) > 12 or sum(m.file_size for m in members) > MAX_CSV:
            raise ReviewError("CSV archive member count or total uncompressed size outside review limits")
        province_aliases = {"province", "provinceterritory", "provinceorterritory", "pr", "prov", "provincename", "provincecode", "provinceterritoryname", "provinceprovince", "provinceprov"}
        city_aliases = {"municipality", "municipalityname", "city", "cityname", "munname", "mun", "municipalitynamenomdelamunicipalite", "municipalitymunicipalite"}
        name_aliases = {"name", "businessname", "businesslegalname", "businessoperatingname", "nametradename", "namenom", "businessnamenomdelentreprise", "busname", "tradename"}
        known_schema = province_aliases | city_aliases | name_aliases | {
            "address", "postalcode", "businesssector", "businessid", "businessidnumber",
            "licencenumber", "licensenumber", "licencetype", "licensetype", "naics",
            "naicscode", "numberofemployees", "status", "censussubdivisionname",
            "longitude", "latitude", "source", "provider", "code", "description",
            "csdname", "csduid", "businessstatus", "streetaddress", "postcode",
        }
        candidates = []
        diagnostics = []
        for member in members:
            try:
                with archive.open(member) as stream:
                    raw = stream.readline(65537)
                if len(raw) > 65536:
                    raise ReviewError("CSV header exceeds review limit")
                line = raw.decode("utf-8-sig")
                matches = []
                shapes = []
                for delimiter in (",", ";", "\t"):
                    try:
                        fields = [normalized(x) for x in next(csv.reader([line], delimiter=delimiter, strict=True), [])]
                    except csv.Error:
                        continue
                    shapes.append((len(fields), sorted(set(fields) & known_schema)))
                    field_set = set(fields)
                    direct = field_set & province_aliases and field_set & city_aliases
                    census = {"csduid", "csdname"} <= field_set
                    if (direct or census) and field_set & name_aliases:
                        matches.append(delimiter)
                diagnostics.append((member.file_size, shapes))
            except UnicodeError:
                raise ReviewError("CSV header encoding requires review") from None
            if len(matches) == 1:
                candidates.append((member, matches[0]))
            elif matches:
                raise ReviewError("Ambiguous business CSV delimiter")
        if len(candidates) != 1:
            for size, shapes in diagnostics:
                print("CSV schema diagnostic:", size, "bytes; column counts and recognized schema labels:", shapes)
            raise ReviewError("Geographic business schema candidate count: " + str(len(candidates)) + " of " + str(len(members)) + "; do not combine overlapping files")
        member, delimiter = candidates[0]
        with archive.open(member) as stream, io.TextIOWrapper(stream, encoding="utf-8-sig", newline="") as text:
            reader = csv.reader(text, delimiter=delimiter, strict=True)
            header = [normalized(x) for x in next(reader, [])]
            if len(header) != len(set(header)):
                raise ReviewError("Ambiguous CSV header")
            def index(aliases, label):
                matches = [i for i, name in enumerate(header) if name in aliases]
                if len(matches) != 1:
                    raise ReviewError("Expected unique " + label + " column; matches: " + str(len(matches)))
                return matches[0]
            # The publisher's census subdivision identifier contains the
            # two-digit province code. Use its corresponding CSD name rather
            # than the free-text city when both census fields are available.
            census = "csduid" in header and "csdname" in header
            province = index({"csduid"} if census else province_aliases, "province")
            municipality = index({"csdname"} if census else city_aliases, "municipality")
            counts = {"total": 0, "manitoba": 0, "brandon_exact_municipality": 0, "manitoba_missing_municipality": 0, "missing_geography": 0, "unrecognized_geography": 0, "malformed_rows": 0}
            recognized_provinces = {"ab", "alberta", "bc", "britishcolumbia", "mb", "manitoba", "nb", "newbrunswick", "nl", "newfoundlandandlabrador", "ns", "novascotia", "nt", "northwestterritories", "nu", "nunavut", "on", "ontario", "pe", "princeedwardisland", "qc", "quebec", "sk", "saskatchewan", "yt", "yukon"}
            province_codes = {"10", "11", "12", "13", "24", "35", "46", "47", "48", "59", "60", "61", "62"}
            known = 0
            for row in reader:
                counts["total"] += 1
                if counts["total"] > MAX_ROWS:
                    raise ReviewError("Row limit exceeded; no aggregate issued")
                if len(row) != len(header):
                    counts["malformed_rows"] += 1
                    continue
                if census:
                    code = row[province].strip()
                    if code.upper() in {"", "NA", "N/A", "NULL", "NAN"}:
                        counts["missing_geography"] += 1
                        continue
                    if not re.fullmatch(r"[0-9]{7}", code) or code[:2] not in province_codes:
                        counts["unrecognized_geography"] += 1
                        continue
                    known += 1
                    is_manitoba = code[:2] == "46"
                else:
                    province_value = normalized(row[province])
                    known += province_value in recognized_provinces
                    is_manitoba = province_value in {"mb", "manitoba"}
                if not is_manitoba:
                    continue
                counts["manitoba"] += 1
                city = normalized(row[municipality])
                if city == "brandon":
                    counts["brandon_exact_municipality"] += 1
                if not city:
                    counts["manitoba_missing_municipality"] += 1
            if not known or known + counts["missing_geography"] + counts["unrecognized_geography"] + counts["malformed_rows"] != counts["total"]:
                raise ReviewError("No reliable coverage or unrecognized/missing province values: " + str(counts["total"] - known) + "; total rows: " + str(counts["total"]))
            if census and not counts["manitoba"] and (counts["missing_geography"] or counts["unrecognized_geography"] or counts["malformed_rows"]):
                raise ReviewError("No identifiable Manitoba records in incompletely classified dataset")
            # Census-mode totals cover geographically identified records only.
            # Missing geography is reported separately and never inferred.
    return counts

if __name__ == "__main__":
    try:
        path = Path(sys.argv[1])
        counts = inspect(path)
        with path.open("rb") as stream:
            print("Archive SHA-256:", hashlib.file_digest(stream, "sha256").hexdigest())
        for label, count in counts.items():
            print(f"{label}: {count}")
        print("Historical source counts only; missing or unrecognized geography is unclassified, not proof of absence. No branch verification or import approval.")
        if counts["missing_geography"] or counts["unrecognized_geography"] or counts["malformed_rows"]:
            print("PARTIAL GEOGRAPHIC COVERAGE: counts include identified records only; unclassified records require review.")
    except ReviewError as exc:
        sys.exit("ODBus review required: " + str(exc) + ". No raw records emitted.")
    except (OSError, ValueError, UnicodeError, csv.Error, zipfile.BadZipFile, RuntimeError, IndexError):
        sys.exit("ODBus aggregate review failed; check archive schema/encoding/limits. No raw records emitted.")
