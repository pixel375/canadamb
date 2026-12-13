"""Bounded private-preview probes. No response bodies or signal output to logs."""

HOSTS = ("canadamb.ca", "brandonmb.ca")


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
    """Future public-mode policy; never selected by the private probe."""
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


def fetch(host, path):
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
                return response.code, b"", ""
            header = response.headers.get("X-Robots-Tag", "")
            return response.code, body, ",".join(part.strip() for part in header.split(","))
    except (OSError, urllib.error.URLError):
        return None, b"", ""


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


def main():
    import json
    import sys
    import time

    first = {host: probe(host) for host in HOSTS}
    # Do not wait to record a suspected security issue.
    if "suspected_exposure" in first.values():
        result = {host: incident(first[host]) for host in HOSTS}
    else:
        time.sleep(120)
        result = {host: incident(first[host], probe(host)) for host in HOSTS}
    with open(sys.argv[1], "x", encoding="utf-8") as output:
        json.dump(result, output)


if __name__ == "__main__":
    main()
