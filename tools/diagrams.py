"""Draw the four diagrams as SVG (no dependencies):  python tools/diagrams.py"""
from html import escape
from pathlib import Path

OUT = Path(__file__).resolve().parent.parent / "gallery"
INK, LINE, BLUE, RED, AMBER = "#212121", "#8793a1", "#013a71", "#a4262c", "#8a5a00"


class Svg:
    def __init__(self, w, h, title):
        self.w, self.h = w, h
        self.parts = [
            f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" width="{w}" height="{h}" '
            f'font-family="Segoe UI, system-ui, sans-serif" font-size="13" fill="{INK}" role="img" aria-label="{escape(title)}">',
            '<defs><marker id="a" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">'
            f'<path d="M0 0L10 5L0 10z" fill="{LINE}"/></marker></defs>',
            f'<rect width="{w}" height="{h}" fill="#fff"/>', ]
        self.text(20, 30, title, size=18, weight=600, anchor="start")

    def text(self, x, y, value, size=13, weight=400, anchor="middle", fill=INK):
        self.parts.append(f'<text x="{x}" y="{y}" font-size="{size}" font-weight="{weight}" '
                          f'text-anchor="{anchor}" fill="{fill}">{escape(value)}</text>')

    def box(self, x, y, w, h, lines, stroke=BLUE, fill="#f3f7fb"):
        self.parts.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="8" fill="{fill}" stroke="{stroke}" stroke-width="1.5"/>')
        top = y + h / 2 - (len(lines) - 1) * 8 + 4
        for i, line in enumerate(lines):
            self.text(x + w / 2, top + i * 16, line, weight=600 if i == 0 else 400)

    def arrow(self, *points, dashed=False):
        path = "M" + " L".join(f"{x} {y}" for x, y in points)
        dash = ' stroke-dasharray="5 4"' if dashed else ""
        self.parts.append(f'<path d="{path}" fill="none" stroke="{LINE}" stroke-width="1.5" marker-end="url(#a)"{dash}/>')

    def save(self, name):
        (OUT / name).write_text("\n".join(self.parts + ["</svg>\n"]), encoding="utf-8")


def workflow():
    s = Svg(1190, 552, "From employee authorization to customer visibility")
    steps = [("Quote", "check and price"), ("Booking", "confirm rate"), ("Compliance gate", "R01–13 · W01–02"),
             ("Assignment", "driver + truck"), ("Dispatch", "recheck records"), ("Delivery", "POD required"),
             ("Invoice", "net 30 days")]
    for i, (name, note) in enumerate(steps):
        x = 20 + i * 167
        gate = name == "Compliance gate"
        s.box(x, 80, 146, 62, [name, note], RED if gate else BLUE, "#fdf3f3" if gate else "#f3f7fb")
        if i:
            s.arrow((x - 21, 111), (x - 2, 111))
    s.box(300, 210, 250, 70, ["Hard stop", "state unchanged,", "refusal is audited"], RED, "#fff")
    s.box(600, 210, 250, 70, ["Warning", "work continues; owner", "resolves or accepts"], AMBER, "#fff9ec")
    s.arrow((390, 144), (390, 208))
    s.arrow((450, 144), (450, 176), (700, 176), (700, 208))
    s.arrow((730, 144), (730, 160), (490, 160), (490, 208), dashed=True)
    s.box(400, 320, 350, 50, ["Exception with owner and due date", "see diagram D04"])
    s.arrow((425, 282), (425, 318))
    s.arrow((725, 282), (725, 318))
    for i, lines in enumerate([
        ["Employee sign-in","Dispatch prices and books","Compliance and Fleet renew"],
        ["Assignment and dispatch","Check the same driver and truck","at assignment and pickup"],
        ["Delivery and billing","Dispatch enters proof","Billing creates one invoice"],
        ["Customer sign-in","Read current milestones","Only for the account owner"]]):
        x = 24 + i * 292
        s.box(x,410,250,82,lines)
        if i:
            s.arrow((x-40,451),(x-2,451))
    s.text(24,525,"Shippers review quote details in the browser. Dispatch enters a separate request. Customer tracking starts at booking.",anchor="start")
    s.save("D01-workflow.svg")


def exceptions():
    s = Svg(1000, 420, "Exception ownership, escalation and corrective action")
    s.box(30, 80, 200, 70, ["Opened", "rule, load, message", "owner role, due date"])
    s.box(290, 80, 200, 70, ["Owner acts", "Compliance, Fleet,", "Dispatch or Ops Manager"])
    s.box(30, 210, 200, 70, ["Overdue", "block: after 1 day", "warning: after 7 days"], AMBER, "#fff9ec")
    s.box(290, 210, 200, 70, ["Escalated once", "Operations Manager", "notified"], AMBER, "#fff9ec")
    s.box(590, 70, 370, 80, ["Hard stop · corrective action", "renew records or change the pairing,", "then retry the same load"], RED, "#fdf3f3")
    s.box(590, 190, 370, 70, ["Check current records again", "pass: block exceptions close"], RED, "#fdf3f3")
    s.box(590, 310, 370, 70, ["Warning: resolve or accept", "a written note is required"], AMBER, "#fff9ec")
    s.arrow((232, 115), (288, 115))
    s.arrow((130, 152), (130, 208))
    s.arrow((232, 245), (288, 245))
    s.arrow((390, 208), (390, 152))
    s.arrow((492, 105), (588, 105))
    s.arrow((775, 152), (775, 188))
    s.arrow((492, 135), (540, 135), (540, 345), (588, 345))
    s.text(30, 405, "Recording a resolution on a hard stop never lifts the gate.", fill=LINE, anchor="start")
    s.save("D04-exceptions.svg")


def architecture():
    s = Svg(1120, 560, "Portal access and event delivery")
    s.text(22,56,"The browser chooses an entry point. The server determines the role and owner from the signed-in account.",fill=LINE,anchor="start")
    for x,w,lines in [
        (25,216,["Website","Quote review","Login menu"]),
        (309,215,["POST /api/login","Salted scrypt digest","Portal check + throttling"]),
        (589,215,["Access guard","Session cookie + CSRF","Role or customer ID"]),
        (869,222,["Process memory","Short-lived sessions","Idle and absolute expiry"])]:
        s.box(x,90,w,82,lines)
        if x!=25:
            s.arrow((x-63,131),(x-3,131))
    s.box(44,246,265,100,["Employee Portal","Role checks on mutations","Renewals, assignment, delivery","and billing"])
    s.box(440,246,257,100,["Customer Portal","Read-only shipment API","Check owner and load reference","Return only customer fields"])
    s.box(828,246,255,100,["Signature verification","HMAC-SHA256 verification","Signed messages stay on host"])
    s.arrow((669,174),(669,205),(175,205),(175,244))
    s.arrow((617,205),(617,244))
    s.box(44,422,255,83,["Workflow service","Document and schedule rules","Authorized state changes"])
    s.box(440,422,257,83,["SQLite · 12 tables","Loads, audit events, invoices","and event outbox"])
    s.box(828,422,255,83,["Webhook sender","Loopback POST","Records delivery attempts"])
    s.arrow((175,348),(175,420))
    s.arrow((301,463),(438,463))
    s.arrow((568,348),(568,420))
    s.arrow((699,463),(826,463))
    s.arrow((952,420),(952,348))
    s.text(370,453,"transaction")
    s.text(761,453,"outbox")
    s.text(580,386,"scoped query",anchor="start")
    s.text(25,536,"Customers and staff read the same shipment records from one database. No external service is required.",fill=LINE,anchor="start")
    s.save("D02-architecture.svg")


def erd():
    s = Svg(1100, 756, "Entity relationships (crow’s foot = many, single bar = at most one)")
    def entity(x, y, name, fields, w=210):
        h = 34 + 17 * len(fields)
        s.parts.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="6" fill="#fff" stroke="{BLUE}"/>'
                       f'<rect x="{x}" y="{y}" width="{w}" height="26" rx="6" fill="#e6eef7"/>')
        s.text(x + w / 2, y + 18, name, weight=600)
        for i, field in enumerate(fields):
            s.text(x + 10, y + 44 + i * 17, field, size=12, anchor="start")
    def many(one, to):
        s.parts.append(f'<path d="M{one[0]} {one[1]} L{to[0]} {to[1]}" stroke="{LINE}" fill="none"/>')
        dx, dy = (to[0] - one[0], to[1] - one[1])
        n = (dx * dx + dy * dy) ** .5
        ux, uy = dx / n, dy / n
        bx, by = to[0] - ux * 14, to[1] - uy * 14
        for side in (-7, 7):
            s.parts.append(f'<path d="M{bx} {by} L{to[0] - uy * side} {to[1] + ux * side}" stroke="{LINE}" fill="none"/>')
    entity(30, 60, "drivers", ["id PK", "name UNIQUE", "active 0/1"])
    entity(30, 190, "driver_documents", ["driver_id FK", "doc_type CHECK (4 types)", "UNIQUE (driver_id, doc_type)"])
    entity(30, 330, "duty_days", ["PK (driver_id, day)", "on_duty_hours 0..24"])
    entity(860, 60, "vehicles", ["id PK", "unit UNIQUE", "in_service 0/1"])
    entity(860, 190, "vehicle_documents", ["vehicle_id FK", "doc_type CHECK (3 types)", "UNIQUE (vehicle_id, doc_type)"])
    entity(445, 160, "loads", ["id PK, ref UNIQUE", "customer_id FK", "driver_id FK, vehicle_id FK", "origin, destination, miles",
                              "weight_lb, commodity", "pickup_on, due_on, rate_usd", "status CHECK (8 states), pod_ref"])
    entity(445, 50, "customers", ["id PK", "name UNIQUE"])
    entity(30, 460, "exceptions", ["load_id FK", "rule_code, severity, owner_role", "due_on, escalation_level", "status, resolution"])
    entity(300, 460, "audit_events", ["load_id FK", "actor, role, action, detail", "prev_hash, hash UNIQUE"])
    entity(570, 460, "invoices", ["load_id FK (unique)", "number, amount_usd", "issued_on, due_on"])
    entity(840, 460, "notifications", ["load_id FK", "role, message", "dedupe_key"])
    entity(840, 330, "webhook_outbox", ["event, payload", "status, attempts"], 230)
    many((135, 145), (135, 190))
    many((240, 90), (445, 210))
    s.parts.append(f'<path d="M30 90 L14 90 L14 360" stroke="{LINE}" fill="none"/>')
    many((14, 360), (30, 360))
    many((965, 145), (965, 190))
    many((860, 90), (655, 210))
    many((550, 118), (550, 160))
    many((480, 313), (135, 460))
    many((505, 313), (405, 460))
    # A load can have at most one invoice.
    s.parts.append(f'<path d="M595 313 L675 460 M664 453 L680 445" stroke="{LINE}" fill="none"/>')
    many((640, 313), (945, 460))
    s.box(30,608,300,96,["Account and session","In memory, outside the 12 tables","Staff role or customer ID","No password in SQLite"])
    s.box(401,608,300,96,["Customer query","loads.customer_id = session owner","AND loads.ref = requested ref","LEFT JOIN invoices ON load_id"])
    s.box(772,608,300,96,["Visible tracking data","Route, dates and shipment status","Proof reference at delivery","Invoice after billing"])
    s.arrow((332,656),(399,656))
    s.arrow((703,656),(770,656))
    s.text(550,732,"One invoice at most per load. The customer projection reads the original records without copying them.",fill=LINE)
    s.save("D03-erd.svg")


if __name__ == "__main__":
    workflow()
    architecture()
    erd()
    exceptions()
