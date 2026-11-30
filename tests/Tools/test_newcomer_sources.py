"""Offline regression tests: no source requests leave the runner."""
import hashlib
import importlib.util
import io
import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

spec = importlib.util.spec_from_file_location(
    "source_monitor", Path(__file__).resolve().parents[2] / "tools/check-newcomer-sources.py"
)
monitor = importlib.util.module_from_spec(spec)
spec.loader.exec_module(monitor)

URL = "https://www.canada.ca/en/example.html"


class Response(io.BytesIO):
    status = 200

    def __init__(self, body=b"official page", url=URL, encoding="identity"):
        super().__init__(body)
        self.url = url
        self.headers = {"Content-Encoding": encoding}

    def geturl(self):
        return self.url


class SourceMonitorTest(unittest.TestCase):
    def test_host_allowlist_and_redirect_policy(self):
        self.assertTrue(monitor.allowed(URL))
        for url in (
            "http://www.canada.ca/example",
            "https://www.canada.ca.example.org/",
            "https://www.canada.ca@evil.example/",
            "https://user@www.canada.ca/",
            "https://www.canada.ca:444/",
            "https://127.0.0.1/",
        ):
            self.assertFalse(monitor.allowed(url), url)
        with self.assertRaises(monitor.urllib.error.URLError):
            monitor.BoundedRedirect().redirect_request(None, None, 302, "", {}, "https://evil.example/")

    def test_fingerprint_never_hashes_incomplete_or_encoded_body(self):
        self.assertEqual(monitor.fingerprint(Response()), hashlib.sha256(b"official page").hexdigest())
        self.assertIsNone(monitor.fingerprint(Response(b"x" * (monitor.MAX_BODY_BYTES + 1))))
        self.assertIsNone(monitor.fingerprint(Response(encoding="gzip")))

    def result(self, response, baseline):
        with patch.object(monitor.urllib.request, "build_opener") as build:
            build.return_value.open.return_value = response
            return monitor.check(URL, ["fixture"], baseline)

    def test_comparison_requires_independently_reviewed_baseline(self):
        digest = hashlib.sha256(b"official page").hexdigest()
        self.assertEqual(self.result(Response(), {})["comparison"], "no_reviewed_baseline")
        self.assertEqual(self.result(Response(), {})["status"], "review_required")
        self.assertEqual(self.result(Response(), {URL: digest})["comparison"], "unchanged_bytes")
        changed = self.result(Response(b"changed page"), {URL: digest})
        self.assertEqual(changed["comparison"], "changed_bytes")
        self.assertEqual(changed["status"], "review_required")
        self.assertEqual(self.result(Response(url=URL + "?new=1"), {})["status"], "review_required")
        self.assertEqual(self.result(Response(b"x" * (monitor.MAX_BODY_BYTES + 1)), {})["comparison"], "unavailable")

    def test_baseline_validates_urls_and_digests(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "baseline.json"
            self.assertEqual(monitor.load_baseline(path), {})
            path.write_text(json.dumps({URL: "a" * 64}))
            self.assertEqual(monitor.load_baseline(path), {URL: "a" * 64})
            for data in ({URL: "invalid"}, {"https://example.org": "a" * 64}, []):
                path.write_text(json.dumps(data))
                with self.assertRaises(ValueError):
                    monitor.load_baseline(path)


if __name__ == "__main__":
    unittest.main()
