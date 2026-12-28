"""Dispatch gates.

These are ILLUSTRATIVE, SIMPLIFIED rules for a demonstration. They are not a compliance
system and do not implement the FMCSA regulations. docs/control-matrix.md records which
rules are informed by a published regulation and how each one is simplified.
"""
import math
from dataclasses import dataclass
from datetime import date, timedelta

AVERAGE_MPH = 50            # planning assumption
MAX_DRIVE_HOURS_PER_DAY = 11
CYCLE_ON_DUTY_HOURS = 70    # rolling 8 days
NON_DRIVING_HOURS = 2       # inspection, loading, paperwork
MAX_PAYLOAD_LB = 45_000     # company policy (illustrative)
RATE_FLOOR_PER_MILE = 2.00  # company policy (illustrative)
EXPIRY_WARNING_DAYS = 30

DRIVER_DOCS = {
    "LICENSE": ("R02", "driving licence"),
    "MEDICAL_CERT": ("R03", "medical certificate"),
    "MVR_REVIEW": ("R04", "annual driving record review"),
    "PRE_EMPLOYMENT_TEST": ("R05", "pre-employment test record"),
}
VEHICLE_DOCS = {
    "ANNUAL_INSPECTION": ("R07", "annual inspection"),
    "REGISTRATION": ("R08", "registration"),
    "INSURANCE": ("R09", "insurance"),
}
OWNER_BY_RULE = {
    "R01": "Operations Manager", "R02": "Compliance", "R03": "Compliance", "R04": "Compliance",
    "R05": "Compliance", "R06": "Fleet", "R07": "Fleet", "R08": "Fleet", "R09": "Fleet",
    "R10": "Dispatch", "R11": "Dispatch", "R12": "Dispatch", "R13": "Dispatch",
    "W01": "Compliance", "W02": "Operations Manager", "W03": "Operations Manager",
}


@dataclass(frozen=True)
class Finding:
    code: str
    severity: str  # BLOCK or WARN
    message: str


def drive_hours(miles):
    return miles / AVERAGE_MPH


def days_needed(miles):
    return max(1, math.ceil(drive_hours(miles) / MAX_DRIVE_HOURS_PER_DAY))


def _document_findings(docs, catalogue, subject, through):
    findings = []
    by_type = {d["doc_type"]: d for d in docs}
    for doc_type, (code, label) in catalogue.items():
        doc = by_type.get(doc_type)
        if doc is None:
            findings.append(Finding(code, "BLOCK", f"{subject}: no {label} on file"))
            continue
        if doc["expires_on"] is None:
            continue
        expires = date.fromisoformat(doc["expires_on"])
        if expires < through:
            findings.append(Finding(code, "BLOCK",
                f"{subject}: {label} expires {expires}, before the load is due {through}"))
        elif expires <= through + timedelta(days=EXPIRY_WARNING_DAYS):
            findings.append(Finding("W01", "WARN", f"{subject}: {label} expires {expires}"))
    return findings


def evaluate(conn, load, driver_id, vehicle_id, as_of):
    """Return every finding for putting this driver and truck on this load."""
    driver = conn.execute("SELECT * FROM drivers WHERE id = ?", (driver_id,)).fetchone()
    vehicle = conn.execute("SELECT * FROM vehicles WHERE id = ?", (vehicle_id,)).fetchone()
    pickup = date.fromisoformat(load["pickup_on"])
    due = date.fromisoformat(load["due_on"])
    through = max(due, as_of)
    findings = []

    if not driver["active"]:
        findings.append(Finding("R01", "BLOCK", f"{driver['name']} is not an active driver"))
    docs = conn.execute("SELECT * FROM driver_documents WHERE driver_id = ?", (driver_id,)).fetchall()
    findings += _document_findings(docs, DRIVER_DOCS, driver["name"], through)

    if not vehicle["in_service"]:
        findings.append(Finding("R06", "BLOCK", f"{vehicle['unit']} is out of service"))
    docs = conn.execute("SELECT * FROM vehicle_documents WHERE vehicle_id = ?", (vehicle_id,)).fetchall()
    findings += _document_findings(docs, VEHICLE_DOCS, vehicle["unit"], through)

    # R10: hours already used in the 7 days before pickup, plus the whole planned trip.
    used = conn.execute(
        "SELECT COALESCE(SUM(on_duty_hours), 0) FROM duty_days WHERE driver_id = ? AND day >= ? AND day < ?",
        (driver_id, (pickup - timedelta(days=7)).isoformat(), pickup.isoformat())).fetchone()[0]
    planned = drive_hours(load["miles"]) + NON_DRIVING_HOURS
    if used + planned > CYCLE_ON_DUTY_HOURS:
        findings.append(Finding("R10", "BLOCK",
            f"{driver['name']}: {used:g} h on duty in the last 7 days plus {planned:.1f} h planned "
            f"exceeds {CYCLE_ON_DUTY_HOURS} h"))

    needed, allowed = days_needed(load["miles"]), (due - pickup).days + 1
    if needed > allowed:
        findings.append(Finding("R11", "BLOCK",
            f"{load['miles']} miles needs {needed} driving days; the schedule allows {allowed}"))

    clash = conn.execute(
        """SELECT ref, driver_id, vehicle_id FROM loads
           WHERE id <> ? AND status IN ('ASSIGNED','DISPATCHED')
             AND (driver_id = ? OR vehicle_id = ?) AND pickup_on <= ? AND due_on >= ?""",
        (load["id"], driver_id, vehicle_id, load["due_on"], load["pickup_on"])).fetchall()
    for other in clash:
        who = driver["name"] if other["driver_id"] == driver_id else vehicle["unit"]
        findings.append(Finding("R12", "BLOCK", f"{who} is already on {other['ref']} for these dates"))

    if load["weight_lb"] > MAX_PAYLOAD_LB:
        findings.append(Finding("R13", "BLOCK",
            f"{load['weight_lb']:,} lb exceeds the {MAX_PAYLOAD_LB:,} lb payload policy"))

    if load["rate_usd"] and load["rate_usd"] / load["miles"] < RATE_FLOOR_PER_MILE:
        findings.append(Finding("W02", "WARN",
            f"Rate ${load['rate_usd'] / load['miles']:.2f}/mile is below the "
            f"${RATE_FLOOR_PER_MILE:.2f} margin floor"))
    return findings


# code: (what is checked, how to put it right)
CATALOGUE = {
    "R01": ("Driver is active", "Assign an active driver."),
    "R02": ("Driving licence valid", "Assign another driver, or record the renewed licence before reuse."),
    "R03": ("Medical certificate valid", "Assign a driver with a current certificate; hold this driver until renewed."),
    "R04": ("Annual driving record review current", "Assign another driver and complete the review."),
    "R05": ("Pre-employment test record on file", "Assign another driver until the record is on file."),
    "R06": ("Truck in service", "Assign an in-service truck."),
    "R07": ("Annual inspection valid", "Assign another truck; hold this truck until it passes inspection."),
    "R08": ("Registration valid", "Assign another truck until registration is renewed."),
    "R09": ("Insurance valid", "Assign another truck until insurance is renewed."),
    "R10": ("On-duty hours within 70", "Assign a driver with enough hours, or move the schedule."),
    "R11": ("Schedule is drivable", "Agree a later delivery date with the customer."),
    "R12": ("No double booking", "Assign a free driver and truck for these dates."),
    "R13": ("Payload within policy", "Split the shipment or decline it."),
    "W01": ("Document expires within 30 days", "Book the renewal before the expiry date."),
    "W02": ("Rate at or above the margin floor", "Review the price, or record why the rate is accepted."),
    "W03": ("Delivered by the due date", "Record the cause and tell the customer."),
}
