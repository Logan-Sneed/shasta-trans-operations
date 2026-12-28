import sqlite3
import unittest

from app import reports
from app.service import Rejected, Service, verify_audit
from tests.helpers import AS_OF, OPS, day, fresh, quote_request


class WorkflowTest(unittest.TestCase):
    def setUp(self):
        self.directory, self.path, self.conn = fresh()
        self.service = Service(self.conn, AS_OF)

    def tearDown(self):
        self.conn.close()
        self.directory.cleanup()

    def booked(self, **overrides):
        load = self.service.intake(quote_request(**overrides), *OPS)
        self.service.act(load["id"], "quote", {"rate_usd": 1200}, *OPS)
        return self.service.act(load["id"], "book", {}, *OPS)

    def codes(self, load, driver, truck, action="assign"):
        with self.assertRaises(Rejected) as caught:
            self.service.act(load["id"], action, {"driver_id": driver, "vehicle_id": truck}, *OPS)
        return {f["code"] for f in caught.exception.findings if f["severity"] == "BLOCK"}

    # intake validation (REQ-01)
    def test_intake_rejects_bad_requests(self):
        cases = [{"miles": 0}, {"miles": "400"}, {"miles": True}, {"miles": 4.5}, {"weight_lb": -1},
                 {"pickup_on": day(-1)}, {"due_on": day(19)}, {"pickup_on": "soon"},
                 {"destination": "st. louis, mo"}, {"customer": "  "}, {"commodity": "x" * 121}]
        before = self.conn.execute("SELECT COUNT(*) FROM loads").fetchone()[0]
        for case in cases:
            with self.subTest(case=case), self.assertRaises(Rejected):
                self.service.intake(quote_request(**case), *OPS)
        self.assertEqual(before, self.conn.execute("SELECT COUNT(*) FROM loads").fetchone()[0])

    # status transitions (REQ-02)
    def test_full_lifecycle(self):
        load = self.booked()
        self.service.act(load["id"], "assign", {"driver_id": 1, "vehicle_id": 1}, *OPS)
        self.service.act(load["id"], "dispatch", {}, *OPS)
        self.service.act(load["id"], "deliver", {"pod_ref": "POD-1"}, *OPS)
        done = self.service.act(load["id"], "invoice", {}, "Test Biller", "Billing")
        self.assertEqual(done["status"], "INVOICED")
        self.assertTrue(done["invoice"].startswith("INV-"))
        self.assertLessEqual(done["pickup_on"], done["delivered_on"])
        self.assertGreaterEqual(done["billed_on"], done["delivered_on"])

    def test_steps_cannot_be_skipped_or_repeated(self):
        load = self.service.intake(quote_request(), *OPS)
        for action in ("book", "dispatch", "deliver", "invoice"):
            with self.subTest(action=action), self.assertRaises(Rejected) as caught:
                self.service.act(load["id"], action, {}, *OPS)
            self.assertEqual(caught.exception.status, 409)

    def test_delivery_needs_proof(self):
        load = self.booked()
        self.service.act(load["id"], "assign", {"driver_id": 1, "vehicle_id": 1}, *OPS)
        self.service.act(load["id"], "dispatch", {}, *OPS)
        with self.assertRaises(Rejected):
            self.service.act(load["id"], "deliver", {}, *OPS)

    def test_roles_are_enforced(self):
        load = self.service.intake(quote_request(), *OPS)
        with self.assertRaises(Rejected) as caught:
            self.service.act(load["id"], "quote", {"rate_usd": 900}, "x", "Billing")
        self.assertEqual(caught.exception.status, 403)

    # compliance gates (REQ-03 to REQ-07)
    def test_expired_medical_certificate_blocks(self):
        self.assertIn("R03", self.codes(self.booked(), 3, 1))

    def test_expired_inspection_blocks(self):
        self.assertIn("R07", self.codes(self.booked(), 1, 3))

    def test_document_expiring_during_the_trip_blocks(self):
        # Driver B's medical certificate ends 12 days out; this load is due 21 days out.
        self.assertIn("R03", self.codes(self.booked(), 2, 1))

    def test_missing_document_blocks(self):
        self.conn.execute("DELETE FROM driver_documents WHERE driver_id=1 AND doc_type='LICENSE'")
        self.assertIn("R02", self.codes(self.booked(), 1, 1))

    def assert_document_gate(self, table, owner, doc_type, code):
        self.conn.execute(f"DELETE FROM {table} WHERE {owner}=1 AND doc_type=?", (doc_type,))
        self.assertEqual(self.codes(self.booked(), 1, 1), {code})

    def test_missing_driving_record_review_blocks(self):
        self.assert_document_gate("driver_documents", "driver_id", "MVR_REVIEW", "R04")

    def test_missing_pre_employment_test_record_blocks(self):
        self.assert_document_gate("driver_documents", "driver_id", "PRE_EMPLOYMENT_TEST", "R05")

    def test_missing_registration_blocks(self):
        self.assert_document_gate("vehicle_documents", "vehicle_id", "REGISTRATION", "R08")

    def test_missing_insurance_blocks(self):
        self.assert_document_gate("vehicle_documents", "vehicle_id", "INSURANCE", "R09")

    def test_inactive_driver_and_out_of_service_truck_block(self):
        self.conn.execute("UPDATE drivers SET active=0 WHERE id=1")
        self.conn.execute("UPDATE vehicles SET in_service=0 WHERE id=1")
        self.assertLessEqual({"R01", "R06"}, self.codes(self.booked(), 1, 1))

    def test_on_duty_limit_blocks(self):
        load = self.booked(pickup_on=day(0), due_on=day(2), miles=1100)
        self.assertIn("R10", self.codes(load, 4, 1))

    def test_impossible_schedule_and_overweight_block(self):
        load = self.booked(miles=1800, weight_lb=50000)
        self.assertLessEqual({"R11", "R13"}, self.codes(load, 1, 1))

    def test_double_booking_blocks(self):
        first, second = self.booked(), self.booked()
        self.service.act(first["id"], "assign", {"driver_id": 1, "vehicle_id": 1}, *OPS)
        self.assertEqual(self.codes(second, 1, 1), {"R12"})

    def test_records_are_rechecked_at_dispatch(self):
        load = self.booked()
        self.service.act(load["id"], "assign", {"driver_id": 1, "vehicle_id": 1}, *OPS)
        self.conn.execute("UPDATE vehicles SET in_service=0 WHERE id=1")
        with self.assertRaises(Rejected):
            self.service.act(load["id"], "dispatch", {}, *OPS)
        self.assertEqual(self.service.load(load["id"])["status"], "ASSIGNED")

    def test_blocked_attempt_is_recorded_but_changes_nothing(self):
        load = self.booked()
        self.codes(load, 3, 1)
        self.assertEqual(self.service.load(load["id"])["status"], "BOOKED")
        self.assertIsNone(self.service.load(load["id"])["driver_id"])
        opened = self.conn.execute("SELECT owner_role FROM exceptions WHERE load_id=?", (load["id"],)).fetchall()
        self.assertIn("Compliance", [r[0] for r in opened])
        actions = [r[0] for r in self.conn.execute("SELECT action FROM audit_events WHERE load_id=?", (load["id"],))]
        self.assertIn("load.assign.blocked", actions)

    # exceptions and escalation (REQ-08, REQ-09)
    def test_only_owner_or_manager_closes_an_exception(self):
        self.codes(self.booked(), 3, 1)
        row = self.conn.execute("SELECT id FROM exceptions WHERE rule_code='R03' ORDER BY id DESC").fetchone()
        with self.assertRaises(Rejected) as caught:
            self.service.resolve_exception(row["id"], {"resolution": "done"}, "x", "Dispatch")
        self.assertEqual(caught.exception.status, 403)
        with self.assertRaises(Rejected):
            self.service.resolve_exception(row["id"], {"resolution": ""}, "x", "Compliance")
        result = self.service.resolve_exception(row["id"], {"resolution": "Reassigned"}, "x", "Compliance")
        self.assertEqual(result["status"], "RESOLVED")

    def test_closing_a_block_does_not_waive_the_gate(self):
        load = self.booked()
        self.codes(load, 3, 1)
        for row in self.conn.execute("SELECT id FROM exceptions WHERE load_id=?", (load["id"],)).fetchall():
            self.service.resolve_exception(row["id"], {"resolution": "waive"}, *OPS)
        self.assertIn("R03", self.codes(load, 3, 1))

    def test_overdue_exceptions_escalate_once(self):
        self.codes(self.booked(), 3, 1)
        later = Service(self.conn, AS_OF.fromordinal(AS_OF.toordinal() + 3))
        self.assertGreaterEqual(later.sweep(*OPS)["exceptions_escalated"], 1)
        self.assertEqual(later.sweep(*OPS), {"documents_flagged": 0, "exceptions_escalated": 0})

    def test_warnings_are_recorded_without_blocking_and_can_be_accepted(self):
        load = self.service.intake(quote_request(pickup_on=day(8), due_on=day(9)), *OPS)
        self.service.act(load["id"], "quote", {"rate_usd": 700}, *OPS)   # under $2.00 a mile
        self.service.act(load["id"], "book", {}, *OPS)
        self.service.act(load["id"], "assign", {"driver_id": 2, "vehicle_id": 1}, *OPS)  # medical due soon
        self.service.act(load["id"], "dispatch", {}, *OPS)
        later = Service(self.conn, AS_OF.fromordinal(AS_OF.toordinal() + 10))
        later.act(load["id"], "deliver", {"pod_ref": "POD-9"}, *OPS)
        query = "SELECT id, rule_code FROM exceptions WHERE load_id=? AND severity='WARN' AND status='OPEN'"
        rows = self.conn.execute(query, (load["id"],)).fetchall()
        self.assertEqual(sorted(r["rule_code"] for r in rows), ["W01", "W02", "W03"])
        result = self.service.resolve_exception(rows[0]["id"], {"resolution": "Risk accepted"}, *OPS)
        self.assertEqual(result["status"], "ACCEPTED")

    # audit trail (REQ-10)
    def test_audit_trail_is_append_only(self):
        for statement in ("UPDATE audit_events SET detail='x'", "DELETE FROM audit_events"):
            with self.subTest(statement=statement), self.assertRaises(sqlite3.IntegrityError):
                self.conn.execute(statement)

    def test_tampering_breaks_the_hash_chain(self):
        self.assertTrue(verify_audit(self.conn)[0])
        self.conn.execute("DROP TRIGGER audit_no_update")
        self.conn.execute("UPDATE audit_events SET detail='edited' WHERE id=3")
        self.assertEqual(verify_audit(self.conn), (False, 2))

    # reporting (REQ-12)
    def test_reports_agree_with_the_tables(self):
        board = reports.dashboard(self.conn, AS_OF)
        total = self.conn.execute("SELECT COUNT(*) FROM loads").fetchone()[0]
        self.assertEqual(sum(r["loads"] for r in board["loads_by_status"]), total)
        self.assertEqual(board["on_time"][0], {"delivered": 7, "on_time": 6, "on_time_pct": 85.7})
        revenue = self.conn.execute(
            "SELECT SUM(rate_usd) FROM loads WHERE status IN ('DELIVERED','INVOICED')").fetchone()[0]
        self.assertEqual(sum(r["revenue_usd"] for r in board["customer_revenue"]), revenue)
        self.assertEqual(len(board["receivables"]), 6)


if __name__ == "__main__":
    unittest.main()
