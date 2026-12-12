"""Pure classification for private preview monitoring; no requests or incident writes."""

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
