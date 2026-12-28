"""Fictional sample data, built through the same service the API uses.

Every driver, customer, truck and load here is invented. Nothing comes from Shasta Trans
records. Dates are relative to the demo date so the scenarios keep working.
"""
from datetime import timedelta

from . import db
from .service import Rejected, Service

OPS = ("Operations Manager", "Operations Manager")


def build(path, as_of):
    conn = db.create(path)
    day = lambda offset: (as_of + timedelta(days=offset)).isoformat()

    for n, name in enumerate(("Aaron Brooks", "Tessa Lin", "Maya Ortiz", "Evan Foster", "Jordan Cole"), 1):
        conn.execute("INSERT INTO drivers (id, name) VALUES (?, ?)", (n, name))
    for n, unit in enumerate(("Tractor 101", "Tractor 102", "Tractor 103", "Tractor 104"), 1):
        conn.execute("INSERT INTO vehicles (id, unit, in_service) VALUES (?, ?, ?)", (n, unit, 1))

    # Days from the demo date until each document expires. None = does not expire.
    driver_docs = {
        1: (400, 300, 200, None),
        2: (500, 12, 150, None),    # medical certificate about to lapse
        3: (350, -3, 90, None),     # medical certificate lapsed: must be blocked
        4: (600, 500, 320, None),
        5: (540, 420, 260, None),
    }
    types = ("LICENSE", "MEDICAL_CERT", "MVR_REVIEW", "PRE_EMPLOYMENT_TEST")
    for driver, offsets in driver_docs.items():
        for doc_type, offset in zip(types, offsets):
            conn.execute("INSERT INTO driver_documents (driver_id, doc_type, issued_on, expires_on) "
                         "VALUES (?,?,?,?)",
                         (driver, doc_type, day(-365), None if offset is None else day(offset)))
    vehicle_docs = {1: (240, 200, 180), 2: (21, 200, 180), 3: (-10, 200, 180), 4: (300, 250, 210)}
    for vehicle, offsets in vehicle_docs.items():
        for doc_type, offset in zip(("ANNUAL_INSPECTION", "REGISTRATION", "INSURANCE"), offsets):
            conn.execute("INSERT INTO vehicle_documents (vehicle_id, doc_type, issued_on, expires_on) "
                         "VALUES (?,?,?,?)", (vehicle, doc_type, day(-365), day(offset)))
    for offset in range(-7, 0):  # Driver D is close to the 8-day on-duty limit
        conn.execute("INSERT INTO duty_days VALUES (4, ?, ?)", (day(offset), 9.5))
        conn.execute("INSERT INTO duty_days VALUES (1, ?, ?)", (day(offset), 3))

    def load(start, customer, origin, destination, miles, pickup, due, rate, steps,
             driver=None, truck=None, delivered=None, weight=38_000, goods="Packaged dry goods"):
        """Walk a load through the workflow, dated as if each step happened in order."""
        service = Service(conn, as_of + timedelta(days=start))
        row = service.intake({"customer": customer, "origin": origin, "destination": destination,
                              "miles": miles, "weight_lb": weight, "commodity": goods,
                              "pickup_on": day(pickup), "due_on": day(due)}, *OPS)
        for step in steps:
            data = {"quote": {"rate_usd": rate}, "assign": {"driver_id": driver, "vehicle_id": truck},
                    "deliver": {"pod_ref": f"POD-{row['ref'][3:]}"}}.get(step, {})
            if step == "deliver":
                service = Service(conn, as_of + timedelta(days=delivered))
            try:
                service.act(row["id"], step, data, *OPS)
            except Rejected as error:
                if not error.findings:
                    raise
        return row

    full = ("quote", "book", "assign", "dispatch", "deliver", "invoice")
    c1, c2, c3 = "Cedar Bend Foods", "Harbor Lane Furnishings", "Linden Paper Co."
    load(-55, c1, "St. Louis, MO", "Denver, CO", 850, -54, -52, 2350, full, 1, 1, delivered=-52)
    load(-48, c2, "Denver, CO", "Sacramento, CA", 1170, -47, -44, 3050, full, 1, 1, delivered=-44)
    load(-40, c3, "St. Louis, MO", "Phoenix, AZ", 1500, -39, -36, 3600, full, 4, 1, delivered=-35)
    load(-30, c1, "Kansas City, MO", "Salt Lake City, UT", 1080, -29, -27, 2900, full, 2, 2, delivered=-27)
    load(-20, c2, "Reno, NV", "St. Louis, MO", 1750, -19, -15, 4100, full, 1, 1, delivered=-15)
    load(-12, c3, "St. Louis, MO", "Albuquerque, NM", 1050, -11, -9, 1950, full, 4, 2, delivered=-9)
    load(-6, c1, "Sacramento, CA", "Denver, CO", 1170, -5, -2, 3100, full[:-1], 2, 2, delivered=-2)
    load(-2, c2, "St. Louis, MO", "Las Vegas, NV", 1610, -1, 3, 3900, full[:4], 1, 1)
    load(0, c3, "St. Louis, MO", "Amarillo, TX", 700, 1, 3, 2100, full[:3], 2, 2)
    load(-3, c1, "St. Louis, MO", "Portland, OR", 2050, 4, 8, 5200, ("quote", "book", "assign"), 3, 3)
    load(0, c2, "St. Louis, MO", "Boise, ID", 1500, 2, 5, 3700, ("quote", "book", "assign"), 4, 2)
    load(0, c3, "Tulsa, OK", "Flagstaff, AZ", 870, 5, 7, 2250, ("quote", "book"))
    load(0, c1, "St. Louis, MO", "Fresno, CA", 1900, 6, 10, 4500, ("quote",))
    load(0, c2, "Omaha, NE", "Stockton, CA", 1550, 7, 10, None, ())
    load(0, c3, "Memphis, TN", "Denver, CO", 1100, 9, 12, 3050, ("quote", "book", "assign"), 1, 1,
         weight=46_500, goods="Paper rolls")   # over the payload policy: must be refused
    Service(conn, as_of).sweep(*OPS)
    conn.close()
