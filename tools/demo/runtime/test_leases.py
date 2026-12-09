from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import sqlite3
import tempfile
import unittest
from unittest.mock import Mock

from demo_operator import Operator
from leases import CapacityError, ExistingLease, IDLE_SECONDS, LEASE_SECONDS, LeaseStore, PROVISION_SECONDS


class LeaseTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.store = LeaseStore(Path(self.temporary.name) / "demo.sqlite", bytes(32), capacity=2)

    def test_expiry_runs_from_issuance_and_cleanup_retries(self):
        a = self.store.reserve("dusk", "192.0.2.1", 10)
        self.assertIsNone(self.store.resolve(a.id, 11))
        live = self.store.issue(a.id, 100)
        self.assertEqual(live.deadline, 100 + LEASE_SECONDS)
        self.assertIsNone(self.store.issue(a.id, 109))
        limit = live.expires
        self.assertEqual(limit, 100 + IDLE_SECONDS)
        self.assertEqual(self.store.resolve(a.id, limit - 1), live)
        self.assertIsNone(self.store.resolve(a.id, limit))
        self.assertIsNone(self.store.touch(a.id, limit))
        self.assertEqual(self.store.attempts_to_remove(limit), [a.id])
        self.assertTrue(self.store.claim_removal(a.id, limit))
        self.assertEqual(self.store.attempts_to_remove(limit + 1), [a.id])
        self.assertTrue(self.store.claim_removal(a.id, limit + 1))
        self.store.released(a.id)
        self.assertEqual(self.store.attempts_to_remove(limit + 2), [])

    def test_resume_is_durable_and_activity_does_not_move_the_hard_limit(self):
        owner = "a" * 43
        a = self.store.reserve("dusk", "192.0.2.1", 10, owner)
        with self.assertRaises(ExistingLease):
            self.store.reserve("empty", "192.0.3.2", 11, owner)
        live = self.store.issue(a.id, 12)
        reopened = LeaseStore(self.store.path, bytes(32), capacity=2, lifetime=3600, idle_seconds=600)
        self.assertEqual(reopened.owned(owner, 20), live)
        self.assertIsNone(reopened.owned("b" * 43, 20))
        for now in range(500, LEASE_SECONDS + 12, 500):
            active = reopened.touch(a.id, now)
            self.assertEqual(active.expires, min(live.deadline, now + IDLE_SECONDS))
        self.assertIsNone(reopened.resolve(a.id, live.deadline))
        self.assertIsNone(reopened.touch(a.id, live.deadline))

    def test_legacy_rows_and_rollback_read_effective_deadlines(self):
        with sqlite3.connect(self.store.path) as connection:
            legacy = "b" * 32
            connection.execute("INSERT INTO leases VALUES (?, 'dusk', 'ready', 86500)", (legacy,))
        self.assertEqual(self.store.resolve(legacy, 100).expires, 86500)
        self.assertIsNone(self.store.touch(legacy, 100).idle_seconds)
        active = self.store.issue(self.store.reserve("empty", "192.0.2.1", 100, "a" * 43).id, 110)
        with sqlite3.connect(self.store.path) as connection:
            rows = connection.execute("SELECT * FROM leases ORDER BY deadline").fetchall()
        self.assertEqual(rows[0], (active.id, "empty", "ready", active.expires))
        self.assertEqual(rows[1], (legacy, "dusk", "ready", 86500))

    def test_short_idle_policy_can_be_renewed(self):
        store = LeaseStore(self.store.path, bytes(32), lifetime=120, idle_seconds=10)
        issued = store.issue(store.reserve("dusk", "192.0.2.1", 99).id, 100)
        self.assertEqual(issued.expires, 110)
        self.assertEqual(store.touch(issued.id, 106).expires, 116)
        self.assertIsNone(store.touch(issued.id, 116))

    def test_capacity_is_serialized_across_concurrent_visitors(self):
        def try_reserving(index):
            try:
                return self.store.reserve("dusk", f"192.0.{index}.1", 50)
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
            self.store.reserve("dusk", "192.0.2.1", timestamp)
        self.store.released(expired.id)
        self.assertNotEqual(self.store.reserve("dusk", "192.0.2.1", timestamp).id, spare.id)

    def test_operator_restart_preserves_live_leases_and_pending_reclamation(self):
        live = self.store.reserve("dusk", "192.0.2.1", 10)
        abandoned = self.store.reserve("dusk", "192.0.3.1", 10)
        issued = self.store.issue(live.id, 20)
        self.assertTrue(self.store.claim_removal(abandoned.id, 25, abandon=True))
        reopened = LeaseStore(Path(self.temporary.name) / "demo.sqlite", bytes(32), capacity=2)
        self.assertEqual(reopened.resolve(live.id, 30), issued)
        self.assertIsNone(reopened.resolve(abandoned.id, 30))
        self.assertEqual(reopened.attempts_to_remove(30), [abandoned.id])
        with self.assertRaises(CapacityError):
            reopened.reserve("dusk", "192.0.4.1", 30)
        reopened.released(abandoned.id)
        self.assertIsNotNone(reopened.reserve("dusk", "192.0.4.1", 30))

    def test_operator_reclaims_lost_guest_leases_without_touching_live_sessions(self):
        self.store.capacity = 3
        live = self.store.reserve("dusk", "192.0.2.1", 10)
        lost = self.store.reserve("dusk", "192.0.3.1", 10)
        unfinished = self.store.reserve("dusk", "192.0.4.1", 10)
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
            lease = self.store.reserve("dusk", address, now)
            self.assertTrue(self.store.claim_removal(lease.id, now, abandon=True))
            self.store.released(lease.id)
        with self.assertRaises(CapacityError):
            self.store.reserve("dusk", "192.0.2.254", now + PROVISION_SECONDS)
        self.assertIsNotNone(self.store.reserve("dusk", "192.0.2.254", now + 3600))
        with self.assertRaises(ValueError):
            self.store.reserve("forma", "192.0.2.1", now)
        with self.assertRaises(ValueError):
            self.store.reserve("unknown", "192.0.2.2", now)
        with self.assertRaises(ValueError):
            self.store.reserve("dusk", "fe80::1%host", now)


if __name__ == "__main__":
    unittest.main()
