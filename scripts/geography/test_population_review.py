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


class StarterCrosswalkTest(unittest.TestCase):
    def test_exact_case_and_unicode_only_no_fuzzy_no_duplicate_assignment(self):
        from population_review import review_starter_overlap
        seeds = {"Brandon": "brandon", "St. Rose": "st-rose", "Café": "cafe"}
        candidates = [
            ("01", "BRANDON"), ("02", "Brandon"),
            ("03", "Saint Rose"), ("04", "Cafe\u0301"),
            ("05", "Unverified raw record"),
        ]
        self.assertEqual(review_starter_overlap(candidates, seeds), {
            "unique_seed_name_overlap_rows": 1,
            "ambiguous_seed_name_overlap_rows": 2,
            "no_seed_name_overlap_rows": 2,
        })

    def test_starter_parser_ignores_other_foreach_loops_and_preserves_slugs(self):
        from population_review import starter_locations
        source = """
        foreach ([
            ['portage-la-prairie', 'Portage la Prairie', 'city'],
            ['elkhorn', 'Elkhorn', 'rural community'],
        ] as [$slug, $name, $type]) {
            Location::firstOrCreate(['slug' => $slug], [
        foreach ([['not-a-location', 'Excluded', 'city']] as [$x, $y, $z]) {
        """
        self.assertEqual(starter_locations(source), {
            "Portage la Prairie": "portage-la-prairie", "Elkhorn": "elkhorn",
        })
        with self.assertRaises(ValueError):
            starter_locations(source.replace("Elkhorn", "Portage la Prairie"))

    def test_names_use_eligible_boundary_ids_not_csv_names(self):
        from population_review import eligible_boundary_names
        data = archive("98100011", [
            ("2021S05100001", "2000", ""), ("2021S0511460002", "1999", ""),
            ("2021S05100002", "3500", ""), ("2021S05100003", "2200", "…"),
        ])
        geography = boundary(*(f"2021S051146000{i}" for i in range(1, 4)))
        for i, feature in enumerate(geography["features"], 1):
            feature["attributes"]["PCNAME"] = f"Boundary Name {i}"
        self.assertEqual(eligible_boundary_names(data, "98100011", geography),
                         [("2021S0511460001", "Boundary Name 1")])


class CensusSubdivisionReviewTest(unittest.TestCase):
    def test_municipal_population_is_not_automatically_a_settlement_count(self):
        from population_review import review_subdivisions
        rows = [
            ("2021A00054600001", "2000", ""),
            ("2021A00054600002", "2011", ""),
            ("2021A00054600003", "3100", ""),
            ("2021A00054600004", "3200", ""),
            ("2021A00054600005", "5000", ""),
            ("2021A00054600006", "1900", ""),
            ("2021A00054600007", "", "…"),
            ("2021A00054700008", "9000", ""),
        ]
        names = ["Already covered", "Different town", "Same region", "Reserve area",
                 "Unknown category", "Small town", "Incomplete place", "Missing census row"]
        geography = boundary(*(f"2021A0005460000{i}" for i in range(1, 9)))
        for feature, name, kind in zip(geography["features"], names,
                                      ["CY", "T", "RM", "IRI", "ZZ", "VL", "VL", "NO"]):
            feature["attributes"].update(CSDTYPE=kind, CSDNAME=name)
        result = review_subdivisions(archive("98100002", rows), geography,
                                    [("different-geo-id", "Already covered")])
        self.assertEqual(result["boundaries"], 8)
        self.assertEqual(result["by_type"]["RM"]["at_or_above_threshold"], 1)
        self.assertEqual(result["by_type"]["IRI"]["at_or_above_threshold"], 1)
        self.assertEqual(result["by_type"]["ZZ"]["at_or_above_threshold"], 1)
        self.assertEqual(result["by_type"]["VL"]["below_threshold"], 1)
        self.assertEqual(result["by_type"]["VL"]["unknown_or_incomplete"], 1)
        self.assertEqual(result["by_type"]["NO"]["missing_count_row"], 1)
        self.assertEqual(result["city_town_village_rows"], {
            "exact_name_seen_in_other_geographies": 1,
            "no_exact_name_seen_in_other_geographies": 1,
        })
        self.assertNotIn("Different town", str(result))

    def test_public_subdivision_review_holds_reserve_and_area_rows_separately(self):
        from population_review import review_subdivisions
        records = [("2021A00054600001", "2500", ""), ("2021A00054600002", "3000", ""),
                   ("2021A00054600003", "3200", ""), ("2021A00054600004", "1999", ""),
                   ("2021A00054600005", "", "…")]
        geography = boundary(*(ident for ident, _, _ in records))
        for feature, name, kind in zip(geography["features"],
                                      ["Town fixture", "Reserve fixture", "Area fixture", "Small", "Unknown"],
                                      ["T", "IRI", "RM", "T", "IRI"]):
            feature["attributes"].update(CSDTYPE=kind, CSDNAME=name)
        result = review_subdivisions(archive("98100002", records), geography,
                                    [("centre-fixture", "Town fixture")], public_review=True)
        rows = result["public_subdivision_review"]
        self.assertEqual(len(rows), 3)
        self.assertEqual(rows[0]["related_centre_or_designated_place_ids"], ["centre-fixture"])
        self.assertEqual(rows[0]["decision"], "existing_centre_identity_review")
        self.assertEqual(rows[1]["decision"], "first_nation_reserve_identity_review")
        self.assertEqual(rows[2]["decision"], "area_not_settlement_count")
        self.assertNotIn("ids", result)
        self.assertNotIn("Unknown", str(rows))

    def test_wrong_province_or_invalid_type_is_rejected(self):
        from population_review import review_subdivisions
        for ident, kind in (("2021A00054700001", "CY"), ("2021A00054600001", None)):
            data = archive("98100002", [(ident, "2500", "")])
            geography = boundary(ident)
            geography["features"][0]["attributes"].update(CSDTYPE=kind, CSDNAME="Fixture")
            with self.subTest(ident=ident,kind=kind), self.assertRaises(ValueError):
                review_subdivisions(data, geography, [])

    def test_malformed_sibling_province_row_never_relaxes_manitoba_validation(self):
        from population_review import review_subdivisions

        def malformed_source(province):
            content = (
                'REF_DATE,GEO,DGUID,Coordinate,"Population and dwelling counts (8): Population, 2021 [1]",Symbols\n'
                '2021,Fixture,2021A00054600001,101,2000,\n'
                f'2021,"Broken"quote,2021A0005{province}00002,102,3000,\n'
            )
            target = io.BytesIO()
            with zipfile.ZipFile(target, "w") as raw:
                raw.writestr("98100002.csv", content)
            target.seek(0)
            return target

        geography = boundary("2021A00054600001")
        geography["features"][0]["attributes"].update(CSDTYPE="T", CSDNAME="Fixture")
        result = review_subdivisions(malformed_source("47"), geography, [])
        self.assertEqual(result["city_town_village_rows"]["no_exact_name_seen_in_other_geographies"], 1)
        with self.assertRaisesRegex(ValueError, "Cannot verify malformed subdivision row"):
            review_subdivisions(malformed_source("46"), geography, [])

    def test_flin_flon_nonexact_name_is_evidence_only_and_requires_both_ids(self):
        from population_review import review_subdivisions
        ident = "2021A00054621064"
        geography = boundary(ident)
        geography["features"][0]["attributes"].update(CSDTYPE="CY", CSDNAME="Flin Flon (Part)")
        def result(known):
            return review_subdivisions(archive("98100002", [(ident, "4940", "")]), geography, known)
        verified = result([("2021S0511460282", "Flin Flon")])
        self.assertEqual(verified["city_town_village_rows"]["no_exact_name_seen_in_other_geographies"], 1)
        self.assertEqual(verified["documented_city_name_variant_rows"], 1)
        self.assertEqual(result([("2021S0511469999", "Flin Flon")])["documented_city_name_variant_rows"], 0)
