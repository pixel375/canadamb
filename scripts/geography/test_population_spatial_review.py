import unittest

from shapely.geometry import Polygon

from population_spatial_review import census_polygons, spatial_review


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
