"""Loopback Unix-socket acceptance against the real, disposable demo image."""

from http.cookies import SimpleCookie
import json
from pathlib import Path
import re
import sqlite3
import subprocess
import sys
import time
from urllib.parse import urlencode

from demo_access import COOKIE as ACCESS_COOKIE
from gateway import UnixHTTPConnection

gateway, state, run = [Path(argument) for argument in sys.argv[1:]]
domain = "demo.test"


def check(ok, description):
    if not ok:
        raise RuntimeError(description)


def request(host, path, *, method="GET", headers=None, data=None, timeout=135):
    connection = UnixHTTPConnection(gateway, timeout=timeout)
    try:
        connection.request(method, path, body=data, headers={"Host": host, **(headers or {})})
        response = connection.getresponse()
        return response.status, response.getheaders(), response.read()
    finally:
        connection.close()


def start(profile, address):
    status, headers, body = request(domain, "/de/")
    check(status == 200 and b"Interaktive Demo starten" in body, "The German entry page did not load.")
    cookie = "; ".join(value.split(";", 1)[0] for key, value in headers if key == "Set-Cookie")
    proof = re.search(rb'name="form" value="([^"]+)"', body)[1].decode()
    data = urlencode({"profile": profile, "form": proof})
    status, headers, body = request(domain, "/de/start", method="POST", headers={
        "Origin": "https://" + domain, "Cookie": cookie,
        "X-Dusk-Client-IP": address, "Content-Type": "application/x-www-form-urlencoded",
    }, data=data)
    check(status == 201 and dict(headers)["Cache-Control"] == "no-store", f"Demo issuance failed (HTTP {status}).")
    host = re.search(rb'https://([a-f0-9]{32}\.demo\.test)/admin/login', body)[1].decode()
    email, password = [value.decode() for value in re.findall(rb'<code>([^<>]+)</code>', body)]
    creator = next(value.split(";", 1)[0] for _, value in headers
                   if value.startswith("__Host-dusk-demo-creator="))
    reference = re.search(rb'data-reference="([^"]+)"', body)[1].decode()
    data = urlencode({"instance": host.split(".", 1)[0], "reference": reference})
    origin = {"Origin": "https://" + domain, "Content-Type": "application/x-www-form-urlencoded"}
    check(request(domain, "/authorize", method="POST", headers=origin, data=data)[0] == 403,
          "The ready-page reference alone could authorize another browser.")
    def authorize():
        status, _, transfer = request(domain, "/authorize", method="POST",
                                      headers={**origin, "Cookie": creator}, data=data)
        check(status == 200 and re.fullmatch(rb"[A-Za-z0-9_-]{43}", transfer),
              "The originating browser could not authorize.")
        return transfer.decode()

    keep = next(value.split(";", 1)[0] for _, value in headers
                if value.startswith("__Host-dusk-demo-resume="))
    status, returning_headers, returning = request(domain, "/de/", headers={"Cookie": keep})
    check(status == 200 and b"Deine Demo fortsetzen" in returning
          and b'data-reference=' not in returning and b'<code>' not in returning,
          "The returning browser did not find its demo without disclosure.")
    check(f"form-action 'self' https://{host};" in dict(returning_headers)["Content-Security-Policy"],
          "The returning browser could not follow its own native redirect.")
    return_cookie = next(value.split(";", 1)[0] for _, value in returning_headers
                         if value.startswith("__Host-dusk-demo-form="))
    form = re.search(rb'name="form" value="([^"]+)"', returning)[1].decode()
    status, resume_headers, _ = request(domain, "/de/resume", method="POST",
        headers={**origin, "Cookie": f"{keep}; {return_cookie}"},
        data=urlencode({"destination": "dashboard", "form": form}))
    check(status == 303 and dict(resume_headers)["Location"] == f"https://{host}/admin/login",
          "Returning to the portal provisioned another demo or opened the wrong instance.")
    return host, email, password, authorize


def sign_in(host, email, password):
    status, headers, raw = request(host, "/admin/session")
    check(status == 200, "The ordinary DUSK session endpoint did not load.")
    cookie = SimpleCookie()
    for name, value in headers:
        if name.lower() == "set-cookie":
            cookie.load(value)
    identity_cookie = "__Host-DuskAdmin"
    sent = f"{identity_cookie}={cookie[identity_cookie].value}"
    csrf = json.loads(raw)["csrf"]
    status, headers, _ = request(host, "/admin/session", method="POST", headers={
        "Origin": "https://" + host, "Cookie": sent, "X-Dusk-CSRF": csrf,
        "Content-Type": "application/json",
    }, data=json.dumps({"email": email, "password": password}))
    check(status == 204, "The issued credentials did not sign in through DUSK.")
    for name, value in headers:
        if name.lower() == "set-cookie":
            cookie.load(value)
    return f"{identity_cookie}={cookie[identity_cookie].value}"


def check_limits(host):
    instance = host.split(".", 1)[0]
    container = subprocess.run(
        ["sudo", "-n", "docker", "ps", "-q", "--filter", f"name=^/dusk-demo-[a-f0-9]{{12}}-{instance}$"],
        text=True, capture_output=True, check=True,
    ).stdout.strip()
    check(re.fullmatch(r"[a-f0-9]{12}", container) is not None, "The ephemeral container was not found.")
    details = subprocess.run(["sudo", "-n", "docker", "inspect", "--format", "{{json .HostConfig}}", container],
                             text=True, capture_output=True, check=True)
    limits = json.loads(details.stdout)
    check(limits["NetworkMode"] == "none" and limits["ReadonlyRootfs"] and limits["CapDrop"] == ["ALL"],
          "The demo container did not enforce the network and code boundary.")
    check(limits["Memory"] == 512 * 1024 * 1024 and limits["PidsLimit"] == 64 and limits["NanoCpus"] == 10**9,
          "The demo container did not apply memory, CPU or process limits.")


hostname = "preview-dusk." + domain
deadline = time.monotonic() + 180
while time.monotonic() < deadline:
    status, _, page = request(hostname, "/de/")
    if status == 200 and b"Deine Freiheit." in page:
        break
    time.sleep(2)
else:
    raise RuntimeError("The flagship preview did not become available.")
for path in ("/admin/login", "/setup"):
    check(request(hostname, path)[0] == 404, "The read-only preview exposed a privileged route.")
for theme in ("default", "horizon", "studio", "journal", "forma", "flagship"):
    check(request(f"preview-{theme}.{domain}", "/")[0] == 404, "A retired preview was reachable.")

first, email, password, handoff = start("dusk", "192.0.2.2")
second, _, _, second_handoff = start("dusk", "192.0.3.2")
check(first != second, "Instances reused an address.")
check_limits(first)
check_limits(second)
check(b"Your freedom." in request(first, "/")[2], "The first instance has the wrong site.")
check(b"Your freedom." in request(second, "/")[2], "The second instance has the wrong site.")
check(request(first, "/setup")[0] == 404, "The installer was reachable.")
check(request(first, "/admin/backups")[0] == 403, "The vault did not enforce owner authentication.")
check(request(first, "/jobs/site-backup", method="POST")[0] == 403,
      "The scheduler accepted a request without its credential.")

login_origin = {"Origin": "https://" + domain, "Content-Type": "application/x-www-form-urlencoded"}
handoff_form = urlencode({"grant": handoff(), "destination": "website", "locale": "de"})
check(request(second, "/demo/handoff", method="POST", headers=login_origin, data=handoff_form)[0] == 403,
      "A handoff crossed the instance boundary.")
check(request(first, "/demo/handoff", method="POST", headers={**login_origin, "Origin": "https://other.demo.test"},
              data=handoff_form)[0] == 403, "The handoff accepted an untrusted browser origin.")
status, headers, _ = request(first, "/demo/handoff", method="POST", headers=login_origin, data=handoff_form)
check(status == 303 and dict(headers).get("Location") == "/de/", "The handoff did not open the personal website.")
grant_cookie = next(value.split(";", 1)[0] for key, value in headers if key == "Set-Cookie" and value.startswith(ACCESS_COOKIE + "="))
activity_cookie = next(value.split(";", 1)[0] for key, value in headers if key == "Set-Cookie" and value.startswith("__Host-dusk-demo-activity="))
check(grant_cookie.startswith(ACCESS_COOKIE + "="), "The handoff did not set a private browser cookie.")
check(request(first, "/demo/handoff", method="POST", headers=login_origin, data=handoff_form)[0] == 403,
      "A second browser could reuse the handoff.")
check(dict(request(first, "/admin/session", headers={"Cookie": grant_cookie})[1]).get("X-Dusk-Demo-Instant") == "available",
      "The tenant login did not receive the instant-login state.")
check("X-Dusk-Demo-Instant" not in dict(request(first, "/admin/session")[1]),
      "An anonymous visitor received instant access to an existing instance.")
instant_origin = {"Origin": "https://" + first, "Cookie": grant_cookie}
status, headers, _ = request(first, "/demo/instant", method="POST", headers=instant_origin)
check(status == 204, "The browser handoff could not sign in through the native session boundary.")
cookie = dict(headers)["Set-Cookie"].split(";", 1)[0]
check(request(first, "/demo/instant", method="POST", headers=instant_origin)[0] == 403,
      "The instant-login grant was reusable.")
current = {"Cookie": cookie}

# The secondary action opens the other personal dashboard without revealing a password.
status, headers, _ = request(second, "/demo/handoff", method="POST", headers=login_origin,
    data=urlencode({"grant": second_handoff(), "destination": "dashboard", "locale": "en"}))
check(status == 303 and dict(headers).get("Location") == "/admin/login", "The dashboard action did not open the normal sign-in.")
check(not any(value.startswith("__Host-DuskAdmin=") for _, value in headers), "The dashboard action signed in implicitly.")
second_grant = next(value.split(";", 1)[0] for key, value in headers if key == "Set-Cookie" and value.startswith(ACCESS_COOKIE + "="))
status, headers, _ = request(second, "/demo/instant", method="POST",
    headers={"Origin": "https://" + second, "Cookie": second_grant})
check(status == 204, "Explicit instant login failed for the second browser.")
second_cookie = dict(headers)["Set-Cookie"].split(";", 1)[0]
check(request(second, "/admin", headers={"Cookie": second_cookie})[0] == 200,
      "The dashboard shortcut did not create an authenticated session.")
check(request(first, "/admin", headers=current)[0] == 200, "The normal owner dashboard is not reachable.")
status, _, gallery = request(first, "/admin/themes", headers=current)
check(status == 200 and json.loads(gallery)["available"] == ["brinkhagen.default"],
      "The flagship demo offered obsolete themes.")
check(request(first, "/admin/themes/brinkhagen.horizon/preview", headers=current)[0] == 404,
      "The flagship demo exposed a legacy preview.")
session_status, session_headers, _ = request(first, "/admin/session", headers=current)
deadline = dict(session_headers).get("X-Dusk-Demo-Expires", "")
check(session_status == 200 and deadline.isdecimal() and 1770 <= int(deadline) - int(time.time()) <= 1800,
      "The native shell did not receive the actual lease deadline.")
check(dict(session_headers).get("X-Dusk-Demo-Idle") == "1800", "The dashboard did not receive the idle policy.")
check(request(first, "/demo/activity", method="POST", headers={"Origin": "https://" + first})[0] == 403,
      "A browser without the tenant activity cookie extended the demo.")
check(request(second, "/demo/activity", method="POST", headers={"Origin": "https://" + second,
    "Cookie": activity_cookie})[0] == 403, "A foreign tenant activity cookie extended a demo.")
check(request(first, "/demo/activity", method="POST", headers={"Origin": "https://" + first,
    "Cookie": activity_cookie})[0] == 204, "A tenant activity request could not extend the live deadline.")
for path in ("/admin/extensions/trusted-reference", "/admin/extensions/reviewed-php"):
    check(request(first, path, headers=current)[0] == 403, "The demo owner could read an operator-only PHP feature.")
    check(request(first, path, method="POST", headers={**current, "Origin": "https://" + first})[0] == 403,
          "The demo owner could change an operator-only PHP feature.")
check(request(second, "/admin/security/status", headers=current)[0] == 403, "Cookies crossed an instance boundary.")
status, _, security = request(first, "/admin/security/status", headers=current)
check(status == 200 and json.loads(security), "The native security dashboard did not return system checks.")


def backup_action(action):
    status, _, result = request(first, "/admin/backups", headers=current)
    check(status == 200, "The native backup vault did not open.")
    return request(first, "/admin/backups", method="POST", headers={
        **current, "Origin": "https://" + first, "X-Dusk-CSRF": json.loads(result)["csrf"],
        "Content-Type": "application/json",
    }, data=json.dumps(action))


status, _, backup = backup_action({"action": "create"})
check(status == 201, "The demo owner could not create a native backup.")
backup_id = json.loads(backup)["id"]
status, _, schedule = backup_action({"action": "schedule", "interval": 24})
check(status == 200, "The demo owner could not configure native scheduling.")
schedule_authorization = {"Authorization": "Bearer " + json.loads(schedule)["token"]}
check(request(first, "/jobs/site-backup", method="POST", headers=schedule_authorization)[0] == 204,
      "The valid schedule did not pass through the gateway.")
check(request(second, "/jobs/site-backup", method="POST", headers=schedule_authorization)[0] == 403,
      "An instance accepted a scheduler credential issued by another instance.")
status, _, original = request(first, "/admin/site-identity", headers=current)
check(status == 200, "The instance identity is unavailable to its owner.")
identity = json.loads(original)
new_settings = identity["appearance"] | {"name": "Isolated editing fixture"}
status, _, _ = request(first, "/admin/site-identity", method="POST", headers={
    **current, "Origin": "https://" + first, "X-Dusk-CSRF": identity["csrf"], "Content-Type": "application/json",
}, data=json.dumps({"revision": identity["revision"], "appearance": new_settings}))
check(status == 204, "The demo owner could not mutate the real site.")
check(b"Isolated editing fixture" in request(first, "/")[2], "Native edits were not published in the first instance.")
check(b"Isolated editing fixture" not in request(second, "/")[2], "A second instance received foreign content.")
status, _, _ = backup_action({"action": "restore", "id": backup_id, "email": email, "password": password})
check(status == 200 and b"Your freedom." in request(first, "/")[2], "The demo owner could not restore the site.")
status, _, activity = request(first, "/admin/security/activity", headers=current)
check(status == 200 and any(event["type"] == "backup.site_restored" for event in json.loads(activity)["events"]),
      "The security dashboard did not record the actual restore.")

instance = first.split(".", 1)[0]
dir_path = run / "sites" / instance
expiry_script = (
    "import sqlite3,sys,time; db=sqlite3.connect(sys.argv[1]); "
    "lease=db.execute('SELECT deadline FROM leases WHERE id=?',(sys.argv[2],)).fetchone(); "
    "assert 0 < lease[0]-int(time.time()) <= 1800; "
    "db.execute('UPDATE leases SET deadline=? WHERE id=?',(int(time.time()),sys.argv[2])); db.commit()"
)
subprocess.run(["sudo", "-n", "python3", "-c", expiry_script, str(state / "leases.sqlite"), instance], check=True)
check(request(first, "/", headers=current)[0] == 410, "The expiring route remained reachable.")
until = time.monotonic() + 30
while dir_path.exists() and time.monotonic() < until:
    time.sleep(1)
check(not dir_path.exists(), "The expiry worker did not reclaim the instance socket.")
check(request(second, "/")[0] == 200, "Removing one instance affected a different visitor.")
empty, empty_email, empty_password, _ = start("empty", "192.0.4.2")
empty_cookie = sign_in(empty, empty_email, empty_password)
status, _, overview = request(empty, "/admin/overview", headers={"Cookie": empty_cookie})
check(status == 200 and json.loads(overview) == {"pages": 0, "posts": 0}, "The empty demo included sample content.")
check(b"Your freedom." not in request(empty, "/")[2], "The empty demo used sample branding.")
print("Native previews, one-time and normal login, empty setup, isolated edits and expiry verified.")
