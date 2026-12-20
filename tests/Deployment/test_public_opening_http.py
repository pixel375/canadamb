import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("opening_http", pathlib.Path(__file__).resolve().parents[2] / "tools/check-public-opening-http.py")
http = importlib.util.module_from_spec(spec)
spec.loader.exec_module(http)


class OpeningHTTPTest(unittest.TestCase):
    def response(self, phase, property_enabled, host, path):
        if phase == "private":
            if path == "/robots.txt":
                return 200, {}, b"User-agent: *\nDisallow: /\n"
            return 403, {}, b'<input name="preview_password">'
        if path == "/":
            return 200, {} if phase == "indexing" else {"X-Robots-Tag": "noindex, nofollow"}, b"Home"
        if path == "/marketplace":
            return 200, {}, b"Listings"
        if path == "/real-estate":
            return 200, {}, b"Properties" if property_enabled else b"Public property advertisements are not open yet."
        if path == "/register":
            return (404 if phase == "browse" else 200), {}, b""
        if path in ("/account/messages", "/admin/readiness", "/account/messages/1/documents/1"):
            return 302, {"Location": "/login" if host == "canadamb.ca" else "/auth/start"}, b""
        if path == "/auth/start":
            return 302, {"Location": "https://canadamb.ca/oauth/authorize?fixture=1"}, b""
        if path == "/robots.txt":
            return 200, {}, (f"Disallow: /account\nDisallow: /admin\nSitemap: https://{host}/sitemap.xml\n".encode()
                              if phase == "indexing" else b"Disallow: /\n")
        if path == "/sitemap.xml":
            if phase != "indexing":
                return 404, {"X-Robots-Tag": "noindex, nofollow"}, b""
            return 200, {}, f'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://{host}</loc></url></urlset>'.encode()
        if path == "/app.webmanifest":
            return 200, {}, b'{"name":"fixture"}'
        raise AssertionError(path)

    def test_all_four_phases_and_both_property_scopes(self):
        for phase in ("private", "browse", "signup", "indexing"):
            for property_enabled in (False, True) if phase != "private" else (False,):
                http.audit(phase, property_enabled, lambda host, path: self.response(phase, property_enabled, host, path))

    def test_wrong_host_scope_or_exposed_private_content_fails(self):
        for path in ("/", "/register", "/account/messages", "/sitemap.xml", "/auth/start", "/real-estate"):
            def bad(host, requested):
                if host == "brandonmb.ca" and requested == path:
                    return 200, {}, b"unexpected"
                return self.response("indexing", False, host, requested)
            # Registration really expects 200, so wrong status specifically.
            def response(host, requested):
                if host == "brandonmb.ca" and requested == "/register" and path == "/register":
                    return 404, {}, b""
                if host == "brandonmb.ca" and requested == "/" and path == "/":
                    return 403, {}, b""
                return bad(host, requested)
            with self.subTest(path=path), self.assertRaises((ValueError, http.ET.ParseError)):
                http.audit("indexing", False, response)


if __name__ == "__main__":
    unittest.main()
