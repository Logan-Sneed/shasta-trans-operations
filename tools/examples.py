"""Write docs/api.md and docs/data-model.md from a real run:  python tools/examples.py"""
import json
import sys
import tempfile
import threading
import urllib.error
import urllib.request
from datetime import date
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))
from app import access, reports, seed  # noqa: E402
from app.api import App  # noqa: E402
from app.db import connect  # noqa: E402

AS_OF = date(2030, 6, 8)
folder = tempfile.TemporaryDirectory()
path = Path(folder.name) / "demo.sqlite"
seed.build(path, AS_OF)
keys = access.credentials()
app = App(path, AS_OF, port=0, passwords=keys)
threading.Thread(target=app.serve_forever, daemon=True).start()


sessions = {}


def session_headers(role):
    if role not in sessions:
        name = next(name for name, label in access.USERS.items() if role == label)
        body = {"portal":"employee","username":name,"password":keys[name]}
        request = urllib.request.Request(app.url+"/api/login", data=json.dumps(body).encode(),
                                         headers={"Content-Type":"application/json"})
        opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
        with opener.open(request) as response:
            sessions[role] = {"Content-Type":"application/json", "Cookie":response.getheader("Set-Cookie").split(";")[0]}
        request = urllib.request.Request(app.url+"/api/session", headers=sessions[role])
        with opener.open(request) as response:
            sessions[role]["X-CSRF-Token"] = json.load(response)["csrf"]
    return sessions[role]


def call(method, route, body=None, role="Operations Manager"):
    request = urllib.request.Request(app.url + route, method=method,
                                     data=None if body is None else json.dumps(body).encode(),
                                     headers=session_headers(role))
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    try:
        with opener.open(request) as response:
            return response.status, json.load(response)
    except urllib.error.HTTPError as error:
        return error.code, json.load(error)


def example(title, method, route, body=None, role="Operations Manager", keep=None):
    status, result = call(method, route, body, role)
    if keep:
        result = {k: result[k] for k in keep if k in result}
    command = f'curl -s -b "$JAR" -X {method} http://127.0.0.1:8000{route}'
    if body is not None:
        command += f" -H 'Content-Type: application/json' -H \"X-CSRF-Token: $TOKEN\" -d '{json.dumps(body)}'"
    return [f"### {title}", "", f"Employee account: {role}.", "```sh", command, "```", f"Response {status}:", "```json", json.dumps(result, indent=2), "```", ""]


api = ["# API and integration", "",
       "Start with `python run.py --as-of 2030-06-08`. The request and response captures below come from `tools/examples.py`",
       "against a fresh local database. Use the cookie and token from [the portal contract](portals.md) with the indicated role.", "",
       "| Method and path | Purpose |", "|---|---|",
       '| POST /api/login | Authenticate the username, password and selected portal. |',
       '| GET /api/session | Return the current role, portal, name and CSRF token. |',
       '| POST /api/logout | Revoke the session and expire the cookie. |',
       '| GET /api/shipments | Confirmed shipments belonging to the signed-in customer. |',
       '| GET /api/shipments/{ref} | One owned load with POD and invoice if present. |',
       "| GET /api/loads, /api/loads/{id} | Loads; one load includes its history |",
       "| GET /api/resources | Planning date, roles, planning limits, drivers, trucks |",
       "| GET /api/dashboard | KPI report |",
       "| GET /api/compliance | Document register and rule catalogue |",
       "| GET /api/exceptions, /api/notifications, /api/audit, /api/webhooks | Controls and evidence |",
       "| POST /api/loads | Quote intake |",
       "| POST /api/loads/{id}/{quote,book,assign,dispatch,deliver,invoice,cancel} | Workflow step |",
       "| POST /api/exceptions/{id}/resolve | Resolve or accept, with a note |",
       "| POST /api/documents/{driver,vehicle}/{id}/renew | Extend an existing dated record with expires_on. Compliance owns driver documents and Fleet owns truck documents. |",
       "| POST /api/sweep | Daily check |", ""]
quote = {"customer": "Cedar Bend Foods", "origin": "St. Louis, MO", "destination": "Tulsa, OK", "miles": 400,
         "weight_lb": 30000, "commodity": "Packaged dry goods", "pickup_on": "2030-06-25", "due_on": "2030-06-26"}
keep = ("ref", "status", "driver", "vehicle", "rate_usd")
api += ['### Record a driver renewal', '', 'On a fresh local database, read the driver document ID for the medical certificate held by Maya Ortiz from `GET /api/compliance`. Send `{"expires_on":"2031-06-08"}` to `POST /api/documents/driver/{id}/renew` with a Compliance session. Use the truck inspection ID, `vehicle` path and Fleet role for Tractor 103. Each success returns the document ID and new date. A wrong owner returns 403. An invalid or non-extending expiry returns 422. Dispatch must retry assignment after a renewal.', '']
api += example("Quote intake", "POST", "/api/loads", quote, keep=keep)
load_id = call("GET", "/api/loads")[1][0]["id"]
call("POST", f"/api/loads/{load_id}/quote", {"rate_usd": 1100})
call("POST", f"/api/loads/{load_id}/book", {})
api += example("Refused assignment", "POST", f"/api/loads/{load_id}/assign", {"driver_id": 3, "vehicle_id": 3})
api += example("Eligible assignment", "POST", f"/api/loads/{load_id}/assign", {"driver_id": 1, "vehicle_id": 1}, keep=keep)
api += example("Role refused", "POST", f"/api/loads/{load_id}/dispatch", {}, role="Billing")
api += ['## Customer proof and invoice', '', 'Use [a customer session](portals.md) to read the register and a reference. Before booking, quote requests have no tracking entry. The load status and proof come from the load record. The invoice fields come from a left join. A fresh account can refresh after another browser changes a shipment.', '', '| Operation | Result |', '|---|---|', '| Anonymous register lookup | 401 |', '| Account requesting another shipper’s known reference | 404, identical to an unknown shipment |', '| Shipper visiting the audit endpoint | 403 |', '| Employee login with customer credentials | 401 |', '| Mutation with a role header or invalid CSRF token | 403 |', '| Dispatcher marks delivered with proof | 200. Customer refresh exposes the proof reference. |', '| Billing issues invoice | 200. Customer refresh includes invoice dates, number and amount. |', '']
api += ["## Webhooks", "",
        "Each event is written to an outbox in the same transaction as the change, then posted to the built-in",
        "receiver at `/api/mock-receiver` with these headers. Only local addresses are accepted.", "",
        "| Header | Meaning |", "|---|---|", "| X-Demo-Event | Event name |", "| X-Demo-Delivery | Outbox id |",
        "| X-Demo-Signature | `sha256=` HMAC of the body with a secret created at start-up |", "",
        "A failed delivery stays pending and is marked failed after three attempts. No live system is connected.", ""]
app.flush_webhooks()
status, hooks = call("GET", "/api/webhooks")
api += ["One delivery as the receiver stored it:", "```json", json.dumps(hooks["received"][-1], indent=2), "```", ""]
(ROOT / "docs" / "api.md").write_text("\n".join(api), encoding="utf-8")

conn = connect(path)
model = ["# Data model and reporting SQL", "", "![Entity relationships](../gallery/D03-erd.svg)", "",
         "SQLite, 12 tables ([schema](../sql/schema.sql)). Foreign keys, unique and check constraints hold the",
         "basics; triggers refuse updates and deletes on the audit table. Results below come from the seeded records.", ""]
for name, title in (("customer_revenue", "Revenue and rate per mile by customer"),
                    ("driver_activity", "Loads, miles and late deliveries by driver"),
                    ("documents_due", "Documents expired or due within 60 days"),
                    ("exception_aging", "Open exceptions by rule and owner")):
    rows = reports.run(conn, name, AS_OF)
    heads = list(rows[0])
    model += [f"## {title}", "```sql", reports.QUERIES[name], "```", "",
              "| " + " | ".join(heads) + " |", "|" + "---|" * len(heads)]
    model += ["| " + " | ".join(str(r[h]) for h in heads) + " |" for r in rows] + [""]
(ROOT / "docs" / "data-model.md").write_text("\n".join(model), encoding="utf-8")
conn.close()
app.shutdown()
app.server_close()
folder.cleanup()
print("wrote docs/api.md and docs/data-model.md")
