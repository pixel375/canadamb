"""Public editorial starter point receipt only; no production inventory or import."""
import hashlib
import json
import sys
from pathlib import Path

from population_identity_review import cgn_names, importer_starters, SETTLEMENT_TERMS
from population_review import name_key, starter_locations
from population_spatial_review import candidate_points


def main(root, seeder, importer):
    mapping = importer_starters(importer.read_text(encoding="utf-8"))
    seeds = starter_locations(seeder.read_text(encoding="utf-8"))
    by_slug = {slug: name_key(name) for name, slug in seeds.items()}
    if set(mapping.values()) != set(by_slug):
        raise ValueError("Starter mapping does not match editorial inventory")
    with (root / "cgn.zip").open("rb") as source:
        checksum = hashlib.file_digest(source, "sha256").hexdigest()
        source.seek(0)
        names = cgn_names(source)
        for ident, slug in mapping.items():
            if ident not in names or names[ident][0] != by_slug[slug] or names[ident][1] not in SETTLEMENT_TERMS:
                raise ValueError("Starter source identity mismatch")
        source.seek(0)
        points = candidate_points(source, set(mapping))
    print(json.dumps({"public_starter_point_receipt": {slug: {"source_id": ident,
        "latitude": points[ident][1], "longitude": points[ident][0]}
        for ident, slug in mapping.items()}, "cgn_archive_sha256": checksum}, sort_keys=True))


if __name__ == "__main__":
    main(*(Path(arg) for arg in sys.argv[1:]))
