"""Verify the nginx example over local TLS without changing any installed service."""

import os
from pathlib import Path
import re
import secrets
import subprocess
import tempfile
import threading
import time
from urllib.parse import urlencode

from gateway import Gateway

ROOT = Path(__file__).parent
PORT = 4449
DOMAIN = "demo.test"


def curl(tls, url, *args, authenticated=True):
    review = ["--cert", str(tls.with_name("review.pem")), "--key", str(tls.with_name("review.key"))]
    return subprocess.run(
        ["curl", "--silent", "--show-error", "--noproxy", "*", "--cacert", str(tls),
         "--resolve", f"{DOMAIN}:{PORT}:127.0.0.1", "--max-time", "5",
         *(review if authenticated else []), *args, url],
        check=True, capture_output=True, text=True,
    ).stdout


with tempfile.TemporaryDirectory(prefix="dusk-demo-ingress-") as directory:
    work = Path(directory)
    cert = work / "cert.pem"
    key = work / "key.pem"
    subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1",
                    "-subj", f"/CN={DOMAIN}", "-addext", f"subjectAltName=DNS:{DOMAIN},DNS:*.{DOMAIN}",
                    "-keyout", str(key), "-out", str(cert)], check=True, capture_output=True)
    review = work / "review.pem"
    subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1",
                    "-subj", "/CN=DUSK fixture review", "-keyout", str(work / "review.key"), "-out", str(review)],
                   check=True, capture_output=True)
    gateway_path = work / "gateway.sock"
    source = (ROOT / "nginx.conf.example").read_text().replace("listen 443 ssl;", f"listen 127.0.0.1:{PORT} ssl;")
    source = source.replace("demo.duskcms.org", DOMAIN)
    source = source.replace("/etc/dusk-demo/fullchain.pem", str(cert)).replace("/etc/dusk-demo/privkey.pem", str(key))
    source = source.replace("/etc/dusk-demo/review-ca.pem", str(review))
    source = source.replace("/run/dusk-demo-edge/gateway.sock", str(gateway_path))
    # The unprivileged fixture uses a non-standard port. Normalize only its exact browser origin.
    source = source.replace("proxy_set_header Host $host;", f"proxy_set_header Host {DOMAIN};\n"
                            "proxy_set_header Origin $dusk_fixture_origin;")
    config = work / "nginx.conf"
    paths = "\n".join(f"{name}_temp_path {work / name};" for name in
                      ("client_body", "proxy", "fastcgi", "uwsgi", "scgi"))
    config.write_text(f"pid {work / 'nginx.pid'};\nerror_log {work / 'error.log'};\n"
                      f"events {{ worker_connections 64; }}\nhttp {{\n{paths}\n"
                      f'map $http_origin $dusk_fixture_origin {{ default $http_origin; '
                      f'"https://127.0.0.1:{PORT}" "https://{DOMAIN}"; }}\n{source}\n}}\n')
    with Gateway(str(gateway_path), DOMAIN, work) as gateway:
        def broker(message, timeout=3):
            if message["action"] == "policy":
                return {"lifetime": 7200, "idle_seconds": 1800}
            if message["action"] == "owned":
                return {"route": None}
            assert message["action"] == "provision" and message["address"] == "127.0.0.1"
            return {"id": secrets.token_hex(16), "email": "fixture@example.test",
                    "password": "discardable-ingress-fixture-2027", "expires": int(time.time()) + 1800}

        gateway.broker = broker
        worker = threading.Thread(target=gateway.serve_forever)
        worker.start()
        nginx = subprocess.Popen(["nginx", "-p", str(work), "-c", str(config), "-g", "daemon off;"],
                                 stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            url = f"https://{DOMAIN}:{PORT}"
            for _ in range(25):
                try:
                    page = curl(cert, url + "/de/", "--include")
                    break
                except subprocess.CalledProcessError:
                    if nginx.poll() is not None:
                        raise RuntimeError("The private TLS ingress could not start.")
                    time.sleep(.15)
            else:
                raise RuntimeError("The private TLS ingress did not respond.")
            assert "200 OK" in page and "Mach die Website zu deiner" in page
            denied = curl(cert, url + "/de/", "--output", "/dev/null", "--write-out", "%{http_code}",
                          authenticated=False)
            assert denied == "400"
            assert "strict-transport-security:" in page.lower()
            if os.environ.get("DUSK_INGRESS_BROWSER") == "1":
                subprocess.run(["node", str(ROOT / "check-ingress-browser.mjs"),
                                str(PORT), str(review), str(work / "review.key")], check=True)
            cookie = "; ".join(re.findall(r"^Set-Cookie: ([^;]+)", page, re.MULTILINE | re.IGNORECASE))
            form = re.search(r'name="form" value="([^"]+)"', page)[1]
            data = urlencode({"profile": "dusk", "form": form})
            created = curl(cert, url + "/de/start", "--include", "--header", "Origin: https://demo.test",
                           "--header", "X-Dusk-Client-IP: 192.0.2.1", "--cookie", cookie, "--data", data)
            assert "201 Created" in created and "no-store" in created.lower() and "Normale Anmeldung öffnen" in created
            assert "referrer-policy: strict-origin" in created.lower()
            rejected = curl(cert, url + "/de/start", "--include", "--header", "Origin: https://demo.test",
                            "--cookie", cookie, "--data", data)
            assert "403 Forbidden" in rejected
            oversized = curl(cert, url + "/de/start", "--request", "POST", "--header", "Content-Length: 13631489",
                             "--output", "/dev/null", "--write-out", "%{http_code}")
            assert oversized == "413"
            for _ in range(90):
                result = curl(cert, url + "/portal.css", "--output", "/dev/null", "--write-out", "%{http_code}")
                if result == "429":
                    break
                assert result == "200"
            else:
                raise RuntimeError("The burst limit did not take effect.")
            print("Local TLS ingress passed certificate validation, address overwrite, one-time issuance, size and rate limits.")
        finally:
            nginx.terminate()
            nginx.wait(timeout=10)
            gateway.shutdown()
            worker.join()
