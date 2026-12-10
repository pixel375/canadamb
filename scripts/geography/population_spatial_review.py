"""Review exact-name candidates against census polygons; no selection or import."""
import csv
import hashlib
import io
import json
import math
import sys
from collections import Counter
from pathlib import Path
from zipfile import ZipFile

from shapely.geometry import Point, shape

from population_identity_review import cgn_names, identity_review, importer_starters
from population_review import POPULATION_TABLES, boundary_ids, eligible_boundary_names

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


def spatial_review(rows, points, polygons, starters):
    counts = Counter()
    interior_unmapped = Counter()
    for row in rows:
        candidates = row["settlement_candidate_ids"]
        polygon = polygons[row["census_dguid"]]
        if not candidates:
            status = "no_settlement_candidate"
        elif polygon is None:
            status = "invalid_or_missing_geometry"
        else:
            inside, edge = [], []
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
                interior_unmapped[inside[0]] += 1
        counts[status] += 1
    return {
        "spatial_review": dict(sorted(counts.items())),
        "distinct_unmapped_interior_candidate_ids": len(interior_unmapped),
        "unmapped_ids_seen_in_multiple_census_rows": sum(n > 1 for n in interior_unmapped.values()),
    }


def main(root, importer_file):
    census, polygons, hashes = [], {}, {}
    for table in POPULATION_TABLES:
        boundary = json.loads((root / f"{table}.json").read_bytes())
        with (root / f"{table}.zip").open("rb") as source:
            census.extend(eligible_boundary_names(source, table, boundary))
        geometry = (root / f"{table}-geometry.json").read_bytes()
        hashes[table] = hashlib.sha256(geometry).hexdigest()
        polygons.update(census_polygons(json.loads(geometry), boundary_ids(table, boundary)))
    with (root / "cgn.zip").open("rb") as source:
        names = cgn_names(source)
        rows, _ = identity_review(census, names)
        source.seek(0)
        points = candidate_points(source, {ident for row in rows for ident in row["settlement_candidate_ids"]})
    starters = importer_starters(importer_file.read_text(encoding="utf-8"))
    print(json.dumps({"geometry_sha256": hashes, "eligible_census_rows": len(rows),
                      **spatial_review(rows, points, polygons, starters)}, sort_keys=True))
    print("Point containment is corroboration only; all candidates remain unreviewed. No import.")


if __name__ == "__main__":
    if len(sys.argv) != 3:
        raise SystemExit("Usage: population_spatial_review.py SOURCE_DIRECTORY IMPORTER_FILE")
    main(Path(sys.argv[1]), Path(sys.argv[2]))
