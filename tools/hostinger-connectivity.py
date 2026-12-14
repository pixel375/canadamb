"""Bounded GitHub-runner connectivity diagnostics; never emit raw SSH output."""
import argparse
import ipaddress
import os
import re
import subprocess
import time
import urllib.error
import urllib.request


def network(value):
    try:
        address = ipaddress.ip_address(value.strip())
        if not address.is_global:
            return "unavailable"
        return str(ipaddress.ip_network(
            f"{address}/{24 if address.version == 4 else 48}", strict=False))
    except ValueError:
        return "unavailable"


def egress():
    # The external service sees only the ephemeral GitHub runner's public IP.
    # It is optional and never receives credentials or the hosting endpoint.
    try:
        with urllib.request.urlopen("https://api.ipify.org", timeout=5) as response:
            return network(response.read(80).decode("ascii"))
    except (OSError, UnicodeError, ValueError):
        return "unavailable"


def classify_ssh(code, stderr):
    if code == 0:
        return "authenticated"
    if "Host key verification failed" in stderr or "REMOTE HOST IDENTIFICATION HAS CHANGED" in stderr:
        return "host_key_failure"
    if "Permission denied" in stderr or "No more authentication methods" in stderr:
        return "authentication_failure"
    if re.search(r"connect to (?:host|address).*Connection timed out", stderr):
        return "tcp_timeout"
    if "Connection refused" in stderr:
        return "tcp_refused"
    if "No route to host" in stderr or "Network is unreachable" in stderr:
        return "network_unreachable"
    if "Could not resolve hostname" in stderr:
        return "dns_failure"
    if "Authenticated to " in stderr:
        return "authenticated_remote_or_transport_failure"
    if "Connection established" in stderr:
        return "ssh_negotiation_or_transport_failure"
    return "unclassified_failure"


def ssh_probe(host, port, user, key, known):
    start = time.monotonic()
    try:
        result = subprocess.run([
            "ssh", "-v", "-T", "-o", "BatchMode=yes", "-o", "ConnectTimeout=12",
            "-o", "ConnectionAttempts=1", "-o", "StrictHostKeyChecking=yes",
            "-o", f"UserKnownHostsFile={known}", "-o", "IdentitiesOnly=yes",
            "-i", key, "-p", str(port), f"{user}@{host}",
            'printf "%s\\n" "${SSH_CONNECTION%% *}"',
        ], stdin=subprocess.DEVNULL, capture_output=True, text=True, timeout=25)
        phase = classify_ssh(result.returncode, result.stderr)
        peer = network(result.stdout) if result.returncode == 0 else "unavailable"
    except subprocess.TimeoutExpired:
        phase, peer = "overall_timeout", "unavailable"
    except OSError:
        phase, peer = "local_ssh_unavailable", "unavailable"
    return phase, peer, round((time.monotonic() - start) * 1000)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def https_probe(host):
    start = time.monotonic()
    try:
        opener = urllib.request.build_opener(NoRedirect())
        request = urllib.request.Request(
            "https://" + host + "/", headers={"Cache-Control": "no-cache",
                                             "User-Agent": "CanadaMB-Connectivity/1"})
        try:
            response = opener.open(request, timeout=10)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            body = response.read(131073)
            state = ("private_gate" if response.code == 403 and len(body) <= 131072
                     and b'name="preview_password"' in body else f"http_{response.code}")
    except (OSError, urllib.error.URLError):
        state = "transport_failure"
    return state, round((time.monotonic() - start) * 1000)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--egress-only", action="store_true")
    parser.add_argument("--key")
    parser.add_argument("--known")
    args = parser.parse_args()
    print("Runner HTTPS egress network (approximate):", egress(), flush=True)
    if args.egress_only:
        return
    host = os.environ["SSH_HOST"]
    user = os.environ["SSH_USER"]
    port = int(os.environ["SSH_PORT"])
    if not re.fullmatch(r"[A-Za-z0-9.-]+", host) or not re.fullmatch(r"[A-Za-z0-9_-]+", user) or not 1 <= port <= 65535:
        raise SystemExit("Invalid configured SSH endpoint")
    if not args.key or not args.known:
        raise SystemExit("Missing SSH credentials paths")
    phase, peer, elapsed = ssh_probe(host, port, user, args.key, args.known)
    print(f"SSH phase={phase} elapsed_ms={elapsed} server_observed_peer_network={peer}", flush=True)
    for domain in ("canadamb.ca", "brandonmb.ca"):
        state, elapsed = https_probe(domain)
        print(f"HTTPS {domain} state={state} elapsed_ms={elapsed}", flush=True)
    # This is an observation, not an access/deployment audit or health pass.
    if phase != "authenticated":
        raise SystemExit(1)


if __name__ == "__main__":
    main()
