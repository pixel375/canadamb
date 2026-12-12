"""Review exact-name candidates against census polygons; no selection or import."""
import csv
import hashlib
import io
import json
import math
import sys
from collections import Counter, defaultdict
from pathlib import Path
from zipfile import ZipFile

from shapely.geometry import Point, shape

from population_identity_review import AREA_TERMS, SETTLEMENT_TERMS, cgn_names, identity_review, importer_starters
from population_review import POPULATION_TABLES, THRESHOLD, boundary_ids, eligible_boundary_names, joined_counts, known_count

CRS_NAMES = {
    "urn:ogc:def:crs:OGC:1.3:CRS84", "urn:ogc:def:crs:OGC::CRS84",
    "OGC:CRS84", "CRS84", "EPSG:4326", "urn:ogc:def:crs:EPSG::4326",
    "urn:ogc:def:crs:EPSG:6.6:4326", "http://www.opengis.net/def/crs/EPSG/0/4326",
    "http://www.opengis.net/def/crs/OGC/1.3/CRS84",
}


def candidate_points(source, expected):
    points = {}
    with ZipFile(source) as archive:
        members = [part for part in archive.infolist()
                   if not part.is_dir() and part.filename.lower().endswith(".csv")]
        if len(members) != 1 or not 0 < members[0].file_size <= 15_000_000:
            raise ValueError("Unexpected CGN archive layout")
        with archive.open(members[0]) as raw, io.TextIOWrapper(raw, encoding="utf-8-sig", newline="") as stream:
            reader = csv.DictReader(stream, strict=True)
            fields = reader.fieldnames or []
            required = {"CGNDB ID", "Province - Territory", "Latitude", "Longitude"}
            if len(fields) != len(set(fields)) or not required <= set(fields):
                raise ValueError("Unexpected coordinate header")
            for row in reader:
                ident = row["CGNDB ID"]
                if ident not in expected or row["Province - Territory"] != "Manitoba":
                    continue
                lon, lat = float(row["Longitude"]), float(row["Latitude"])
                if not (-102.1 <= lon <= -88.8 and 48.9 <= lat <= 60.1):
                    raise ValueError("Invalid Manitoba candidate coordinate")
                if ident in points and points[ident] != (lon, lat):
                    raise ValueError("Conflicting coordinates for one identifier")
                points[ident] = (lon, lat)
    if set(points) != set(expected):
        raise ValueError("Candidate coordinates missing")
    return points


def census_polygons(boundary, expected_ids):
    if boundary.get("type") != "FeatureCollection" or boundary.get("exceededTransferLimit"):
        raise ValueError("Expected complete census GeoJSON")
    crs = boundary.get("crs")
    if crs is not None and (not isinstance(crs, dict) or crs.get("type") != "name"
                            or crs.get("properties", {}).get("name") not in CRS_NAMES):
        raise ValueError("Expected WGS84 census geometry")
    features = boundary["features"]
    if len(features) != len(expected_ids):
        raise ValueError("Census polygon count differs from identifier snapshot")
    result = {}
    for item in features:
        properties = item["properties"]
        ident = properties["DGUID"]
        if properties["PRUID"] != "46" or ident not in expected_ids or ident in result:
            raise ValueError("Unexpected census polygon identifier")
        polygon = shape(item["geometry"]) if item.get("geometry") else None
        if polygon is None or polygon.is_empty or polygon.geom_type not in {"Polygon", "MultiPolygon"}:
            result[ident] = None
            continue
        west, south, east, north = polygon.bounds
        if not all(math.isfinite(v) for v in polygon.bounds) or not (-103 <= west <= east <= -88 and 48 <= south <= north <= 61):
            raise ValueError("Unexpected census geometry extent")
        result[ident] = polygon if polygon.is_valid else None
    if set(result) != set(expected_ids):
        raise ValueError("Census polygon identity mismatch")
    return result


def spatial_evidence(rows, points, polygons, starters):
    evidence = []
    seen = set()
    for row in rows:
        dguid = row["census_dguid"]
        if dguid in seen:
            raise ValueError("Duplicate census geography in evidence")
        seen.add(dguid)
        candidates = row["settlement_candidate_ids"]
        polygon = polygons[dguid]
        inside, edge = [], []
        if not candidates:
            status = "no_settlement_candidate"
        elif polygon is None:
            status = "invalid_or_missing_geometry"
        else:
            for ident in candidates:
                point = Point(*points[ident])
                if polygon.contains(point):
                    inside.append(ident)
                elif polygon.covers(point):
                    edge.append(ident)
            if edge:
                status = "boundary_edge_review"
            elif len(inside) > 1:
                status = "multiple_interior_candidates"
            elif not inside:
                status = "no_interior_candidate"
            elif len(candidates) > 1 or row["area_candidate_ids"]:
                status = "single_interior_with_name_ambiguity"
            elif inside[0] in starters:
                status = "single_interior_starter_candidate"
            else:
                status = "single_interior_unmapped_candidate"
        evidence.append({
            "census_dguid": dguid, "classification": status,
            "settlement_candidate_ids": sorted(candidates),
            "area_candidate_ids": sorted(row["area_candidate_ids"]),
            "interior_ids": sorted(inside), "edge_ids": sorted(edge),
            "decision": "unreviewed",
        })
    return sorted(evidence, key=lambda row: row["census_dguid"])


def spatial_review(rows, points, polygons, starters):
    evidence = spatial_evidence(rows, points, polygons, starters)
    counts = Counter(row["classification"] for row in evidence)
    interior_unmapped = Counter(row["interior_ids"][0] for row in evidence
                               if row["classification"] == "single_interior_unmapped_candidate")
    return {
        "spatial_review": dict(sorted(counts.items())),
        "distinct_unmapped_interior_candidate_ids": len(interior_unmapped),
        "unmapped_ids_seen_in_multiple_census_rows": sum(n > 1 for n in interior_unmapped.values()),
    }


def candidate_receipt(evidence, points, names, starters, populations, sources):
    """Public-source identifiers only; not an importer selection or identity approval."""
    grouped = defaultdict(list)
    for row in evidence:
        for ident in row["settlement_candidate_ids"]:
            grouped[ident].append(row)
    records = []
    for ident, related in sorted(grouped.items()):
        clean = [row for row in related
                 if row["classification"] == "single_interior_unmapped_candidate"
                 and row["interior_ids"] == [ident]]
        if not clean or ident in starters:
            continue
        lon, lat = points[ident]
        records.append({
            "cgn_id": ident, "source_feature_class": names[ident][1],
            "latitude": lat, "longitude": lon,
            "corroborated_geographies": [row["census_dguid"] for row in clean],
            "all_related_geographies": [row["census_dguid"] for row in related],
            "additional_identity_review_required": len(clean) != len(related),
            "decision": "unreviewed", "production_collision_review": "not_performed",
        })
    return {
        "schema": "canadamb-population-evidence-v1", "decision": "unreviewed",
        "census_year": 2021, "population_threshold": THRESHOLD,
        "sources": sources, "candidates": records,
        "geographies": [{**row, **populations[row["census_dguid"]]} for row in evidence],
        "limitations": ["Census geography counts are not settlement counts or additive.",
                        "Point containment does not establish identity or permission to import.",
                        "No production inventory, rural/northern/Indigenous name or alias review."],
    }


def public_review_summary(receipt, names, public_labels, starters, census_labels=None):
    """Bounded public CGN source labels; never names from the application database."""
    if len(receipt["candidates"]) > 100:
        raise ValueError("Too many public candidates for bounded review")
    by_name = defaultdict(list)
    for ident, (key, term) in names.items():
        by_name[key].append((ident, term))
    review = []
    for row in receipt["candidates"]:
        ident = row["cgn_id"]
        matches = by_name[names[ident][0]]
        review.append({
            "cgn_id": ident, "official_source_name": public_labels[ident],
            "source_feature_class": names[ident][1],
            "census_geographies": row["corroborated_geographies"],
            "same_name_other_settlement_ids": sorted(key for key, term in matches
                                                     if key != ident and term in SETTLEMENT_TERMS),
            "same_name_area_ids": sorted(key for key, term in matches if term in AREA_TERMS),
            "decision": "unreviewed",
        })
    # Surface the held rows for separate identity research. These are public
    # census geography labels, not necessarily inhabited settlement names.
    held = []
    if census_labels is not None:
        for row in receipt["geographies"]:
            if row["classification"] in ("single_interior_starter_candidate", "single_interior_unmapped_candidate"):
                continue
            if len(held) >= 100:
                raise ValueError("Too many held census rows for bounded review")
            label = census_labels[row["census_dguid"]]
            if not 0 < len(label) <= 200 or any(ord(char) < 32 or ord(char) == 127 for char in label):
                raise ValueError("Invalid public census label")
            held.append({
                "census_dguid": row["census_dguid"], "census_label": label,
                "population_2021": row["population_2021"], "classification": row["classification"],
                "settlement_matches": [{"cgn_id": ident, "name": public_labels[ident], "class": names[ident][1]}
                                       for ident in row["settlement_candidate_ids"]],
                "area_matches": [{"cgn_id": ident, "name": public_labels[ident], "class": names[ident][1]}
                                 for ident in row["area_candidate_ids"]],
                "decision": "hold_for_identity_review",
            })
    counts = Counter(term for _, term in names.values())
    area_overlap = sum(any(term in AREA_TERMS for _, term in group)
                       and any(term in SETTLEMENT_TERMS for _, term in group)
                       for group in by_name.values())
    return {
        "public_candidate_review": review,
        "held_census_geographies": held,
        "public_source_inventory_by_class": dict(sorted(counts.items())),
        "cross_class_name_groups": area_overlap,
        "mapped_starter_count": len(starters),
        "scope": "Official names only; classes are not approval, inhabited status or Indigenous identity.",
    }


def main(root, importer_file, output=None):
    census, polygons, hashes, populations, sources = [], {}, {}, {}, {}
    for table in POPULATION_TABLES:
        boundary_bytes = (root / f"{table}.json").read_bytes()
        boundary = json.loads(boundary_bytes)
        with (root / f"{table}.zip").open("rb") as source:
            count_hash = hashlib.file_digest(source, "sha256").hexdigest()
            source.seek(0)
            eligible = eligible_boundary_names(source, table, boundary)
            census.extend(eligible)
            source.seek(0)
            eligible_ids = {ident for ident, _ in eligible}
            for ident, count, used_part in joined_counts(source, table, boundary):
                if ident in eligible_ids:
                    populations[ident] = {"table": table, "population_2021": known_count(count),
                                          "used_manitoba_part": used_part}
        geometry = (root / f"{table}-geometry.json").read_bytes()
        hashes[table] = hashlib.sha256(geometry).hexdigest()
        sources[table] = {"count_archive_sha256": count_hash,
                          "boundary_identifiers_sha256": hashlib.sha256(boundary_bytes).hexdigest(),
                          "geometry_sha256": hashes[table]}
        polygons.update(census_polygons(json.loads(geometry), boundary_ids(table, boundary)))
    with (root / "cgn.zip").open("rb") as source:
        sources["cgn_archive_sha256"] = hashlib.file_digest(source, "sha256").hexdigest()
        source.seek(0)
        with ZipFile(source) as archive:
            members = [m for m in archive.infolist() if not m.is_dir() and m.filename.lower().endswith(".csv")]
            if len(members) != 1 or not 0 < members[0].file_size <= 15_000_000:
                raise ValueError("Unexpected CGN archive layout")
            with archive.open(members[0]) as csv_file:
                sources["cgn_csv_sha256"] = hashlib.file_digest(csv_file, "sha256").hexdigest()
        source.seek(0)
        labels = {}
        names = cgn_names(source, labels)
        rows, _ = identity_review(census, names)
        source.seek(0)
        points = candidate_points(source, {ident for row in rows for ident in row["settlement_candidate_ids"]})
    importer_bytes = importer_file.read_bytes()
    starters = importer_starters(importer_bytes.decode("utf-8"))
    sources["importer_sha256"] = hashlib.sha256(importer_bytes).hexdigest()
    if output is not None:
        receipt = candidate_receipt(spatial_evidence(rows, points, polygons, starters), points, names,
                                    starters, populations, sources)
        with output.open("x", encoding="utf-8") as stream:
            json.dump(receipt, stream, sort_keys=True, indent=2, allow_nan=False)
            stream.write("\n")
        print("Evidence receipt:", len(receipt["candidates"]), "unreviewed distinct candidates; no selection created.")
        # Public-source-only record labels enable actual editorial identity review.
        print(json.dumps(public_review_summary(receipt, names, labels, starters, dict(census)), sort_keys=True, ensure_ascii=True))
    print(json.dumps({"geometry_sha256": hashes, "eligible_census_rows": len(rows),
                      **spatial_review(rows, points, polygons, starters)}, sort_keys=True))
    print("Point containment is corroboration only; all candidates remain unreviewed. No import.")


if __name__ == "__main__":
    if len(sys.argv) not in (3, 4):
        raise SystemExit("Usage: population_spatial_review.py SOURCE_DIRECTORY IMPORTER_FILE [NEW_EVIDENCE_FILE]")
    main(Path(sys.argv[1]), Path(sys.argv[2]), Path(sys.argv[3]) if len(sys.argv) == 4 else None)
