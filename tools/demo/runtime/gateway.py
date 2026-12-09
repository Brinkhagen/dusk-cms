"""Unprivileged DUSK demo portal and per-instance Unix HTTP gateway."""

import argparse
from datetime import datetime, timezone
from html import escape
import fcntl
import hashlib
import hmac
from http.client import HTTPConnection, HTTPException
from http.cookies import CookieError, SimpleCookie
from http.server import BaseHTTPRequestHandler
import ipaddress
import json
import logging
import os
from pathlib import Path
import re
import secrets
import socket
import socketserver
import threading
import time
from urllib.parse import parse_qs, unquote, urlsplit

from leases import INSTANCE_ID, PROFILES

log = logging.getLogger("dusk-demo")
PREVIEW = re.compile(r"preview-(default|horizon|studio|journal)")
HOST = re.compile(r"[a-z0-9](?:[a-z0-9.-]{0,62}[a-z0-9])?")
TOKEN = re.compile(r"[A-Za-z0-9_-]{20,128}")
UPLOAD_LIMIT = 13 * 1024 * 1024
RESPONSE_LIMIT = 14 * 1024 * 1024
HOP_HEADERS = {"connection", "transfer-encoding", "keep-alive", "proxy-authenticate", "proxy-authorization",
               "te", "trailer", "upgrade", "proxy-connection", "expect"}
PORTAL_COOKIE = "__Host-dusk-demo-form"
THEME_NAMES = {"default": "DUSK Default 2027", "horizon": "DUSK Horizon", "studio": "DUSK Studio", "journal": "DUSK Journal"}
PORTAL_PHOTOS = {
    "/portal/default.webp": "default/reading-room.webp",
    "/portal/horizon.webp": "horizon/pavilion.webp",
    "/portal/studio.webp": "studio/folded-paper.webp",
    "/portal/journal.webp": "journal/waterfront.webp",
}
COPY = {
    "en": {
        "title": "Explore DUSK CMS", "message": "Browse the four example websites or start your own 24-hour demo.",
        "default": "The Common Room", "horizon": "Alder Landscape", "studio": "Offset Practice", "journal": "Quayline",
        "preview": "View example", "start": "Start a private demo", "rules": "Use sample data. The instance and its content expire after 24 hours.",
        "ready": "Your private demo is ready", "email": "Email", "password": "Password", "login": "Open the DUSK sign-in",
        "expiry": "Access expires at", "copy": "Save these details before leaving this page. They are shown once.",
        "capacity": "Demo capacity reached. Try again later.", "unavailable": "This demo is temporarily unavailable.",
        "expired": "This demo link has expired or is unavailable.", "denied": "The request was declined.",
        "back": "Back to the demo sites", "language": "Deutsch", "locale": "/de/",
    },
    "de": {
        "title": "DUSK CMS ausprobieren", "message": "Sieh dir die vier Beispielsites an oder starte deine eigene Demo für 24 Stunden.",
        "default": "The Common Room", "horizon": "Alder Landscape", "studio": "Offset Practice", "journal": "Quayline",
        "preview": "Beispiel ansehen", "start": "Private Demo starten", "rules": "Verwende Beispieldaten. Die Instanz und ihre Inhalte verfallen nach 24 Stunden.",
        "ready": "Deine private Demo ist bereit", "email": "E-Mail-Adresse", "password": "Passwort", "login": "DUSK-Anmeldung öffnen",
        "expiry": "Der Zugang endet am", "copy": "Speichere diese Angaben, bevor du diese Seite verlässt. Sie werden einmal angezeigt.",
        "capacity": "Alle verfügbaren Demoplätze sind belegt. Versuche es später erneut.", "unavailable": "Diese Demo ist vorübergehend nicht erreichbar.",
        "expired": "Dieser Demo-Link ist abgelaufen oder nicht verfügbar.", "denied": "Die Anfrage wurde abgelehnt.",
        "back": "Zurück zu den Beispielsites", "language": "English", "locale": "/",
    },
}


class UnixHTTPConnection(HTTPConnection):
    def __init__(self, path: Path, timeout: float):
        super().__init__("localhost", timeout=timeout)
        self.path = path

    def connect(self):
        self.sock = socket.socket(socket.AF_UNIX)
        self.sock.settimeout(self.timeout)
        self.sock.connect(str(self.path))


class Gateway(socketserver.ThreadingMixIn, socketserver.UnixStreamServer):
    daemon_threads = True
    block_on_close = False

    def __init__(self, path, domain, run):
        self.domain = domain
        self.run = run
        self.slots = threading.BoundedSemaphore(20)
        self.csrf_key = secrets.token_bytes(32)
        self.form_lock = threading.Lock()
        self.used_forms = {}
        super().__init__(path, RequestHandler)

    def claim_form(self, proof, expiry, now):
        with self.form_lock:
            self.used_forms = {key: limit for key, limit in self.used_forms.items() if limit >= now}
            if proof in self.used_forms or len(self.used_forms) >= 512:
                return False
            self.used_forms[proof] = expiry
            return True

    def process_request(self, request, client_address):
        if not self.slots.acquire(blocking=False):
            self.shutdown_request(request)
            return
        try:
            super().process_request(request, client_address)
        except BaseException:
            self.slots.release()
            raise

    def process_request_thread(self, request, client_address):
        try:
            super().process_request_thread(request, client_address)
        finally:
            self.slots.release()

    def broker(self, data, timeout=3):
        with socket.socket(socket.AF_UNIX) as upstream:
            upstream.settimeout(timeout)
            upstream.connect(str(self.run / "broker.sock"))
            upstream.sendall(json.dumps(data, separators=(",", ":")).encode() + b"\n")
            with upstream.makefile("rb") as stream:
                raw = stream.readline(2049)
                if not raw.endswith(b"\n") or len(raw) > 2048:
                    raise ValueError("Invalid operator response.")
                return json.loads(raw)


class RequestHandler(BaseHTTPRequestHandler):
    server_version = "DUSK"
    sys_version = ""

    def setup(self):
        self.request.settimeout(8)
        super().setup()

    def log_message(self, format, *args):
        return

    def do_GET(self):
        self.dispatch()

    def do_HEAD(self):
        self.dispatch()

    def do_POST(self):
        self.dispatch()

    def dispatch(self):
        self.copy = COPY["en"]
        self.language = "en"
        try:
            host_header = self.headers.get_all("Host", [])
            host = host_header[0] if len(host_header) == 1 else ""
            url = urlsplit(self.path)
            path = unquote(url.path, errors="strict")
            language = "de" if path == "/de" or path.startswith("/de/") else "en"
            self.copy = COPY[language]
            self.language = language
            if (not self.path.startswith("/") or self.path.startswith("//") or url.scheme or url.netloc or url.fragment
                    or len(self.path) > 2048 or path != url.path or "\\" in path
                    or any(segment in (".", "..") for segment in path.split("/")) or "//" in path):
                self.message(400, "denied")
                return
            if host == self.server.domain:
                self.portal(path)
                return
            suffix = "." + self.server.domain
            instance = host[:-len(suffix)] if host.endswith(suffix) else ""
            if INSTANCE_ID.fullmatch(instance) is None and PREVIEW.fullmatch(instance) is None:
                self.message(404, "expired")
                return
            if path == "/setup" or path.startswith("/setup/"):
                self.message(404, "expired")
                return
            if PREVIEW.fullmatch(instance) and not self.preview_path(path):
                self.message(404, "expired")
                return
            route = self.server.broker({"action": "resolve", "id": instance}).get("route")
            if route is None:
                self.message(410, "expired")
                return
            self.proxy(instance, host, route["expires"])
        except (BrokenPipeError, ConnectionResetError):
            return
        except (OSError, ValueError, UnicodeError, HTTPException):
            self.message(503, "unavailable")

    def preview_path(self, path):
        return self.command in ("GET", "HEAD") and (
            path in ("/", "/de/", "/posts", "/de/posts", "/robots.txt", "/sitemap.xml", "/site-logo")
            or path.startswith(("/posts/", "/de/posts/", "/pages/", "/de/pages/", "/styles/", "/media/"))
        )

    def size(self, maximum: int):
        length = self.headers.get_all("Content-Length", [])
        if self.headers.get_all("Transfer-Encoding") or len(length) > 1:
            raise ValueError("Ambiguous demo request body.")
        if not length:
            return 0
        if re.fullmatch(r"[0-9]{1,8}", length[0]) is None or int(length[0]) > maximum:
            raise ValueError("Demo request exceeds its size limit.")
        return int(length[0])

    def token(self, value: str, expiry: int):
        return hmac.new(self.server.csrf_key, f"{value}:{expiry}".encode(), hashlib.sha256).hexdigest()

    def portal(self, path):
        landing = "/de/" if self.language == "de" else "/"
        if self.command in ("GET", "HEAD") and path == "/portal.css":
            css = Path(__file__).with_name("portal.css").read_bytes()
            self.reply(200, css, [("Content-Type", "text/css; charset=utf-8")])
            return
        if self.command in ("GET", "HEAD") and path in PORTAL_PHOTOS:
            photo = Path(__file__).resolve().parents[1] / "content" / PORTAL_PHOTOS[path]
            self.reply(200, photo.read_bytes(), [("Content-Type", "image/webp")])
            return
        if self.command in ("GET", "HEAD") and path == landing:
            value = secrets.token_urlsafe(24)
            expiry = int(time.time()) + 600
            token = f"{expiry}.{self.token(value, expiry)}"
            cards = []
            for key, name in THEME_NAMES.items():
                link = f"https://preview-{key}.{self.server.domain}{landing}"
                site = self.copy[key]
                preview_label = escape(f"{self.copy['preview']} · {site}")
                start_label = escape(f"{self.copy['start']} · {site}")
                cards.append(f'<article><img src="/portal/{key}.webp" width="1440" height="960" alt="">'
                             f'<div class="profile-content"><p>{escape(name)}</p><h2>{escape(site)}</h2>'
                             f'<div class="profile-actions">'
                             f'<a href="{link}" aria-label="{preview_label}">{escape(self.copy["preview"])}</a>'
                             f'<form method="post" action="{landing}start">'
                             f'<input type="hidden" name="profile" value="{key}">'
                             f'<input type="hidden" name="form" value="{token}">'
                             f'<button type="submit" aria-label="{start_label}">'
                             f'{escape(self.copy["start"])}</button></form></div></div></article>')
            content = (f"<p>{escape(self.copy['message'])}</p>"
                       f"<p>{escape(self.copy['rules'])}</p><div class=\"profiles\">{''.join(cards)}</div>")
            # Native form navigation needs a same-origin Origin header in the browser.
            self.page(200, self.copy["title"], content, [("Set-Cookie",
                f"{PORTAL_COOKIE}={value}; Max-Age=600; Path=/; Secure; HttpOnly; SameSite=Strict")],
                referrer_policy="same-origin")
            return
        if self.command != "POST" or path != landing + "start":
            self.message(404, "expired")
            return
        if self.headers.get_all("Origin", []) != ["https://" + self.server.domain] or (
                self.headers.get_content_type() != "application/x-www-form-urlencoded"):
            self.message(403, "denied")
            return
        try:
            values = parse_qs(self.rfile.read(self.size(512)).decode("ascii"),
                              strict_parsing=True, max_num_fields=2)
            profile, = values["profile"]
            proof, = values["form"]
            expiry, digest = proof.split(".", 1)
            cookie = SimpleCookie(self.headers.get("Cookie", ""))
            browser = cookie[PORTAL_COOKIE].value
            now = int(time.time())
            if (profile not in PROFILES or TOKEN.fullmatch(browser) is None or not expiry.isdecimal()
                    or not now <= int(expiry) <= now + 600
                    or not hmac.compare_digest(self.token(browser, int(expiry)), digest)):
                raise ValueError("Invalid browser proof.")
            addresses = self.headers.get_all("X-Dusk-Client-IP", [])
            if len(addresses) != 1:
                raise ValueError("The trusted ingress address is required.")
            address = str(ipaddress.ip_address(addresses[0]))
            if not self.server.claim_form(proof, int(expiry), now):
                raise ValueError("The demo form was already used.")
        except (CookieError, KeyError, ValueError):
            self.message(403, "denied")
            return
        result = self.server.broker({"action": "provision", "profile": profile, "address": address}, timeout=126)
        if result.get("error") == "capacity":
            self.message(429, "capacity", [("Retry-After", "3600")])
            return
        if result.get("error"):
            self.message(503, "unavailable")
            return
        instance, email, password = result["id"], result["email"], result["password"]
        if INSTANCE_ID.fullmatch(instance) is None or TOKEN.fullmatch(password) is None:
            raise ValueError("Malformed operator response.")
        expires = datetime.fromtimestamp(result["expires"], timezone.utc).strftime("%Y-%m-%d %H:%M UTC")
        link = f"https://{instance}.{self.server.domain}/admin/login"
        content = (f"<p>{escape(self.copy['copy'])}</p>"
                   f"<dl><dt>{escape(self.copy['email'])}</dt><dd><code>{escape(email)}</code></dd>"
                   f"<dt>{escape(self.copy['password'])}</dt><dd><code>{escape(password)}</code></dd></dl>"
                   f"<p>{escape(self.copy['expiry'])} <time>{expires}</time>.</p>"
                   f'<a href="{link}">{escape(self.copy["login"])}</a>')
        self.page(201, self.copy["ready"], content, [
            ("Set-Cookie", f"{PORTAL_COOKIE}=; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=Strict"),
        ])

    def proxy(self, instance, host, expiry):
        remaining = expiry - int(time.time()) if expiry is not None else 20
        if remaining <= 0:
            self.message(410, "expired")
            return
        size = self.size(UPLOAD_LIMIT)
        if size and self.command != "POST":
            self.message(400, "denied")
            return
        requested_connection = {name.strip().lower() for name in self.headers.get("Connection", "").split(",")}
        headers = {key: value for key, value in self.headers.items()
                   if key.lower() in {"accept", "accept-language", "content-type", "cookie", "if-none-match",
                                      "if-modified-since", "origin", "referer", "user-agent", "x-dusk-csrf"}
                   and key.lower() not in requested_connection}
        if self.command == "POST" and urlsplit(self.path).path == "/jobs/site-backup":
            authorization = self.headers.get_all("Authorization", [])
            if len(authorization) == 1 and len(authorization[0]) <= 128:
                headers["Authorization"] = authorization[0]
        headers.update({"Host": host, "Connection": "close"})
        data = self.rfile.read(size) if size else None
        if data is not None and len(data) != size:
            self.message(400, "denied")
            return
        remaining = expiry - int(time.time()) if expiry is not None else 20
        if remaining <= 0:
            self.message(410, "expired")
            return
        upstream = UnixHTTPConnection(self.server.run / "sites" / instance / "http.sock", timeout=min(20, remaining))
        try:
            try:
                upstream.request(self.command, self.path, body=data, headers=headers)
                response = upstream.getresponse()
                body = response.read(RESPONSE_LIMIT + 1)
            except (OSError, HTTPException):
                self.message(502, "unavailable")
                return
            if len(body) > RESPONSE_LIMIT:
                self.message(502, "unavailable")
                return
            excluded = HOP_HEADERS | {"server", "date", "content-length", "referrer-policy", "x-robots-tag",
                                      "cache-control", "x-content-type-options", "strict-transport-security",
                                      "x-dusk-demo-expires"}
            excluded.update(name.strip().lower() for name in response.getheader("Connection", "").split(","))
            response_headers = []
            for key, value in response.getheaders():
                name = key.lower()
                if name in excluded or name == "set-cookie" and re.search(r";\s*domain\s*=", value, re.I):
                    continue
                if name == "location":
                    target = urlsplit(value)
                    if (target.netloc and (target.scheme != "https" or target.netloc != host)
                            or target.scheme not in ("", "https") or value.startswith("//")):
                        self.message(502, "unavailable")
                        return
                response_headers.append((key, value))
            if expiry is not None and expiry <= int(time.time()):
                self.message(410, "expired")
                return
            if expiry is not None and self.command == "GET" and urlsplit(self.path).path == "/admin/session":
                response_headers.append(("X-Dusk-Demo-Expires", str(expiry)))
            content_length = response.getheader("Content-Length") if self.command == "HEAD" else None
            self.reply(response.status, body, response_headers, content_length)
        finally:
            upstream.close()

    def message(self, status, code, headers=()):
        location = f"https://{self.server.domain}" + ("/de/" if self.language == "de" else "/")
        self.page(status, self.copy[code], f'<p><a href="{location}">{escape(self.copy["back"])}</a></p>', headers)

    def page(self, status, title, content, headers=(), *, referrer_policy="no-referrer"):
        home = f"https://{self.server.domain}"
        markup = (
            f'<!doctype html><html lang="{self.language}"><head><meta charset="utf-8">'
            f'<meta name="viewport" content="width=device-width, initial-scale=1">'
            f'<title>{escape(title)} | DUSK</title><link rel="stylesheet" href="{home}/portal.css"></head>'
            f'<body><header><a href="{home}/">DUSK CMS</a><a href="{home}{self.copy["locale"]}">'
            f'{escape(self.copy["language"])}</a></header><main><h1>{escape(title)}</h1>{content}</main></body></html>'
        )
        self.reply(status, markup.encode(), [("Content-Type", "text/html; charset=utf-8"),
            ("Content-Security-Policy", f"default-src 'none'; style-src {home}; img-src 'self'; form-action 'self'; "
                                       "base-uri 'none'; frame-ancestors 'none'"), *headers],
                        referrer_policy=referrer_policy)

    def reply(self, status, body, headers, content_length=None, *, referrer_policy="no-referrer"):
        self.send_response(status)
        for key, value in headers:
            self.send_header(key, value)
        self.send_header("Content-Length", content_length if content_length and content_length.isdecimal() else str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("Referrer-Policy", referrer_policy)
        self.send_header("X-Robots-Tag", "noindex, nofollow")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.end_headers()
        if self.command != "HEAD":
            self.wfile.write(body)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--socket", type=Path, required=True)
    parser.add_argument("--run", type=Path, required=True)
    parser.add_argument("--domain", required=True)
    args = parser.parse_args()
    if os.getuid() == 0:
        raise SystemExit("Run the demo gateway with its own unprivileged user.")
    if not HOST.fullmatch(args.domain) or "." not in args.domain or args.socket != args.socket.resolve():
        raise SystemExit("Use an explicit domain and an absolute Unix socket path.")
    if args.socket.parent.stat().st_uid != os.getuid():
        raise SystemExit("The gateway socket needs its own directory.")
    os.umask(0o007)
    with args.socket.with_suffix(".lock").open("a+b") as singleton:
        fcntl.flock(singleton, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if args.socket.exists():
            if not args.socket.is_socket():
                raise SystemExit("Unexpected gateway socket path.")
            args.socket.unlink()
        with Gateway(str(args.socket), args.domain, args.run) as gateway:
            try:
                gateway.serve_forever()
            finally:
                args.socket.unlink(missing_ok=True)


if __name__ == "__main__":
    logging.basicConfig(level=logging.INFO, format="%(levelname)s %(message)s")
    main()
