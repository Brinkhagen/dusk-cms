"""Privileged instance operator. The public gateway only receives a restricted Unix-socket API."""

import argparse
from contextlib import contextmanager, closing
import fcntl
import hashlib
import hmac
import json
import logging
import os
from pathlib import Path
import re
import secrets
import socket
import socketserver
import stat
import subprocess
import threading
import time

from leases import CapacityError, ExistingLease, IDLE_SECONDS, INSTANCE_ID, LEASE_SECONDS, LeaseStore, PREVIEW_SITES, RETIRED_PREVIEWS

log = logging.getLogger("dusk-demo")
HOST = re.compile(r"[a-z0-9](?:[a-z0-9.-]{0,62}[a-z0-9])?")
DIGEST = re.compile(r"sha256:[a-f0-9]{64}")
PHASES = {"filesystem", "database_init", "database_start", "owner_database", "owner_setup",
          "site_sample", "database_privileges", "web_start"}


def known_id(instance: str) -> str:
    if INSTANCE_ID.fullmatch(instance) is None and instance not in PREVIEW_SITES and instance not in RETIRED_PREVIEWS:
        raise ValueError("Invalid instance.")
    return instance


class DockerRuntime:
    def __init__(self, base: Path, image: str, domain: str, gateway_gid: int, pool: str):
        if not DIGEST.fullmatch(image) or not HOST.fullmatch(domain) or "." not in domain:
            raise ValueError("A local image ID and an explicit demo domain are required.")
        if gateway_gid <= 0 or re.fullmatch(r"[a-f0-9]{12}", pool) is None:
            raise ValueError("Invalid operator identity.")
        self.base = base
        self.image = image
        self.domain = domain
        self.gateway_gid = gateway_gid
        self.pool = pool
        self.command(["docker", "image", "inspect", self.image])

    @staticmethod
    def command(args: list[str], *, stdin: bytes | None = None, limit: float = 25) -> str:
        checked = subprocess.run(args, input=stdin, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                                 timeout=limit, check=True)
        return checked.stdout.decode("utf-8").strip()

    def directory(self, instance: str) -> Path:
        return self.base / known_id(instance)

    def name(self, instance: str) -> str:
        return f"dusk-demo-{self.pool}-{known_id(instance)}"

    def socket(self, instance: str) -> Path:
        return self.directory(instance) / "http.sock"

    def alive(self, instance: str) -> bool:
        try:
            return stat.S_ISSOCK(self.socket(instance).stat(follow_symlinks=False).st_mode)
        except FileNotFoundError:
            return False

    def healthy(self, instance):
        try:
            with closing(socket.socket(socket.AF_UNIX)) as upstream:
                upstream.settimeout(2)
                upstream.connect(str(self.socket(instance)))
                upstream.sendall(b"GET /health HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n\r\n")
                return b" 200 " in upstream.recv(100).split(b"\r\n", 1)[0]
        except OSError:
            return False

    def phase(self, instance):
        try:
            fd = os.open(self.directory(instance) / ".phase", os.O_RDONLY | os.O_NONBLOCK | os.O_NOFOLLOW)
            with os.fdopen(fd, "rb") as stream:
                if stat.S_ISREG(os.fstat(stream.fileno()).st_mode):
                    phase = stream.read(40).decode("ascii").strip()
                    if phase in PHASES:
                        return phase
        except (OSError, UnicodeError):
            pass
        return "entrypoint"

    def bootstrap_command(self, command, phase, instance, **kwargs):
        try:
            self.command(command, **kwargs)
        except (OSError, subprocess.SubprocessError) as failure:
            log.error("demo bootstrap failed at %s (%s)", phase, self.phase(instance))
            raise RuntimeError("Demo bootstrap failed.") from failure

    def start(self, instance: str, profile: str, email: str, password: str) -> None:
        directory = self.directory(instance)
        origin = f"https://{instance}.{self.domain}"
        directory.mkdir(mode=0o750)
        self.bootstrap_command(["mount", "-t", "tmpfs", "-o",
                      f"size=1m,uid=10000,gid={self.gateway_gid},mode=0750,noexec,nodev,nosuid",
                      "tmpfs", str(directory)], "socket_mount", instance)
        self.bootstrap_command([
            "docker", "run", "--detach", "--name", self.name(instance),
            "--label", f"org.dusk.demo.pool={self.pool}",
            "--network=none", "--read-only", "--cap-drop=ALL", "--security-opt=no-new-privileges",
            "--pids-limit=64", "--memory=512m", "--memory-swap=512m", "--cpus=1",
            "--user", f"10000:{self.gateway_gid}", "--log-driver=none",
            "--tmpfs", f"/dusk/var:rw,noexec,nosuid,nodev,size=128m,uid=10000,gid={self.gateway_gid},mode=0700",
            "--tmpfs", f"/database:rw,noexec,nosuid,nodev,size=256m,uid=10000,gid={self.gateway_gid},mode=0700",
            "--tmpfs", f"/tmp:rw,noexec,nosuid,nodev,size=32m,uid=10000,gid={self.gateway_gid},mode=0700",
            "--mount", f"type=bind,source={directory},target=/socket",
            "--env", f"DUSK_DEMO_ID={instance if INSTANCE_ID.fullmatch(instance) else secrets.token_hex(16)}",
            "--env", f"DUSK_DEMO_PROFILE={profile}", "--env", f"DUSK_ADMIN_ORIGIN={origin}",
            "--env", f"DUSK_PUBLIC_ORIGIN={origin}", "--env", "DUSK_ALLOW_INDEXING=0", self.image,
        ], "container_start", instance)
        credentials = json.dumps({"email": email, "password": password}).encode("utf-8")
        self.bootstrap_command(["docker", "exec", "-i", self.name(instance),
                      "/bin/bash", "/opt/dusk-demo/instance.sh", "configure"], "container_setup", instance,
                      stdin=credentials, limit=90)
        deadline = time.monotonic() + 15
        while time.monotonic() < deadline:
            if self.healthy(instance):
                return
            time.sleep(.25)
        log.error("demo readiness probe failed (%s)", self.phase(instance))
        raise RuntimeError("The isolated site failed to become ready.")

    def remove(self, instance: str) -> None:
        name = self.name(instance)
        names = self.command(["docker", "ps", "-a", "--filter", f"name=^/{name}$", "--format", "{{.Names}}"])
        if names:
            label = self.command(["docker", "inspect", "--format",
                                  '{{ index .Config.Labels "org.dusk.demo.pool" }}', name])
            if names != name or label != self.pool:
                raise RuntimeError("The existing container is outside the demo pool.")
            self.command(["docker", "rm", "-f", "-v", name])
        directory = self.directory(instance)
        if directory.exists():
            mounted = subprocess.run(["mountpoint", "-q", "--", str(directory)], check=False).returncode
            if mounted == 0:
                self.command(["umount", "--", str(directory)])
            elif mounted != 32:
                raise RuntimeError("Could not verify the demo socket mount.")
            directory.rmdir()


class Operator:
    def __init__(self, store: LeaseStore, runtime: DockerRuntime, locks: Path, previews: bool, memory_floor: int = 1024):
        self.store = store
        self.runtime = runtime
        self.locks = locks
        self.previews = previews
        self.ready_previews = set()
        self.stopping = threading.Event()
        self.provision_slots = threading.BoundedSemaphore(3)
        self.memory_floor = memory_floor

    @contextmanager
    def exclusive(self, instance: str, blocking: bool):
        shard = hashlib.sha256(instance.encode("ascii")).hexdigest()[:2]
        with (self.locks / shard).open("a+b") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | (0 if blocking else fcntl.LOCK_NB))
            yield

    def provision(self, profile: str, address: str, owner: str):
        if not self.provision_slots.acquire(blocking=False):
            raise CapacityError(15)
        try:
            available = next(int(line.split()[1]) // 1024 for line in Path("/proc/meminfo").read_text().splitlines()
                             if line.startswith("MemAvailable:"))
            if available < self.memory_floor + 512:
                raise CapacityError(60)
            lease = self.store.reserve(profile, address, int(time.time()), owner)
            try:
                with self.exclusive(lease.id, True):
                    email = f"owner-{lease.id[:12]}@demo.invalid"
                    password = secrets.token_urlsafe(27)
                    self.runtime.start(lease.id, profile, email, password)
                    ready = self.store.issue(lease.id, int(time.time()))
                    if ready is None:
                        raise RuntimeError("The creation deadline expired.")
                    log.info("demo instance issued")
                    return self.route(ready) | {"email": email, "password": password}
            except Exception:
                self.destroy(lease.id, abandon=True)
                raise
        finally:
            self.provision_slots.release()

    @staticmethod
    def route(lease):
        return {"id": lease.id, "profile": lease.profile, "expires": lease.expires, "hard_expires": lease.deadline,
                "idle_seconds": lease.idle_seconds, "preview": False}

    def resolve(self, instance: str, *, now: int):
        if instance in self.ready_previews and self.runtime.alive(instance):
            return {"expires": None, "preview": True}
        lease = self.store.resolve(instance, now)
        if lease is None or not self.runtime.alive(instance):
            return None
        return self.route(lease)

    def resume(self, owner: str, *, now: int, touch: bool = False):
        lease = self.store.owned(owner, now)
        if lease is None or not self.runtime.alive(lease.id):
            return None
        if touch:
            lease = self.store.touch(lease.id, now)
        return self.route(lease) if lease else None

    def activity(self, instance: str, proof: str, *, now: int):
        if INSTANCE_ID.fullmatch(instance) is None or not hmac.compare_digest(self.store.activity_key(instance), proof):
            return None
        if not self.runtime.alive(instance):
            return None
        lease = self.store.touch(instance, now)
        return self.route(lease) if lease else None

    def destroy(self, instance: str, *, abandon: bool = False):
        try:
            with self.exclusive(instance, False):
                if self.store.claim_removal(instance, int(time.time()), abandon=abandon):
                    self.runtime.remove(instance)
                    self.store.released(instance)
                    log.info("demo instance reclaimed")
        except BlockingIOError:
            return
        except Exception:
            log.error("demo reclamation will retry")

    def recover(self):
        # A service restart keeps live sockets. A VM reboot clears their volatile mounts.
        for lease in self.store.pending_instances():
            if lease.state == "preparing" or not self.runtime.alive(lease.id):
                self.destroy(lease.id, abandon=True)

    def sweep(self, *, build_previews: bool = True):
        for instance in self.store.attempts_to_remove(int(time.time())):
            self.destroy(instance)
        if self.previews and build_previews:
            for instance in RETIRED_PREVIEWS:
                if not self.runtime.directory(instance).exists():
                    continue
                try:
                    with self.exclusive(instance, False):
                        self.runtime.remove(instance)
                except BlockingIOError:
                    continue
                except Exception:
                    log.error("retired demo preview reclamation will retry")
            for instance, profile in PREVIEW_SITES.items():
                if self.runtime.healthy(instance):
                    self.ready_previews.add(instance)
                    continue
                self.ready_previews.discard(instance)
                try:
                    with self.exclusive(instance, False):
                        self.runtime.remove(instance)
                        self.runtime.start(instance, profile, "preview-owner@demo.invalid", secrets.token_urlsafe(27))
                        self.ready_previews.add(instance)
                except BlockingIOError:
                    continue
                except Exception:
                    log.error("demo preview provisioning will retry")

    def maintain(self):
        while not self.stopping.is_set():
            try:
                self.sweep(build_previews=False)
            except Exception:
                log.error("demo expiry scan will retry")
            self.stopping.wait(10)

    def maintain_previews(self):
        while not self.stopping.is_set():
            try:
                self.sweep()
            except Exception:
                log.error("demo preview scan will retry")
            self.stopping.wait(30)


class Handler(socketserver.StreamRequestHandler):
    def handle(self):
        self.connection.settimeout(3)
        response = {"error": "invalid"}
        try:
            raw = self.rfile.readline(1025)
            if not raw.endswith(b"\n") or len(raw) > 1024:
                return
            message = json.loads(raw)
            if set(message) == {"action", "id"} and message["action"] == "resolve":
                instance = known_id(message["id"])
                response = {"route": self.server.operator.resolve(instance, now=int(time.time()))}
            if set(message) == {"action"} and message["action"] == "policy":
                store = self.server.operator.store
                response = {"lifetime": store.lifetime, "idle_seconds": store.idle_seconds}
            if set(message) == {"action", "owner"} and message["action"] in ("owned", "resume"):
                response = {"route": self.server.operator.resume(
                    message["owner"], now=int(time.time()), touch=message["action"] == "resume")}
            if set(message) == {"action", "id"} and message["action"] == "activity_key":
                instance = message["id"]
                if INSTANCE_ID.fullmatch(instance) and self.server.operator.resolve(instance, now=int(time.time())):
                    response = {"key": self.server.operator.store.activity_key(instance)}
            if set(message) == {"action", "id", "proof"} and message["action"] == "activity":
                response = {"route": self.server.operator.activity(message["id"], message["proof"], now=int(time.time()))}
            if set(message) == {"action", "profile", "address", "owner"} and message["action"] == "provision":
                try:
                    response = self.server.operator.provision(message["profile"], message["address"], message["owner"])
                except ExistingLease:
                    response = {"error": "existing"}
                except CapacityError as error:
                    response = {"error": "capacity", "retry_after": error.retry_after}
                except ValueError:
                    response = {"error": "invalid"}
                except Exception:
                    log.error("demo provisioning failed")
                    response = {"error": "unavailable"}
            self.wfile.write(json.dumps(response, separators=(",", ":")).encode("utf-8") + b"\n")
        except (OSError, ValueError, TypeError):
            return


class Broker(socketserver.ThreadingUnixStreamServer):
    daemon_threads = True

    def handle_error(self, request, client_address):
        log.error("demo broker request failed")


def dedicated_directory(path: Path, group: int, mode: int):
    marker = path / ".dusk-demo-directory"
    try:
        path.mkdir(mode=mode)
    except FileExistsError:
        details = path.stat(follow_symlinks=False)
        if (not stat.S_ISDIR(details.st_mode) or details.st_uid != 0 or details.st_gid != group
                or stat.S_IMODE(details.st_mode) != mode or not marker.is_file() or marker.is_symlink()):
            raise SystemExit("The existing path does not belong to the demo operator.")
        return
    os.chown(path, 0, group)
    os.chmod(path, mode)
    marker.touch(mode=0o600, exist_ok=False)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--private", type=Path, required=True)
    parser.add_argument("--run", type=Path, required=True)
    parser.add_argument("--image", required=True)
    parser.add_argument("--domain", required=True)
    parser.add_argument("--gateway-gid", type=int, required=True)
    parser.add_argument("--previews", action="store_true")
    parser.add_argument("--capacity", type=int, default=os.environ.get("DUSK_DEMO_CAPACITY", "8"))
    parser.add_argument("--lifetime-seconds", type=int, default=LEASE_SECONDS)
    parser.add_argument("--idle-seconds", type=int, default=IDLE_SECONDS)
    parser.add_argument("--memory-floor-mib", type=int, default=1024)
    arguments = parser.parse_args()
    if os.getuid() != 0:
        raise SystemExit("The dedicated demo operator needs permission to manage its containers and mounts.")
    os.umask(0o077)
    for path in (arguments.private, arguments.run):
        if not path.is_absolute() or path != path.resolve() or len(os.fsencode(path)) > 52:
            raise SystemExit("Use short, dedicated absolute operator paths.")
    dedicated_directory(arguments.private, 0, 0o700)
    dedicated_directory(arguments.run, arguments.gateway_gid, 0o750)
    sockets = arguments.run / "sites"
    sockets.mkdir(mode=0o750, exist_ok=True)
    os.chown(sockets, 0, arguments.gateway_gid)
    os.chmod(sockets, 0o750)
    locks = arguments.private / "locks"
    locks.mkdir(mode=0o700, exist_ok=True)
    with (arguments.private / "operator.lock").open("a+b") as singleton:
        fcntl.flock(singleton, fcntl.LOCK_EX | fcntl.LOCK_NB)
        key_path = arguments.private / "quota.key"
        if not key_path.exists():
            with key_path.open("xb") as secret:
                secret.write(secrets.token_bytes(32))
        key = key_path.read_bytes()
        pool = hashlib.sha256(b"dusk-demo-container-pool\0" + key).hexdigest()[:12]
        runtime = DockerRuntime(sockets, arguments.image, arguments.domain, arguments.gateway_gid, pool)
        if arguments.memory_floor_mib < 1024:
            parser.error("The memory floor must be at least 1024 MiB.")
        store = LeaseStore(arguments.private / "leases.sqlite", key, capacity=arguments.capacity,
                           lifetime=arguments.lifetime_seconds, idle_seconds=arguments.idle_seconds)
        operator = Operator(store, runtime, locks, arguments.previews, memory_floor=arguments.memory_floor_mib)
        operator.recover()
        broker_path = arguments.run / "broker.sock"
        if broker_path.exists():
            if not broker_path.is_socket():
                raise SystemExit("Unexpected demo broker path.")
            broker_path.unlink()
        with Broker(str(broker_path), Handler) as broker:
            broker.operator = operator
            os.chown(broker_path, 0, arguments.gateway_gid)
            os.chmod(broker_path, 0o660)
            worker = threading.Thread(target=operator.maintain, daemon=True)
            worker.start()
            if arguments.previews:
                threading.Thread(target=operator.maintain_previews, daemon=True).start()
            try:
                broker.serve_forever()
            finally:
                operator.stopping.set()
                broker_path.unlink(missing_ok=True)


if __name__ == "__main__":
    logging.basicConfig(level=logging.INFO, format="%(levelname)s %(message)s")
    main()
