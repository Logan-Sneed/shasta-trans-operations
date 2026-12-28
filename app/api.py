"""Local freight website and authenticated portal endpoints."""
import json
import mimetypes
from . import access
import re
import secrets
import threading
from collections import deque
from datetime import date
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from . import reports, rules, webhooks
from .db import ROOT, connect
from .service import Rejected, Service, verify_audit

WEB = ROOT / "web"
SITE = ROOT / "website"
PUBLIC = {"/" + f.relative_to(SITE).as_posix(): f for f in SITE.rglob("*")
          if f.is_file() and f.suffix in {".css", ".js", ".html", ".png", ".webp", ".woff2"}}
STATIC = {"/session.js": ("session.js","text/javascript"), "/operations": ("index.html", "text/html"), "/customer": ("tracking.html", "text/html"), "/tracking.js": ("tracking.js", "text/javascript"),
          "/tracking.css": ("tracking.css", "text/css"), "/app.js": ("app.js", "text/javascript"),
          "/styles.css": ("styles.css", "text/css"),
          "/brand.css": ("brand.css", "text/css"),
          **{f"/fonts/{name}.woff2": (f"fonts/{name}.woff2", "font/woff2")
             for name in ("fjalla-one-latin-400-normal", "inter-latin-400-normal",
                          "inter-latin-600-normal", "inter-latin-700-normal")}}
# The original logo, when it has been copied into web/brand/.
LOGOS = {"png": "image/png", "svg": "image/svg+xml", "jpg": "image/jpeg", "webp": "image/webp"}
MAX_BODY = 16_384


class App(ThreadingHTTPServer):
    daemon_threads = True

    def __init__(self, db_path, as_of, port=8000, passwords=None):
        super().__init__(("127.0.0.1", port), Handler)
        self.db_path, self.as_of = db_path, as_of
        self.access = access.Access(db_path, passwords or access.credentials())
        self.webhook_secret = secrets.token_hex(16)
        self.inbox = deque(maxlen=500)  # the built-in mock receiver
        self.delivery_lock = threading.Lock()

    @property
    def url(self):
        return f"http://127.0.0.1:{self.server_address[1]}"

    def flush_webhooks(self):
        with self.delivery_lock:
            conn = connect(self.db_path)
            try:
                webhooks.deliver(conn, f"{self.url}/api/mock-receiver", self.webhook_secret)
            finally:
                conn.close()


class Handler(BaseHTTPRequestHandler):
    server: App

    def log_message(self, *args):
        pass

    def _send(self, status, payload, content_type="application/json", cookie=None, location=None):
        body = payload if isinstance(payload, bytes) else json.dumps(payload).encode()
        self.send_response(status)
        self.send_header("Content-Type", content_type if content_type.startswith(("font/", "image/p", "image/j", "image/w"))
                         else f"{content_type}; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("X-Content-Type-Options", "nosniff")
        self.send_header("Content-Security-Policy", "default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
        self.send_header("Referrer-Policy", "no-referrer")
        if cookie:
            self.send_header("Set-Cookie", f"freight={cookie}; Path=/; HttpOnly; SameSite=Strict")
        if location:
            self.send_header("Location", location)
        self.send_header("Cache-Control", "no-store")
        self.send_header("Cross-Origin-Resource-Policy", "same-origin")
        self.send_header("Referrer-Policy", "no-referrer")
        self.end_headers()
        self.wfile.write(body)

    def _local_host(self):
        # Refuse other Host names so a web page cannot reach the API by DNS rebinding.
        port = self.server.server_address[1]
        return self.headers.get("Host") in (f"127.0.0.1:{port}", f"localhost:{port}")

    def _authorize(self, portal):
        session = self.server.access.session(self.headers.get("Cookie"))
        if session and session[0].portal == portal:
            return session
        if self.path.split("?")[0] in ("/customer", "/operations"):
            self._send(303, b"", location=f"/{portal}-login.html")
        elif session:
            self._send(403, {"error": "Access denied"})
        else:
            self._send(401, {"error": "Sign in required"})
        return None

    def do_GET(self):
        if not self._local_host():
            return self._send(403, {"error": "Unknown host"})
        path = self.path.split("?")[0]
        if path == "/":
            path = "/index.html"
        if path in PUBLIC:
            file = PUBLIC[path]
            return self._send(200, file.read_bytes(), mimetypes.guess_type(str(file))[0] or "application/octet-stream")
        if path in ("/operations", "/customer"):
            if not self._authorize("employee" if path == "/operations" else "customer"):
                return
        if path in STATIC:
            name, content_type = STATIC[path]
            return self._send(200, (WEB / name).read_bytes(), content_type)
        if path == "/logo":
            for extension, content_type in LOGOS.items():
                logo = WEB / "brand" / f"logo.{extension}"
                if logo.is_file():
                    return self._send(200, logo.read_bytes(), content_type)
            return self._send(404, {"error": "No logo file"})
        if not path.startswith("/api/"):
            return self._send(404, {"error": "Not found"})
        if self.headers.get("X-Demo-Role") is not None:
            return self._send(403, {"error": "Role overrides are prohibited"})
        if path == "/api/session":
            session = self.server.access.session(self.headers.get("Cookie"))
            if not session:
                return self._send(401, {"error": "Sign in required"})
            user, csrf = session
            return self._send(200, {"name": user.name, "role": user.role, "portal": user.portal, "csrf": csrf})
        customer_path = re.fullmatch(r"/api/shipments(?:/(LD-[0-9]{4,9}))?", path)
        session = self._authorize("customer" if customer_path else "employee")
        if not session:
            return
        user = session[0]
        if path in ("/api/audit", "/api/webhooks", "/api/notifications") and user.role != "Operations Manager":
            return self._send(403, {"error": "Manager access required"})
        conn = connect(self.server.db_path)
        try:
            service = Service(conn, self.server.as_of)
            rows = lambda sql, *p: [dict(r) for r in conn.execute(sql, p)]
            if customer_path:
                ref = customer_path[1]
                found = access.shipments(conn, user.customer_id, ref)
                if not ref:
                    return self._send(200, found)
                return self._send(200, found[0]) if found else self._send(404, {"error": "Shipment not found"})
            if path == "/api/loads":
                ids = [r["id"] for r in rows("SELECT id FROM loads ORDER BY id DESC")]
                return self._send(200, [service.load(i) for i in ids])
            if match := re.fullmatch(r"/api/loads/(\d{1,9})", path):
                load = service.load(int(match[1]))
                load["history"] = rows("SELECT at, actor, role, action, detail FROM audit_events "
                                       "WHERE load_id=? ORDER BY id", load["id"])
                return self._send(200, load)
            if path == "/api/resources":
                return self._send(200, {
                    "as_of": self.server.as_of.isoformat(), "roles": [user.role],
                    "policy": {"average_mph": rules.AVERAGE_MPH, "drive_hours_per_day": rules.MAX_DRIVE_HOURS_PER_DAY,
                               "max_payload_lb": rules.MAX_PAYLOAD_LB, "rate_floor": rules.RATE_FLOOR_PER_MILE},
                    "drivers": rows("SELECT id, name, active FROM drivers ORDER BY id"),
                    "vehicles": rows("SELECT id, unit, in_service FROM vehicles ORDER BY id")})
            if path == "/api/compliance":
                def documents(table, owner_table, key, name):
                    found = rows(f"SELECT x.id, o.{name} AS owner, x.doc_type, x.issued_on, x.expires_on "
                                 f"FROM {table} x JOIN {owner_table} o ON o.id=x.{key} ORDER BY o.id, x.id")
                    for row in found:
                        row["days_left"] = (None if row["expires_on"] is None else
                                            (date.fromisoformat(row["expires_on"]) - self.server.as_of).days)
                    return found
                return self._send(200, {
                    "driver_documents": documents("driver_documents", "drivers", "driver_id", "name"),
                    "vehicle_documents": documents("vehicle_documents", "vehicles", "vehicle_id", "unit"),
                    "rules": [{"code": code, "control": text, "severity": "BLOCK" if code[0] == "R" else "WARN",
                               "owner": rules.OWNER_BY_RULE[code]}
                              for code, (text, _) in rules.CATALOGUE.items()]})
            if path == "/api/exceptions":
                found = rows("SELECT e.*, l.ref FROM exceptions e LEFT JOIN loads l ON l.id=e.load_id "
                             "ORDER BY e.status='OPEN' DESC, e.severity, e.id DESC")
                for row in found:
                    row["control"], row["action"] = rules.CATALOGUE[row["rule_code"]]
                return self._send(200, found)
            if path == "/api/notifications":
                return self._send(200, rows("SELECT * FROM notifications ORDER BY id DESC LIMIT 50"))
            if path == "/api/audit":
                ok, count = verify_audit(conn)
                return self._send(200, {"chain_intact": ok, "events_checked": count, "events": rows(
                    "SELECT a.at, a.actor, a.role, a.action, a.detail, l.ref FROM audit_events a "
                    "LEFT JOIN loads l ON l.id=a.load_id ORDER BY a.id DESC LIMIT 100")})
            if path == "/api/dashboard":
                return self._send(200, reports.dashboard(conn, self.server.as_of))
            if path == "/api/webhooks":
                outbox = rows("SELECT id, event, payload, status, attempts, last_error FROM webhook_outbox "
                              "ORDER BY id DESC LIMIT 40")
                for row in outbox:
                    row["payload"] = json.loads(row["payload"])
                totals = {r["status"]: r["n"] for r in rows("SELECT status, COUNT(*) n FROM webhook_outbox GROUP BY status")}
                return self._send(200, {
                    "outbox": outbox, "totals": totals,
                    "received": list(self.server.inbox)[::-1]})
            return self._send(404, {"error": "Not found"})
        except Rejected as error:
            return self._send(error.status, {"error": str(error)})
        finally:
            conn.close()

    def do_POST(self):
        if not self._local_host():
            return self._send(403, {"error": "Unknown host"})
        try:
            length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            return self._send(400, {"error": "Bad Content-Length"})
        if length > MAX_BODY:
            # Drain a bounded amount so closing a rejected request does not reset
            # the connection before Windows clients receive the response.
            self.connection.settimeout(0.2)
            try:
                self.rfile.read(min(length, 2 * MAX_BODY))
            except TimeoutError:
                pass
        if not 0 <= length <= MAX_BODY:
            return self._send(413, {"error": "Request body too large"})
        body = self.rfile.read(length)
        # A JSON content type forces a browser preflight, which blocks cross-site form posts.
        if self.headers.get_content_type() != "application/json":
            return self._send(415, {"error": "Content-Type must be application/json"})

        origin = self.headers.get("Origin")
        if origin and origin != "http://" + self.headers.get("Host", ""):
            return self._send(403, {"error": "Origin refused"})
        if self.path == "/api/mock-receiver":
            expected = webhooks.sign(self.server.webhook_secret, body)
            if not secrets.compare_digest(self.headers.get("X-Demo-Signature", "").encode(), expected.encode()):
                return self._send(401, {"error": "Bad signature"})
            self.server.inbox.append({"delivery": self.headers.get("X-Demo-Delivery"),
                                      "signature_verified": True, **json.loads(body)})
            return self._send(200, {"ok": True})
        try:
            data = json.loads(body or b"{}")
        except ValueError:
            return self._send(400, {"error": "Body is not valid JSON"})
        if not isinstance(data, dict):
            return self._send(422, {"error": "Request body must be a JSON object"})
        if self.headers.get("X-Demo-Role") is not None:
            return self._send(403, {"error": "Role overrides are prohibited"})
        cookie = self.headers.get("Cookie")
        if self.path == "/api/login":
            status, token = self.server.access.login(data, cookie)
            if token is None:
                return self._send(status, {"error": "Try again in one minute" if status == 429 else "Check your credentials and portal"})
            return self._send(200, {"ok": True}, cookie=token + "; Max-Age=3600")
        if self.path == "/api/logout":
            session = self.server.access.session(cookie)
        else:
            session = self._authorize("employee")
            if not session:
                return
        if not session:
            return self._send(401, {"error": "Sign in required"})
        user, csrf = session
        if not secrets.compare_digest(self.headers.get("X-CSRF-Token", "").encode(), csrf.encode()):
            return self._send(403, {"error": "Invalid session token"})
        if self.path == "/api/logout":
            self.server.access.discard(cookie)
            return self._send(200, {"ok": True}, cookie="; Max-Age=0")
        role, actor = user.role, user.name
        if self.path == "/api/loads" and role not in ("Dispatch", "Operations Manager"):
            return self._send(403, {"error": "Dispatch access required"})
        if self.path == "/api/sweep" and role not in ("Compliance", "Operations Manager"):
            return self._send(403, {"error": "Compliance access required"})
        conn = connect(self.server.db_path)
        try:
            service = Service(conn, self.server.as_of)
            if self.path == "/api/loads":
                status, result = 201, service.intake(data, actor, role)
            elif match := re.fullmatch(r"/api/loads/(\d{1,9})/([a-z]+)", self.path):
                status, result = 200, service.act(int(match[1]), match[2], data, actor, role)
            elif match := re.fullmatch(r"/api/exceptions/(\d{1,9})/resolve", self.path):
                status, result = 200, service.resolve_exception(int(match[1]), data, actor, role)
            elif match := re.fullmatch(r"/api/documents/(driver|vehicle)/(\d{1,9})/renew", self.path):
                status, result = 200, service.renew(match[1], int(match[2]), data, actor, role)
            elif self.path == "/api/sweep":
                status, result = 200, service.sweep(actor, role)
            else:
                return self._send(404, {"error": "Not found"})
        except Rejected as error:
            status, result = error.status, {"error": str(error), "findings": error.findings}
        finally:
            conn.close()
        # Deliver before replying so the demo screen is up to date; a blocked action emits too.
        self.server.flush_webhooks()
        return self._send(status, result)
