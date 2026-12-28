# API and integration

Start with `python run.py --as-of 2030-06-08`. The request and response captures below come from `tools/examples.py`
against a fresh local database. Use the cookie and token from [the portal contract](portals.md) with the indicated role.

| Method and path | Purpose |
|---|---|
| POST /api/login | Authenticate the username, password and selected portal. |
| GET /api/session | Return the current role, portal, name and CSRF token. |
| POST /api/logout | Revoke the session and expire the cookie. |
| GET /api/shipments | Confirmed shipments belonging to the signed-in customer. |
| GET /api/shipments/{ref} | One owned load with POD and invoice if present. |
| GET /api/loads, /api/loads/{id} | Loads; one load includes its history |
| GET /api/resources | Planning date, roles, planning limits, drivers, trucks |
| GET /api/dashboard | KPI report |
| GET /api/compliance | Document register and rule catalogue |
| GET /api/exceptions, /api/notifications, /api/audit, /api/webhooks | Controls and evidence |
| POST /api/loads | Quote intake |
| POST /api/loads/{id}/{quote,book,assign,dispatch,deliver,invoice,cancel} | Workflow step |
| POST /api/exceptions/{id}/resolve | Resolve or accept, with a note |
| POST /api/documents/{driver,vehicle}/{id}/renew | Extend an existing dated record with expires_on. Compliance owns driver documents and Fleet owns truck documents. |
| POST /api/sweep | Daily check |

### Record a driver renewal

On a fresh local database, read the driver document ID for the medical certificate held by Maya Ortiz from `GET /api/compliance`. Send `{"expires_on":"2031-06-08"}` to `POST /api/documents/driver/{id}/renew` with a Compliance session. Use the truck inspection ID, `vehicle` path and Fleet role for Tractor 103. Each success returns the document ID and new date. A wrong owner returns 403. An invalid or non-extending expiry returns 422. Dispatch must retry assignment after a renewal.

### Quote intake

Employee account: Operations Manager.

```sh
curl -s -b "$JAR" -X POST http://127.0.0.1:8000/api/loads -H 'Content-Type: application/json' -H "X-CSRF-Token: $TOKEN" -d '{"customer": "Cedar Bend Foods", "origin": "St. Louis, MO", "destination": "Tulsa, OK", "miles": 400, "weight_lb": 30000, "commodity": "Packaged dry goods", "pickup_on": "2030-06-25", "due_on": "2030-06-26"}'
```
Response 201:
```json
{
  "ref": "LD-0016",
  "status": "REQUESTED",
  "driver": null,
  "vehicle": null,
  "rate_usd": null
}
```

### Refused assignment

Employee account: Operations Manager.

```sh
curl -s -b "$JAR" -X POST http://127.0.0.1:8000/api/loads/16/assign -H 'Content-Type: application/json' -H "X-CSRF-Token: $TOKEN" -d '{"driver_id": 3, "vehicle_id": 3}'
```
Response 422:
```json
{
  "error": "Assignment blocked. 2 hard stops",
  "findings": [
    {
      "code": "R03",
      "severity": "BLOCK",
      "message": "Maya Ortiz: medical certificate expires 2030-06-05, before the load is due 2030-06-26"
    },
    {
      "code": "R07",
      "severity": "BLOCK",
      "message": "Tractor 103: annual inspection expires 2030-05-29, before the load is due 2030-06-26"
    }
  ]
}
```

### Eligible assignment

Employee account: Operations Manager.

```sh
curl -s -b "$JAR" -X POST http://127.0.0.1:8000/api/loads/16/assign -H 'Content-Type: application/json' -H "X-CSRF-Token: $TOKEN" -d '{"driver_id": 1, "vehicle_id": 1}'
```
Response 200:
```json
{
  "ref": "LD-0016",
  "status": "ASSIGNED",
  "driver": "Aaron Brooks",
  "vehicle": "Tractor 101",
  "rate_usd": 1100.0
}
```

### Role refused

Employee account: Billing.

```sh
curl -s -b "$JAR" -X POST http://127.0.0.1:8000/api/loads/16/dispatch -H 'Content-Type: application/json' -H "X-CSRF-Token: $TOKEN" -d '{}'
```
Response 403:
```json
{
  "error": "The Billing role cannot dispatch a load",
  "findings": []
}
```

## Customer proof and invoice

Use [a customer session](portals.md) to read the register and a reference. Before booking, quote requests have no tracking entry. The load status and proof come from the load record. The invoice fields come from a left join. A fresh account can refresh after another browser changes a shipment.

| Operation | Result |
|---|---|
| Anonymous register lookup | 401 |
| Account requesting another shipper’s known reference | 404, identical to an unknown shipment |
| Shipper visiting the audit endpoint | 403 |
| Employee login with customer credentials | 401 |
| Mutation with a role header or invalid CSRF token | 403 |
| Dispatcher marks delivered with proof | 200. Customer refresh exposes the proof reference. |
| Billing issues invoice | 200. Customer refresh includes invoice dates, number and amount. |

## Webhooks

Each event is written to an outbox in the same transaction as the change, then posted to the built-in
receiver at `/api/mock-receiver` with these headers. Only local addresses are accepted.

| Header | Meaning |
|---|---|
| X-Demo-Event | Event name |
| X-Demo-Delivery | Outbox id |
| X-Demo-Signature | `sha256=` HMAC of the body with a secret created at start-up |

A failed delivery stays pending and is marked failed after three attempts. No live system is connected.

One delivery as the receiver stored it:
```json
{
  "delivery": "1",
  "signature_verified": true,
  "event": "load.requested",
  "ref": "LD-0001"
}
```
