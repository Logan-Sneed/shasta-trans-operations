"""Outbound webhook delivery. Loopback targets only: this demo has no live integrations."""
import hashlib
import hmac
import urllib.request
from urllib.parse import urlsplit

MAX_ATTEMPTS = 3


def check_target(url):
    parts = urlsplit(url)
    if parts.scheme != "http" or parts.hostname not in ("127.0.0.1", "localhost", "::1"):
        raise ValueError("Webhook target must be a local http address; live integrations are disabled")
    return url


def sign(secret, body):
    return "sha256=" + hmac.new(secret.encode(), body, hashlib.sha256).hexdigest()


class _NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


_OPENER = urllib.request.build_opener(urllib.request.ProxyHandler({}), _NoRedirect)


def http_send(url, body, headers):
    with _OPENER.open(urllib.request.Request(url, data=body, headers=headers), timeout=2):
        pass


def deliver(conn, url, secret, send=http_send):
    """Send pending outbox rows in order. A failure stays PENDING until MAX_ATTEMPTS."""
    check_target(url)
    sent = 0
    for row in conn.execute("SELECT * FROM webhook_outbox WHERE status='PENDING' ORDER BY id").fetchall():
        body = row["payload"].encode()
        headers = {"Content-Type": "application/json", "X-Demo-Event": row["event"],
                   "X-Demo-Delivery": str(row["id"]), "X-Demo-Signature": sign(secret, body)}
        try:
            send(url, body, headers)
        except Exception as error:  # any transport error is recorded and retried
            attempts = row["attempts"] + 1
            conn.execute("UPDATE webhook_outbox SET attempts=?, last_error=?, status=? WHERE id=?",
                         (attempts, str(error)[:200], "FAILED" if attempts >= MAX_ATTEMPTS else "PENDING",
                          row["id"]))
        else:
            sent += 1
            conn.execute("UPDATE webhook_outbox SET attempts=attempts+1, status='DELIVERED', last_error=NULL "
                         "WHERE id=?", (row["id"],))
    return sent
