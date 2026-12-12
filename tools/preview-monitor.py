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


def probe(host):
    import urllib.error
    import urllib.request

    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            return None

    opener = urllib.request.build_opener(NoRedirect())
    request = urllib.request.Request(
        "https://" + host + "/", headers={"Cache-Control": "no-cache", "User-Agent": "CanadaMB-Preview-Check/1"}
    )
    try:
        try:
            response = opener.open(request, timeout=15)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return classify(response.code, b'name="preview_password"' in response.read(131072))
    except (OSError, urllib.error.URLError):
        return classify(None, False)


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
