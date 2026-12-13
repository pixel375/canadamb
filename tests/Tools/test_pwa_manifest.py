import copy
import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location(
    "pwa_manifest", Path(__file__).resolve().parents[2] / "tools/validate-pwa-manifest.py"
)
manifest = importlib.util.module_from_spec(spec)
spec.loader.exec_module(manifest)


class PwaManifestTest(unittest.TestCase):
    def fixture(self, custom=False):
        version = "a" * 64 if custom else "2"
        data = {
            "id": "/", "name": "CanadaMB", "short_name": "CanadaMB",
            "display": "standalone", "scope": "/", "start_url": "/",
            "theme_color": "#123456", "background_color": "#abcdef",
            "icons": [
                {"src": f"/pwa/icon/192.png?v={version}", "sizes": "192x192", "type": "image/png", "purpose": "any"},
                {"src": f"/pwa/icon/512.png?v={version}", "sizes": "512x512", "type": "image/png", "purpose": "any" if custom else "any maskable"},
            ],
        }
        if custom:
            data["icons"].append({"src": f"/pwa/icon/512.png?v={version}&maskable=1", "sizes": "512x512", "type": "image/png", "purpose": "maskable"})
        return data

    def test_default_and_custom_icon_sets(self):
        for custom in (False, True):
            data = self.fixture(custom)
            self.assertEqual(3 if custom else 2, len(manifest.validate(data, "canadamb.ca")))
            data["name"] = data["short_name"] = "BrandonMB"
            self.assertEqual(3 if custom else 2, len(manifest.validate(data, "brandonmb.ca")))

    def test_identity_scope_and_color_fail_closed(self):
        for key, value in (("name", "Other"), ("short_name", "Other"), ("scope", "/account"), ("id", "/other"), ("start_url", "https://other.test"), ("theme_color", "red"), ("display", "browser")):
            with self.subTest(key=key):
                data = self.fixture()
                data[key] = value
                with self.assertRaises(ValueError):
                    manifest.validate(data, "canadamb.ca")

    def test_icon_urls_and_metadata_fail_closed(self):
        for src in ("https://other.test/pwa/icon/192.png?v=2", "//other.test/pwa/icon/192.png?v=2", "/pwa/icon/192.png?v=2&other=1", "/pwa/icon/192.png?v=2&maskable=1", "/pwa/icon/512.png?v=2", "/pwa/icon/192.png?v=" + "b" * 64):
            with self.subTest(src=src):
                data = self.fixture()
                data["icons"][0]["src"] = src
                with self.assertRaises(ValueError):
                    manifest.validate(data, "canadamb.ca")
        for change in ("missing_mask", "wrong_purpose", "duplicate", "wrong_size", "wrong_type"):
            with self.subTest(change=change):
                data = self.fixture(True)
                if change == "missing_mask":
                    data["icons"].pop()
                elif change == "wrong_purpose":
                    data["icons"][2]["purpose"] = "any"
                elif change == "duplicate":
                    data["icons"][2] = copy.deepcopy(data["icons"][1])
                elif change == "wrong_size":
                    data["icons"][0]["sizes"] = "512x512"
                else:
                    data["icons"][0]["type"] = "image/svg+xml"
                with self.assertRaises(ValueError):
                    manifest.validate(data, "canadamb.ca")


if __name__ == "__main__":
    unittest.main()
