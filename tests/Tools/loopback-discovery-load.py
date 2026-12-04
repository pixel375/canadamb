"""Fixed loopback-only CI smoke, never a production capacity benchmark."""
import concurrent.futures
import http.client
import os
import statistics
import time
import xml.etree.ElementTree as ET

if os.environ.get("GITHUB_ACTIONS") != "true":
    raise SystemExit("Only run against disposable GitHub Actions server")

HOSTS = ("canadamb.localhost", "brandonmb.localhost")
PATHS = ("/", "/marketplace", "/businesses", "/community", "/events", "/jobs",
         "/news", "/faq", "/sitemap.xml", "/robots.txt", "/app.webmanifest", "/policies")


def fetch(item):
    host, path = item
    start = time.monotonic()
    connection = http.client.HTTPConnection("127.0.0.1", 8000, timeout=30)
    try:
        connection.request("GET", path, headers={"Host": host + ":8000", "Connection": "close"})
        response = connection.getresponse()
        headers_ms = (time.monotonic() - start) * 1000
        body = response.read(2_000_001)
        if response.status != 200 or not body or len(body) > 2_000_000:
            raise RuntimeError(f"{host}{path}: unexpected status/size {response.status}/{len(body)}")
        if path == "/sitemap.xml":
            root = ET.fromstring(body)
            urls = root.findall("{http://www.sitemaps.org/schemas/sitemap/0.9}url/{http://www.sitemaps.org/schemas/sitemap/0.9}loc")
            if len(urls) > 50000 or any(not url.text or "/policies" in url.text or "/account/" in url.text for url in urls):
                raise RuntimeError("Unexpected sitemap contents")
        if path == "/policies" and b"noindex, nofollow" not in body:
            raise RuntimeError("Draft policies must not be indexed")
        return host, path, headers_ms, (time.monotonic() - start) * 1000, len(body)
    finally:
        connection.close()


def main():
    requests = [(host, path) for _ in range(2) for host in HOSTS for path in PATHS]
    started = time.monotonic()
    with concurrent.futures.ThreadPoolExecutor(max_workers=6) as pool:
        samples = list(pool.map(fetch, requests))
    timings = sorted(sample[3] for sample in samples)
    elapsed = time.monotonic() - started
    p95 = timings[max(0, (95 * len(timings) + 99) // 100 - 1)]
    print(f"PASS: {len(timings)} read-only requests, 6 concurrent clients, "
          f"median={statistics.median(timings):.0f}ms p95={p95:.0f}ms elapsed={elapsed:.2f}s")
    # Sequential samples isolate route response time from the concurrent queue.
    # Three samples per fixed route, no additional hosts, no private/user data.
    for host in HOSTS:
        for path in PATHS:
            group = [fetch((host, path)) for _ in range(3)]
            print(f"ROUTE {host}{path} n=3 "
                  f"headers_median={statistics.median(s[2] for s in group):.0f}ms "
                  f"total_median={statistics.median(s[3] for s in group):.0f}ms "
                  f"bytes_median={statistics.median(s[4] for s in group):.0f}")
    print("Disposable runner only; no production capacity claim.")


if __name__ == "__main__":
    main()
