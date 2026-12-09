"""Ephemeral, instance-bound handoff for a newly issued demo."""

from dataclasses import dataclass, field
import hashlib
import hmac
import secrets
import threading
import time

COOKIE = "__Host-dusk-demo-grant"
LIFETIME = 300


def fingerprint(secret: str) -> bytes:
    return hashlib.sha256(secret.encode("utf-8")).digest()


@dataclass(slots=True)
class Grant:
    reference: bytes
    creator: bytes
    deadline: int
    credentials: tuple[str, str] | None = field(repr=False)
    transfer: tuple[bytes, int] | None = None
    browser: bytes | None = None


class DemoAccess:
    def __init__(self):
        self.lock = threading.Lock()
        self.pending: dict[str, Grant] = {}
        self.next_cleanup = 0

    def prune(self, now: int):
        with self.lock:
            if now >= self.next_cleanup:
                self.pending = {instance: grant for instance, grant in self.pending.items() if grant.deadline > now}
                self.next_cleanup = now + 5

    def issue(self, instance: str, expires: int, email: str, password: str, creator: str) -> str:
        now = int(time.time())
        self.prune(now)
        secret = secrets.token_urlsafe(32)
        with self.lock:
            if len(self.pending) >= 32 or instance in self.pending:
                raise ValueError("The demo handoff could not be issued.")
            self.pending[instance] = Grant(
                fingerprint(secret), fingerprint(creator), min(expires, now + LIFETIME), (email, password),
            )
        return secret

    def authorize(self, instance: str, reference: str, creator: str) -> str | None:
        now = int(time.time())
        with self.lock:
            grant = self.pending.get(instance)
            if (grant is None or grant.deadline <= now or grant.browser is not None
                    or not hmac.compare_digest(grant.reference, fingerprint(reference))
                    or not hmac.compare_digest(grant.creator, fingerprint(creator))):
                return None
            transfer = secrets.token_urlsafe(32)
            grant.transfer = (fingerprint(transfer), min(grant.deadline, now + 30))
            return transfer

    def handoff(self, instance: str, secret: str) -> tuple[str, int] | None:
        now = int(time.time())
        with self.lock:
            grant = self.pending.get(instance)
            if (grant is None or grant.deadline <= now or grant.browser is not None or grant.transfer is None
                    or grant.transfer[1] <= now or not hmac.compare_digest(grant.transfer[0], fingerprint(secret))):
                return None
            grant.transfer = None
            browser = secrets.token_urlsafe(32)
            grant.browser = fingerprint(browser)
            return browser, grant.deadline - now

    def available(self, instance: str, browser: str | None) -> bool:
        with self.lock:
            return self.bound(instance, browser) is not None

    def consume(self, instance: str, browser: str | None) -> tuple[str, str] | None:
        with self.lock:
            grant = self.bound(instance, browser)
            if grant is None:
                return None
            credentials, grant.credentials = grant.credentials, None
            return credentials

    def bound(self, instance: str, browser: str | None) -> Grant | None:
        grant = self.pending.get(instance)
        if (grant is None or grant.credentials is None or grant.deadline <= int(time.time())
                or grant.browser is None or browser is None
                or not hmac.compare_digest(grant.browser, fingerprint(browser))):
            return None
        return grant
