"""Bounded phase-aware probes. No response bodies or signal output to logs."""

import os
import re


BASE_HOSTS = ("canadamb.ca", "brandonmb.ca")


def configured_hosts(extra=""):
    domains = tuple(sorted({host.strip() for host in extra.split(",") if host.strip()} - set(BASE_HOSTS)))
    if len(domains) > 12 or any(len(host) > 253 or not re.fullmatch(
        r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}", host
    ) for host in domains):
        raise ValueError("Invalid additional monitoring hostnames.")
    return BASE_HOSTS + domains


HOSTS = configured_hosts(os.environ.get("PRIVATE_MONITOR_ADDITIONAL_HOSTS", ""))


def classify(status, password_form):
    # A different 403 response does not prove the application's preview gate.
    if status == 403 and password_form is True:
        return "private"
    if status is not None and (200 <= status < 400):
        return "suspected_exposure"
    if status is None or status == 429 or 500 <= status <= 599:
        return "availability"
    return "gate_unconfirmed"


def classify_public(status, expected_portal, password_form, redirected=False):
    """Public home must identify the expected portal and not require a preview password."""
    if status is None or status == 429 or 500 <= status <= 599:
        return "availability"
    if redirected or (status is not None and 300 <= status < 400):
        return "gate_unconfirmed"
    if status == 200 and expected_portal is True and password_form is False:
        return "private"  # shared confirmed-healthy observation token
    return "gate_unconfirmed"


def incident(first, second=None, release_active=False):
    # Suspected exposure must never be suppressed by a release window.
    if "suspected_exposure" in (first, second):
        return "security_review"
    if first == "private" and second == "private":
        return "healthy"
    if first == "availability" and second == "availability":
        return "defer_availability" if release_active else "availability_review"
    if first == "gate_unconfirmed" or second == "gate_unconfirmed":
        return "gate_review"
    return "inconclusive"


def transition(previous, current):
    # No automatic security closure, no repeated alerts for unchanged signals.
    if previous == "security_review":
        return "retain_security_review"
    if current in ("inconclusive", "defer_availability"):
        return "no_change"
    if previous == current:
        return "no_change"
    if current == "healthy":
        return "recovery" if previous in ("availability_review", "gate_review") else "no_change"
    return "review"


def classify_robots(status, body, robots_header):
    if status is None or status == 429 or 500 <= status <= 599:
        return "availability"
    if status == 200:
        lines = {line.strip().lower() for line in body.splitlines() if line.strip()}
        # The private application has exactly one all-disallow group.
        if lines == {b"user-agent: *", b"disallow: /"} and "noindex" in robots_header.lower().split(","):
            return "private"
        return "suspected_exposure"
    return "gate_unconfirmed"


def fetch_details(host, path):
    import urllib.error
    import urllib.request

    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            return None

    opener = urllib.request.build_opener(NoRedirect())
    request = urllib.request.Request(
        "https://" + host + path, headers={"Cache-Control": "no-cache", "User-Agent": "CanadaMB-Preview-Check/1"}
    )
    try:
        try:
            response = opener.open(request, timeout=10)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            body = response.read(131073)
            if len(body) > 131072:
                body = body[:131072]
            header = response.headers.get("X-Robots-Tag", "")
            return response.code, body, ",".join(part.strip() for part in header.split(",")), response.headers.get("Location", "")
    except (OSError, urllib.error.URLError):
        return None, b"", "", ""


def fetch(host, path):
    return fetch_details(host, path)[:3]


def probe(host):
    results = []
    for path in ("/", "/account/messages"):
        status, body, _ = fetch(host, path)
        signal = classify(status, b'name="preview_password"' in body)
        if signal == "suspected_exposure":
            return signal
        results.append(signal)
    status, body, header = fetch(host, "/robots.txt")
    results.append(classify_robots(status, body, header))
    for signal in ("suspected_exposure", "gate_unconfirmed", "availability"):
        if signal in results:
            return signal
    return "private"


PHASES = ("private", "browse", "signup", "indexing")
PATHS = ("/", "/account/messages", "/admin/readiness", "/robots.txt", "/register", "/sitemap.xml")


def combine(signals):
    for value in ("suspected_exposure", "gate_unconfirmed", "availability"):
        if value in signals:
            return value
    return "private"


def status_signal(status, expected):
    if status is None or status == 429 or 500 <= status <= 599:
        return "availability"
    return "private" if status == expected else "gate_unconfirmed"


def classify_sample(host, phase, observations):
    import urllib.parse

    home, messages, admin, robots, register, sitemap = (observations[path] for path in PATHS)
    if phase == "private":
        return combine([classify(item[0], b'name="preview_password"' in item[1])
                        for item in (home, messages, admin, register, sitemap)]
                       + [classify_robots(*robots[:3])])
    status, body, header, _ = home
    brand = {BASE_HOSTS[0]: b"canadamb", BASE_HOSTS[1]: b"brandonmb"}.get(host)
    expected_portal = brand in body.lower() if brand else (
        b'href="https://' + host.encode("ascii") + b'/"' in body.lower()
    )
    signals = [classify_public(status, expected_portal, b'name="preview_password"' in body)]
    if status == 200 and ("noindex" in header.lower()) == (phase == "indexing"):
        signals.append("gate_unconfirmed" if phase == "indexing" else "suspected_exposure")
    for status, _, _, location in (messages, admin):
        if status is None or status == 429 or 500 <= status <= 599:
            signals.append("availability")
        elif 200 <= status < 300:
            signals.append("suspected_exposure")
        else:
            try:
                target = urllib.parse.urlsplit(urllib.parse.urljoin("https://" + host + "/", location))
            except ValueError:
                signals.append("gate_unconfirmed")
                continue
            expected = "/login" if host == HOSTS[0] else "/auth/start"
            signals.append("private" if status in (302, 303) and target.scheme == "https"
                           and target.netloc == host and target.path == expected else "gate_unconfirmed")
    signals.append(status_signal(register[0], 404 if phase == "browse" else 200))
    if phase == "browse" and register[0] == 200:
        signals.append("suspected_exposure")
    if phase != "indexing":
        signals.append(classify_robots(*robots[:3]))
        signals.append(status_signal(sitemap[0], 404))
        if sitemap[0] == 200:
            signals.append("suspected_exposure")
    else:
        robots_body = robots[1]
        signals.append(status_signal(robots[0], 200))
        if robots[0] == 200 and not all(token in robots_body for token in
                                      (("Sitemap: https://" + host + "/sitemap.xml").encode(),
                                       b"Disallow: /account", b"Disallow: /admin")):
            signals.append("gate_unconfirmed")
        signals.append(status_signal(sitemap[0], 200))
    return combine(signals)


def sample():
    from concurrent.futures import ThreadPoolExecutor

    # Each path is fetched once per observation regardless of candidate phase.
    with ThreadPoolExecutor(max_workers=6) as pool:
        requests = {(host, path): pool.submit(fetch_details, host, path) for host in HOSTS for path in PATHS}
        observations = {host: {path: requests[host, path].result() for path in PATHS} for host in HOSTS}
    return {phase: {host: classify_sample(host, phase, observations[host]) for host in HOSTS} for phase in PHASES}


def main():
    import json
    import sys
    import time

    started = int(time.time())
    first = sample()
    time.sleep(120)
    second = sample()
    # Hosting selects only the authorized stable phase. Anonymous responses
    # cannot determine authorization. Security findings in either sample stick.
    result = {phase: {host: incident(first[phase][host], second[phase][host]) for host in HOSTS}
              for phase in PHASES}
    with open(sys.argv[1], "x", encoding="utf-8") as output:
        json.dump({"started": started, "phases": result}, output)


if __name__ == "__main__":
    main()
