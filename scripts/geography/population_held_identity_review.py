"""Bounded public-source coordinate/alias review; never a selection or approval."""
import json
import sys
from pathlib import Path

from shapely.geometry import Point

from population_identity_review import cgn_names
from population_review import boundary_ids, joined_counts, known_count, name_key, THRESHOLD
from population_spatial_review import candidate_points, census_polygons

# Exact qualifying 2021 reserve DGUIDs from 48926145922, cross-checked with ISC CWB.
# Aliases are research terms only, not accepted display names or proof of identity.
RESERVES = {
    "2021A00054608069": ("Sandy Bay 5", "Sandy Bay", "Sandy Bay Ojibway First Nation"),
    "2021A00054619050": ("Fort Alexander 3", "Fort Alexander", "Sagkeeng", "Sagkeeng First Nation"),
    "2021A00054619059": ("Peguis 1B", "Peguis", "Peguis First Nation"),
    "2021A00054621043": ("Opaskwayak Cree Nation 21E", "Opaskwayak", "Opaskwayak Cree Nation"),
    "2021A00054622048": ("Garden Hill First Nation", "Garden Hill"),
    "2021A00054622052": ("Cross Lake 19A", "Cross Lake", "Pimicikamak", "Cross Lake First Nation"),
    "2021A00054622058": ("Norway House 17", "Norway House", "Norway House Cree Nation"),
    "2021A00054622059": ("Nelson House 170", "Nelson House", "Nisichawayasihk", "Nisichawayasihk Cree Nation"),
    "2021A00054622063": ("Split Lake 171", "Split Lake", "Tataskweyak", "Tataskweyak Cree Nation"),
    "2021A00054622800": ("Wasagamack", "Wasagamack First Nation"),
    "2021A00054622801": ("St. Theresa Point", "St. Theresa Point First Nation"),
}
LUDS = {
    "2021A0006460067": ("Mitchell",),
    "2021S0511461411": ("Mitchell",),
    "2021A0006460071": ("Lorette",),
    "2021S0511461373": ("Lorette",),
}


def matched_ids(aliases, names):
    keys = {name_key(alias) for alias in aliases}
    return sorted(ident for ident, (key, _) in names.items() if key in keys)


def describe_match(ident, polygon, points, names, labels):
    lon, lat = points[ident]
    point = Point(lon, lat)
    relationship = ("invalid_geometry" if polygon is None else
                    "interior" if polygon.contains(point) else
                    "boundary" if polygon.covers(point) else "outside")
    return {"cgn_id": ident, "official_source_name": labels[ident],
            "source_feature_class": names[ident][1], "latitude": lat, "longitude": lon,
            "point_relationship": relationship}


def review(geographies, polygons, names, labels, points, counts):
    records = []
    for dguid, aliases in sorted(geographies.items()):
        count = counts[dguid]
        if count is None or count < THRESHOLD:
            raise ValueError("Held geography no longer meets the reference population threshold")
        matches = matched_ids(aliases, names)
        records.append({"census_dguid": dguid, "population_2021": count,
                        "research_names": list(aliases),
                        "public_matches": [describe_match(ident, polygons[dguid], points, names, labels)
                                           for ident in matches],
                        "decision": "hold_for_identity_and_collision_review"})
    return records


def main(root):
    geographies = {**RESERVES, **LUDS}
    polygons, counts = {}, {}
    for table in ("98100011", "98100012", "98100002"):
        boundary = json.loads((root / f"{table}.json").read_bytes())
        expected = set(geographies) & boundary_ids(table, boundary)
        with (root / f"{table}.zip").open("rb") as source:
            for dguid, record, _ in joined_counts(source, table, boundary):
                if dguid in expected:
                    counts[dguid] = known_count(record) if record is not None else None
        geometry = json.loads((root / f"{table}-geometry.json").read_bytes())
        if table == "98100002":
            # Request exactly the eleven reserve polygons, not all subdivision shapes.
            polygons.update(census_polygons(geometry, set(RESERVES)))
        else:
            all_polygons = census_polygons(geometry, boundary_ids(table, boundary))
            polygons.update({dguid: all_polygons[dguid] for dguid in expected})
    if set(counts) != set(geographies) or set(polygons) != set(geographies):
        raise ValueError("Held geography inventory differs from reviewed reference")
    with (root / "cgn.zip").open("rb") as source:
        labels = {}
        names = cgn_names(source, labels)
        expected = {ident for aliases in geographies.values() for ident in matched_ids(aliases, names)}
        if len(expected) > 200:
            raise ValueError("Too many alias matches")
        source.seek(0)
        points = candidate_points(source, expected)
    print(json.dumps({"held_public_coordinate_review": review(geographies, polygons, names, labels, points, counts),
                      "scope": "Public-source exact names and point relationships only; no canonical identity, selection or approval."},
                     ensure_ascii=True, sort_keys=True, allow_nan=False))


if __name__ == "__main__":
    if len(sys.argv) != 2:
        raise SystemExit("Usage: population_held_identity_review.py SOURCE_DIRECTORY")
    main(Path(sys.argv[1]))
