"""Synthetic contract checks for the read-only 2021 GeoSuite rehearsal."""
import csv
import io
import tempfile
import unittest
import zipfile
from pathlib import Path

from population_review import review


def table(header, rows):
    result = io.StringIO(newline="")
    writer = csv.writer(result)
    writer.writerow(header.split())
    writer.writerows(rows)
    return result.getvalue().encode("cp1252")


DPL = "PRuid DPLuid DPLdguid DPLname DPLpop_2021 DPLir_2021"
POP = (
    "PRuid POPCTRRAuid POPCTRRAPuid POPCTRRAPdguid "
    "POPCTRRAname POPCTRRAclass POPCTRRApop_2021 POPCTRRAir_2021 XPRuid"
)
CENTRES = [
    ["46", "0282", "460282", "2021S0511460282", "Flin Flon", "1", "4640", "0", "47"],
    ["47", "0282", "470282", "2021S0511470282", "Flin Flon", "1", "100", "0", "46"],
    ["46", "0999", "460999", "2021S0511460999", "Rural Manitoba", "4", "139900", "0", ""],
    ["46", "0001", "460001", "2021S0511460001", "Saint-André", "1", "1999", "0", ""],
]
DESIGNATED = [
    ["46", "460001", "2021A0006460001", "Shared name", "2000", "0"],
    ["46", "460002", "2021A0006460002", "Shared name", "2500", "0"],
    ["46", "460003", "2021A0006460003", "Below", "1999", "0"],
    ["46", "460004", "2021A0006460004", "Incomplete", "2200", "1"],
    ["46", "460005", "2021A0006460005", "Unknown", "", "0"],
]


class PopulationReviewTest(unittest.TestCase):
    def checked(self, centres=CENTRES, designated=DESIGNATED):
        with tempfile.TemporaryDirectory() as root:
            archive = Path(root) / "review.zip"
            with zipfile.ZipFile(archive, "w") as z:
                z.writestr("snapshot/centres.csv", table(POP, centres))
                z.writestr("snapshot/designated.csv", table(DPL, designated))
                z.writestr("snapshot/irrelevant.csv", b"not,population")
            return review(archive)

    def test_population_centre_uses_manitoba_part_and_skips_rural(self):
        result = self.checked()["population_centres"]
        self.assertEqual(result["eligible"], 1)
        self.assertEqual(result["below_threshold"], 1)
        self.assertEqual(result["excluded_rural"], 1)
        self.assertEqual(result["incomplete_or_unknown"], 0)

    def test_threshold_inclusive_names_not_deduplicated_unknown_separate(self):
        result = self.checked()["designated_places"]
        self.assertEqual(result["eligible"], 2)
        self.assertEqual(result["below_threshold"], 1)
        self.assertEqual(result["incomplete_or_unknown"], 2)

    def test_duplicate_stable_identifier_is_rejected(self):
        with self.assertRaises(ValueError):
            self.checked(designated=DESIGNATED + [DESIGNATED[0]])

    def test_ambiguous_geography_is_rejected(self):
        with self.assertRaises(ValueError):
            self.checked(centres=CENTRES + [
                ["46", "0282", "470282", "2021S0511470282", "Flin Flon", "1", "100", "0", "47"]
            ])
