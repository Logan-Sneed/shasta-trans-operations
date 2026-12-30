"""Workflow: every change of state goes through here and is audited."""
import hashlib
import json
from datetime import date, datetime, timedelta

from . import rules
from .db import transaction

ROLES = ("Dispatch", "Compliance", "Fleet", "Operations Manager", "Billing")

# action: (from statuses, to status, roles allowed)
TRANSITIONS = {
    "quote":    (("REQUESTED",), "QUOTED", ("Dispatch", "Operations Manager")),
    "book":     (("QUOTED",), "BOOKED", ("Dispatch", "Operations Manager")),
    "assign":   (("BOOKED", "ASSIGNED"), "ASSIGNED", ("Dispatch", "Operations Manager")),
    "dispatch": (("ASSIGNED",), "DISPATCHED", ("Dispatch", "Operations Manager")),
    "deliver":  (("DISPATCHED",), "DELIVERED", ("Dispatch", "Operations Manager")),
    "invoice":  (("DELIVERED",), "INVOICED", ("Billing", "Operations Manager")),
    "cancel":   (("REQUESTED", "QUOTED", "BOOKED", "ASSIGNED"), "CANCELLED", ("Operations Manager",)),
}
PAYMENT_TERMS_DAYS = 30


class Rejected(Exception):
    """A request the business rules refuse. `status` is the HTTP code to return."""

    def __init__(self, message, status=422, findings=()):
        super().__init__(message)
        self.status = status
        self.findings = [vars(f) for f in findings]


def _text(data, key, limit=120):
    value = data.get(key)
    if not isinstance(value, str) or not value.strip():
        raise Rejected(f"'{key}' is required")
    value = value.strip()
    if len(value) > limit:
        raise Rejected(f"'{key}' is longer than {limit} characters")
    return value


def _number(data, key, low, high, kind=int):
    value = data.get(key)
    if isinstance(value, bool) or not isinstance(value, (int, float)) or not low <= value <= high:
        raise Rejected(f"'{key}' must be a number between {low} and {high}")
    if kind is int and value != int(value):
        raise Rejected(f"'{key}' must be a whole number")
    return kind(value)


def _date(data, key):
    try:
        return date.fromisoformat(_text(data, key, 10))
    except ValueError:
        raise Rejected(f"'{key}' must be a date in YYYY-MM-DD form") from None


class Service:
    def __init__(self, conn, as_of):
        self.conn = conn
        self.as_of = as_of

    # ---- audit, notifications, webhooks --------------------------------------------------
    def _now(self):
        return datetime.combine(self.as_of, datetime.now().time()).isoformat(timespec="seconds")

    def audit(self, actor, role, action, load_id, detail):
        row = self.conn.execute("SELECT hash FROM audit_events ORDER BY id DESC LIMIT 1").fetchone()
        prev = row["hash"] if row else "0" * 64
        at = self._now()
        digest = _digest(prev, at, actor, role, action, load_id, detail)
        self.conn.execute(
            "INSERT INTO audit_events (at, actor, role, action, load_id, detail, prev_hash, hash) "
            "VALUES (?,?,?,?,?,?,?,?)", (at, actor, role, action, load_id, detail, prev, digest))

    def notify(self, role, load_id, message, key=None):
        self.conn.execute(
            "INSERT OR IGNORE INTO notifications (at, role, load_id, message, dedupe_key) VALUES (?,?,?,?,?)",
            (self._now(), role, load_id, message, key))

    def emit(self, event, payload):
        self.conn.execute("INSERT INTO webhook_outbox (event, payload) VALUES (?, ?)",
                          (event, json.dumps({"event": event, **payload}, sort_keys=True)))

    # ---- exceptions ------------------------------------------------------------------------
    def raise_exception(self, load_id, finding):
        existing = self.conn.execute(
            "SELECT id FROM exceptions WHERE load_id IS ? AND rule_code = ? AND message = ? AND status = 'OPEN'",
            (load_id, finding.code, finding.message)).fetchone()
        if existing:
            return existing["id"]
        owner = rules.OWNER_BY_RULE[finding.code]
        due = self.as_of + timedelta(days=1 if finding.severity == "BLOCK" else 7)
        cur = self.conn.execute(
            "INSERT INTO exceptions (load_id, rule_code, severity, message, owner_role, opened_on, due_on) "
            "VALUES (?,?,?,?,?,?,?)",
            (load_id, finding.code, finding.severity, finding.message, owner,
             self.as_of.isoformat(), due.isoformat()))
        self.notify(owner, load_id, f"{finding.severity}: {finding.message}")
        self.emit("exception.opened", {"rule": finding.code, "severity": finding.severity, "load_id": load_id})
        return cur.lastrowid

    def _close_load_exceptions(self, load_id, resolution, actor):
        self.conn.execute(
            "UPDATE exceptions SET status='RESOLVED', resolution=?, closed_by=?, closed_on=? "
            "WHERE load_id=? AND status='OPEN' AND severity='BLOCK'",
            (resolution, actor, self.as_of.isoformat(), load_id))

    def resolve_exception(self, exception_id, data, actor, role):
        note = _text(data, "resolution", 300)
        with transaction(self.conn):
            row = self.conn.execute("SELECT * FROM exceptions WHERE id = ?", (exception_id,)).fetchone()
            if row is None:
                raise Rejected("No such exception", 404)
            if row["status"] != "OPEN":
                raise Rejected("That exception is already closed", 409)
            if role not in (row["owner_role"], "Operations Manager"):
                raise Rejected(f"Only {row['owner_role']} or the Operations Manager can close this", 403)
            # A warning can be accepted as a risk. A block is only resolved, never waived:
            # the gate is evaluated again at dispatch from the underlying records.
            status = "ACCEPTED" if row["severity"] == "WARN" else "RESOLVED"
            self.conn.execute(
                "UPDATE exceptions SET status=?, resolution=?, closed_by=?, closed_on=? WHERE id=?",
                (status, note, actor, self.as_of.isoformat(), exception_id))
            self.audit(actor, role, f"exception.{status.lower()}", row["load_id"],
                       f"{row['rule_code']}: {note}")
        return {"id": exception_id, "status": status}

    def sweep(self, actor, role):
        """Daily control: flag documents about to lapse and escalate overdue exceptions."""
        with transaction(self.conn):
            flagged = 0
            horizon = (self.as_of + timedelta(days=rules.EXPIRY_WARNING_DAYS)).isoformat()
            rows = self.conn.execute(
                """SELECT d.name AS owner, x.doc_type, x.expires_on, 'Compliance' AS role
                     FROM driver_documents x JOIN drivers d ON d.id=x.driver_id
                    WHERE d.active AND x.expires_on <= :h
                   UNION ALL
                   SELECT v.unit, x.doc_type, x.expires_on, 'Fleet'
                     FROM vehicle_documents x JOIN vehicles v ON v.id=x.vehicle_id
                    WHERE x.expires_on <= :h""", {"h": horizon}).fetchall()
            for row in rows:
                state = "EXPIRED" if row["expires_on"] < self.as_of.isoformat() else "expires"
                before = self.conn.total_changes
                self.notify(row["role"], None,
                            f"{row['owner']}: {row['doc_type']} {state} {row['expires_on']}",
                            key=f"doc:{row['owner']}:{row['doc_type']}:{row['expires_on']}:{state}")
                flagged += self.conn.total_changes - before
            overdue = self.conn.execute(
                "SELECT * FROM exceptions WHERE status='OPEN' AND due_on < ? AND escalation_level = 0",
                (self.as_of.isoformat(),)).fetchall()
            for row in overdue:
                self.conn.execute("UPDATE exceptions SET escalation_level = 1 WHERE id = ?", (row["id"],))
                self.notify("Operations Manager", row["load_id"],
                            f"ESCALATED: {row['rule_code']} overdue since {row['due_on']} "
                            f"(owner {row['owner_role']})")
                self.audit(actor, role, "exception.escalated", row["load_id"], row["rule_code"])
                self.emit("exception.escalated", {"rule": row["rule_code"], "load_id": row["load_id"]})
        return {"documents_flagged": flagged, "exceptions_escalated": len(overdue)}

    # ---- loads ----------------------------------------------------------------------------
    def intake(self, data, actor, role):
        if not isinstance(data, dict):
            raise Rejected("Request body must be a JSON object")
        pickup, due = _date(data, "pickup_on"), _date(data, "due_on")
        if pickup < self.as_of:
            raise Rejected("'pickup_on' cannot be in the past")
        if due < pickup:
            raise Rejected("Delivery date cannot be before pickup date")
        origin, destination = _text(data, "origin"), _text(data, "destination")
        if origin.casefold() == destination.casefold():
            raise Rejected("Origin and destination must differ")
        miles = _number(data, "miles", 1, 3500)
        weight = _number(data, "weight_lb", 1, 80_000)
        commodity, customer = _text(data, "commodity"), _text(data, "customer")
        with transaction(self.conn):
            self.conn.execute("INSERT OR IGNORE INTO customers (name) VALUES (?)", (customer,))
            customer_id = self.conn.execute("SELECT id FROM customers WHERE name=?", (customer,)).fetchone()[0]
            number = self.conn.execute("SELECT COALESCE(MAX(id), 0) + 1 FROM loads").fetchone()[0]
            ref = f"LD-{number:04d}"
            load_id = self.conn.execute(
                "INSERT INTO loads (ref, customer_id, origin, destination, miles, weight_lb, commodity, "
                "pickup_on, due_on, status) VALUES (?,?,?,?,?,?,?,?,?,'REQUESTED')",
                (ref, customer_id, origin, destination, miles, weight, commodity,
                 pickup.isoformat(), due.isoformat())).lastrowid
            self.audit(actor, role, "load.intake", load_id, f"{ref} {origin} to {destination}")
            self.emit("load.requested", {"ref": ref})
        return self.load(load_id)

    def load(self, load_id):
        row = self.conn.execute(
            """SELECT l.*, c.name AS customer, d.name AS driver, v.unit AS vehicle, i.number AS invoice, i.issued_on AS billed_on
                 FROM loads l JOIN customers c ON c.id=l.customer_id
                 LEFT JOIN drivers d ON d.id=l.driver_id
                 LEFT JOIN vehicles v ON v.id=l.vehicle_id
                 LEFT JOIN invoices i ON i.load_id=l.id
                WHERE l.id=?""", (load_id,)).fetchone()
        if row is None:
            raise Rejected("No such load", 404)
        return dict(row)

    def renew(self, kind, record_id, data, actor, role):
        table, owner = {"driver": ("driver_documents", "Compliance"),
                        "vehicle": ("vehicle_documents", "Fleet")}[kind]
        if role != owner:
            raise Rejected(f"Switch to {owner} to record this renewal", 403)
        expires = _date(data, "expires_on")
        if expires.isoformat() != data["expires_on"] or expires > date.max - timedelta(days=60):
            raise Rejected("Use a calendar date in YYYY-MM-DD format within the supported range")
        if expires <= self.as_of:
            raise Rejected("The new expiry must be after the demo date")
        with transaction(self.conn):
            old = self.conn.execute(f"SELECT * FROM {table} WHERE id=?", (record_id,)).fetchone()
            if not old:
                raise Rejected("Unknown document", 404)
            if not old["expires_on"] or expires.isoformat() <= old["expires_on"]:
                raise Rejected("Renewal must extend an existing expiry")
            self.conn.execute(f"UPDATE {table} SET issued_on=?, expires_on=? WHERE id=?",
                              (self.as_of.isoformat(), expires.isoformat(), record_id))
            self.audit(actor, role, "document.renewed", None,
                       f"{kind} {old[kind + '_id']} {old['doc_type']} issued {old['issued_on']} "
                       f"expires {old['expires_on']} -> issued {self.as_of} expires {expires}")
        return {"id": record_id, "expires_on": expires.isoformat()}

    def act(self, load_id, action, data, actor, role):
        if action not in TRANSITIONS:
            raise Rejected("Unknown action", 404)
        sources, target, allowed = TRANSITIONS[action]
        if role not in allowed:
            raise Rejected(f"The {role} role cannot {action} a load", 403)
        if not isinstance(data, dict):
            raise Rejected("Request body must be a JSON object")
        blocked = None
        with transaction(self.conn):
            load = self.load(load_id)
            if load["status"] not in sources:
                raise Rejected(f"Cannot {action} a load that is {load['status']}", 409)
            # Simulate elapsed trip days for this load without moving unrelated bookings.
            event_on = self.as_of
            if action in ("dispatch", "deliver"):
                event_on = max(event_on, date.fromisoformat(load["pickup_on"]))
            if action == "deliver":
                earliest = date.fromisoformat(load["pickup_on"]) + timedelta(days=rules.days_needed(load["miles"]) - 1)
                event_on = max(event_on, earliest)
            if action == "invoice":
                event_on = max(event_on, date.fromisoformat(load["delivered_on"]))
            step = Service(self.conn, event_on)
            detail = f"{load['status']} -> {target}"
            changes = {"status": target}

            if action == "quote":
                changes["rate_usd"] = _number(data, "rate_usd", 1, 100_000, float)
                detail += f", ${changes['rate_usd']:,.2f}"
            elif action in ("assign", "dispatch"):
                if action == "assign":
                    driver_id = _number(data, "driver_id", 1, 10**9)
                    vehicle_id = _number(data, "vehicle_id", 1, 10**9)
                    for table, key in (("drivers", driver_id), ("vehicles", vehicle_id)):
                        if not self.conn.execute(f"SELECT 1 FROM {table} WHERE id=?", (key,)).fetchone():
                            raise Rejected(f"No such record in {table}", 404)
                else:
                    driver_id, vehicle_id = load["driver_id"], load["vehicle_id"]
                findings = rules.evaluate(self.conn, load, driver_id, vehicle_id, step.as_of)
                blocks = [f for f in findings if f.severity == "BLOCK"]
                if blocks:
                    # Keep the evidence: the refusal is committed, the state change is not made.
                    for finding in blocks:
                        step.raise_exception(load_id, finding)
                    step.audit(actor, role, f"load.{action}.blocked", load_id,
                               ", ".join(sorted({f.code for f in blocks})))
                    blocked = Rejected(f"{'Assignment' if action == 'assign' else 'Dispatch'} blocked. {len(blocks)} hard stop" + ("s" if len(blocks) != 1 else ""),
                                       422, findings)
                else:
                    for finding in findings:
                        step.raise_exception(load_id, finding)
                    step._close_load_exceptions(load_id, f"Gate passed on {action}", actor)
                    changes.update(driver_id=driver_id, vehicle_id=vehicle_id)
            elif action == "deliver":
                changes["pod_ref"] = _text(data, "pod_ref", 40)
                changes["delivered_on"] = step.as_of.isoformat()
                if step.as_of.isoformat() > load["due_on"]:
                    step.raise_exception(load_id, rules.Finding(
                        "W03", "WARN", f"{load['ref']} delivered after its due date {load['due_on']}"))
            elif action == "invoice":
                number = f"INV-{load['ref'][3:]}"
                due = step.as_of + timedelta(days=PAYMENT_TERMS_DAYS)
                self.conn.execute(
                    "INSERT INTO invoices (load_id, number, amount_usd, issued_on, due_on) VALUES (?,?,?,?,?)",
                    (load_id, number, load["rate_usd"], step.as_of.isoformat(), due.isoformat()))
                detail += f", {number}"

            if blocked is None:
                columns = ", ".join(f"{name} = ?" for name in changes)  # names are fixed above
                self.conn.execute(f"UPDATE loads SET {columns} WHERE id = ?", (*changes.values(), load_id))
                step.audit(actor, role, f"load.{action}", load_id, detail)
                step.emit(f"load.{target.lower()}", {"ref": load["ref"]})
                if action == "dispatch":
                    step.notify("Dispatch", load_id, f"{load['ref']} dispatched")
                if action == "deliver":
                    step.notify("Billing", load_id, f"{load['ref']} delivered, ready to invoice")
        if blocked:
            raise blocked
        return self.load(load_id)


def _digest(prev, at, actor, role, action, load_id, detail):
    material = json.dumps([prev, at, actor, role, action, load_id, detail])
    return hashlib.sha256(material.encode()).hexdigest()


def verify_audit(conn):
    """Recompute the hash chain. Returns (ok, number of events checked)."""
    prev = "0" * 64
    count = 0
    for r in conn.execute("SELECT * FROM audit_events ORDER BY id"):
        if r["prev_hash"] != prev or r["hash"] != _digest(
                prev, r["at"], r["actor"], r["role"], r["action"], r["load_id"], r["detail"]):
            return False, count
        prev = r["hash"]
        count += 1
    return True, count
