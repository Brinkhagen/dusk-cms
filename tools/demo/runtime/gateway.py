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

from demo_access import COOKIE as ACCESS_COOKIE, LIFETIME, DemoAccess
from leases import BROWSER_TOKEN, IDLE_SECONDS, INSTANCE_ID, LEASE_SECONDS, PREVIEW_SITES, RETIRED_PREVIEWS

log = logging.getLogger("dusk-demo")
HOST = re.compile(r"[a-z0-9](?:[a-z0-9.-]{0,62}[a-z0-9])?")
TOKEN = re.compile(r"[A-Za-z0-9_-]{20,128}")
UPLOAD_LIMIT = 13 * 1024 * 1024
RESPONSE_LIMIT = 14 * 1024 * 1024
HOP_HEADERS = {"connection", "transfer-encoding", "keep-alive", "proxy-authenticate", "proxy-authorization",
               "te", "trailer", "upgrade", "proxy-connection", "expect"}
PORTAL_COOKIE = "__Host-dusk-demo-form"
CREATOR_COOKIE = "__Host-dusk-demo-creator"
RESUME_COOKIE = "__Host-dusk-demo-resume"
ACTIVITY_COOKIE = "__Host-dusk-demo-activity"
ACTIVITY_PATH = "/demo/activity"
ROOT = Path(__file__).resolve().parent
PORTAL_ASSETS = {
    "/portal.css": (ROOT / "portal.css", "text/css; charset=utf-8"),
    "/portal.js": (ROOT / "portal.js", "text/javascript; charset=utf-8"),
    "/portal/logo.svg": (ROOT.parents[2] / "assets" / "branding" / "logo.svg", "image/svg+xml"),
    "/portal/core.css": (ROOT.parents[2] / "public" / "styles" / "admin-core.css", "text/css; charset=utf-8"),
    "/portal/dusk.jpg": (ROOT / "portal-media" / "dusk.jpg", "image/jpeg"),
}
NATIVE_SESSION = "__Host-DuskAdmin"
INSTANT_PATH = "/demo/instant"
HANDOFF_PATH = "/demo/handoff"
COPY = {
    "en": {
        "title": "Make the website yours", "message": "Explore a site built with DUSK CMS, then make changes in your own private copy. Free to try, with no registration.",
        "dusk": "DUSK product demo", "sample_content": "Explore and edit the bilingual DUSK website, including its pages, posts, images and menus.",
        "preview": "View website", "start": "Start interactive demo",
        "rules": "Use sample data only. Your demo and changes are deleted after at most {maximum} or after {idle} of inactivity. An infrastructure restart can end the session early.",
        "preparing": "Preparing your website and dashboard…",
        "ready": "Your private demo is ready", "email": "Email", "password": "Password", "login": "Open the DUSK sign-in",
        "expiry": "Time remaining", "copy": "Use these credentials to sign in manually.",
        "website": "Visit website", "dashboard": "Open dashboard", "credentials": "Show sign-in credentials",
        "copy_email": "Copy email", "copy_password": "Copy password", "copied": "Copied", "copy_failed": "Select the credentials to copy them.",
        "appearance": "Appearance", "light": "Light", "dark": "Dark", "system": "System",
        "empty": "Start from scratch", "empty_help": "Open a fresh DUSK site with no example content.",
        "empty_start": "Start an empty demo", "ready_message": "Publish a change in the dashboard and see it live on your private website.",
        "alternatives": "Open the normal sign-in",
        "capacity": "Demo capacity reached. Try again later.", "unavailable": "This demo is temporarily unavailable.",
        "expired": "This demo link has expired or is unavailable.", "denied": "The request was declined.",
        "resume": "Continue your demo", "pending": "Your demo is still being prepared. Try again shortly.",
        "empty_installation": "Empty installation", "active_empty": "Your empty installation is active.",
        "active_dusk": "Your DUSK product demo is active.", "active_legacy": "Your previous demo is active.",
        "active_limit": "You can start another demo after this instance expires. The public example is available now.",
        "warning": "Your demo is about to be deleted. Save your work now.",
        "idle_info": "The countdown shows the next deadline, including inactivity.",
        "back": "Back to the demo sites", "language": "Deutsch", "locale": "/de/",
    },
    "de": {
        "title": "Mach die Website zu deiner", "message": "Entdecke eine mit DUSK CMS erstellte Website und bearbeite sie in deiner eigenen Kopie. Kostenlos und ohne Registrierung.",
        "dusk": "DUSK-Produktdemo", "sample_content": "Erkunde und bearbeite die zweisprachige DUSK-Website mit Seiten, Beiträgen, Bildern und Menüs.",
        "preview": "Website ansehen", "start": "Interaktive Demo starten",
        "rules": "Verwende ausschließlich Beispieldaten. Deine Demo und deine Änderungen werden spätestens nach {maximum} oder nach {idle} Inaktivität gelöscht. Ein Neustart der Infrastruktur kann die Sitzung früher beenden.",
        "preparing": "Website und Dashboard werden vorbereitet …",
        "ready": "Deine private Demo ist bereit", "email": "E-Mail-Adresse", "password": "Passwort", "login": "DUSK-Anmeldung öffnen",
        "expiry": "Verbleibende Zeit", "copy": "Mit diesen Zugangsdaten kannst du dich auch manuell anmelden.",
        "website": "Website besuchen", "dashboard": "Dashboard öffnen", "credentials": "Zugangsdaten anzeigen",
        "copy_email": "E-Mail-Adresse kopieren", "copy_password": "Passwort kopieren", "copied": "Kopiert", "copy_failed": "Markiere die Zugangsdaten zum Kopieren.",
        "appearance": "Darstellung", "light": "Hell", "dark": "Dunkel", "system": "System",
        "empty": "Von Grund auf beginnen", "empty_help": "Öffne eine frische DUSK-Website ohne Beispielinhalte.",
        "empty_start": "Leere Demo starten", "ready_message": "Veröffentliche eine Änderung im Dashboard und sieh sie dir direkt auf deiner eigenen Website an.",
        "alternatives": "Normale Anmeldung öffnen",
        "capacity": "Alle verfügbaren Demoplätze sind belegt. Versuche es später erneut.", "unavailable": "Diese Demo ist vorübergehend nicht erreichbar.",
        "expired": "Dieser Demo-Link ist abgelaufen oder nicht verfügbar.", "denied": "Die Anfrage wurde abgelehnt.",
        "resume": "Deine Demo fortsetzen", "pending": "Deine Demo wird vorbereitet. Versuche es gleich erneut.",
        "empty_installation": "Leere Installation", "active_empty": "Deine leere Installation ist aktiv.",
        "active_dusk": "Deine DUSK-Produktdemo ist aktiv.", "active_legacy": "Deine bisherige Demo ist aktiv.",
        "active_limit": "Nach Ablauf dieser Instanz kannst du eine weitere Demo starten. Die öffentliche Beispielwebsite ist sofort verfügbar.",
        "warning": "Deine Demo wird in Kürze gelöscht. Sichere jetzt deine Arbeit.",
        "idle_info": "Der Countdown zeigt die nächste Frist einschließlich Inaktivität.",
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
        self.provision_slots = threading.BoundedSemaphore(3)
        self.csrf_key = secrets.token_bytes(32)
        self.form_lock = threading.Lock()
        self.used_forms = {}
        self.access = DemoAccess()
        super().__init__(path, RequestHandler)

    def claim_form(self, proof, expiry, now):
        with self.form_lock:
            self.used_forms = {key: limit for key, limit in self.used_forms.items() if limit >= now}
            if proof in self.used_forms or len(self.used_forms) >= 512:
                return False
            self.used_forms[proof] = expiry
            return True

    def service_actions(self):
        self.access.prune(int(time.time()))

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
            if (self.server.domain == "demo.duskcms.org" and instance in RETIRED_PREVIEWS
                    and self.preview_path(path)):
                landing = "/de/" if self.language == "de" else "/"
                self.reply(308, b"", [("Location", "https://preview-dusk.demo.duskcms.org" + landing)])
                return
            if INSTANCE_ID.fullmatch(instance) is None and instance not in PREVIEW_SITES:
                self.message(404, "expired")
                return
            if path == "/setup" or path.startswith("/setup/"):
                self.message(404, "expired")
                return
            if instance in PREVIEW_SITES and not self.preview_path(path):
                self.message(404, "expired")
                return
            route = self.server.broker({"action": "resolve", "id": instance}).get("route")
            if route is None:
                self.message(410, "expired")
                return
            if path in (INSTANT_PATH, HANDOFF_PATH, ACTIVITY_PATH):
                if url.query or self.command != "POST" or route["expires"] is None or route["expires"] <= int(time.time()):
                    self.message(403, "denied")
                elif path == HANDOFF_PATH:
                    self.handoff(instance, host, route.get("hard_expires", route["expires"]))
                elif path == INSTANT_PATH:
                    self.instant(instance, host, route)
                elif self.headers.get_all("Origin", []) == ["https://" + host] and self.size(0) == 0:
                    current = self.touch(instance)
                    if current is None:
                        self.message(403, "denied")
                    else:
                        self.reply(204, b"", [("X-Dusk-Demo-Expires", str(current["expires"]))])
                else:
                    self.message(403, "denied")
                return
            is_navigation = (self.command == "GET" and self.headers.get("Sec-Fetch-Mode") == "navigate"
                             and self.headers.get("Sec-Fetch-User") == "?1"
                             and self.headers.get("Sec-Fetch-Site") in ("same-origin", "none"))
            if route.get("idle_seconds") and is_navigation and self.preview_path(path):
                route = self.touch(instance) or route
            self.proxy(instance, host, route)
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

    def portal_form(self, limit, field_count):
        length = self.size(limit)
        body = self.rfile.read(length)
        if (len(body) != length or self.headers.get_all("Origin", []) != ["https://" + self.server.domain]
                or self.headers.get_content_type() != "application/x-www-form-urlencoded"):
            raise ValueError("Invalid browser form.")
        return parse_qs(body.decode("ascii"), strict_parsing=True, max_num_fields=field_count)

    def touch(self, instance):
        proof = self.browser_cookie(ACTIVITY_COOKIE)
        if proof is not None:
            return self.server.broker({"action": "activity", "id": instance, "proof": proof}).get("route")
        return None

    def activity_cookie(self, instance, hard_expiry):
        key = self.server.broker({"action": "activity_key", "id": instance}).get("key")
        if isinstance(key, str) and re.fullmatch(r"[a-f0-9]{64}", key):
            seconds = min(LEASE_SECONDS, max(0, hard_expiry - int(time.time())))
            return [("Set-Cookie", f"{ACTIVITY_COOKIE}={key}; Max-Age={seconds}; Path=/; Secure; HttpOnly; SameSite=Lax")]
        return []

    def duration(self, seconds):
        minutes = (seconds + 59) // 60
        if minutes % 60 == 0:
            return f"{minutes // 60} " + ("Stunden" if self.language == "de" else "hours")
        return f"{minutes} " + ("Minuten" if self.language == "de" else "minutes")

    def lease_rules(self):
        try:
            policy = self.server.broker({"action": "policy"})
        except OSError:
            policy = {}
        return self.copy["rules"].format(maximum=self.duration(policy.get("lifetime", LEASE_SECONDS)),
                                         idle=self.duration(policy.get("idle_seconds", IDLE_SECONDS)))

    def resume_actions(self, landing, token, active):
        state = {"dusk": "active_dusk", "empty": "active_empty"}.get(active.get("profile"), "active_legacy")
        options = "".join(
            f'<button type="submit" name="destination" value="{destination}" class="{style}">'
            f'{escape(self.copy[destination])}</button>'
            for destination, style in (("website", "secondary"), ("dashboard", "primary"))
        )
        return (f'<section class="empty"><div><h2>{escape(self.copy["resume"])}</h2>'
                f'<p class="active-profile">{escape(self.copy[state])}</p><p>{escape(self.copy["active_limit"])}</p>'
                f'{self.countdown(active["expires"])}</div>'
                f'<form class="profile-actions" method="post" action="{landing}resume">'
                f'<input type="hidden" name="form" value="{token}">{options}</form></section>')

    def portal(self, path):
        landing = "/de/" if self.language == "de" else "/"
        if self.command == "POST" and path == "/authorize" and not urlsplit(self.path).query:
            self.authorize()
            return
        if self.command in ("GET", "HEAD") and path in PORTAL_ASSETS:
            asset, media_type = PORTAL_ASSETS[path]
            self.reply(200, asset.read_bytes(), [("Content-Type", media_type)])
            return
        if self.command in ("GET", "HEAD") and path == landing:
            value = secrets.token_urlsafe(24)
            expiry = int(time.time()) + 600
            token = f"{expiry}.{self.token(value, expiry)}"
            preview = f"https://preview-dusk.{self.server.domain}{landing}"
            preparing = escape(self.copy["preparing"])
            owner = self.browser_cookie(RESUME_COOKIE)
            active = (self.server.broker({"action": "owned", "owner": owner}).get("route")
                      if owner and BROWSER_TOKEN.fullmatch(owner) else None)
            active = active if active and INSTANCE_ID.fullmatch(active["id"]) else None
            visitor_cookie = []
            if not owner or not BROWSER_TOKEN.fullmatch(owner):
                owner = secrets.token_urlsafe(32)
                visitor_cookie.append(("Set-Cookie", f"{RESUME_COOKIE}={owner}; Max-Age={LEASE_SECONDS}; "
                                                       "Path=/; Secure; HttpOnly; SameSite=Lax"))
            start_product = start_empty = ""
            if not active:
                start_product = (f'<form method="post" action="{landing}start" data-provision="{preparing}">'
                                 '<input type="hidden" name="profile" value="dusk">'
                                 f'<input type="hidden" name="form" value="{token}">'
                                 f'<button type="submit">{escape(self.copy["start"])}</button></form>')
                start_empty = (f'<section class="empty"><div><h2>{escape(self.copy["empty"])}</h2>'
                               f'<p>{escape(self.copy["empty_help"])}</p></div>'
                               f'<form method="post" action="{landing}start" data-provision="{preparing}">'
                               '<input type="hidden" name="profile" value="empty">'
                               f'<input type="hidden" name="form" value="{token}">'
                               f'<button type="submit">{escape(self.copy["empty_start"])}</button></form></section>')
            content = (f'<p class="intro">{escape(self.copy["message"])}</p>'
                       f'<div class="profiles"><article><div class="profile-content">'
                       f'<p>DUSK Default 2027</p><h2>{escape(self.copy["dusk"])}</h2>'
                       f'<p class="sample-content">{escape(self.copy["sample_content"])}</p>'
                       f'<div class="profile-actions"><a href="{preview}">{escape(self.copy["preview"])}</a>'
                       f'{start_product}</div></div>'
                       '<img src="/portal/dusk.jpg" width="1120" height="720" alt=""></article></div>'
                       f'{start_empty}'
                       f'<p class="lease-note">{escape(self.lease_rules())}</p>'
                       '<p class="provision-status" role="status"></p>')
            # Native form navigation needs a same-origin Origin header in the browser.
            form_target = ""
            if active:
                content = self.resume_actions(landing, token, active) + content
                form_target = f'https://{active["id"]}.{self.server.domain}'
            self.page(200, self.copy["title"], content, [("Set-Cookie",
                f"{PORTAL_COOKIE}={value}; Max-Age=600; Path=/; Secure; HttpOnly; SameSite=Strict"), *visitor_cookie],
                referrer_policy="same-origin", form_target=form_target)
            return
        if self.command != "POST" or path not in (landing + "start", landing + "resume") or urlsplit(self.path).query:
            self.message(404, "expired")
            return
        try:
            values = self.portal_form(512, 2)
            resume = path == landing + "resume"
            destination, = values["destination"] if resume else ("dashboard",)
            profile, = values["profile"] if not resume else ("dusk",)
            owner = self.browser_cookie(RESUME_COOKIE)
            proof, = values["form"]
            expiry, digest = proof.split(".", 1)
            cookie = SimpleCookie(self.headers.get("Cookie", ""))
            browser = cookie[PORTAL_COOKIE].value
            now = int(time.time())
            if (profile not in ("dusk", "empty") or destination not in ("website", "dashboard")
                    or owner is None or BROWSER_TOKEN.fullmatch(owner) is None
                    or TOKEN.fullmatch(browser) is None or not expiry.isdecimal()
                    or not now <= int(expiry) <= now + 600
                    or not hmac.compare_digest(self.token(browser, int(expiry)), digest)):
                raise ValueError("Invalid browser proof.")
            if not resume:
                addresses = self.headers.get_all("X-Dusk-Client-IP", [])
                if len(addresses) != 1:
                    raise ValueError("The trusted ingress address is required.")
                address = str(ipaddress.ip_address(addresses[0]))
            if not self.server.claim_form(proof, int(expiry), now):
                raise ValueError("The demo form was already used.")
        except (CookieError, KeyError, ValueError):
            self.message(403, "denied")
            return
        if resume:
            current = self.server.broker({"action": "resume", "owner": owner}).get("route")
            if current is None:
                self.message(410, "expired")
                return
            target = landing if destination == "website" else "/admin/login"
            self.reply(303, b"", [("Location", f'https://{current["id"]}.{self.server.domain}{target}')],
                       referrer_policy="strict-origin")
            return
        if not self.server.provision_slots.acquire(blocking=False):
            self.message(429, "capacity", [("Retry-After", "15")])
            return
        try:
            result = self.server.broker({"action": "provision", "profile": profile, "address": address, "owner": owner},
                                        timeout=126)
        finally:
            self.server.provision_slots.release()
        if result.get("error") == "existing":
            current = self.server.broker({"action": "owned", "owner": owner}).get("route")
            if current:
                self.reply(303, b"", [("Location", landing)])
            else:
                self.message(409, "pending", [("Retry-After", "15")])
            return
        if result.get("error") == "capacity":
            self.message(429, "capacity", [("Retry-After", str(result.get("retry_after", 60)))])
            return
        if result.get("error"):
            self.message(503, "unavailable")
            return
        instance, email, password = result["id"], result["email"], result["password"]
        if INSTANCE_ID.fullmatch(instance) is None or TOKEN.fullmatch(password) is None:
            raise ValueError("Malformed operator response.")
        deadline = result["expires"]
        host = f"https://{instance}.{self.server.domain}"
        creator = owner
        proof = self.server.access.issue(instance, deadline, email, password, creator)
        grant_end = min(deadline, int(time.time()) + LIFETIME)
        website = "/de/" if self.language == "de" else "/"
        actions = "".join(
            f'<a class="{style}" href="{host}{path}" data-handoff="{destination}" data-grant-end="{grant_end}">'
            f'{escape(self.copy[destination])}</a>'
            f'<form id="handoff-{destination}" method="post" action="{host}{HANDOFF_PATH}" hidden '
            f'data-instance="{instance}" data-reference="{proof}">'
            f'<input type="hidden" name="grant">'
            f'<input type="hidden" name="destination" value="{destination}">'
            f'<input type="hidden" name="locale" value="{self.language}">'
            f'</form>'
            for destination, style, path in (("website", "secondary", website), ("dashboard", "primary", "/admin/login"))
        )
        name, description = (("dusk", "sample_content") if profile == "dusk" else ("empty_installation", "empty_help"))
        content = (f'<h2 class="confirmed-profile">{escape(self.copy[name])}</h2>'
                   f'<p class="intro">{escape(self.copy[description])}</p>'
                   f'<p>{escape(self.copy["ready_message"])}</p>'
                   f'<div class="confirmation">{self.countdown(deadline)}'
                   f'<div class="confirmation-actions">{actions}</div></div>'
                   f'<details class="credentials"><summary>{escape(self.copy["credentials"])}</summary>'
                   f"<p>{escape(self.copy['copy'])}</p>"
                   f'<dl>{self.credential("email", email)}{self.credential("password", password)}</dl>'
                   '<span class="copy-status" role="status"></span>'
                   f'<p><a href="{host}/admin/login">{escape(self.copy["alternatives"])}</a></p></details>')
        self.page(201, self.copy["ready"], content, [
            ("Set-Cookie", f"{PORTAL_COOKIE}=; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=Strict"),
            ("Set-Cookie", f"{CREATOR_COOKIE}={creator}; Max-Age={LIFETIME}; Path=/; Secure; HttpOnly; SameSite=Strict"),
            ("Set-Cookie", f"{RESUME_COOKIE}={owner}; Max-Age={LEASE_SECONDS}; Path=/; Secure; HttpOnly; SameSite=Lax"),
        ], referrer_policy="strict-origin", form_target=host)

    def countdown(self, deadline):
        expires = datetime.fromtimestamp(deadline, timezone.utc)
        return (f'<div class="expiry"><span>{escape(self.copy["expiry"])}</span>'
                f'<output data-deadline="{deadline}" data-warning="{escape(self.copy["warning"])}" data-expired="{escape(self.copy["expired"])}" aria-live="off"></output>'
                f'<time datetime="{expires.isoformat()}">{expires:%Y-%m-%d %H:%M UTC}</time>'
                f'<p>{escape(self.copy["idle_info"])}</p><p data-expiry-warning role="status" hidden></p></div>')

    def credential(self, key, value):
        return (f'<dt>{escape(self.copy[key])}</dt><dd><details><summary>{escape(self.copy[key])}</summary>'
                f'<code>{escape(value)}</code>'
                f'<button type="button" class="secondary copy-credentials" hidden '
                f'data-copied="{escape(self.copy["copied"])}" data-failed="{escape(self.copy["copy_failed"])}">'
                f'{escape(self.copy["copy_" + key])}</button></details></dd>')

    def authorize(self):
        creator = self.browser_cookie(CREATOR_COOKIE)
        try:
            fields = self.portal_form(256, 2)
            instance, = fields["instance"]
            reference, = fields["reference"]
            if creator is None or not INSTANCE_ID.fullmatch(instance) or not TOKEN.fullmatch(reference):
                raise ValueError("Invalid demo authorization.")
        except (KeyError, ValueError):
            self.message(403, "denied")
            return
        transfer = self.server.access.authorize(instance, reference, creator)
        if transfer is None:
            self.message(403, "expired")
            return
        self.reply(200, transfer.encode("ascii"), [("Content-Type", "text/plain; charset=utf-8")])

    def browser_cookie(self, name):
        try:
            candidate = SimpleCookie(self.headers.get("Cookie", "")).get(name)
        except CookieError:
            return None
        return candidate.value if candidate is not None and TOKEN.fullmatch(candidate.value) else None

    def handoff(self, instance, host, expiry):
        try:
            values = self.portal_form(512, 3)
            proof, = values["grant"]
            destination, = values["destination"]
            locale, = values["locale"]
            if not TOKEN.fullmatch(proof) or destination not in ("website", "dashboard") or locale not in COPY:
                raise ValueError("Invalid demo handoff.")
        except (KeyError, ValueError):
            self.message(403, "denied")
            return
        binding = self.server.access.handoff(instance, proof)
        if binding is None:
            self.message(403, "expired")
            return
        browser, lifetime = binding
        headers = [("Set-Cookie", f"{ACCESS_COOKIE}={browser}; Max-Age={lifetime}; Path=/; Secure; HttpOnly; SameSite=Strict")]
        path = "/de/" if locale == "de" else "/"
        if destination == "dashboard":
            path = "/admin/login"
        self.reply(303, b"", [("Location", path), *headers, *self.activity_cookie(instance, expiry)])

    def instant(self, instance, host, route):
        if self.headers.get_all("Origin", []) != ["https://" + host] or self.size(0) != 0:
            self.message(403, "denied")
            return
        session = self.native_login(instance, host, self.browser_cookie(ACCESS_COOKIE), route["expires"])
        if session is None:
            self.message(403, "expired")
            return
        hard_expiry = route.get("hard_expires", route["expires"])
        if route.get("idle_seconds"):
            session = self.persist_session(session, hard_expiry)
        self.reply(204, b"", [("Set-Cookie", session)])

    def native_login(self, instance, host, browser, expiry):
        credentials = self.server.access.consume(instance, browser)
        if credentials is None or expiry <= int(time.time()):
            return None

        def send(method, headers, body=None):
            upstream = UnixHTTPConnection(self.server.run / "sites" / instance / "http.sock", timeout=10)
            try:
                upstream.request(method, "/admin/session", body=body, headers={"Host": host, **headers})
                response = upstream.getresponse()
                content = response.read(16385)
                if len(content) > 16384:
                    raise ValueError("The native session response exceeded its limit.")
                return response.status, response.getheaders(), content
            finally:
                upstream.close()

        status, headers, content = send("GET", {})
        initial = self.native_cookie(headers)
        if status != 200 or initial is None:
            return None
        email, password = credentials
        payload = json.loads(content)
        csrf = payload.get("csrf") if isinstance(payload, dict) else None
        if not isinstance(csrf, str) or not re.fullmatch(r"[a-zA-Z0-9._+/=-]{1,2048}", csrf):
            return None
        status, headers, _ = send("POST", {
            "Content-Type": "application/json", "Origin": "https://" + host,
            "Cookie": f"{NATIVE_SESSION}={initial.value}", "X-Dusk-CSRF": csrf,
        }, json.dumps({"email": email, "password": password}))
        cookie = self.native_cookie(headers)
        return cookie.OutputString() if status == 204 and cookie and expiry > int(time.time()) else None

    def persist_session(self, header, hard_expiry):
        cookie = self.native_cookie([("Set-Cookie", header)])
        if cookie is None or cookie["expires"] or cookie["max-age"]:
            return header
        cookie["max-age"] = min(LEASE_SECONDS, max(0, hard_expiry - int(time.time())))
        return cookie.OutputString()

    @staticmethod
    def native_cookie(headers):
        cookies = SimpleCookie()
        for key, value in headers:
            if key.lower() == "set-cookie" and value.startswith(f"{NATIVE_SESSION}="):
                try:
                    cookies.load(value)
                except CookieError:
                    return None
        cookie = cookies.get(NATIVE_SESSION)
        if (cookie and cookie["path"] == "/" and not cookie["domain"] and cookie["secure"] and cookie["httponly"]
                and cookie["samesite"].lower() == "strict" and TOKEN.fullmatch(cookie.value)):
            return cookie
        return None

    def proxy(self, instance, host, route):
        expiry = route["expires"]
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
        for name in tuple(headers):
            if name.lower() == "cookie":
                headers[name] = ";".join(part for part in headers[name].split(";")
                                          if part.strip().partition("=")[0] not in (ACCESS_COOKIE, ACTIVITY_COOKIE))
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
                                      "x-dusk-demo-expires", "x-dusk-demo-instant", "x-dusk-demo-idle"}
            excluded.update(name.strip().lower() for name in response.getheader("Connection", "").split(","))
            response_headers = []
            for key, value in response.getheaders():
                name = key.lower()
                if name in excluded or name == "set-cookie" and (value.startswith((f"{ACCESS_COOKIE}=", f"{ACTIVITY_COOKIE}="))
                                                               or re.search(r";\s*domain\s*=", value, re.I)):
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
            session_path = urlsplit(self.path).path == "/admin/session"
            if route.get("idle_seconds") and session_path and self.command == "POST" and response.status == 204:
                hard_expiry = route["hard_expires"]
                response_headers = [
                    (key, self.persist_session(value, hard_expiry) if key.lower() == "set-cookie" else value)
                    for key, value in response_headers
                ]
                response_headers.extend(self.activity_cookie(instance, hard_expiry))
            if expiry is not None and self.command == "GET" and session_path:
                response_headers.append(("X-Dusk-Demo-Expires", str(expiry)))
                if route.get("idle_seconds"):
                    response_headers.append(("X-Dusk-Demo-Idle", str(route["idle_seconds"])))
                if self.server.access.available(instance, self.browser_cookie(ACCESS_COOKIE)):
                    response_headers.append(("X-Dusk-Demo-Instant", "available"))
            content_length = response.getheader("Content-Length") if self.command == "HEAD" else None
            self.reply(response.status, body, response_headers, content_length)
        finally:
            upstream.close()

    def message(self, status, code, headers=()):
        location = f"https://{self.server.domain}" + ("/de/" if self.language == "de" else "/")
        preview = f"https://preview-dusk.{self.server.domain}" + ("/de/" if self.language == "de" else "/")
        links = f'<p><a href="{location}">{escape(self.copy["back"])}</a></p>'
        if code in ("capacity", "pending"):
            links = f'<p><a href="{preview}">{escape(self.copy["preview"])}</a></p>' + links
        self.page(status, self.copy[code], links, headers)

    def page(self, status, title, content, headers=(), *, referrer_policy="no-referrer", form_target=""):
        home = f"https://{self.server.domain}"
        portal = self.headers.get("Host") == self.server.domain
        assets = "" if portal else home
        controls = ""
        script = ""
        if portal:
            options = "".join(f'<option value="{mode}">{escape(self.copy[mode])}</option>'
                              for mode in ("system", "light", "dark"))
            controls = (f'<div class="appearance" hidden><label for="portal-appearance">'
                        f'{escape(self.copy["appearance"])}</label><select id="portal-appearance">{options}</select></div>')
            script = '<script src="/portal.js"></script>'
        markup = (
            f'<!doctype html><html lang="{self.language}"><head><meta charset="utf-8">'
            f'<meta name="viewport" content="width=device-width, initial-scale=1">'
            f'<title>{escape(title)} | DUSK</title>{script}<link rel="stylesheet" href="{assets}/portal.css"></head>'
            f'<body><header><a class="brand" href="{home}/"><img src="{assets}/portal/logo.svg" alt="" '
            f'width="36" height="36">DUSK CMS</a><div class="portal-tools">{controls}'
            f'<a href="{home}{self.copy["locale"]}">{escape(self.copy["language"])}</a></div></header>'
            f'<main><h1>{escape(title)}</h1>{content}</main></body></html>'
        )
        script_source = "'self'" if portal else "'none'"
        asset_source = "'self'" if portal else home
        sources = f"form-action 'self' {form_target};" if form_target else "form-action 'self';"
        self.reply(status, markup.encode(), [("Content-Type", "text/html; charset=utf-8"),
            ("Content-Security-Policy", f"default-src 'none'; script-src {script_source}; "
                                       f"style-src {asset_source}; img-src {asset_source}; connect-src 'self'; {sources} "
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
