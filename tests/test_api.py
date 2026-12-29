from pathlib import Path
import http.client
import json
import threading
import unittest

from app import webhooks, access
from app.api import App
from tests.helpers import AS_OF, fresh, quote_request


class ApiTest(unittest.TestCase):
    def setUp(self):
        self.directory, self.path, self.conn = fresh()
        self.keys = access.credentials()
        self.app = App(self.path, AS_OF, port=0, passwords=self.keys)
        threading.Thread(target=self.app.serve_forever, daemon=True).start()
        self.sessions = {}
        self.identity = "manager"

    def tearDown(self):
        self.app.shutdown()
        self.app.server_close()
        self.conn.close()
        self.directory.cleanup()

    def call(self, method, path, body=None, headers=None, raw=None):
        client = http.client.HTTPConnection("127.0.0.1", self.app.server_address[1], timeout=10)
        sent = {"Content-Type": "application/json"}
        if self.identity and path != "/api/login":
            if self.identity not in self.sessions:
                login = {"username": self.identity, "password": self.keys[self.identity],
                         "portal": "customer" if self.identity in access.CLIENTS else "employee"}
                self.assertEqual(self.call("POST", "/api/login", login)[0], 200)
                cookie = self.set_cookie.split(";")[0]
                self.sessions[self.identity] = {"Cookie": cookie}
                self.sessions[self.identity]["X-CSRF-Token"] = self.call("GET", "/api/session")[1]["csrf"]
            sent.update(self.sessions[self.identity])
        sent.update(headers or {})
        client.request(method, path, raw if raw is not None else (json.dumps(body) if body is not None else None), sent)
        response = client.getresponse()
        self.set_cookie = response.getheader("Set-Cookie")
        self.cache = response.getheader("Cache-Control")
        data = response.read()
        client.close()
        is_json = response.getheader("Content-Type", "").startswith("application/json")
        return response.status, json.loads(data) if is_json and data else data

    # REQ-13: the API runs the workflow from intake to report
    def test_intake_to_report_over_http(self):
        status, load = self.call("POST", "/api/loads", quote_request())
        self.assertEqual(status, 201)
        steps = [("quote", {"rate_usd": 1200}), ("book", {}), ("assign", {"driver_id": 1, "vehicle_id": 1}),
                 ("dispatch", {}), ("deliver", {"pod_ref": "POD-9"}), ("invoice", {})]
        for action, body in steps:
            status, result = self.call("POST", f"/api/loads/{load['id']}/{action}", body)
            self.assertEqual(status, 200, (action, result))
        status, board = self.call("GET", "/api/dashboard")
        self.assertEqual(board["on_time"][0]["delivered"], 8)
        status, detail = self.call("GET", f"/api/loads/{load['id']}")
        self.assertEqual(len(detail["history"]), 7)
        dates = [event["at"][:10] for event in detail["history"]]
        self.assertEqual(dates, sorted(dates))
        self.assertEqual(dates[4], detail["pickup_on"])
        self.assertEqual(dates[5], detail["delivered_on"])
        self.assertEqual(dates[6], detail["billed_on"])
        self.assertLessEqual(detail["pickup_on"], detail["delivered_on"])

    def test_renewals_require_both_owners_and_recheck(self):
        load = "/api/loads/10/"
        pair = {"driver_id": 3, "vehicle_id": 3}
        status, docs = self.call("GET", "/api/compliance")
        self.assertEqual(status, 200)
        for kind, role, expected in [("driver", "Compliance", {"R03", "R07"}), ("vehicle", "Fleet", {"R07"})]:
            self.identity = "dispatch"
            status, result = self.call("POST", load + "assign", pair)
            self.assertEqual(status, 422)
            self.assertEqual({f["code"] for f in result["findings"] if f["severity"] == "BLOCK"}, expected)
            expired = next(d for d in docs[kind + "_documents"] if d["days_left"] is not None and d["days_left"] < 0)
            path = f"/api/documents/{kind}/{expired['id']}/renew"
            renewal = {"expires_on": "2031-06-08"}
            self.identity = "dispatch"
            self.assertEqual(self.call("POST", path, renewal)[0], 403)
            self.identity = role.lower()
            self.assertEqual(self.call("POST", path, {"expires_on": "2020-01-01"})[0], 422)
            self.assertEqual(self.call("POST", path, {"expires_on": "bad-date"})[0], 422)
            self.assertEqual(self.call("POST", path, renewal)[0], 200)
            self.assertEqual(self.call("POST", path, renewal)[0], 422)
            self.assertEqual(self.call("GET", load[:-1])[1]["status"], "BOOKED")
        self.identity = "dispatch"
        self.assertEqual(self.call("POST", load + "assign", pair)[1]["status"], "ASSIGNED")
        self.assertEqual(self.call("POST", load + "dispatch", {})[1]["status"], "DISPATCHED")
        self.assertEqual(self.conn.execute("SELECT COUNT(*) FROM audit_events WHERE action='document.renewed'").fetchone()[0], 2)
        self.identity = "manager"
        self.assertTrue(self.call("GET", "/api/audit")[1]["chain_intact"])

    def test_blocked_assignment_returns_findings(self):
        status, result = self.call("POST", "/api/loads/11/assign", {"driver_id": 3, "vehicle_id": 3})
        self.assertEqual(status, 422)
        self.assertLessEqual({"R03", "R07"}, {f["code"] for f in result["findings"]})

    # REQ-11: notifications and signed webhooks
    def test_webhooks_reach_the_mock_receiver_signed(self):
        self.call("POST", "/api/loads", quote_request())
        status, hooks = self.call("GET", "/api/webhooks")
        self.assertEqual(hooks["received"][0]["event"], "load.requested")
        self.assertTrue(hooks["received"][0]["signature_verified"])
        self.assertEqual(hooks["outbox"][0]["status"], "DELIVERED")

    def test_receiver_rejects_a_bad_signature(self):
        status, _ = self.call("POST", "/api/mock-receiver", {"event": "forged"}, {"X-Demo-Signature": "sha256=00"})
        self.assertEqual(status, 401)

    def test_failed_delivery_is_retried_then_marked_failed(self):
        self.conn.execute("INSERT INTO webhook_outbox (event, payload) VALUES ('t', '{}')")

        def refuse(*args):
            raise OSError("receiver down")

        for expected in ("PENDING", "PENDING", "FAILED"):
            webhooks.deliver(self.conn, self.app.url, "s", send=refuse)
            row = self.conn.execute("SELECT status FROM webhook_outbox ORDER BY id DESC").fetchone()
            self.assertEqual(row["status"], expected)

    def test_live_targets_are_refused(self):
        for url in ("https://example.com/hook", "http://10.0.0.5/hook", "http://127.0.0.1.evil.test/"):
            with self.subTest(url=url), self.assertRaises(ValueError):
                webhooks.check_target(url)

    # REQ-14: local safety
    def test_request_guards(self):
        self.assertEqual(self.call("POST", "/api/loads", raw="x=1",
                                   headers={"Content-Type": "application/x-www-form-urlencoded"})[0], 415)
        self.assertEqual(self.call("POST", "/api/loads", raw="{")[0], 400)
        self.assertEqual(self.call("POST", "/api/loads", [1])[0], 422)
        self.assertEqual(self.call("POST", "/api/loads", raw="x" * 20000)[0], 413)
        self.assertEqual(self.call("GET", "/api/loads", headers={"Host": "evil.test"})[0], 403)
        self.assertEqual(self.call("POST", "/api/sweep", {}, {"X-Demo-Role": "Root"})[0], 403)
        self.assertEqual(self.call("GET", "/api/loads/9999")[0], 404)
        self.assertEqual(self.call("GET", "/../run.py")[0], 404)
        self.assertEqual(self.app.server_address[0], "127.0.0.1")

    def test_portal_headings_and_record_privacy(self):
        for user, path, title in (("manager", "/operations", "Shasta Trans Operations Portal"),
                                  ("harbor", "/customer", "Customer Portal | Shipment Tracking")):
            with self.subTest(path=path):
                self.identity = user
                status, page = self.call("GET", path)
                self.assertEqual(status, 200)
                self.assertIn(f"<title>{title}</title>".encode(), page)
                for label in (b"Local demonstration", b"Fictional freight records", b"Sample data", b"Demo date"):
                    self.assertNotIn(label.lower(), page.lower())
        overview = Path(__file__).resolve().parents[1] / "README.md"
        self.assertEqual(overview.read_text(encoding="utf8").count(
            "To protect client privacy, the portfolio uses test freight records rather than actual customer information."
        ), 1)

    # REQ-15: views added for the operations screens
    def test_compliance_register_matches_the_tables(self):
        status, data = self.call("GET", "/api/compliance")
        self.assertEqual(status, 200)
        for key, table in (("driver_documents", "driver_documents"), ("vehicle_documents", "vehicle_documents")):
            count = self.conn.execute(f"SELECT COUNT(*) FROM {table}").fetchone()[0]
            self.assertEqual(len(data[key]), count)
        self.assertEqual(sum(r["severity"] == "BLOCK" for r in data["rules"]), 13)
        self.assertEqual(sum(r["severity"] == "WARN" for r in data["rules"]), 3)
        lapsed = {(d["owner"], d["doc_type"]) for d in data["driver_documents"] + data["vehicle_documents"]
                  if d["days_left"] is not None and d["days_left"] < 0}
        self.assertEqual(lapsed, {("Maya Ortiz", "MEDICAL_CERT"), ("Tractor 103", "ANNUAL_INSPECTION")})

    def test_exceptions_carry_the_control_and_corrective_action(self):
        status, rows = self.call("GET", "/api/exceptions")
        self.assertIn("R13", {r["rule_code"] for r in rows})
        self.assertTrue(all(r["control"] and r["action"] for r in rows))

    def test_seeded_events_are_delivered_and_signature_checked(self):
        self.assertEqual(self.app.inbox.__len__(), 0)
        self.app.flush_webhooks()
        status, data = self.call("GET", "/api/webhooks")
        total = self.conn.execute("SELECT COUNT(*) FROM webhook_outbox").fetchone()[0]
        self.assertEqual(data["totals"], {"DELIVERED": total})
        self.assertEqual(len(data["received"]), total)
        self.assertTrue(all(r["signature_verified"] for r in data["received"]))

    def test_dashboard_revenue_and_miles_reconcile(self):
        status, board = self.call("GET", "/api/dashboard")
        revenue, miles = self.conn.execute(
            "SELECT SUM(rate_usd), SUM(miles) FROM loads WHERE status IN ('DELIVERED','INVOICED')").fetchone()
        self.assertEqual(sum(r["revenue_usd"] for r in board["customer_revenue"]), revenue)
        self.assertEqual(sum(r["miles"] for r in board["customer_revenue"]), miles)

    def test_logo_route_serves_only_the_brand_folder(self):
        self.assertEqual(self.call("GET", "/logo")[0], 200)
        self.assertEqual(self.call("GET", "/logo/../run.py")[0], 404)

    def test_anonymous_routes_and_legacy_override(self):
        self.identity = None
        for path in ("/api/loads", "/api/audit", "/api/shipments", "/api/session"):
            self.assertEqual(self.call("GET", path)[0], 401)
        for path in ("/operations", "/customer"):
            self.assertEqual(self.call("GET", path)[0], 303)
        self.assertEqual(self.call("POST", "/api/sweep", {})[0], 401)
        self.assertEqual(self.call("POST", "/api/loads", {}, {"X-Demo-Role": "Operations Manager"})[0], 403)

    def test_login_separation_rate_limit_and_password_storage(self):
        self.identity = None
        payload = {"username":"harbor", "password":self.keys["harbor"], "portal":"employee"}
        self.assertEqual(self.call("POST", "/api/login", payload)[0], 401)
        account = self.app.access.accounts["harbor"]
        self.assertEqual(len(account.digest), 32)
        self.assertNotIn(self.keys["harbor"], repr(account))
        self.assertNotEqual(account.salt, self.app.access.accounts["cedar"].salt)
        for _ in range(5):
            self.assertEqual(self.call("POST", "/api/login", dict(payload, password="wrong"))[0], 401)
        self.assertEqual(self.call("POST", "/api/login", dict(payload, portal="customer"))[0], 429)

    def test_customers_cannot_use_staff_endpoints_or_overrides(self):
        self.identity = "harbor"
        for path in ("loads", "loads/7", "resources", "compliance", "exceptions", "dashboard",
                     "notifications", "audit", "webhooks"):
            self.assertEqual(self.call("GET", "/api/"+path)[0], 403, path)
        self.assertEqual(self.call("GET", "/operations")[0], 303)
        for path in ("loads", "loads/7/deliver", "sweep", "documents/driver/1/renew", "exceptions/1/resolve"):
            self.assertEqual(self.call("POST", "/api/"+path, {"role":"Dispatch"})[0], 403)
        self.assertEqual(self.call("POST", "/api/sweep", {}, {"X-Demo-Role":"Operations Manager"})[0], 403)

    def test_customer_filters_and_references_cannot_cross_accounts(self):
        self.identity = "harbor"
        status, items = self.call("GET", "/api/shipments?customer_id=1")
        self.assertEqual(status, 200)
        self.assertEqual({x["ref"] for x in items}, {"LD-0002","LD-0005","LD-0008","LD-0011"})
        for x in items:
            self.assertEqual(self.call("GET", "/api/shipments/"+x["ref"])[1], x)
            self.assertTrue({"actor","driver_id","vehicle_id","rate_usd","customer_id","history"}.isdisjoint(x))
        self.identity = "cedar"
        self.assertEqual(self.call("GET", "/api/shipments/LD-0008"),self.call("GET", "/api/shipments/LD-9999"))
        self.assertEqual(self.call("GET", "/api/shipments/LD-0008")[0], 404)
        self.assertEqual(self.call("GET", "/api/shipments/LD-0010")[0], 200)
        self.assertEqual(self.call("GET", "/api/shipments/LD-0013")[0],404)
        self.assertIn("LD-0010", {x["ref"] for x in self.call("GET", "/api/shipments")[1]})

    def test_delivery_proof_and_invoice_propagate_without_copying(self):
        ref = "/api/shipments/LD-0008"
        self.identity = "harbor"
        before = self.call("GET", ref)[1]
        self.assertEqual(before["status"], "DISPATCHED")
        self.assertIsNone(before["number"])
        self.identity = "dispatch"
        self.assertEqual(self.call("POST", "/api/loads/8/deliver", {"pod_ref":"POD-820"})[0], 200)
        self.assertEqual(self.call("POST", "/api/loads/8/invoice", {})[0], 403)
        self.identity = "harbor"
        self.assertEqual(self.call("GET", ref)[1]["pod_ref"], "POD-820")
        self.identity = "billing"
        self.assertEqual(self.call("POST", "/api/loads/8/invoice", {})[0], 200)
        self.identity = "harbor"
        record = self.call("GET", ref)[1]
        self.assertEqual((record["status"],record["number"],record["amount_usd"]), ("INVOICED","INV-0008",3900))
        self.assertEqual(record["origin"], before["origin"])

    def test_staff_roles_and_csrf(self):
        self.identity = "billing"
        self.assertEqual(self.call("GET", "/api/audit")[0],403)
        self.assertEqual(self.call("GET", "/api/shipments")[0],403)
        self.assertEqual(self.call("POST", "/api/loads", quote_request())[0],403)
        self.assertEqual(self.call("POST", "/api/sweep", {}, {"X-CSRF-Token":""})[0],403)
        self.assertEqual(self.call("POST", "/api/logout", {}, {"Origin":"https://example.com"})[0],403)
        self.assertEqual(self.call("POST", "/api/sweep", {}, {"X-Demo-Role":"Operations Manager"})[0],403)
        self.assertEqual(self.call("POST", "/api/sweep", {})[0],403)
        self.identity = "manager"
        self.assertEqual(self.call("GET", "/api/audit")[0],200)

    def test_session_rotation_logout_and_expiry(self):
        self.identity = None
        body = {"username":"harbor", "password":self.keys["harbor"], "portal":"customer"}
        self.assertEqual(self.call("POST","/api/login",body)[0],200)
        self.assertIn("HttpOnly", self.set_cookie)
        self.assertIn("SameSite=Strict", self.set_cookie)
        first = {"Cookie":self.set_cookie.split(";")[0]}
        self.assertEqual(self.call("POST", "/api/login", body, first)[0],200)
        second = {"Cookie":self.set_cookie.split(";")[0]}
        self.assertNotEqual(first,second)
        self.assertEqual(self.call("GET","/api/session",headers=first)[0],401)
        csrf = self.call("GET", "/api/session", headers=second)[1]["csrf"]
        self.assertEqual(self.cache, "no-store")
        self.assertEqual(self.call("POST","/api/logout",{},dict(second, **{"X-CSRF-Token":csrf}))[0],200)
        self.assertEqual(self.call("GET","/api/session",headers=second)[0],401)
        from unittest.mock import patch
        for duration in (access.IDLE,access.LIFETIME):
            with patch("app.access.time.monotonic",return_value=100):
                self.assertEqual(self.call("POST","/api/login",body)[0],200)
                cookie = {"Cookie":self.set_cookie.split(";")[0]}
            for t in range(600,duration,600) if duration == access.LIFETIME else ():
                with patch("app.access.time.monotonic",return_value=100+t):
                    self.assertEqual(self.call("GET","/api/session",headers=cookie)[0],200)
            with patch("app.access.time.monotonic",return_value=100+duration):
                self.assertEqual(self.call("GET","/api/session",headers=cookie)[0],401)


if __name__ == "__main__":
    unittest.main()
