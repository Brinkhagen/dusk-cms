from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import tempfile
import unittest
from unittest.mock import Mock

from demo_operator import Operator
from leases import CapacityError, LEASE_SECONDS, LeaseStore, PROVISION_SECONDS


class LeaseTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.store = LeaseStore(Path(self.temporary.name) / "demo.sqlite", bytes(32), capacity=2)

    def test_expiry_runs_from_issuance_and_cleanup_retries(self):
        a = self.store.reserve("studio", "192.0.2.1", 10)
        self.assertIsNone(self.store.resolve(a.id, 11))
        live = self.store.issue(a.id, 100)
        self.assertEqual(live.deadline, 100 + LEASE_SECONDS)
        self.assertIsNone(self.store.issue(a.id, 109))
        self.assertEqual(self.store.resolve(a.id, live.deadline - 1), live)
        self.assertIsNone(self.store.resolve(a.id, live.deadline))
        self.assertEqual(self.store.attempts_to_remove(live.deadline), [a.id])
        self.assertTrue(self.store.claim_removal(a.id, live.deadline))
        self.assertEqual(self.store.attempts_to_remove(live.deadline + 1), [a.id])
        self.assertTrue(self.store.claim_removal(a.id, live.deadline + 1))
        self.store.released(a.id)
        self.assertEqual(self.store.attempts_to_remove(live.deadline + 2), [])

    def test_capacity_is_serialized_across_concurrent_visitors(self):
        def try_reserving(index):
            try:
                return self.store.reserve("default", f"192.0.{index}.1", 50)
            except CapacityError:
                return None

        with ThreadPoolExecutor(max_workers=8) as pool:
            result = list(pool.map(try_reserving, range(1, 25)))
        self.assertEqual(sum(value is not None for value in result), 2)
        expired, spare = [value for value in result if value is not None]
        timestamp = expired.deadline
        self.assertIsNone(self.store.issue(expired.id, timestamp))
        self.assertTrue(self.store.claim_removal(expired.id, timestamp))
        with self.assertRaises(CapacityError):
            self.store.reserve("horizon", "192.0.2.1", timestamp)
        self.store.released(expired.id)
        self.assertNotEqual(self.store.reserve("horizon", "192.0.2.1", timestamp).id, spare.id)

    def test_operator_restart_preserves_live_leases_and_pending_reclamation(self):
        live = self.store.reserve("studio", "192.0.2.1", 10)
        abandoned = self.store.reserve("journal", "192.0.3.1", 10)
        issued = self.store.issue(live.id, 20)
        self.assertTrue(self.store.claim_removal(abandoned.id, 25, abandon=True))
        reopened = LeaseStore(Path(self.temporary.name) / "demo.sqlite", bytes(32), capacity=2)
        self.assertEqual(reopened.resolve(live.id, 30), issued)
        self.assertIsNone(reopened.resolve(abandoned.id, 30))
        self.assertEqual(reopened.attempts_to_remove(30), [abandoned.id])
        with self.assertRaises(CapacityError):
            reopened.reserve("horizon", "192.0.4.1", 30)
        reopened.released(abandoned.id)
        self.assertIsNotNone(reopened.reserve("horizon", "192.0.4.1", 30))

    def test_operator_reclaims_lost_guest_leases_without_touching_live_sessions(self):
        self.store.capacity = 3
        live = self.store.reserve("studio", "192.0.2.1", 10)
        lost = self.store.reserve("journal", "192.0.3.1", 10)
        unfinished = self.store.reserve("default", "192.0.4.1", 10)
        for lease in (live, lost):
            self.store.issue(lease.id, 20)
        runtime = Mock()
        runtime.alive.side_effect = lambda instance: instance == live.id
        Operator(self.store, runtime, Path(self.temporary.name), previews=False).recover()
        self.assertEqual(self.store.pending_instances(), [self.store.resolve(live.id, 30)])
        self.assertEqual({call.args[0] for call in runtime.remove.call_args_list}, {lost.id, unfinished.id})

    def test_network_budget_counts_failed_attempts_and_merges_mapped_addresses(self):
        now = 70
        for address in ("192.0.2.1", "::ffff:192.0.2.2", "192.0.2.3"):
            lease = self.store.reserve("journal", address, now)
            self.assertTrue(self.store.claim_removal(lease.id, now, abandon=True))
            self.store.released(lease.id)
        with self.assertRaises(CapacityError):
            self.store.reserve("journal", "192.0.2.254", now + PROVISION_SECONDS)
        self.assertIsNotNone(self.store.reserve("journal", "192.0.2.254", now + 3600))
        with self.assertRaises(ValueError):
            self.store.reserve("unknown", "192.0.2.2", now)
        with self.assertRaises(ValueError):
            self.store.reserve("journal", "fe80::1%host", now)


if __name__ == "__main__":
    unittest.main()
