# Account and shipment API contract

[Overview](../README.md) · [REST examples](api.md) · [Test record](test-results.txt) · [Architecture](../gallery/D02-architecture.svg)

Run the server on loopback and use the account names and short-lived passwords in its terminal. A shipper and an employee should use separate browser profiles for a simultaneous handoff. All browser tabs in the same profile share a cookie.

## Session lifecycle

| Route | Check | Result |
|---|---|---|
| POST /api/login | JSON strings for username, password and portal. The portal is either customer or employee. | 200 with a fresh opaque cookie. Wrong portal or credentials return 401. After six failures in a rolling minute, another attempt for the same username returns 429 until the window clears. |
| GET /api/session | Valid, unexpired cookie | Username, account label or role, portal and a session-bound CSRF token |
| POST /api/logout | Session cookie and CSRF token | Session deleted on the server and cookie expired |
| GET /api/shipments | Customer account | Current customer’s confirmed shipments and subsequent states |
| GET /api/shipments/LD-0008 | Customer account with the same owner as the load | A single customer projection. Missing and foreign references both return 404. |

A customer ID supplied in a query cannot change the owner. The database uses the authenticated account’s ID. It excludes pricing requests and unbooked quotes. The register includes shipment reference, lane, status, pickup plan and due date. Assignment and dispatch are milestones. Delivery adds the proof reference and delivery date. Invoicing adds the number, amount, issue date and payment deadline. Delivery estimates come from the planned due date. These are recorded steps. A reference identifies proof of delivery. Tracking supplies no GPS feed, payment status or document scan.

## Reproduce a staff request

Start a fresh instance on port 8000 for the examples. In a Bash shell, provide the manager password shown in the server terminal. This example uses a temporary cookie jar and Python’s standard library to escape the input. Reauthenticate as billing in a separate jar for the role-refusal example.

~~~sh
umask 077
JAR=$(mktemp)
BASE=http://127.0.0.1:8000
read -rs -p 'Local manager password: ' PASS
printf '%s' "$PASS" | python -c 'import sys,json; print(json.dumps(dict(username="manager",password=sys.stdin.read(),portal="employee")))' |
  curl -fsS -c "$JAR" -H 'Content-Type: application/json' --data-binary @- "$BASE/api/login"
unset PASS
TOKEN=$(curl -fsS -b "$JAR" "$BASE/api/session" | python -c 'import json,sys; print(json.load(sys.stdin)["csrf"])')
curl -fsS -b "$JAR" "$BASE/api/dashboard"
~~~

After using the [load examples](api.md), end this session. For a customer query use a different browser profile or jar, the customer portal and the harbor account.

~~~sh
curl -fsS -b "$JAR" -H "X-CSRF-Token: $TOKEN" -H 'Content-Type: application/json' -d '{}' "$BASE/api/logout"
rm -f "$JAR"
unset TOKEN JAR
~~~

## Employee boundary

| Signed-in identity | Server decision |
|---|---|
| Dispatch | Quote intake, price, book, assign, dispatch and deliver. Each eligibility stop still applies. |
| Compliance | Renew driver documents and run the daily check. |
| Fleet | Renew truck documents. A driver update is refused. |
| Billing | Issue the invoice for a delivered shipment. A dispatch request returns 403. |
| Operations Manager | Coordinate the workflow, resolve exceptions and read audit events, notifications and integration evidence. Document renewals still require the named owner. |
| Customer | Read authorized shipments only. The customer projection excludes carrier rates, driver records, findings and audit data. |

Staff share the operational dashboard, resources and control views. The dashboard includes internal revenue information. Exception ownership limits resolution to the responsible role or manager. A 401 requires a new login. A 403 means the account or token cannot perform the action. A 422 records a validation failure or an eligibility finding. The employee identity and role are derived from the session, never from a role header. The rate limiter also bounds the number of tracked names. Outbound HMAC messages and the local mock receiver use separate authentication.

## Local controls

- Python generates seven passwords once per start. It derives each verifier with scrypt using a distinct 16-byte salt and parameters N=16384, r=8 and p=1. Raw startup passwords go to the operator’s terminal. They expire on restart.
- The server rotates the cookie on successful login, keeps a maximum of 128 sessions, enforces a 15-minute idle limit and a one-hour lifetime, and discards the session at logout. Cookie flags include HttpOnly and SameSite=Strict. Loopback uses HTTP. Sign out before handing over a shared browser.
- Every browser mutation after login requires JSON, the cookie and the session CSRF header. Host and browser Origin checks restrict the listener. The only receiver exception requires a valid HMAC. The website form builds a summary in the browser and never creates a customer record.

## Before any production use

Keep this exercise on one computer. The console operator can see every test password. A networked service needs managed identities, MFA, enrollment, recovery, account revocation and independently verified shipper ownership. Use HTTPS with Secure cookies, bounded request workers, a persistent session store and centralized rate limiting. Restrict financial reports by team and log security refusals. Protect credentials with a secret manager. Validate data retention, access reviews, backups, monitoring, incident response, capacity and accessibility before handling real records.


## Read a confirmed shipment

The shipper account is selected through the Customer Portal. Copying the reference of a stranger still returns 404. To reproduce the ownership check in the browser, sign in as harbor and open /api/shipments/LD-0008 on the same local origin. Sign out, then repeat with cedar.

~~~json
{"ref":"LD-0008","status":"DISPATCHED","pickup_on":"2030-06-07","due_on":"2030-06-11","delivered_on":null,"pod_ref":null,"number":null}
~~~

This excerpt shows just the fields needed for the initial check. The result changes to DELIVERED after dispatch records proof. Billing adds the invoice number and dates. The shipper must refresh to see the updated row.

The [runnable browser check](../tools/portal_checks.js) verifies both API propagation and the register in Chrome. The customer list accepts no owner selector. Refresh is a new server read. The separate employee and customer logins share a single server-side session mechanism.
