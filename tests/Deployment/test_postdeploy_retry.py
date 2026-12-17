"""Exercise exact read-only audit retry policy using only synthetic CLI responses."""
import copy
import json
import os
from pathlib import Path
import subprocess
import tempfile
import textwrap
import unittest

ROOT = Path(__file__).resolve().parents[2]
AUDIT = (ROOT / ".github/workflows/hostinger-postdeploy-audit.yml").read_text()
RETRY = (ROOT / ".github/workflows/hostinger-readonly-audit-retry.yml").read_text()
LOOP = textwrap.dedent("          all_connect_timeouts=1\n" +
                       AUDIT.split("          all_connect_timeouts=1\n", 1)[1]
                       .split("          for host in canadamb.ca brandonmb.ca;", 1)[0])
SCRIPT = textwrap.dedent(RETRY.split("        run: |\n", 1)[1])
SHA = "a" * 40
REPO = "pixel375/canadamb"
PREFIX = "/repos/" + REPO
RUN = PREFIX + "/actions/runs/73"
REF = PREFIX + "/git/ref/heads/main"
JOBS_URL = RUN + "/jobs?filter=latest&per_page=100"
AUDIT_JOB = PREFIX + "/actions/jobs/84"
MARKER = "CANADAMB_READONLY_AUDIT_CONNECT_TIMEOUT_EXHAUSTED"
RECEIPT = "2026-12-17T12:34:56.1234567Z ##[error]" + MARKER + "\n"
TIMEOUT = "ssh: connect to host example.invalid port 65002: Connection timed out"
BASE_RUN = dict(id=73, path=".github/workflows/hostinger-deploy.yml",
                event="workflow_dispatch", head_sha=SHA, head_branch="main",
                head_repository={"full_name": REPO}, repository={"full_name": REPO},
                status="completed", conclusion="failure", run_attempt=1)
JOBS = {"jobs": [
    dict(id=81, name="Verify SHA, CI and build exact assets without production secrets",
         status="completed", conclusion="success"),
    dict(id=82, name="Approved private Hostinger production-prelaunch update",
         status="completed", conclusion="success"),
    dict(id=83, name="Independent PWA metadata and private-access audit / inspect",
         status="completed", conclusion="success"),
    dict(id=84, name="Independent exact-SHA database and prelaunch audit / verify",
         status="completed", conclusion="failure"),
]}
RERUN = ["api", "--method", "POST", AUDIT_JOB + "/rerun", "--silent"]

# The fake CLI implements only the expected read endpoints and one recorded
# write. Unexpected commands fail; no credentials, real API, SSH or hosting.
FAKE_GH = """#!/usr/bin/env python3
import json
import os
from pathlib import Path
import sys

data = json.loads(Path(os.environ["FIXTURE"]).read_text())
calls = Path(os.environ["CALLS"])
previous = [json.loads(line) for line in calls.read_text().splitlines()]
args = sys.argv[1:]
with calls.open("a") as out:
    out.write(json.dumps(args) + "\\n")
prefix = "/repos/pixel375/canadamb"
run = prefix + "/actions/runs/73"
ref = prefix + "/git/ref/heads/main"
job = prefix + "/actions/jobs/84"
if args == ["api", run]:
    print(json.dumps(data.get("run_after", data["run"]) if args in previous else data["run"]))
elif args == ["api", ref]:
    sha = data.get("main_after", data["main"]) if args in previous else data["main"]
    print(json.dumps({"object": {"sha": sha}}))
elif args == ["api", run + "/jobs?filter=latest&per_page=100"]:
    print(json.dumps(data["jobs"]))
elif args == ["api", job + "/logs"]:
    print(data["log"], end="")
elif args != ["api", "--method", "POST", job + "/rerun", "--silent"]:
    sys.exit(97)
"""


class TimeoutMarkerTest(unittest.TestCase):
    def exercise(self, code, stderr, mixed=False):
        prefix = """set -Eeuo pipefail
attempts=0
ssh() {
    cat >/dev/null
    attempts=$((attempts+1))
    printf 'attempt %s\\n' "$attempts"
    if [[ "$MIXED" == 1 && "$attempts" == 2 ]]; then
        printf 'Permission denied (publickey).\\n' >&2
    elif [[ -n "$FAKE_STDERR" ]]; then
        printf '%s\\n' "$FAKE_STDERR" >&2
    fi
    return "$FAKE_EXIT"
}
sleep() { :; }
"""
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            (directory / "audit.sh").write_text("disposable audit\n")
            env = dict(os.environ, dir=tmp, SSH_PORT="65002", SSH_USER="test",
                       SSH_HOST="example.invalid", AUDIT_SHA=SHA, REQUIRE_OTHER_RURAL="false",
                       FAKE_EXIT=str(code), FAKE_STDERR=stderr, MIXED=str(int(mixed)))
            return subprocess.run(["bash", "-c", prefix + LOOP], env=env,
                                  capture_output=True, text=True, timeout=10)

    def test_only_six_unambiguous_connection_timeouts_arm_retry(self):
        result = self.exercise(255, TIMEOUT)
        self.assertEqual(result.returncode, 255, result.stderr)
        self.assertEqual(result.stdout.count("attempt "), 11)  # six mock + five warnings
        self.assertEqual(result.stdout.count("::error::" + MARKER), 1)

    def test_authentication_mixed_remote_and_success_do_not_arm(self):
        for code, stderr, mixed in [
            (255, "Permission denied (publickey).", False),
            (255, TIMEOUT, True), (255, TIMEOUT + "\nremote error", False),
            (1, TIMEOUT, False), (0, "", False),
        ]:
            with self.subTest(code=code, stderr=stderr, mixed=mixed):
                result = self.exercise(code, stderr, mixed)
                self.assertEqual(result.returncode, code, result.stderr)
                self.assertNotIn(MARKER, result.stdout)


class DispatchPolicyTest(unittest.TestCase):
    def fixture(self):
        return dict(run=copy.deepcopy(BASE_RUN), main=SHA,
                    jobs=copy.deepcopy(JOBS), log=RECEIPT)

    def exercise(self, params, expected, **env_overrides):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            fixture, calls, mock = root / "fixture.json", root / "calls", root / "gh"
            fixture.write_text(json.dumps(params))
            calls.write_text("")
            mock.write_text(FAKE_GH)
            mock.chmod(0o700)
            env = dict(os.environ, PATH=tmp + os.pathsep + os.environ["PATH"],
                       GITHUB_REPOSITORY=REPO, TARGET_SHA=SHA, RUN_ID="73",
                       GH_TOKEN="synthetic-test-only", FIXTURE=str(fixture), CALLS=str(calls))
            env.update(env_overrides)
            result = subprocess.run(["bash", "-c", SCRIPT], env=env,
                                    capture_output=True, text=True, timeout=10)
            actions = [json.loads(line) for line in calls.read_text().splitlines()]
            writes = [args for args in actions if "--method" in args]
            self.assertEqual(writes, [RERUN] if expected else [], result.stderr + result.stdout)
            if expected:
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(actions[-1], RERUN)
                self.assertEqual(actions.count(["api", RUN]), 2)
                self.assertEqual(actions.count(["api", REF]), 2)
                self.assertIn("success remains unverified", result.stdout)
            self.assertNotIn(MARKER, result.stdout)
            return result, actions

    def test_only_readonly_audit_job_is_retried_once(self):
        self.exercise(self.fixture(), True)

    def test_untrusted_stale_or_second_attempt_never_retried(self):
        for key, value in [
            ("run_attempt", 2), ("event", "push"), ("path", ".github/workflows/other.yml"),
            ("head_branch", "feature"), ("head_sha", "b" * 40),
            ("head_repository", {"full_name": "other/fork"}),
            ("repository", {"full_name": "other/repo"}), ("status", "in_progress"),
            ("conclusion", "success"), ("id", 74),
        ]:
            with self.subTest(key=key, value=value):
                fixture = self.fixture()
                fixture["run"][key] = value
                result, actions = self.exercise(fixture, False)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(actions, [["api", RUN]])

    def test_activation_pwa_or_multiple_failures_never_retried(self):
        for index in (0, 1, 2):
            fixture = self.fixture()
            fixture["jobs"]["jobs"][index]["conclusion"] = "failure"
            self.exercise(fixture, False)
        fixture = self.fixture()
        fixture["jobs"]["jobs"][3]["conclusion"] = "success"
        self.exercise(fixture, False)

    def test_only_exact_runner_annotation_qualifies(self):
        for log in [
            "ssh: connect to host example.invalid: Connection timed out\n",
            "2026-12-17T12:34:56.1234567Z echo '::error::" + MARKER + "'\n",
            RECEIPT.rstrip() + " additional text\n",
            "private fixture output\n##[error]Wrong active release\n",
        ]:
            fixture = self.fixture()
            fixture["log"] = log
            self.exercise(fixture, False)

    def test_stale_main_or_changed_run_during_review_never_retried(self):
        fixture = self.fixture()
        fixture["main"] = "b" * 40
        self.exercise(fixture, False)
        fixture = self.fixture()
        fixture["main_after"] = "b" * 40
        self.exercise(fixture, False)
        fixture = self.fixture()
        fixture["run_after"] = dict(BASE_RUN, run_attempt=2, status="in_progress")
        self.exercise(fixture, False)

    def test_malformed_environment_never_calls_gh(self):
        result, calls = self.exercise(self.fixture(), False, TARGET_SHA="invalid")
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(calls, [])


if __name__ == "__main__":
    unittest.main()
