import unittest

from shapely.geometry import Polygon

from population_spatial_review import candidate_receipt, census_polygons, public_review_summary, spatial_evidence, spatial_review


class SpatialReviewTest(unittest.TestCase):
    def test_distinguishes_inside_edge_ambiguity_and_repeated_ids(self):
        polygon = Polygon([(-100, 50), (-99, 50), (-99, 51), (-100, 51)])
        def row(key, ids, areas=()):
            return {"census_dguid": key, "settlement_candidate_ids": ids, "area_candidate_ids": areas}
        rows = [
            row("a", ["NEW"]), row("b", ["NEW"]), row("c", ["OLD"]),
            row("d", ["EDGE"]), row("e", ["OUT"]), row("f", ["NEW", "OUT"]),
            row("g", ["NEW", "OLD"]), row("h", ["NEW"], ["AREA"]),
            row("i", []), row("j", ["NEW"]),
        ]
        points = {"NEW": (-99.5, 50.5), "OLD": (-99.6, 50.6),
                  "EDGE": (-100, 50.5), "OUT": (-98, 50.5)}
        polygons = {key: polygon for key in "abcdefghi"}
        polygons["j"] = None
        result = spatial_review(rows, points, polygons, {"OLD": "old"})
        self.assertEqual(result["spatial_review"], {
            "single_interior_unmapped_candidate": 2, "single_interior_starter_candidate": 1,
            "boundary_edge_review": 1, "no_interior_candidate": 1,
            "single_interior_with_name_ambiguity": 2, "multiple_interior_candidates": 1,
            "no_settlement_candidate": 1, "invalid_or_missing_geometry": 1,
        })
        self.assertEqual(result["distinct_unmapped_interior_candidate_ids"], 1)
        self.assertEqual(result["unmapped_ids_seen_in_multiple_census_rows"], 1)

    def test_receipt_deduplicates_ids_preserves_conflicts_and_never_approves(self):
        polygon = Polygon([(-100, 50), (-99, 50), (-99, 51), (-100, 51)])
        rows = [
            {"census_dguid": "a", "settlement_candidate_ids": ["NEW"], "area_candidate_ids": []},
            {"census_dguid": "b", "settlement_candidate_ids": ["NEW"], "area_candidate_ids": []},
            {"census_dguid": "c", "settlement_candidate_ids": ["NEW"], "area_candidate_ids": ["AREA"]},
            {"census_dguid": "d", "settlement_candidate_ids": ["OLD"], "area_candidate_ids": []},
            {"census_dguid": "e", "settlement_candidate_ids": ["EDGE"], "area_candidate_ids": []},
        ]
        points = {"NEW": (-99.5, 50.5), "OLD": (-99.6, 50.6), "EDGE": (-100, 50.5)}
        polygons = {row["census_dguid"]: polygon for row in rows}
        starters = {"OLD": "old"}
        names = {key: ("private fixture name", "Town") for key in points}
        populations = {key: {"table": "fixture", "population_2021": 2000} for key in polygons}
        evidence = spatial_evidence(rows, points, polygons, starters)
        receipt = candidate_receipt(evidence, points, names, starters, populations, {"fixture": "hash"})
        self.assertEqual(len(receipt["candidates"]), 1)
        candidate = receipt["candidates"][0]
        self.assertEqual(candidate["cgn_id"], "NEW")
        self.assertEqual(candidate["corroborated_geographies"], ["a", "b"])
        self.assertEqual(candidate["all_related_geographies"], ["a", "b", "c"])
        self.assertTrue(candidate["additional_identity_review_required"])
        self.assertEqual(candidate["decision"], "unreviewed")
        self.assertEqual(len(receipt["geographies"]), 5)
        self.assertNotIn("ids", receipt)
        self.assertNotIn("private fixture name", str(receipt))
        self.assertEqual(evidence, spatial_evidence(list(reversed(rows)), points, polygons, starters))
        with self.assertRaises(ValueError):
            spatial_evidence(rows + [rows[0]], points, polygons, starters)

    def test_public_review_summary_separates_settlements_from_administrative_names(self):
        names = {"AAAAA": ("fixture", "Locality"), "BBBBB": ("fixture", "Northern Community"),
                 "CCCCC": ("fixture", "Indian Reserve"), "DDDDD": ("other", "Rural Municipality")}
        receipt = {"candidates": [{"cgn_id": "AAAAA", "corroborated_geographies": ["example"]}]}
        labels = {key: value[0].title() for key, value in names.items()}
        result = public_review_summary(receipt, names, labels, {})
        self.assertEqual(result["public_candidate_review"], [{
            "cgn_id": "AAAAA", "official_source_name": "Fixture", "source_feature_class": "Locality",
            "census_geographies": ["example"], "same_name_other_settlement_ids": ["BBBBB"],
            "same_name_area_ids": ["CCCCC"], "decision": "unreviewed",
        }])
        self.assertEqual(result["cross_class_name_groups"], 1)
        self.assertEqual(result["public_source_inventory_by_class"]["Indian Reserve"], 1)
        self.assertNotIn("ids", result)
        with self.assertRaises(ValueError):
            public_review_summary({"candidates": receipt["candidates"] * 101}, names, labels, {})

    def test_held_rows_show_public_area_matches_without_approving_them(self):
        names = {"AAAAA": ("fixture", "Community"), "BBBBB": ("fixture", "Indian Reserve")}
        receipt = {"candidates": [], "geographies": [{
            "census_dguid": "example", "population_2021": 2500,
            "classification": "single_interior_with_name_ambiguity",
            "settlement_candidate_ids": ["AAAAA"], "area_candidate_ids": ["BBBBB"],
        }, {
            "census_dguid": "starter", "population_2021": 3000,
            "classification": "single_interior_starter_candidate",
            "settlement_candidate_ids": [], "area_candidate_ids": [],
        }]}
        result = public_review_summary(receipt, names, {"AAAAA": "Fixture", "BBBBB": "Fixture"}, {},
                                       {"example": "Fixture reserve", "starter": "Starter"})
        self.assertEqual(len(result["held_census_geographies"]), 1)
        row = result["held_census_geographies"][0]
        self.assertEqual(row["population_2021"], 2500)
        self.assertEqual(row["area_matches"][0]["class"], "Indian Reserve")
        self.assertEqual(row["decision"], "hold_for_identity_review")
        self.assertEqual(result["public_candidate_review"], [])
        self.assertNotIn("ids", result)

    def test_polygon_snapshot_requires_exact_ids_and_valid_coordinates(self):
        feature = {"type": "Feature", "properties": {"DGUID": "one", "PRUID": "46"},
                   "geometry": {"type": "Polygon", "coordinates": [[[-100, 50], [-99, 50], [-99, 51], [-100, 50]]]}}
        boundary = {"type": "FeatureCollection", "features": [feature]}
        self.assertTrue(census_polygons(boundary, {"one"})["one"].is_valid)
        with self.assertRaises(ValueError):
            census_polygons(boundary, {"two"})
        with self.assertRaises(ValueError):
            census_polygons({**boundary, "exceededTransferLimit": True}, {"one"})
        with self.assertRaises(ValueError):
            census_polygons({**boundary, "crs": {"type": "name", "properties": {"name": "EPSG:3857"}}}, {"one"})
