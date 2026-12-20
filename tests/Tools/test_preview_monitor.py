import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location(
    "preview_monitor", Path(__file__).resolve().parents[2] / "tools/preview-monitor.py"
)
monitor = importlib.util.module_from_spec(spec)
spec.loader.exec_module(monitor)


class PreviewMonitorTest(unittest.TestCase):
    def test_private_requires_actual_password_form(self):
        self.assertEqual("private", monitor.classify(403, True))
        self.assertEqual("gate_unconfirmed", monitor.classify(403, False))
        self.assertEqual("gate_unconfirmed", monitor.classify(404, False))

    def test_exposure_never_suppressed(self):
        for status in (200, 204, 301, 302):
            signal = monitor.classify(status, False)
            self.assertEqual("security_review", monitor.incident(signal, release_active=True))

    def test_transient_failure_and_release_window(self):
        self.assertEqual("inconclusive", monitor.incident("availability", "private"))
        self.assertEqual("availability_review", monitor.incident("availability", "availability"))
        self.assertEqual("defer_availability", monitor.incident("availability", "availability", True))
        self.assertEqual("availability", monitor.classify(None, False))
        self.assertEqual("availability", monitor.classify(503, False))

    def test_future_public_policy_requires_expected_portal_without_redirect_or_gate(self):
        self.assertEqual("private", monitor.classify_public(200, True, False))
        self.assertEqual("gate_unconfirmed", monitor.classify_public(200, False, False))
        self.assertEqual("gate_unconfirmed", monitor.classify_public(403, True, True))
        self.assertEqual("gate_unconfirmed", monitor.classify_public(302, True, False))
        self.assertEqual("gate_unconfirmed", monitor.classify_public(200, True, False, True))
        self.assertEqual("availability", monitor.classify_public(503, False, False))
        self.assertEqual("suspected_exposure", monitor.classify(200, False))

    def test_robots_requires_exact_disallow_and_noindex(self):
        valid = b"User-agent: *\nDisallow: /\n"
        self.assertEqual("private", monitor.classify_robots(200, valid, "noindex,nofollow"))
        self.assertEqual("suspected_exposure", monitor.classify_robots(200, valid + b"Sitemap: https://example.test/sitemap.xml\n", "noindex"))
        self.assertEqual("suspected_exposure", monitor.classify_robots(200, valid, "index"))
        self.assertEqual("suspected_exposure", monitor.classify_robots(200, b"User-agent: *\nAllow: /\n", "noindex"))
        self.assertEqual("availability", monitor.classify_robots(503, b"", ""))
        self.assertEqual("gate_unconfirmed", monitor.classify_robots(302, b"", ""))

    def test_probe_checks_account_route_and_robots_not_only_homepage(self):
        gated = (403, b'<input name="preview_password">', "noindex")
        robots = (200, b"User-agent: *\nDisallow: /\n", "noindex,nofollow")
        with patch.object(monitor, "fetch", side_effect=[gated, gated, robots]) as fetch:
            self.assertEqual("private", monitor.probe("canadamb.ca"))
            self.assertEqual(["/", "/account/messages", "/robots.txt"], [call.args[1] for call in fetch.call_args_list])
        with patch.object(monitor, "fetch", side_effect=[gated, (200, b"fixture", ""), robots]):
            self.assertEqual("suspected_exposure", monitor.probe("canadamb.ca"))

    def test_phase_selection_and_protected_routes(self):
        host = "canadamb.ca"
        sample = {
            "/": (200, b"CanadaMB", "noindex", ""),
            "/account/messages": (302, b"", "", "/login"),
            "/admin/readiness": (302, b"", "", "/login"),
            "/register": (404, b"", "noindex", ""),
            "/robots.txt": (200, b"User-agent: *\nDisallow: /\n", "noindex", ""),
            "/sitemap.xml": (404, b"", "noindex", ""),
        }
        self.assertEqual("private", monitor.classify_sample(host, "browse", sample))
        self.assertEqual("suspected_exposure", monitor.classify_sample(host, "private", sample))
        self.assertEqual("gate_unconfirmed", monitor.classify_sample(host, "signup", sample))
        sample["/register"] = (200, b"", "", "")
        self.assertEqual("private", monitor.classify_sample(host, "signup", sample))
        self.assertEqual("suspected_exposure", monitor.classify_sample(host, "browse", sample))
        sample["/"] = (200, b"CanadaMB", "", "")
        sample["/robots.txt"] = (200, b"Disallow: /account\nDisallow: /admin\nSitemap: https://canadamb.ca/sitemap.xml", "", "")
        sample["/sitemap.xml"] = (200, b"<xml/>", "", "")
        self.assertEqual("private", monitor.classify_sample(host, "indexing", sample))
        sample["/account/messages"] = (200, b"unexpected", "", "")
        self.assertEqual("suspected_exposure", monitor.classify_sample(host, "indexing", sample))

    def test_recovery_requires_two_observations_and_security_remains_open(self):
        self.assertEqual("inconclusive", monitor.incident("private"))
        self.assertEqual("healthy", monitor.incident("private", "private"))
        self.assertEqual("recovery", monitor.transition("availability_review", "healthy"))
        self.assertEqual("retain_security_review", monitor.transition("security_review", "healthy"))
        self.assertEqual("no_change", monitor.transition("availability_review", "availability_review"))


if __name__ == "__main__":
    unittest.main()
