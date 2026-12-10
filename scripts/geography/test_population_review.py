"""Tests for the two-table, two-boundary Manitoba source review."""
import csv
import io
import unittest
import zipfile

from population_review import review_table


def archive(table, records):
    target = io.BytesIO()
    text = io.StringIO()
    columns = ["REF_DATE", "GEO", "DGUID", "Coordinate",
               "Population and dwelling counts (7): Population, 2021 [1]", "Symbols"]
    writer = csv.writer(text)
    writer.writerow(columns)
    for key, population, symbol in records:
        writer.writerow(("2021", "Same name", key, "101", population, symbol))
    writer.writerow([])
    writer.writerow(["Footnotes:"])
    with zipfile.ZipFile(target, "w") as z:
        z.writestr(f"{table}.csv", text.getvalue())
    target.seek(0)
    return target


def boundary(*ids):
    return {"features": [{"attributes": {"DGUID": key, "PRUID": "46"}} for key in ids]}


class PopulationReviewTest(unittest.TestCase):
    def test_cross_border_never_uses_national_total_or_other_province(self):
        data = archive("98100011", [
            ("2021S05100282", "2500", ""),
            ("2021S0511460282", "1999", ""),
            ("2021S0511470282", "501", ""),
            ("2021S05100012", "3000", ""),
            ("2021S0511470012", "3000", ""),
            ("2021S05100013", "2200", ""),
        ])
        result = review_table(data, "98100011",
                              boundary("2021S0511460282", "2021S0511460012", "2021S0511460013"))
        self.assertEqual(result["eligible"], 1)
        self.assertEqual(result["below_threshold"], 1)
        self.assertEqual(result["missing_count_row"], 1)
        self.assertEqual(result["used_manitoba_part"], 1)

    def test_designated_uses_exact_geography_and_preserves_equal_names(self):
        data = archive("98100012", [
            ("2021A0006460001", "2000", ""),
            ("2021A0006460002", "2500", ""),
            ("2021A0006460003", "1999", ""),
            ("2021A0006460004", "2200", "…"),
            ("2021A0006460005", "", ""),
            ("2021A0006470006", "5000", ""),
        ])
        result = review_table(data, "98100012", boundary(*(f"2021A000646000{i}" for i in range(1, 6))))
        self.assertEqual(result["eligible"], 2)
        self.assertEqual(result["below_threshold"], 1)
        self.assertEqual(result["incomplete_or_unknown"], 2)

    def test_duplicate_id_is_rejected(self):
        data = archive("98100012", [("2021A0006460001", "2000", "")] * 2)
        with self.assertRaisesRegex(ValueError, "Duplicate census geography"):
            review_table(data, "98100012", boundary("2021A0006460001"))

    def test_wrong_or_truncated_boundary_is_rejected(self):
        data = archive("98100012", [("2021A0006460001", "2000", "")])
        for wrong in (boundary("2021A0006470001"),
                      {**boundary("2021A0006460001"), "exceededTransferLimit": True}):
            with self.subTest(wrong=wrong), self.assertRaises(ValueError):
                review_table(data, "98100012", wrong)
