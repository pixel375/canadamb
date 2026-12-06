"""Test the exact embedded read-only audit annotation parser with synthetic data."""
import copy
import json
from pathlib import Path
import subprocess
import textwrap
import unittest

ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = (ROOT / ".github/workflows/hostinger-postdeploy-audit.yml").read_text()
CODE = textwrap.dedent(WORKFLOW.split('printf \'%s\\n\' "$assessment" | /usr/bin/php -r \'\n', 1)[1].split("\n          '\n", 1)[0])
SCAN = dict(schema_available=True, missing_files=0, invalid_references=0,
            old_unreferenced_files=0, unexpected_entries=0, rows_truncated=False,
            files_truncated=False, directory_symlink=False)
BASE = dict(operations={"observations": []}, staged={"blockers": []},
            availability={"approved_profile_flags_off": [], "retired_flags_on": []},
            media={key: copy.deepcopy(SCAN) for key in
                   ("marketplace", "private_properties", "business_media")},
            attachments=copy.deepcopy(SCAN))


class AssessmentAnnotationTest(unittest.TestCase):
    def run_parser(self, payload):
        result = subprocess.run(["php", "-r", CODE], input=payload,
                                text=True, capture_output=True, check=True)
        self.assertEqual(result.stderr, "")
        return result.stdout

    def test_clean_assessment_is_quiet(self):
        self.assertEqual(self.run_parser(json.dumps(BASE)), "")

    def test_warnings_are_fixed_and_cover_findings(self):
        data = copy.deepcopy(BASE)
        data["operations"]["observations"] = ["PRIVATE_FIXTURE\n::error::injected"]
        data["staged"]["blockers"] = ["PRIVATE_FIXTURE"]
        data["availability"]["retired_flags_on"] = ["PRIVATE_FIXTURE"]
        data["media"]["marketplace"]["missing_files"] = 1
        data["media"]["business_media"]["files_truncated"] = True
        data["attachments"]["directory_symlink"] = True
        out = self.run_parser(json.dumps(data))
        for expected in ("Operational observations", "blockers", "retired_flags_on",
                         "Marketplace: review missing_files", "Business media: review files_truncated",
                         "Message attachments: review directory_symlink"):
            self.assertIn(expected, out)
        self.assertNotIn("PRIVATE_FIXTURE", out)
        self.assertNotIn("::error::", out)
        self.assertEqual(len(out.splitlines()), 6)

    def test_incomplete_or_invalid_assessment_warns(self):
        self.assertIn("invalid", self.run_parser("not json"))
        self.assertIn("inventory unavailable", self.run_parser("{}"))
        data = copy.deepcopy(BASE)
        del data["attachments"]["rows_truncated"]
        self.assertIn("Message attachments: review rows_truncated", self.run_parser(json.dumps(data)))


if __name__ == "__main__":
    unittest.main()
