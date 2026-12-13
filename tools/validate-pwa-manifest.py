"""Validate only public, host-specific install metadata; no network access."""

import json
import re
import sys

HOST_NAMES = {"canadamb.ca": "CanadaMB", "brandonmb.ca": "BrandonMB"}
COLOR = re.compile(r"#[0-9a-fA-F]{6}\Z")
ICON = re.compile(r"/pwa/icon/(192|512)\.png\?v=(2|[0-9a-f]{64})(&maskable=1)?\Z")


def validate(data, host):
    def require(condition, label):
        if not condition:
            raise ValueError(label)

    require(isinstance(data, dict), "manifest object")
    require(data.get("name") == HOST_NAMES[host] and data.get("short_name") == HOST_NAMES[host], "portal identity")
    require(data.get("id") == "/" and data.get("scope") == "/" and data.get("start_url") == "/", "manifest identity and scope")
    require(data.get("display") == "standalone", "standalone display")
    for field in ("theme_color", "background_color"):
        color = data.get(field)
        require(isinstance(color, str) and COLOR.fullmatch(color), field)
    entries = data.get("icons")
    require(isinstance(entries, list) and len(entries) in (2, 3), "icon count")
    versions = set()
    found = {}
    for entry in entries:
        require(isinstance(entry, dict), "icon object")
        url = entry.get("src")
        match = ICON.fullmatch(url) if isinstance(url, str) else None
        require(match is not None, "same-origin versioned icon URL")
        size, version, mask = match.groups()
        require(entry.get("sizes") == f"{size}x{size}" and entry.get("type") == "image/png", "declared icon dimensions/type")
        key = (size, bool(mask))
        require(key not in found, "duplicate icon")
        purpose = "maskable" if mask else ("any maskable" if size == "512" and version == "2" else "any")
        require(entry.get("purpose") == purpose, "icon purpose")
        found[key] = url
        versions.add(version)
    require(len(versions) == 1, "consistent icon versions")
    version = next(iter(versions))
    expected = {("192", False), ("512", False)}
    if version != "2":
        expected.add(("512", True))
    require(set(found) == expected, "complete default or custom icon set")
    return [(size, found[(size, mask)]) for size, mask in sorted(expected)]


def main():
    try:
        with open(sys.argv[1], encoding="utf-8") as source:
            data = json.load(source)
        icons = validate(data, sys.argv[2])
    except (ValueError, TypeError, KeyError, OSError):
        print("Manifest validation failed: expected host identity, scope, colors and complete versioned icon set.", file=sys.stderr)
        return 1
    for size, url in icons:
        print(f"{size}\t{url}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
