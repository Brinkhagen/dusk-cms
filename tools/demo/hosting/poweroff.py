"""Request a graceful power-off of the dedicated demo guest through its private monitor."""

import json
import socket
import time

with socket.socket(socket.AF_UNIX) as monitor:
    try:
        monitor.connect("/run/dusk-demo-vm/control.sock")
    except (FileNotFoundError, ConnectionRefusedError):
        raise SystemExit(0) from None
    monitor.settimeout(45)
    deadline = time.monotonic() + 45
    with monitor.makefile("rwb") as channel:
        if "QMP" not in json.loads(channel.readline(8192)):
            raise SystemExit("Unexpected demo monitor.")
        for command in ("qmp_capabilities", "system_powerdown"):
            channel.write(json.dumps({"execute": command}).encode("ascii") + b"\n")
            channel.flush()
            while time.monotonic() < deadline:
                response = json.loads(channel.readline(8192))
                if "error" in response:
                    raise SystemExit("The demo guest rejected its power-off request.")
                if "return" in response:
                    break
        while time.monotonic() < deadline and channel.readline(8192):
            pass
