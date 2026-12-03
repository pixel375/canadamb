"""Exercise the actual deploy workflow argument prefix with OpenSSH-like joining.

No network access, credentials, remote files or production changes.
"""
import os
from pathlib import Path
import subprocess
import textwrap
import unittest

ROOT = Path(__file__).resolve().parents[2]
SHA = "a" * 40
MANIFEST = "5fad1141392973d841f36c9278641c03cf94c8c0c2ecc7d7cc4676378bc16e4d"
OTHER_RURAL = "921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3"


class SSHArgumentsTest(unittest.TestCase):
    def run_prefix(self, allow, manifest, sha=SHA):
        workflow = (ROOT / ".github/workflows/hostinger-deploy.yml").read_text()
        step = workflow.split("- name: Verify remote Git object, backup, preflight and approved activation", 1)[1]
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


if __name__ == "__main__":
    unittest.main()
