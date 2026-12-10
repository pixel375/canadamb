import csv
import io
import unittest
from zipfile import ZipFile

from population_identity_review import cgn_names, identity_review


def archive(rows):
    target = io.BytesIO()
    text = io.StringIO()
    writer = csv.writer(text)
    writer.writerow(("CGNDB ID", "Geographical Name", "Generic Term", "Province - Territory"))
    writer.writerows(rows)
    with ZipFile(target, "w") as output:
        output.writestr("fixture.csv", text.getvalue())
    target.seek(0)
    return target


class IdentityReviewTest(unittest.TestCase):
    def test_exact_name_candidates_never_approve_or_treat_areas_as_settlements(self):
        records = cgn_names(archive([
            ("ABCDE", "Brandon", "City", "Manitoba"),
            ("FGHIJ", "Same", "Town", "Manitoba"),
            ("KLMNO", "Same", "Indian Reserve", "Manitoba"),
            ("PQRST", "Area", "Rural Municipality", "Manitoba"),
            ("UVWXY", "Other", "Town", "Saskatchewan"),
            ("ZZZZZ", "Other", "Lake", "Manitoba"),
            ("AAAAA", "Café", "Village", "Manitoba"),
        ]))
        rows, counts = identity_review([
            ("one", "BRANDON"), ("two", "Same"), ("three", "Area"),
            ("four", "Other"), ("five", "Cafe\u0301"), ("six", "St. Brandon"),
        ], records)
        self.assertEqual(counts, {
            "ambiguous_or_cross_class_name": 1,
            "area_name_only": 1,
            "single_settlement_name_candidate": 2,
            "unmatched": 2,
        })
        self.assertEqual(rows[1]["settlement_candidate_ids"], ["FGHIJ"])
        self.assertEqual(rows[1]["area_candidate_ids"], ["KLMNO"])
        self.assertTrue(all(row["decision"] == "unreviewed" for row in rows))

    def test_duplicate_names_preserve_multiple_identifiers(self):
        records = cgn_names(archive([
            ("AAAAA", "Same", "Town", "Manitoba"),
            ("BBBBB", "Same", "Village", "Manitoba"),
        ]))
        rows, counts = identity_review([("one", "Same"), ("two", "Same")], records)
        self.assertEqual(counts, {"ambiguous_or_cross_class_name": 2})
        self.assertEqual(rows[0]["settlement_candidate_ids"], ["AAAAA", "BBBBB"])

    def test_conflicting_identifier_rejected(self):
        with self.assertRaisesRegex(ValueError, "Conflicting CGN identifier"):
            cgn_names(archive([
                ("AAAAA", "First", "Town", "Manitoba"),
                ("AAAAA", "Second", "Town", "Manitoba"),
            ]))
