import unittest

from shapely.geometry import Polygon

from population_held_identity_review import review


class HeldIdentityReviewTest(unittest.TestCase):
    def test_separates_same_name_reserve_settlement_and_outside_points(self):
        polygon = Polygon([(-100, 50), (-99, 50), (-99, 51), (-100, 51)])
        names = {"AAAAA": ("fixture", "Indian Reserve"), "BBBBB": ("fixture", "Northern Community"),
                 "CCCCC": ("other alias", "Community"), "DDDDD": ("fixture", "Locality")}
        labels = {key: value[0].title() for key, value in names.items()}
        points = {"AAAAA": (-99.5, 50.5), "BBBBB": (-98, 50.5),
                  "CCCCC": (-100, 50.5), "DDDDD": (-99.6, 50.6)}
        rows = review({"fixture": ("Fixture", "Other Alias")}, {"fixture": polygon},
                      names, labels, points, {"fixture": 2500})
        self.assertEqual([row["point_relationship"] for row in rows[0]["public_matches"]],
                         ["interior", "outside", "boundary", "interior"])
        self.assertEqual(rows[0]["decision"], "hold_for_identity_and_collision_review")
        self.assertEqual(rows[0]["public_matches"][0]["source_feature_class"], "Indian Reserve")
        self.assertNotIn("ids", rows[0])

    def test_missing_match_or_invalid_geometry_is_not_approval(self):
        rows = review({"a": ("No Match",), "b": ("Fixture",)}, {"a": None, "b": None},
                      {"AAAAA": ("fixture", "Local Urban District")}, {"AAAAA": "Fixture"},
                      {"AAAAA": (-99, 50)}, {"a": 2500, "b": 2500})
        self.assertEqual(rows[0]["public_matches"], [])
        self.assertEqual(rows[1]["public_matches"][0]["point_relationship"], "invalid_geometry")
        with self.assertRaises(ValueError):
            review({"a": ("No Match",)}, {"a": None}, {}, {}, {}, {"a": 1999})
