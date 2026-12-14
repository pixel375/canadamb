"""Network-free tests for the diagnostic's output classification and privacy."""
import importlib.util
from pathlib import Path
import subprocess
import unittest
from unittest.mock import patch

path = Path(__file__).resolve().parents[2] / "tools/hostinger-connectivity.py"
spec = importlib.util.spec_from_file_location("connectivity", path)
probe = importlib.util.module_from_spec(spec)
spec.loader.exec_module(probe)


class ConnectivityTest(unittest.TestCase):
    def test_network_masks_addresses(self):
        self.assertEqual(probe.network("8.8.8.8"), "8.8.8.0/24")
        self.assertEqual(probe.network("2606:4700:abcd:1234::1"), "2606:4700:abcd::/48")
        for value in ("192.168.1.1", "not-an-ip", "8.8.8.8\nextra"):
            self.assertEqual(probe.network(value), "unavailable")

    def test_failure_stages(self):
        cases = [
            (0, "", "authenticated"),
            (255, "ssh: connect to host example port 22: Connection timed out", "tcp_timeout"),
            (255, "Connection refused", "tcp_refused"),
            (255, "Host key verification failed.", "host_key_failure"),
            (255, "Permission denied (publickey).", "authentication_failure"),
            (255, "debug1: Connection established.\nkex_exchange_identification: read: Connection reset", "ssh_negotiation_or_transport_failure"),
            (255, "Authenticated to example\nConnection reset", "authenticated_remote_or_transport_failure"),
            (255, "No route to host", "network_unreachable"),
            (255, "Could not resolve hostname example", "dns_failure"),
        ]
        for code, stderr, expected in cases:
            with self.subTest(expected=expected):
                self.assertEqual(probe.classify_ssh(code, stderr), expected)

    @patch.object(probe.subprocess, "run")
    def test_ssh_reports_only_masked_peer_and_fixed_phase(self, run):
        run.return_value = subprocess.CompletedProcess([], 0, "8.8.8.8\n", "private debug line")
        phase, peer, elapsed = probe.ssh_probe("example.invalid", 22, "test", "/key", "/known")
        self.assertEqual((phase, peer), ("authenticated", "8.8.8.0/24"))
        args = run.call_args.args[0]
        self.assertIn("StrictHostKeyChecking=yes", args)
        self.assertIn("BatchMode=yes", args)
        self.assertEqual(args[-1], 'printf "%s\\n" "${SSH_CONNECTION%% *}"')
        run.side_effect = subprocess.TimeoutExpired([], 25)
        self.assertEqual(probe.ssh_probe("example.invalid", 22, "test", "/key", "/known")[:2],
                         ("overall_timeout", "unavailable"))


if __name__ == "__main__":
    unittest.main()
