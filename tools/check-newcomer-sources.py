#!/usr/bin/env python3
"""Bounded, read-only official source reachability report; not a content review."""
import argparse
import datetime as dt
import hashlib
import http.client
import json
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

HOSTS = {
    "www.canada.ca", "www.international.gc.ca", "ircc.canada.ca",
    "www.ircc.canada.ca", "immigratemanitoba.com", "www.immigratemanitoba.com",
    "travel.gc.ca", "www.gov.mb.ca", "www.mpi.mb.ca", "www.edu.gov.mb.ca",
    "w05.international.gc.ca", "register.college-ic.ca", "lawsociety.mb.ca",
    "www.brandon.ca", "www.winnipeg.ca", "www.cbsa-asfc.gc.ca", "inspection.canada.ca",
}
BUCKETS = 7
MAX_REQUESTS = 24
MAX_BODY_BYTES = 512 * 1024
BASELINE = Path('docs/newcomer-source-fingerprints.json')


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


def load_baseline(path=BASELINE):
    if not path.exists():
        return {}
    data = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(data, dict) or any(
        not isinstance(url, str) or not allowed(url)
        or not isinstance(digest, str) or re.fullmatch(r"[0-9a-f]{64}", digest) is None
        for url, digest in data.items()
    ):
        raise ValueError("invalid reviewed source fingerprint baseline")
    return data


def fingerprint(response):
    # Never save a page body or hash a truncated document as a complete page.
    # Avoid accepting compressed representations as comparable HTML bytes.
    if response.headers.get("Content-Encoding", "identity").lower() != "identity":
        return None
    # A bounded read may return EOF without raising on a truncated fixed-length
    # response. Never compare that partial representation against a baseline.
    declared = response.headers.get("Content-Length")
    if declared is not None:
        if not re.fullmatch(r"[0-9]{1,10}", declared):
            return None
        if int(declared) > MAX_BODY_BYTES:
            return None
    body = response.read(MAX_BODY_BYTES + 1)
    if len(body) > MAX_BODY_BYTES or (declared is not None and len(body) != int(declared)):
        return None
    return hashlib.sha256(body).hexdigest()


def check(url, refs, baseline):
    result = {"url": url, "references": refs, "status": "review_required"}
    try:
        opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), BoundedRedirect())
        request = urllib.request.Request(url, headers={"User-Agent": "CanadaMB-source-review/1.0", "Accept-Encoding": "identity"})
        with opener.open(request, timeout=8) as response:
            result.update(http_status=response.status, final_url=response.geturl())
            if response.status == 200 and response.geturl() == url:
                digest = fingerprint(response)
                result["fingerprint_sha256"] = digest
                expected = baseline.get(url)
                if digest is None:
                    result["comparison"] = "unavailable"
                    result["status"] = "review_required"
                elif expected is None:
                    result["comparison"] = "no_reviewed_baseline"
                    result["status"] = "review_required"
                elif digest == expected:
                    result["comparison"] = "unchanged_bytes"
                    result["status"] = "reachable"
                else:
                    result["comparison"] = "changed_bytes"
                    result["status"] = "review_required"
    except urllib.error.HTTPError as exc:
        result["http_status"] = exc.code
        result["error"] = "HTTP error; manual review needed"
    except (urllib.error.URLError, TimeoutError, OSError, http.client.HTTPException) as exc:
        result["error"] = type(exc).__name__
    return result


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--bucket", type=int, choices=range(BUCKETS))
    parser.add_argument("--output", default="newcomer-source-review.json")
    parser.add_argument("--inventory-only", action="store_true")
    args = parser.parse_args()
    entries = inventory()
    baseline = load_baseline()
    bucket = args.bucket if args.bucket is not None else dt.datetime.now(dt.timezone.utc).date().toordinal() % BUCKETS
    # Inventory validation must cover every rotation, not only today's bucket.
    if any(len(entries[index::BUCKETS]) > MAX_REQUESTS for index in range(BUCKETS)):
        raise ValueError("source inventory exceeds per-run budget; revise bucket configuration")
    selected = entries[bucket::BUCKETS]
    if args.inventory_only:
        print(f"Validated {len(entries)} unique official URLs; {len(selected)} in bucket {bucket}.")
        return
    results = [check(url, refs, baseline) for url, refs in selected]
    report = {
        "checked_at_utc": dt.datetime.now(dt.timezone.utc).isoformat(),
        "bucket": bucket, "buckets": BUCKETS, "inventory_size": len(entries),
        "meaning": "Reachability and optional reviewed byte-fingerprint comparison only; not verification of legal facts, semantic content, or review dates.",
        "reviewed_baselines": sum(url in baseline for url, _ in entries),
        "results": results,
    }
    Path(args.output).write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(f"Checked {len(results)} of {len(entries)} URLs. Review required: "
          f"{sum(row['status'] != 'reachable' for row in results)}.")
    for row in results:
        if row["status"] != "reachable":
            print("Review:", ", ".join(row["references"]), row.get("comparison", row.get("error", "redirect or HTTP error")), row.get("http_status", ""))


if __name__ == "__main__":
    main()
