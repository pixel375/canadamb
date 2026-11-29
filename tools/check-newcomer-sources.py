#!/usr/bin/env python3
"""Bounded, read-only official source reachability report; not a content review."""
import argparse
import datetime as dt
import json
import subprocess
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

HOSTS = {
    "www.canada.ca", "www.international.gc.ca", "ircc.canada.ca",
    "www.ircc.canada.ca", "immigratemanitoba.com", "www.immigratemanitoba.com",
    "travel.gc.ca", "www.gov.mb.ca", "www.mpi.mb.ca",
}
BUCKETS = 7
MAX_REQUESTS = 24


def allowed(url):
    try:
        p = urllib.parse.urlsplit(url)
        return (p.scheme == "https" and p.hostname in HOSTS and p.port in (None, 443)
                and p.username is None and p.password is None)
    except ValueError:
        return False


class BoundedRedirect(urllib.request.HTTPRedirectHandler):
    max_redirections = 3
    max_repeats = 1

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not allowed(newurl):
            raise urllib.error.URLError("redirect outside approved HTTPS hosts")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def inventory():
    config = json.loads(subprocess.check_output(
        ["php", "-r", 'echo json_encode(require "config/newcomers.php", JSON_THROW_ON_ERROR);'],
        text=True,
    ))
    entries = {}
    for key, source in config["sources"].items():
        entries.setdefault(source["url"], []).append("source:" + key)
    for key, country in config["countries"].items():
        for field in ("mission", "police"):
            if country.get(field):
                entries.setdefault(country[field], []).append("country:" + key + ":" + field)
    if any(not allowed(url) for url in entries):
        raise ValueError("unapproved source URL in repository inventory")
    return sorted(entries.items())


def check(url, refs):
    result = {"url": url, "references": refs, "status": "review_required"}
    try:
        opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), BoundedRedirect())
        request = urllib.request.Request(url, headers={"User-Agent": "CanadaMB-source-review/1.0"})
        with opener.open(request, timeout=8) as response:
            result.update(http_status=response.status, final_url=response.geturl())
            result["status"] = ("reachable" if response.status == 200 and response.geturl() == url
                                else "review_required")
    except urllib.error.HTTPError as exc:
        result["http_status"] = exc.code
        result["error"] = "HTTP error; manual review needed"
    except (urllib.error.URLError, TimeoutError, OSError) as exc:
        result["error"] = type(exc).__name__
    return result


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--bucket", type=int, choices=range(BUCKETS))
    parser.add_argument("--output", default="newcomer-source-review.json")
    parser.add_argument("--inventory-only", action="store_true")
    args = parser.parse_args()
    entries = inventory()
    bucket = args.bucket if args.bucket is not None else dt.datetime.now(dt.timezone.utc).date().toordinal() % BUCKETS
    selected = entries[bucket::BUCKETS]
    if len(selected) > MAX_REQUESTS:
        raise ValueError("source inventory exceeds per-run budget; revise bucket configuration")
    if args.inventory_only:
        print(f"Validated {len(entries)} unique official URLs; {len(selected)} in bucket {bucket}.")
        return
    results = [check(url, refs) for url, refs in selected]
    report = {
        "checked_at_utc": dt.datetime.now(dt.timezone.utc).isoformat(),
        "bucket": bucket, "buckets": BUCKETS, "inventory_size": len(entries),
        "meaning": "Reachability only; not verification of legal facts, page content, or review dates.",
        "results": results,
    }
    Path(args.output).write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(f"Checked {len(results)} of {len(entries)} URLs. Review required: "
          f"{sum(row['status'] != 'reachable' for row in results)}.")
    for row in results:
        if row["status"] != "reachable":
            print("Review:", ", ".join(row["references"]), row.get("http_status", row.get("error", "redirect")))


if __name__ == "__main__":
    main()
