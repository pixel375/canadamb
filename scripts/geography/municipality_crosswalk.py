#!/usr/bin/env python3
"""Review-only spatial crosswalk. Never modifies a database or approves a record."""
import argparse
from collections import Counter
import hashlib
import json
import math
import os
from pathlib import Path
import re

from shapely.geometry import Point, shape
from shapely.strtree import STRtree


def read_json(path, limit):
    with open(path, "rb") as stream:
        data = stream.read(limit + 1)
    if len(data) > limit:
        raise ValueError("Input exceeds review size limit")
    return json.loads(data), hashlib.sha256(data).hexdigest()


def crosswalk(review, boundaries, expected_count):
    if boundaries.get("type") != "FeatureCollection" or boundaries.get("exceededTransferLimit"):
        raise ValueError("Expected a complete GeoJSON feature collection")
    # ArcGIS can include a legacy named CRS even with outSR=4326.
    # GeoJSON positions remain longitude/latitude; accept only explicit
    # WGS84 identifiers and retain the independent Manitoba extent check.
    crs = boundaries.get("crs")
    if crs is not None:
        allowed = {
            "urn:ogc:def:crs:OGC:1.3:CRS84",
            "urn:ogc:def:crs:OGC::CRS84",
            "OGC:CRS84",
            "CRS84",
            "EPSG:4326",
            "urn:ogc:def:crs:EPSG::4326",
            "urn:ogc:def:crs:EPSG:6.6:4326",
            "http://www.opengis.net/def/crs/EPSG/0/4326",
            "http://www.opengis.net/def/crs/OGC/1.3/CRS84",
        }
        if (not isinstance(crs, dict) or crs.get("type") != "name"
                or not isinstance(crs.get("properties"), dict)
                or not isinstance(crs["properties"].get("name"), str)
                or crs["properties"]["name"] not in allowed):
            raise ValueError("Expected WGS84 longitude/latitude GeoJSON; unsupported CRS declaration")
    features = boundaries["features"]
    if not 1 <= expected_count <= 2000 or len(features) != expected_count:
        raise ValueError("Boundary count does not match source count")
    geometries, municipalities, metadata, invalid = [], [], {}, set()
    for feature in features:
        p = feature["properties"]
        number = p["MUNI_NO"]
        name, kind = p["MUNI_NAME"], p["MUNI_TYPE"]
        if type(number) is not int or not isinstance(name, str) or not name.strip() or not isinstance(kind, str) or not kind.strip():
            raise ValueError("Missing or invalid municipal identifier or label")
        key = str(number)
        entry = {"municipality_id": key, "name": name, "type": kind}
        if key in metadata and metadata[key] != entry:
            raise ValueError("Conflicting metadata for one municipality identifier")
        metadata[key] = entry
        geometry = shape(feature["geometry"])
        if geometry.geom_type not in ("Polygon", "MultiPolygon") or geometry.is_empty:
            raise ValueError("Missing or nonpolygonal municipality geometry; review source geometry")
        west, south, east, north = geometry.bounds
        if not all(math.isfinite(x) for x in geometry.bounds) or not (-103 <= west <= east <= -88 and 48 <= south <= north <= 61):
            raise ValueError("Unexpected geometry extent or coordinate reference system")
        # An invalid topology cannot prove containment. Its envelope is
        # only a conservative uncertainty filter, never a municipal match.
        if not geometry.is_valid:
            invalid.add(len(geometries))
            geometry = geometry.envelope
        geometries.append(geometry)
        municipalities.append(key)
    print('Invalid topology features quarantined:', len(invalid))
    index = STRtree(geometries)
    if not re.fullmatch(r"[0-9a-f]{64}", review["csv_sha256"]):
        raise ValueError("Missing candidate source checksum")
    records = review["records"]
    if not 1 <= len(records) <= 10000:
        raise ValueError("Unexpected candidate count")
    seen, result = set(), []
    for record in records:
        identifier = record["id"]
        if not isinstance(identifier, str) or not re.fullmatch(r"[A-Z0-9]{5}", identifier) or identifier in seen:
            raise ValueError("Invalid or repeated candidate identifier")
        seen.add(identifier)
        if record["decision"] != "unreviewed":
            raise ValueError("Expected an unreviewed candidate inventory")
        lon, lat = float(record["longitude"]), float(record["latitude"])
        if not (-102.1 <= lon <= -88.8 and 48.9 <= lat <= 60.1):
            raise ValueError("Invalid Manitoba candidate coordinate")
        point = Point(lon, lat)
        covered, interior, edge, uncertain = set(), set(), set(), set()
        for i in index.query(point):
            polygon, key = geometries[i], municipalities[i]
            if i in invalid:
                uncertain.add(key)
                continue
            if polygon.covers(point):
                covered.add(key)
                if polygon.contains(point):
                    interior.add(key)
                else:
                    edge.add(key)
        if uncertain:
            status = "invalid_geometry_review"
        elif not covered:
            status = "unmatched"
        elif len(covered) > 1:
            status = "multiple_municipalities"
        elif edge or not interior:
            status = "boundary_edge"
        else:
            status = "single_interior_candidate"
        result.append({
            "id": identifier,
            "status": status,
            "municipal_candidates": [metadata[key] for key in sorted(covered)],
            "invalid_geometry_ids": sorted(uncertain),
            "decision": "unreviewed",
        })
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("candidates", type=Path)
    parser.add_argument("boundaries", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("--expected-count", required=True, type=int)
    args = parser.parse_args()
    review, review_hash = read_json(args.candidates, 15_000_000)
    boundaries, boundary_hash = read_json(args.boundaries, 60_000_000)
    rows = crosswalk(review, boundaries, args.expected_count)
    output = {"csv_sha256": review["csv_sha256"], "candidate_file_sha256": review_hash,
              "boundary_file_sha256": boundary_hash, "boundary_feature_count": args.expected_count,
              "records": rows}
    # Exclusive, private output; never publish or overwrite existing evidence.
    with os.fdopen(os.open(args.output, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), "w", encoding="utf-8") as stream:
        json.dump(output, stream, ensure_ascii=False, indent=2)
    print("Boundary SHA-256:", boundary_hash)
    print("Boundary features:", args.expected_count)
    for status, count in sorted(Counter(row["status"] for row in rows).items()):
        print(status + ":", count)
    print("Review only; no municipal relationships or community records approved.")


if __name__ == "__main__":
    main()
