"""Append official >=2,000 named geography rows to the read-only evidence."""
import json
import sys
from pathlib import Path

from population_review import (
    POPULATION_TABLES, eligible_boundary_names, joined_counts, known_count,
)


def append_census_inventory(source_dir, receipt_path):
    census = []
    for table in POPULATION_TABLES:
        boundary = json.loads((source_dir / f"{table}.json").read_bytes())
        with (source_dir / f"{table}.zip").open("rb") as source:
            names = dict(eligible_boundary_names(source, table, boundary))
            source.seek(0)
            for dguid, record, _ in joined_counts(source, table, boundary):
                if dguid in names:
                    census.append({"dguid": dguid, "name": names[dguid], "population": known_count(record)})
    receipt = json.loads(receipt_path.read_bytes())
    receipt["census_inventory"] = sorted(census, key=lambda row: (row["name"].casefold(), row["dguid"]))
    receipt_path.write_text(json.dumps(receipt, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"Prepared {len(census)} public census geography rows for a read-only location comparison.")


if __name__ == "__main__":
    append_census_inventory(Path(sys.argv[1]), Path(sys.argv[2]))
