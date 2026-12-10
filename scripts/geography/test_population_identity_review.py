import csv
import io
import unittest
from zipfile import ZipFile

from population_identity_review import cgn_names, identity_review, importer_starters, starter_reconciliation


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

    def test_starter_consistency_does_not_turn_candidate_into_approval(self):
        records = cgn_names(archive([
            ("AAAAA", "First", "Town", "Manitoba"),
            ("BBBBB", "Second", "Town", "Manitoba"),
            ("CCCCC", "Second", "Indian Reserve", "Manitoba"),
            ("DDDDD", "Third", "Rural Municipality", "Manitoba"),
            ("EEEEE", "Renamed", "Village", "Manitoba"),
            ("FFFFF", "New", "Town", "Manitoba"),
        ]))
        seeds = {"First": "first", "Second": "second", "Third": "third",
                 "Old": "old", "Missing": "missing"}
        mapping = importer_starters("""
            private const STARTERS = [
                'AAAAA' => 'first', 'BBBBB' => 'second', 'DDDDD' => 'third',
                'EEEEE' => 'old', 'GGGGG' => 'missing',
            ];
        """)
        census = [(str(i), name) for i, name in enumerate(
            ["First", "Second", "Third", "Old", "Renamed", "New", "Unknown"])]
        rows, _ = identity_review(census, records)
        result = starter_reconciliation(census, rows, records, seeds, mapping)
        self.assertEqual(result["source_consistency"], {
            "source_id_name_class_consistent": 2, "source_class_requires_review": 1,
            "source_name_requires_review": 1, "source_id_missing": 1,
        })
        self.assertEqual(result["census_overlap"], {
            "starter_name_and_single_mapped_id": 1, "starter_mapping_with_ambiguity": 1,
            "starter_name_mapping_not_in_settlement_candidates": 2,
            "mapped_id_without_matching_starter_name": 1,
            "single_candidate_without_starter_mapping": 1,
            "unresolved_without_starter_mapping": 1,
        })
        self.assertTrue(all(row["decision"] == "unreviewed" for row in rows))

    def test_duplicate_or_unmatched_starter_mappings_fail_closed(self):
        for source in [
            "private const STARTERS = ['AAAAA' => 'first', 'AAAAA' => 'second',];",
            "private const STARTERS = ['AAAAA' => 'first', 'BBBBB' => 'first',];",
            "private const STARTERS = ['AAAAA' => 'first'];",
        ]:
            with self.assertRaises(ValueError):
                importer_starters(source)
        with self.assertRaisesRegex(ValueError, "inventory differ"):
            starter_reconciliation([], [], {}, {"First": "first"}, {"AAAAA": "second"})
