"""Short-lived local identities. Passwords exist in plaintext only in the launcher's handoff."""
import hashlib
import secrets
import threading
import time
from dataclasses import dataclass
from http.cookies import SimpleCookie, CookieError

from .db import connect
from .service import ROLES

USERS = dict(zip(("dispatch", "compliance", "fleet", "manager", "billing"), ROLES, strict=True))
CLIENTS = {"harbor": "Harbor Lane Furnishings", "cedar": "Cedar Bend Foods"}
IDLE = 900
LIFETIME = 3600
WINDOW = 60


def credentials():
    return {name: secrets.token_urlsafe(12) for name in (*USERS, *CLIENTS)}


def derive(password, salt):
    return hashlib.scrypt(password.encode("utf8"), salt=salt, n=16384, r=8, p=1, dklen=32)


@dataclass(frozen=True)
class Account:
    name: str
    role: str
    customer_id: int | None
    salt: bytes
    digest: bytes

    @property
    def portal(self):
        return "customer" if self.customer_id is not None else "employee"


class Access:
    def __init__(self, path, passwords):
        self.accounts = {}
        self.sessions = {}
        self.failures = {}
        self.lock = threading.Lock()
        conn = connect(path)
        try:
            for name, label in {**USERS, **CLIENTS}.items():
                customer = None
                if name in CLIENTS:
                    row = conn.execute("SELECT id FROM customers WHERE name=?", (label,)).fetchone()
                    if row is None:
                        continue
                    customer = row[0]
                salt = secrets.token_bytes(16)
                self.accounts[name] = Account(name, label, customer, salt, derive(passwords[name], salt))
        finally:
            conn.close()

    @staticmethod
    def token(header):
        jar = SimpleCookie()
        try:
            jar.load(header or "")
        except CookieError:
            return ""
        return jar["freight"].value if "freight" in jar else ""

    def discard(self, header):
        with self.lock:
            self.sessions.pop(self.token(header), None)

    def session(self, cookie):
        token = self.token(cookie)
        now = time.monotonic()
        with self.lock:
            item = self.sessions.get(token)
            if item is None:
                return None
            account, csrf, created, used = item
            if now - created >= LIFETIME or now - used >= IDLE:
                del self.sessions[token]
                return None
            self.sessions[token] = account, csrf, created, now
            return account, csrf

    def login(self, data, cookie):
        name, password, portal = (data.get(k) for k in ("username", "password", "portal"))
        if any(not isinstance(v, str) or not 1 <= len(v) <= 128 for v in (name, password, portal)):
            return 400, None
        name = name.strip().lower()
        now = time.monotonic()
        with self.lock:
            self.failures = {k: timestamps for k, timestamps in self.failures.items() if timestamps[-1] > now-WINDOW}
            attempts = [t for t in self.failures.get(name, []) if t > now-WINDOW]
            if len(attempts) >= 6 or len(self.failures) >= 128:
                return 429, None
            self.failures[name] = attempts + [now]
        account = self.accounts.get(name)
        example = account or self.accounts["manager"]
        try:
            good = secrets.compare_digest(derive(password, example.salt), example.digest)
        except UnicodeError:
            good = False
        if not good or not account or account.portal != portal:
            return 401, None
        token = secrets.token_urlsafe(32)
        with self.lock:
            self.failures.pop(name, None)
            self.sessions.pop(self.token(cookie), None)
            self.sessions = {k: v for k, v in self.sessions.items() if now-v[3] < IDLE and now-v[2] < LIFETIME}
            if len(self.sessions) >= 128:
                self.sessions.pop(next(iter(self.sessions)))
            self.sessions[token] = (account, secrets.token_urlsafe(32), now, now)
        return 200, token


def shipments(conn, customer_id, ref=None):
    """Customer-facing projection only. Ref and owner are applied in the same query."""
    sql = """SELECT l.ref, l.origin, l.destination, l.status, l.pickup_on, l.due_on,
                    l.delivered_on, l.pod_ref, i.number, i.amount_usd, i.issued_on, i.due_on invoice_due
             FROM loads l LEFT JOIN invoices i ON l.id=i.load_id
             WHERE l.customer_id=? AND l.status NOT IN ('REQUESTED','QUOTED')"""
    args = [customer_id]
    if ref is not None:
        sql += " AND l.ref=?"
        args.append(ref)
    sql += """ ORDER BY CASE l.status WHEN 'DISPATCHED' THEN 0 WHEN 'ASSIGNED' THEN 1
                 WHEN 'BOOKED' THEN 2 WHEN 'DELIVERED' THEN 3 ELSE 4 END, l.id DESC"""
    return [dict(row) for row in conn.execute(sql, args)]
