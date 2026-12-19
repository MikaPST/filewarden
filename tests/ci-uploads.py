"""Serve only temporary FileWarden HTTPS witnesses on disposable Actions sites."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import os
from pathlib import Path
import re
import ssl
import sys

if os.environ.get("FILEWARDEN_TESTING") != "1":
    sys.exit("Disposable sites only")


class Witness(BaseHTTPRequestHandler):
    def do_GET(self):
        match = re.fullmatch(
            r"/(fw-wordpress|fw-restore)/filewarden/((?:private/(?:backups/)?)?[a-f0-9]{64}\.(?:bin|state|tmp|fwbackup))",
            self.path,
        )
        if not match:
            return self.send_error(404)
        site, name = match.groups()
        base = Path("/tmp", site, "wp-content/uploads/filewarden")
        path = base / name
        if not path.is_file() or path.resolve() != path or path.stat().st_size != 64:
            return self.send_error(404)
        rules = base / "private/.htaccess"
        if name.startswith("private/") and rules.is_file() and rules.read_text().strip() == "Require all denied":
            return self.send_error(403)
        data = path.read_bytes()
        self.send_response(200)
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)


context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
context.load_cert_chain(sys.argv[1], sys.argv[2])
with ThreadingHTTPServer(("127.0.0.1", 8443), Witness) as server:
    server.socket = context.wrap_socket(server.socket, server_side=True)
    server.serve_forever()
