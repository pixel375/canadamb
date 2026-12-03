import unittest

from municipality_crosswalk import crosswalk


def polygon(number, west, east, holes=()):
    ring = [[west, 50], [east, 50], [east, 52], [west, 52], [west, 50]]
    return {"type": "Feature", "properties": {"MUNI_NO": number, "MUNI_NAME": f"Fixture {number}", "MUNI_TYPE": "RM"},
            "geometry": {"type": "Polygon", "coordinates": [ring, *holes]}}


def review(*points):
    return {"csv_sha256": "a" * 64, "records": [
        {"id": f"T{i:04d}", "longitude": lon, "latitude": lat, "decision": "unreviewed"}
        for i, (lon, lat) in enumerate(points)
    ]}


class CrosswalkTest(unittest.TestCase):
    def test_interior_overlap_edge_hole_and_unmatched(self):
        hole = [[-99.8, 50.4], [-99.4, 50.4], [-99.4, 50.8], [-99.8, 50.8], [-99.8, 50.4]]
        features = [polygon(1, -100, -98, [hole]), polygon(2, -99, -97)]
        source = {"type": "FeatureCollection", "features": features}
        rows = crosswalk(review((-99.5, 51), (-98.5, 51), (-100, 51), (-99.6, 50.6), (-96, 51)), source, 2)
        self.assertEqual([r["status"] for r in rows], ["single_interior_candidate", "multiple_municipalities", "boundary_edge", "unmatched", "unmatched"])
        self.assertEqual([m["municipality_id"] for m in rows[1]["municipal_candidates"]], ["1", "2"])
        self.assertTrue(all(r["decision"] == "unreviewed" for r in rows))

    def test_incomplete_and_invalid_source_rejected(self):
        source = {"type": "FeatureCollection", "features": [polygon(1, -100, -98)]}
        with self.assertRaises(ValueError):
            crosswalk(review((-99, 51)), source, 2)
        with self.assertRaises(ValueError):
            crosswalk(review((-99, 51)), dict(source, exceededTransferLimit=True), 1)
        with self.assertRaises(ValueError):
            crosswalk(review((-99, 51)), dict(source, crs={"name": "EPSG:3857"}), 1)

    def test_explicit_wgs84_declaration_is_accepted_but_projected_coordinates_are_not(self):
        source = {"type": "FeatureCollection", "features": [polygon(1, -100, -98)]}
        for name in ("urn:ogc:def:crs:OGC:1.3:CRS84", "EPSG:4326", "urn:ogc:def:crs:EPSG::4326"):
            tagged = dict(source, crs={"type": "name", "properties": {"name": name}})
            self.assertEqual(crosswalk(review((-99, 51)), tagged, 1)[0]["status"], "single_interior_candidate")
        for name in ("EPSG:3857", "EPSG:26914", "unknown"):
            with self.assertRaises(ValueError):
                crosswalk(review((-99, 51)), dict(source, crs={"type": "name", "properties": {"name": name}}), 1)
        with self.assertRaises(ValueError):
            crosswalk(review((-99, 51)), dict(source, crs={"type": "name", "properties": {"name": []}}), 1)
        projected = {"type": "FeatureCollection", "features": [polygon(1, -11000000, -10900000)],
                     "crs": {"type": "name", "properties": {"name": "EPSG:4326"}}}
        with self.assertRaises(ValueError):
            crosswalk(review((-99, 51)), projected, 1)

    def test_invalid_polygon_quarantines_extent_without_claiming_containment(self):
        bad = polygon(1, -100, -98)
        bad["geometry"]["coordinates"] = [[[-100, 50], [-98, 52], [-100, 52], [-98, 50], [-100, 50]]]
        source = {"type": "FeatureCollection", "features": [bad, polygon(2, -99, -97)]}
        rows = crosswalk(review((-98.5, 51), (-99.5, 51), (-97.5, 51), (-96, 51)), source, 2)
        self.assertEqual([r["status"] for r in rows], ["invalid_geometry_review", "invalid_geometry_review", "single_interior_candidate", "unmatched"])
        self.assertEqual(rows[0]["invalid_geometry_ids"], ["1"])
        self.assertEqual(rows[1]["municipal_candidates"], [])
        self.assertEqual(rows[0]["municipal_candidates"][0]["municipality_id"], "2")

    def test_duplicate_geometry_for_same_municipality_not_two_municipalities(self):
        source = {"type": "FeatureCollection", "features": [polygon(1, -100, -98), polygon(1, -99, -97)]}
        self.assertEqual(crosswalk(review((-98.5, 51)), source, 2)[0]["status"], "single_interior_candidate")


if __name__ == "__main__":
    unittest.main()
