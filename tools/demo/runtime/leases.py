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
LEASE_SECONDS = 24 * 60 * 60
PROVISION_SECONDS = 180
REQUEST_WINDOW_SECONDS = 60 * 60
INSTANCE_ID = re.compile(r"[a-f0-9]{32}")


class CapacityError(Exception):
    """The operator is at a visitor, network or global capacity limit."""


@dataclass(frozen=True)
class Lease:
    id: str
    profile: str
    state: str
    deadline: int


class LeaseStore:
    def __init__(self, path: Path, key: bytes, capacity: int = 8, networks_per_hour: int = 3):
        if len(key) != 32 or not 1 <= capacity <= 16 or not 1 <= networks_per_hour <= 8:
            raise ValueError("Invalid demo limits.")
        self.path = path
        self.key = key
        self.capacity = capacity
        self.networks_per_hour = networks_per_hour
        with self.transaction() as connection:
            connection.executescript("""
                CREATE TABLE IF NOT EXISTS leases(
                    id TEXT PRIMARY KEY,
                    profile TEXT NOT NULL,
                    state TEXT NOT NULL CHECK(state IN ('preparing', 'ready', 'destroying')),
                    deadline INTEGER NOT NULL
                );
                CREATE TABLE IF NOT EXISTS requests(network TEXT NOT NULL, recorded_at INTEGER NOT NULL);
                CREATE INDEX IF NOT EXISTS request_window ON requests(recorded_at);
            """)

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

    def reserve(self, profile: str, address: str, now: int) -> Lease:
        if profile not in PROFILES:
            raise ValueError("Unknown demo sample.")
        network = self.network_hash(address)
        with self.transaction() as connection:
            connection.execute("DELETE FROM requests WHERE recorded_at <= ?", (now - REQUEST_WINDOW_SECONDS,))
            used = connection.execute("SELECT COUNT(*) FROM leases").fetchone()[0]
            attempts = connection.execute("SELECT COUNT(*) FROM requests WHERE network = ?", (network,)).fetchone()[0]
            total = connection.execute("SELECT COUNT(*) FROM requests").fetchone()[0]
            if used >= self.capacity or attempts >= self.networks_per_hour or total >= 6 * self.capacity:
                raise CapacityError()
            lease = Lease(secrets.token_hex(16), profile, "preparing", now + PROVISION_SECONDS)
            connection.execute("INSERT INTO leases VALUES (?, ?, ?, ?)",
                               (lease.id, lease.profile, lease.state, lease.deadline))
            connection.execute("INSERT INTO requests VALUES (?, ?)", (network, now))
            return lease

    def issue(self, instance: str, now: int) -> Lease | None:
        with self.transaction() as connection:
            row = connection.execute(
                "UPDATE leases SET state = 'ready', deadline = ? "
                "WHERE id = ? AND state = 'preparing' AND deadline > ? RETURNING *",
                (now + LEASE_SECONDS, instance, now),
            ).fetchone()
            return Lease(**row) if row is not None else None

    def resolve(self, instance: str, now: int) -> Lease | None:
        if INSTANCE_ID.fullmatch(instance) is None:
            return None
        with closing(sqlite3.connect(self.path, timeout=5)) as connection:
            connection.row_factory = sqlite3.Row
            row = connection.execute(
                "SELECT * FROM leases WHERE id = ? AND state = 'ready' AND deadline > ?", (instance, now),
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
            rows = connection.execute("SELECT * FROM leases WHERE state IN ('preparing', 'ready')")
            return [Lease(**row) for row in rows]

    def claim_removal(self, instance: str, now: int, *, abandon: bool = False) -> bool:
        with self.transaction() as connection:
            result = connection.execute(
                "UPDATE leases SET state = 'destroying' WHERE id = ? "
                "AND (deadline <= ? OR state = 'destroying' OR ? = 1)", (instance, now, int(abandon)),
            )
            return result.rowcount == 1

    def released(self, instance: str) -> None:
        with self.transaction() as connection:
            connection.execute("DELETE FROM leases WHERE id = ? AND state = 'destroying'", (instance,))

    def network_hash(self, value: str) -> str:
        address = ipaddress.ip_address(value)
        if isinstance(address, ipaddress.IPv6Address) and address.ipv4_mapped is not None:
            address = address.ipv4_mapped
        if getattr(address, "scope_id", None) is not None:
            raise ValueError("Invalid demo network.")
        mask = 24 if address.version == 4 else 64
        network = ipaddress.ip_network((address, mask), strict=False)
        return hmac.new(self.key, str(network).encode("ascii"), hashlib.sha256).hexdigest()
