from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import os
import re
import socket
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from unittest.mock import patch
from urllib.parse import urlencode

from demo_access import DemoAccess
from gateway import Gateway, PORTAL_COOKIE, RESUME_COOKIE, UnixHTTPConnection

DOMAIN = "demo.test"
INSTANCE = "f" * 32


class DemoAccessTest(unittest.TestCase):
    def test_expiry_restart_and_concurrent_redemption(self):
        access = DemoAccess()
        with patch("demo_access.time.time", return_value=200):
            reference = access.issue(INSTANCE, 1000, "owner@example.test", "fixture-password", "creator")
            self.assertIsNone(access.authorize("a" * 32, reference, "creator"))
            self.assertIsNone(access.authorize(INSTANCE, reference, "another-browser"))
            timeout = access.authorize(INSTANCE, reference, "creator")
        with patch("demo_access.time.time", return_value=230):
            self.assertIsNone(access.handoff(INSTANCE, timeout))
            fresh = access.authorize(INSTANCE, reference, "creator")
            browser, _ = access.handoff(INSTANCE, fresh)
            self.assertIsNone(access.handoff(INSTANCE, fresh))
            self.assertIsNone(DemoAccess().consume(INSTANCE, browser))
            with ThreadPoolExecutor(max_workers=8) as pool:
                grants = list(pool.map(lambda _: access.consume(INSTANCE, browser), range(32)))
            self.assertEqual(grants.count(("owner@example.test", "fixture-password")), 1)
        with patch("demo_access.time.time", return_value=500):
            self.assertIsNone(access.authorize(INSTANCE, reference, "creator"))


class GatewayTest(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        base = Path(temporary.name)
        self.server = Gateway(str(base / "gateway.sock"), DOMAIN, base)
        thread = threading.Thread(target=self.server.serve_forever)
        thread.start()
        self.addCleanup(self.close_server, thread)
        self.requests = []
        self.active_profile = None
        self.server.broker = self.broker

    def close_server(self, thread):
        self.server.shutdown()
        thread.join()
        self.server.server_close()

    def broker(self, data, timeout=3):
        self.requests.append(data)
        if data["action"] == "owned" and self.active_profile:
            return {"route": {"id": INSTANCE, "profile": self.active_profile, "expires": int(time.time()) + 1800}}
        if data["action"] in ("resolve", "owned"):
            return {"route": None}
        if data["action"] == "policy":
            return {"lifetime": 7200, "idle_seconds": 1800}
        if data["action"] == "resume":
            return {"route": {"id": INSTANCE, "expires": int(time.time()) + 1800}}
        return {"id": INSTANCE, "email": "owner@example.test", "password": "a" * 25,
                "expires": int(time.time()) + 1800}

    def request(self, method, path, *, host=DOMAIN, headers=None, body=None):
        connection = UnixHTTPConnection(Path(self.server.server_address), timeout=5)
        try:
            connection.request(method, path, body=body, headers={"Host": host, **(headers or {})})
            response = connection.getresponse()
            return response.status, response.getheaders(), response.read().decode("utf-8")
        finally:
            connection.close()

    def test_bilingual_portal_and_one_time_same_origin_provisioning(self):
        status, headers, body = self.request("GET", "/de/")
        self.assertEqual(status, 200)
        self.assertIn("Mach die Website zu deiner", body)
        self.assertIn("https://preview-dusk.demo.test/de/", body)
        cookies = [value.split(";", 1)[0] for key, value in headers if key == "Set-Cookie"]
        cookie = "; ".join(cookies)
        self.assertTrue(any(value.startswith(PORTAL_COOKIE) for value in cookies))
        self.assertTrue(any(value.startswith(RESUME_COOKIE) for value in cookies))
        self.assertIn("2 Stunden", body)
        self.assertIn("30 Minuten", body)
        self.requests.clear()
        proof = re.search(r'name="form" value="([^"]+)"', body)[1]
        form = urlencode({"profile": "dusk", "form": proof})
        headers = {"Content-Type": "application/x-www-form-urlencoded", "Cookie": cookie,
                   "X-Dusk-Client-IP": "192.0.2.3"}
        self.assertEqual(self.request("POST", "/de/start", headers={**headers, "Origin": "https://other.demo.test"},
                                      body=form)[0], 403)
        self.assertEqual(self.requests, [])
        headers["Origin"] = "https://demo.test"
        status, response_headers, body = self.request("POST", "/de/start", headers=headers, body=form)
        self.assertEqual(status, 201)
        self.assertIn("Normale Anmeldung öffnen", body)
        self.assertIn("https://" + INSTANCE + ".demo.test/admin/login", body)
        self.assertIn('<details class="credentials"><summary>', body)
        self.assertIn('Dashboard öffnen', body)
        self.assertIn('Website besuchen', body)
        self.assertIn('<h2 class="confirmed-profile">DUSK-Produktdemo</h2>', body)
        self.assertNotIn("password=", body)
        self.assertEqual(dict(response_headers)["Cache-Control"], "no-store")
        self.assertEqual(self.request("POST", "/de/start", headers=headers, body=form)[0], 403)
        self.assertEqual(len(self.requests), 1)
        reference = re.search(r'data-reference="([^"]+)"', body)[1]
        creator = next(value.split(";", 1)[0] for _, value in response_headers
                       if value.startswith("__Host-dusk-demo-creator="))
        fields = urlencode({"instance": INSTANCE, "reference": reference})
        self.assertEqual(self.request("POST", "/authorize", headers=headers, body=fields)[0], 403)
        self.assertEqual(self.request("POST", "/authorize", headers={**headers, "Cookie": creator,
                                      "Origin": "https://other.demo.test"}, body=fields)[0], 403)
        status, response_headers, transfer = self.request("POST", "/authorize",
            headers={**headers, "Cookie": creator}, body=fields)
        self.assertEqual(status, 200)
        self.assertEqual(dict(response_headers)["Cache-Control"], "no-store")
        self.assertRegex(transfer, r"^[A-Za-z0-9_-]{43}$")

    def test_returning_browser_cannot_change_the_destination_instance(self):
        status, headers, body = self.request("GET", "/")
        self.assertEqual(status, 200)
        cookies = "; ".join(value.split(";", 1)[0] for key, value in headers if key == "Set-Cookie")
        proof = re.search(r'name="form" value="([^"]+)"', body)[1]
        form = urlencode({"destination": "dashboard", "form": proof})
        origin = {"Origin": "https://demo.test", "Content-Type": "application/x-www-form-urlencoded"}
        self.assertEqual(self.request("POST", "/resume", headers=origin, body=form)[0], 403)
        status, headers, _ = self.request("POST", "/resume", headers={**origin, "Cookie": cookies}, body=form)
        self.assertEqual(status, 303)
        self.assertEqual(dict(headers)["Location"], "https://" + INSTANCE + ".demo.test/admin/login")

    def test_returning_visitor_sees_active_profile_and_can_still_view_the_product(self):
        for profile, text in (("empty", "Your empty installation is active."),
                              ("dusk", "Your DUSK product demo is active."),
                              ("journal", "Your previous demo is active.")):
            with self.subTest(profile=profile):
                self.active_profile = profile
                status, _, body = self.request("GET", "/", headers={"Cookie": RESUME_COOKIE + "=" + "a" * 43})
                self.assertEqual(status, 200)
                self.assertIn(text, body)
                self.assertIn('action="/resume"', body)
                self.assertIn('href="https://preview-dusk.demo.test/"', body)
                self.assertNotIn('action="/start"', body)

    def test_empty_creation_identifies_a_fresh_installation(self):
        _, headers, body = self.request("GET", "/")
        cookies = "; ".join(value.split(";", 1)[0] for key, value in headers if key == "Set-Cookie")
        proof = re.search(r'name="form" value="([^"]+)"', body)[1]
        status, _, body = self.request("POST", "/start", headers={
            "Origin": "https://demo.test", "Content-Type": "application/x-www-form-urlencoded",
            "Cookie": cookies, "X-Dusk-Client-IP": "192.0.2.3",
        }, body=urlencode({"profile": "empty", "form": proof}))
        self.assertEqual(status, 201)
        self.assertIn('<h2 class="confirmed-profile">Empty installation</h2>', body)
        self.assertNotIn('<h2 class="confirmed-profile">DUSK product demo</h2>', body)

    def test_routes_fail_closed_and_preview_is_read_only(self):
        self.assertEqual(self.request("GET", "/", host="unknown.demo.test")[0], 404)
        self.assertEqual(self.request("GET", "/setup", host=INSTANCE + ".demo.test")[0], 404)
        self.assertEqual(self.request("GET", "/admin", host="preview-studio.demo.test")[0], 404)
        self.assertEqual(self.request("POST", "/", host="preview-studio.demo.test")[0], 404)
        self.assertEqual(self.requests, [])
        self.assertEqual(self.request("GET", "/", host=INSTANCE + ".demo.test")[0], 410)
        self.assertEqual(len(self.requests), 1)

    def test_retired_public_preview_redirects_only_read_only_routes(self):
        self.server.domain = "demo.duskcms.org"
        host = "preview-horizon.demo.duskcms.org"
        status, headers, _ = self.request("GET", "/de/", host=host)
        self.assertEqual(status, 308)
        self.assertEqual(dict(headers)["Location"], "https://preview-dusk.demo.duskcms.org/de/")
        self.assertEqual(self.request("GET", "/admin/login", host=host)[0], 404)
        self.assertEqual(self.request("POST", "/", host=host)[0], 404)
        self.assertEqual(self.requests, [])

    def test_portal_images_are_local_read_only_assets(self):
        for profile in ("dusk",):
            path = f"/portal/{profile}.jpg"
            status, headers, body = self.request("HEAD", path)
            self.assertEqual(status, 200)
            self.assertEqual(dict(headers)["Content-Type"], "image/jpeg")
            self.assertGreater(int(dict(headers)["Content-Length"]), 1024)
            self.assertEqual(body, "")
            self.assertEqual(self.request("POST", path)[0], 404)
        self.assertEqual(self.request("HEAD", "/portal/unlisted.jpg")[0], 404)
        self.assertEqual(self.request("HEAD", "/portal/forma.jpg")[0], 404)
        self.assertEqual(self.requests, [])

    def test_upstream_disconnect_returns_a_bounded_gateway_error(self):
        self.server.broker = lambda _: {"route": {"expires": int(time.time()) + 60}}
        destination = self.server.run / "sites" / INSTANCE
        destination.mkdir(parents=True)
        with socket.socket(socket.AF_UNIX) as upstream:
            upstream.bind(str(destination / "http.sock"))
            upstream.listen(1)

            def close_before_http():
                with upstream.accept()[0] as request:
                    request.recv(4096)

            peer = threading.Thread(target=close_before_http)
            peer.start()
            try:
                status, headers, _ = self.request("GET", "/", host=INSTANCE + ".demo.test")
                self.assertEqual(status, 502)
                self.assertEqual(dict(headers)["Cache-Control"], "no-store")
            finally:
                peer.join(timeout=3)

    @unittest.skipIf(os.getuid() == 0, "The gateway deliberately rejects root.")
    def test_gateway_entry_point_recovers_a_stale_socket(self):
        target = Path(self.server.server_address).with_name("restart.sock")
        with socket.socket(socket.AF_UNIX) as old:
            old.bind(str(target))
        program = Path(__file__).with_name("gateway.py")
        process = subprocess.Popen([sys.executable, str(program), "--socket", str(target), "--run",
                                    str(target.parent), "--domain", DOMAIN])
        try:
            for _ in range(30):
                client = UnixHTTPConnection(target, timeout=1)
                try:
                    client.request("GET", "/", headers={"Host": DOMAIN})
                    with client.getresponse() as response:
                        self.assertEqual(response.status, 200)
                        self.assertIn(b"Make the website yours", response.read())
                    break
                except OSError:
                    self.assertIsNone(process.poll())
                    time.sleep(.05)
                finally:
                    client.close()
            else:
                self.fail("Gateway failed to bind the stale socket.")
        finally:
            process.terminate()
            process.wait(timeout=5)


if __name__ == "__main__":
    unittest.main()
