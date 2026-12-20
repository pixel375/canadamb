#!/usr/bin/env python3
"""Anonymous phase checks only. Never POST, follow redirects, or print bodies."""
import argparse
import json
import sys
import urllib.error
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET

HOSTS = ("canadamb.ca", "brandonmb.ca")
MAX_BODY = 50 * 1024 * 1024


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def fetch(host, path):
    opener = urllib.request.build_opener(NoRedirect())
    request = urllib.request.Request(
        f"https://{host}{path}",
        headers={"Cache-Control": "no-cache", "User-Agent": "CanadaMB-opening-check/1"},
    )
    try:
        response = opener.open(request, timeout=15)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        body = response.read(MAX_BODY + 1)
        if len(body) > MAX_BODY:
            raise ValueError("response exceeded size limit")
        return response.code, response.headers, body


def require(condition, host, label):
    if not condition:
        raise ValueError(f"{host}: {label} failed")


def audit(phase, property_enabled, get=fetch):
    for host in HOSTS:
        status, headers, body = get(host, "/")
        if phase == "private":
            require(status == 403 and b'name="preview_password"' in body, host, "password gate")
            status, _, body = get(host, "/robots.txt")
            require(status == 200 and b"Disallow: /\n" in body and b"Sitemap:" not in body, host, "private robots")
            for path in ("/register", "/account/messages", "/sitemap.xml"):
                status, _, _ = get(host, path)
                require(status == 403, host, "private route gate " + path)
            continue
        require(status == 200 and b'name="preview_password"' not in body, host, "public home")
        if phase != "indexing":
            require("noindex" in headers.get("X-Robots-Tag", "").lower(), host, "home noindex")
        else:
            require("noindex" not in headers.get("X-Robots-Tag", "").lower(), host, "indexable home")
        status, _, _ = get(host, "/marketplace")
        require(status == 200, host, "public marketplace")
        status, _, body = get(host, "/real-estate")
        require(status == 200 and (b"Public property advertisements are not open yet." not in body) == property_enabled, host, "real estate scope")
        status, _, _ = get(host, "/register")
        require(status == (404 if phase == "browse" else 200), host, "registration scope")
        for path in ("/account/messages", "/admin/readiness", "/account/messages/1/documents/1"):
            status, headers, _ = get(host, path)
            location = urllib.parse.urlsplit(urllib.parse.urljoin(f"https://{host}/", headers.get("Location", "")))
            expected = "/login" if host == "canadamb.ca" else "/auth/start"
            require(status in (302, 303) and location.scheme == "https" and location.netloc == host and location.path == expected, host, "guest authorization " + path)
        if host == "brandonmb.ca":
            status, headers, _ = get(host, "/auth/start")
            location = urllib.parse.urlsplit(headers.get("Location", ""))
            require(status in (302, 303) and location.scheme == "https" and location.netloc == "canadamb.ca" and location.path == "/oauth/authorize", host, "central SSO redirect")
        status, _, body = get(host, "/robots.txt")
        if phase != "indexing":
            require(status == 200 and b"Disallow: /\n" in body and b"Sitemap:" not in body, host, "non-indexing robots")
            status, headers, _ = get(host, "/sitemap.xml")
            require(status == 404 and "noindex" in headers.get("X-Robots-Tag", "").lower(), host, "sitemap withheld")
        else:
            require(status == 200 and f"Sitemap: https://{host}/sitemap.xml".encode() in body and b"Disallow: /account" in body and b"Disallow: /admin" in body, host, "indexing robots")
            status, _, body = get(host, "/sitemap.xml")
            require(status == 200, host, "public sitemap")
            # Standard sitemap XML contains only same-origin public URLs.
            require(b"<!DOCTYPE" not in body.upper() and b"<!ENTITY" not in body.upper(), host, "sitemap declaration")
            root = ET.fromstring(body)
            urls = root.findall("{http://www.sitemaps.org/schemas/sitemap/0.9}url/{http://www.sitemaps.org/schemas/sitemap/0.9}loc")
            require(bool(urls), host, "sitemap URLs")
            for item in urls:
                parts = urllib.parse.urlsplit(item.text or "")
                require(parts.scheme == "https" and parts.netloc == host and parts.path.lstrip("/").split("/", 1)[0] not in ("account", "admin", "auth", "oauth", "login", "register", "users", "api") and not parts.query and not parts.fragment, host, "public sitemap scope")
        status, _, body = get(host, "/app.webmanifest")
        require(status == 200 and isinstance(json.loads(body), dict), host, "PWA manifest")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("phase", choices=("private", "browse", "signup", "indexing"))
    parser.add_argument("property", choices=("true", "false"))
    args = parser.parse_args()
    if args.phase == "private" and args.property != "false":
        return 2
    try:
        audit(args.phase, args.property == "true")
    except (ValueError, OSError, ET.ParseError, UnicodeError, IndexError):
        # ValueError raised by parsers can contain response content. Do not
        # print arbitrary exception messages; only fixed audit failure status.
        print("Opening HTTP audit failed; no response content logged.", file=sys.stderr)
        return 1
    print(f"Both production hosts independently verified for {args.phase}.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
