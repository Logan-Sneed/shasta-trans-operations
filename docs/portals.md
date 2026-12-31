# Role-Based Access Control and Portal Authentication

[Overview](../README.md) · [REST examples](api.md) · [Test record](test-results.txt) · [Architecture](../gallery/D02-architecture.svg)

I defined role-based access requirements to protect customer data and separate employee responsibilities.

The portals use WordPress sign-in and the REST API under `/wp-json/shasta/v1`. Browser tabs in one profile share a session. Use separate profiles to watch an employee and a customer at once.

<a name="session-lifecycle"></a>
## Authentication and Session Management

| Route | Check | Result |
|---|---|---|
| POST /login | JSON strings for username, password and portal. The portal is either customer or employee. | 200 with WordPress sign-in cookies. Wrong portal or credentials return 401. After six attempts in a rolling minute for one account and address, the next returns 429. |
| GET /session | Signed-in cookie and REST nonce | Username, role or customer name, and portal |
| POST /logout | Cookie and nonce | The session ends on the server |
| GET /shipments | Customer account | The customer’s own booked shipments and later states |
| GET /shipments/LD-0008 | Customer account that owns the load | One customer view of the load. Missing and foreign references both return 404. |

The nonce is printed on the portal page and sent in the `X-WP-Nonce` header. Without it WordPress treats a request as signed out.

**Customer ownership:** A customer ID supplied in a query cannot change the owner. The database uses the authenticated account’s ID. It excludes pricing requests and unbooked quotes.

**Tracking milestones:** The register includes shipment reference, lane, status, pickup plan and due date. Assignment and dispatch are milestones. Delivery adds the proof reference and delivery date. Invoicing adds the number, amount, issue date and payment deadline.

**Tracking scope:** Delivery estimates come from the planned due date. These are recorded steps. A reference identifies proof of delivery. Tracking supplies no GPS feed, payment status or document scan.

<a name="employee-boundary"></a>
## Role-Based Access Control (RBAC)

| Signed-in identity | Server decision |
|---|---|
| Dispatch | Quote intake, price, book, assign, dispatch and deliver. Each eligibility stop still applies. |
| Compliance | Renew driver documents and run the daily check. |
| Fleet | Renew truck documents. A driver update is refused. |
| Billing | Issue the invoice for a delivered shipment. A dispatch request returns 403. |
| Operations Manager | Coordinate the workflow, resolve exceptions and read audit events, notifications and integration evidence. Document renewals still require the named role. |
| Customer | Read authorized shipments only. The customer projection excludes carrier rates, driver records, findings and audit data. |

Staff share the operational dashboard, resources and control views. The dashboard includes internal revenue information. Exception ownership limits resolution to the responsible role or manager. A 401 requires a new login. A 403 means the account or token cannot perform the action. A 422 records a validation failure or an eligibility finding. The employee identity and role are derived from the session, never from a role header. The built-in receiver accepts only a body signed with the site’s webhook secret.

<a name="controls"></a>
## Application Security Controls

- WordPress stores password hashes. The sample passwords are generated at activation and shown on the sign-in pages unless you turn that off.
- Sample accounts have only the `read` capability. They cannot open the admin, change their profile or password, use application passwords, XML-RPC or other WordPress REST routes.
- Signing in replaces the browser’s earlier session, sign-out ends it, and it lasts one hour.
- Every write needs the nonce and a JSON body under 16 KB. A request from a foreign Origin is refused.
- The website quote form builds a summary in the browser and never creates a record.

<a name="production-requirements"></a>
## Account Security and Deployment Requirements

Before enabling access to real customer records, configure:

- Named accounts with multi-factor sign-in, enrollment, recovery and revocation
- Verified shipper ownership and restricted financial reports
- HTTPS, security-refusal logging, backups, monitoring and incident response
- Capacity planning and an accessibility review

<a name="read-a-confirmed-shipment"></a>
## Customer Data Isolation Verification

The shipper account is selected through the Customer Portal. Copying the reference of a stranger still returns 404. To reproduce the ownership check in the browser, sign in as harbor and read LD-0008 in the register. Sign out, then sign in as cedar: the load is not listed and its address in the API returns 404.

~~~json
{"ref":"LD-0008","status":"DISPATCHED","pickup_on":"2030-06-07","due_on":"2030-06-11","delivered_on":null,"pod_ref":null,"number":null}
~~~

This excerpt shows just the fields needed for the initial check. The result changes to DELIVERED after dispatch records proof. Billing adds the invoice number and dates. The shipper must refresh to see the updated row.

The [runnable browser check](../tools/portal_checks.js) verifies both API propagation and the register in a browser. The customer list accepts no owner selector. Refresh is a new server read.
