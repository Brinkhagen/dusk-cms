"""Private state for the single-host DUSK demo operator."""

from contextlib import closing, contextmanager
from dataclasses import dataclass
import hashlib
import hmac
import ipaddress
from pathlib import Path
import re
import secrets
import sqlite3

PREVIEW_PROFILES = frozenset(("default", "horizon", "studio", "journal"))
PREVIEW_SITES = {f"preview-{profile}": profile for profile in sorted(PREVIEW_PROFILES)} | {
    "preview-flagship": "default", "preview-forma": "forma", "preview-dusk": "dusk",
}
PROFILES = PREVIEW_PROFILES | {"empty", "forma", "dusk"}
LEASE_SECONDS = 2 * 60 * 60
IDLE_SECONDS = 30 * 60
MAX_INSTANCES = 16
PROVISION_SECONDS = 180
REQUEST_WINDOW_SECONDS = 60 * 60
INSTANCE_ID = re.compile(r"[a-f0-9]{32}")
BROWSER_TOKEN = re.compile(r"[A-Za-z0-9_-]{43}")


class CapacityError(Exception):
    """The operator is at a visitor, network or global capacity limit."""

    def __init__(self, retry_after: int = 60):
        self.retry_after = retry_after


class ExistingLease(Exception):
    """The visitor already owns a lease or an in-progress reservation."""


@dataclass(frozen=True)
class Lease:
    id: str
    profile: str
    state: str
    deadline: int
    idle_seconds: int | None
    idle_deadline: int | None

    @property
    def expires(self) -> int:
        return min(self.deadline, self.idle_deadline) if self.idle_deadline is not None else self.deadline


class LeaseStore:
    selection = """SELECT l.id, l.profile, l.state, coalesce(p.hard_deadline, l.deadline) AS deadline,
                          p.idle_seconds, CASE WHEN p.hard_deadline IS NOT NULL THEN l.deadline END AS idle_deadline
                   FROM leases l LEFT JOIN lease_policy p ON p.id = l.id"""

    def __init__(self, path: Path, key: bytes, capacity: int = 8, networks_per_hour: int = 3,
                 lifetime: int = LEASE_SECONDS, idle_seconds: int = IDLE_SECONDS):
        if (len(key) != 32 or not 1 <= capacity <= MAX_INSTANCES or not 1 <= networks_per_hour <= 8
                or not 1 <= idle_seconds < lifetime <= LEASE_SECONDS):
            raise ValueError("Invalid demo limits.")
        self.path = path
        self.key = key
        self.capacity = capacity
        self.networks_per_hour = networks_per_hour
        self.lifetime = lifetime
        self.idle_seconds = idle_seconds
        with self.transaction() as connection:
            connection.execute("""
                CREATE TABLE IF NOT EXISTS leases(
                    id TEXT PRIMARY KEY,
                    profile TEXT NOT NULL,
                    state TEXT NOT NULL CHECK(state IN ('preparing', 'ready', 'destroying')),
                    deadline INTEGER NOT NULL
                )
            """)
            # Leave the legacy table compatible for rollback. Its deadline is always the effective deadline.
            connection.execute("""
                CREATE TABLE IF NOT EXISTS lease_policy(
                    id TEXT PRIMARY KEY, owner TEXT UNIQUE, idle_seconds INTEGER NOT NULL, hard_deadline INTEGER
                )
            """)
            connection.execute("DELETE FROM lease_policy WHERE id NOT IN (SELECT id FROM leases)")
            connection.execute("CREATE TABLE IF NOT EXISTS requests(network TEXT NOT NULL, recorded_at INTEGER NOT NULL)")
            connection.execute("CREATE INDEX IF NOT EXISTS request_window ON requests(recorded_at)")

    @contextmanager
    def transaction(self):
        connection = sqlite3.connect(self.path, isolation_level=None, timeout=5)
        connection.row_factory = sqlite3.Row
        try:
            connection.execute("BEGIN IMMEDIATE")
            yield connection
            if connection.in_transaction:
                connection.commit()
        except BaseException:
            connection.rollback()
            raise
        finally:
            connection.close()

    def reserve(self, profile: str, address: str, now: int, owner: str | None = None) -> Lease:
        if profile not in PROFILES:
            raise ValueError("Unknown demo sample.")
        network = self.network_hash(address)
        browser = self.owner_hash(owner) if owner is not None else None
        with self.transaction() as connection:
            if browser is not None:
                connection.execute("""UPDATE lease_policy SET owner = NULL WHERE owner = ?
                                   AND NOT EXISTS (SELECT 1 FROM leases
                                       WHERE id = lease_policy.id AND deadline > ? AND state <> 'destroying')""",
                                   (browser, now))
                if connection.execute("SELECT 1 FROM lease_policy WHERE owner = ?", (browser,)).fetchone():
                    raise ExistingLease()
            connection.execute("DELETE FROM requests WHERE recorded_at <= ?", (now - REQUEST_WINDOW_SECONDS,))
            used = connection.execute("SELECT COUNT(*) FROM leases").fetchone()[0]
            attempts = connection.execute("SELECT COUNT(*) FROM requests WHERE network = ?", (network,)).fetchone()[0]
            total = connection.execute("SELECT COUNT(*) FROM requests").fetchone()[0]
            if attempts >= self.networks_per_hour or total >= 6 * self.capacity:
                raise CapacityError(REQUEST_WINDOW_SECONDS)
            if used >= self.capacity:
                raise CapacityError()
            lease = Lease(secrets.token_hex(16), profile, "preparing", now + PROVISION_SECONDS,
                          self.idle_seconds, None)
            connection.execute("INSERT INTO leases VALUES (?, ?, ?, ?)",
                               (lease.id, lease.profile, lease.state, lease.deadline))
            connection.execute("INSERT INTO lease_policy (id, owner, idle_seconds) VALUES (?, ?, ?)",
                               (lease.id, browser, self.idle_seconds))
            connection.execute("INSERT INTO requests VALUES (?, ?)", (network, now))
            return lease

    def issue(self, instance: str, now: int) -> Lease | None:
        with self.transaction() as connection:
            changed = connection.execute(
                """UPDATE leases SET state = 'ready', deadline = coalesce(
                       (SELECT :now + idle_seconds FROM lease_policy WHERE id = :id), :end)
                   WHERE id = :id AND state = 'preparing' AND deadline > :now""",
                {"end": now + self.lifetime, "now": now, "id": instance},
            )
            if changed.rowcount != 1:
                return None
            connection.execute("UPDATE lease_policy SET hard_deadline = ? WHERE id = ?",
                               (now + self.lifetime, instance))
            row = connection.execute(self.selection + " WHERE l.id = ?", (instance,)).fetchone()
            return Lease(**row)

    def resolve(self, instance: str, now: int) -> Lease | None:
        if INSTANCE_ID.fullmatch(instance) is None:
            return None
        return self.live("l.id", instance, now)

    def owned(self, owner: str, now: int) -> Lease | None:
        return self.live("p.owner", self.owner_hash(owner), now)

    def live(self, field: str, value: str, now: int) -> Lease | None:
        with closing(sqlite3.connect(self.path, timeout=5)) as connection:
            connection.row_factory = sqlite3.Row
            row = connection.execute(
                self.selection + f" WHERE {field} = ? AND l.state = 'ready' AND l.deadline > ?", (value, now),
            ).fetchone()
            return Lease(**row) if row is not None else None

    def touch(self, instance: str, now: int) -> Lease | None:
        with self.transaction() as connection:
            connection.execute(
                """UPDATE leases SET deadline = (SELECT min(hard_deadline, :now + idle_seconds)
                       FROM lease_policy WHERE id = :id)
                   WHERE id = :id AND state = 'ready' AND deadline > :now
                   AND EXISTS (SELECT 1 FROM lease_policy WHERE id = :id AND hard_deadline IS NOT NULL
                               AND min(hard_deadline, :now + idle_seconds) >= leases.deadline + 15)""",
                {"id": instance, "now": now},
            )
            row = connection.execute(
                self.selection + " WHERE l.id = ? AND l.state = 'ready' AND l.deadline > ?", (instance, now),
            ).fetchone()
            return Lease(**row) if row is not None else None

    def attempts_to_remove(self, now: int) -> list[str]:
        with self.transaction() as connection:
            connection.execute("DELETE FROM requests WHERE recorded_at <= ?", (now - REQUEST_WINDOW_SECONDS,))
            rows = connection.execute(
                "SELECT id FROM leases WHERE state = 'destroying' OR deadline <= ? ORDER BY deadline", (now,),
            )
            return [row["id"] for row in rows]

    def pending_instances(self) -> list[Lease]:
        with closing(sqlite3.connect(self.path, timeout=5)) as connection:
            connection.row_factory = sqlite3.Row
            rows = connection.execute(self.selection + " WHERE l.state IN ('preparing', 'ready')")
            return [Lease(**row) for row in rows]

    def claim_removal(self, instance: str, now: int, *, abandon: bool = False) -> bool:
        with self.transaction() as connection:
            result = connection.execute(
                "UPDATE leases SET state = 'destroying' WHERE id = ? "
                "AND (deadline <= ? OR state = 'destroying' OR ? = 1)", (instance, now, int(abandon)),
            )
            if result.rowcount == 1:
                connection.execute("UPDATE lease_policy SET owner = NULL WHERE id = ?", (instance,))
                return True
            return False

    def released(self, instance: str) -> None:
        with self.transaction() as connection:
            result = connection.execute("DELETE FROM leases WHERE id = ? AND state = 'destroying'", (instance,))
            if result.rowcount == 1:
                connection.execute("DELETE FROM lease_policy WHERE id = ?", (instance,))

    def owner_hash(self, owner: str) -> str:
        if BROWSER_TOKEN.fullmatch(owner) is None:
            raise ValueError("Invalid demo browser.")
        return hmac.new(self.key, b"owner:" + owner.encode("ascii"), hashlib.sha256).hexdigest()

    def activity_key(self, instance: str) -> str:
        return hmac.new(self.key, b"activity:" + instance.encode("ascii"), hashlib.sha256).hexdigest()

    def network_hash(self, value: str) -> str:
        address = ipaddress.ip_address(value)
        if isinstance(address, ipaddress.IPv6Address) and address.ipv4_mapped is not None:
            address = address.ipv4_mapped
        if getattr(address, "scope_id", None) is not None:
            raise ValueError("Invalid demo network.")
        mask = 24 if address.version == 4 else 64
        network = ipaddress.ip_network((address, mask), strict=False)
        return hmac.new(self.key, str(network).encode("ascii"), hashlib.sha256).hexdigest()
