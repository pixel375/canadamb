"""Exercise the actual deploy workflow argument prefix with OpenSSH-like joining.

No network access, credentials, remote files or production changes.
"""
import os
from pathlib import Path
import subprocess
import tempfile
import textwrap
import unittest

ROOT = Path(__file__).resolve().parents[2]
SHA = "a" * 40
MANIFEST = "5fad1141392973d841f36c9278641c03cf94c8c0c2ecc7d7cc4676378bc16e4d"
OTHER_RURAL = "921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3"


class SSHArgumentsTest(unittest.TestCase):
    def run_prefix(self, allow, manifest, sha=SHA):
        workflow = (ROOT / ".github/workflows/hostinger-deploy.yml").read_text()
        step = workflow.split("- name: Verify remote Git object, preflight and approved activation", 1)[1]
        prefix = textwrap.dedent(step.split("run: |\n", 1)[1].split('          site="$HOME/domains/canadamb.ca"', 1)[0])
        # OpenSSH builds one command by joining arguments, without preserving
        # empty argv boundaries. Stop before any remote filesystem operation.
        script = """ssh() {
    while [[ $# -gt 0 && "$1" != bash ]]; do shift; done
    bash -c "$*"
}
""" + prefix + 'printf "%s|%s|%s|%s\\n" "$sha" "$allow" "${CANADAMB_APPROVED_FEATURE_MANIFEST-}" "${CANADAMB_APPROVED_OTHER_RURAL_MANIFEST-}"\nREMOTE\n'
        env = dict(os.environ, DEPLOY_SHA=sha, ALLOW_DATABASE_CHANGES=allow,
                   REVIEWED_FEATURE_MANIFEST=manifest, RUNNER_TEMP="/tmp",
                   SSH_PORT="22", SSH_USER="test", SSH_HOST="example.invalid")
        return subprocess.run(["bash", "-c", script], env=env, capture_output=True, text=True)

    def test_normal_update(self):
        result = self.run_prefix("false", "")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), SHA + "|false||")

    def test_reviewed_update(self):
        result = self.run_prefix("true", MANIFEST)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), SHA + "|true|" + MANIFEST + "|")

    def test_other_rural_update(self):
        result = self.run_prefix("true", OTHER_RURAL)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), SHA + "|true||" + OTHER_RURAL)

    def test_unsafe_or_unapproved_parameters_rejected(self):
        for allow, manifest, sha in [
            ("false", MANIFEST, SHA),
            ("false", OTHER_RURAL, SHA),
            ("true", "b" * 64, SHA),
            ("true", "; echo unsafe", SHA),
            ("false", "", "invalid"),
            ("maybe", "", SHA),
        ]:
            with self.subTest(allow=allow, manifest=manifest, sha=sha):
                self.assertNotEqual(self.run_prefix(allow, manifest, sha).returncode, 0)


class TransportRetryTest(unittest.TestCase):
    def run_step(self, workflow, start, end, statuses):
        source = (ROOT / workflow).read_text()
        step = source.split(start, 1)[1]
        if end:
            step = step.split(end, 1)[0]
        script = textwrap.dedent(step.split("run: |\n", 1)[1])
        # Skip local diagnostic SSH setup; exercise only the actual retry loop.
        loop = "for attempt in 1 2 3 4 5 6; do"
        self.assertIn(loop, script)
        script = loop + script.split(loop, 1)[1]
        prefix = """set -Eeuo pipefail
attempts=0
ssh() {
    cat >/dev/null
    attempts=$((attempts+1))
    echo "mock attempt $attempts"
    return "${statuses[$((attempts-1))]}"
}
sleep() { echo "mock delay $1"; }
"""
        script = "statuses=(" + " ".join(map(str, statuses)) + ")\n" + prefix + script
        env = dict(os.environ, DEPLOY_SHA=SHA, RUNNER_TEMP="/tmp", SSH_PORT="22",
                   SSH_USER="test", SSH_HOST="example.invalid", AUDIT_SHA=SHA,
                   REQUIRE_OTHER_RURAL="false")
        with tempfile.TemporaryDirectory() as directory:
            (Path(directory) / "audit.sh").write_text("disposable audit input\n")
            env["dir"] = directory
            return subprocess.run(["bash", "-c", script], env=env, capture_output=True, text=True)

    def test_only_transport_failure_retried_in_intake_and_read_only_audits(self):
        steps = [
            (".github/workflows/hostinger-deploy.yml", "- name: Create private Hostinger intake directory", "- name: Upload only reviewed public assets"),
            (".github/workflows/hostinger-503-diagnostic.yml", "- name: Validate configuration and connect read-only", None),
            (".github/workflows/hostinger-postdeploy-audit.yml", "- name: Verify deployed SHA, DB readiness, cron script and original public root", "          for host in canadamb.ca brandonmb.ca; do\n            result=$(curl"),
        ]
        for workflow, start, end in steps:
            for codes, expected, attempts in [([0], 0, 1), ([255, 0], 0, 2), ([255, 255, 0], 0, 3),
                                               ([255] * 5 + [0], 0, 6), ([255] * 6, 255, 6),
                                               ([1], 1, 1), ([255, 2], 2, 2)]:
                with self.subTest(workflow=workflow, codes=codes):
                    result = self.run_step(workflow, start, end, codes)
                    self.assertEqual(result.returncode, expected, result.stderr)
                    self.assertEqual(result.stdout.count("mock attempt "), attempts)
                    self.assertEqual([line for line in result.stdout.splitlines() if line.startswith("mock delay ")],
                                     [f"mock delay {attempt * 10}" for attempt in range(1, attempts)])


class ApprovalReceiptTest(unittest.TestCase):
    def git(self, *args):
        return subprocess.check_output(["git", *args], cwd=self.repo, text=True).strip()

    def commit(self, message):
        self.git("add", ".")
        self.git("commit", "-qm", message)
        sha = self.git("rev-parse", "HEAD")
        self.git("update-ref", "refs/remotes/origin/main", sha)
        return sha

    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.repo = Path(directory.name)
        self.git("init", "-q")
        self.git("config", "user.name", "QA")
        self.git("config", "user.email", "qa@example.test")
        (self.repo / "deploy").mkdir()
        (self.repo / "README").write_text("disposable test")
        self.base = self.commit("baseline")

    def resolve(self, allow="false", manifest="", sha=None):
        return subprocess.run(
            ["bash", str(ROOT / "deploy/resolve-feature-approval.sh")],
            cwd=self.repo,
            env=dict(os.environ, DEPLOY_SHA=sha or self.git("rev-parse", "HEAD"),
                     ALLOW_DATABASE_CHANGES=allow, REVIEWED_FEATURE_MANIFEST=manifest),
            capture_output=True, text=True)

    def receipt(self, value=OTHER_RURAL):
        (self.repo / "deploy/approved-other-rural-manifest").write_text(value + "\n")
        return self.commit("approval")

    def test_only_fresh_exact_receipt_activates_ordinary_dispatch(self):
        self.assertEqual(self.resolve().stdout.strip(), "manifest=\nallow=false")
        self.receipt()
        result = self.resolve()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "manifest=" + OTHER_RURAL + "\nallow=true")
        (self.repo / "README").write_text("next ordinary release")
        self.commit("ordinary update")
        result = self.resolve()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "manifest=\nallow=false")

    def test_consumed_receipt_removal_keeps_ordinary_dispatch(self):
        self.receipt()
        (self.repo / "deploy/approved-other-rural-manifest").unlink()
        self.commit("consume approval")
        result = self.resolve()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "manifest=\nallow=false")
        self.assertNotEqual(self.resolve("true", OTHER_RURAL).returncode, 0)

    def test_bad_receipt_and_stale_main_are_refused(self):
        self.receipt("b" * 64)
        self.assertNotEqual(self.resolve().returncode, 0)
        self.receipt()
        self.git("update-ref", "refs/remotes/origin/main", self.base)
        self.assertNotEqual(self.resolve().returncode, 0)

    def category_receipt(self, baseline=None, extra=False, altered=False):
        path = Path("database/migrations/2026_12_10_000044_add_hunting_trapping_listing_category.php")
        target = self.repo / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes((ROOT / path).read_bytes() + (b"\n" if altered else b""))
        if extra:
            (target.parent / "unreviewed.php").write_text("unreviewed")
        (self.repo / "deploy/approved-marketplace-category-base").write_text((baseline or self.base) + "\n")
        return self.commit("category approval")

    def test_category_receipt_only_authorizes_exact_single_migration(self):
        self.category_receipt()
        result = self.resolve()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "manifest=\nallow=true")
        (self.repo / "README").write_text("next ordinary release")
        self.commit("ordinary update")
        self.assertEqual(self.resolve().stdout.strip(), "manifest=\nallow=false")

    def test_category_receipt_refuses_conflicts_stale_main_and_wrong_base(self):
        self.category_receipt()
        self.assertNotEqual(self.resolve("true", MANIFEST).returncode, 0)
        self.git("update-ref", "refs/remotes/origin/main", self.base)
        self.assertNotEqual(self.resolve().returncode, 0)
        self.category_receipt(baseline="b" * 40)
        self.assertNotEqual(self.resolve().returncode, 0)

    def test_category_receipt_refuses_altered_migration(self):
        self.category_receipt(altered=True)
        self.assertNotEqual(self.resolve().returncode, 0)

    def test_category_receipt_refuses_additional_migration(self):
        self.category_receipt(extra=True)
        self.assertNotEqual(self.resolve().returncode, 0)

    def test_explicit_conflicting_or_unapproved_inputs_are_refused(self):
        self.assertNotEqual(self.resolve("true", OTHER_RURAL).returncode, 0)
        self.receipt()
        self.assertNotEqual(self.resolve("true", MANIFEST).returncode, 0)
        self.assertNotEqual(self.resolve("false", OTHER_RURAL).returncode, 0)
        result = self.resolve("true", OTHER_RURAL)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "manifest=" + OTHER_RURAL + "\nallow=true")


if __name__ == "__main__":
    unittest.main()
