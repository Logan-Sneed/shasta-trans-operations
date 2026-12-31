# Data model and reporting SQL

![Entity relationships](../gallery/D03-erd.svg)

Dispatch, compliance and billing depend on the same shipment. A relational design keeps them connected, so staff do not retype records between spreadsheets.

The schema has 13 tables on MySQL or MariaDB, under the WordPress table prefix ([schema](../wordpress/plugins/shasta-freight/includes/class-shasta-freight-schema.php)). Foreign keys, unique and check constraints protect the records. Triggers refuse updates and deletes on the audit table where the host allows them.

| Table | Business Pain Point | Design Solution |
|---|---|---|
| customers | Duplicate customer data and disconnected accounts | Centralize shipper records and link each account to its shipments. |
| drivers | Unclear driver availability and eligibility | Maintain active driver records for assignment decisions. |
| vehicles | Limited visibility into fleet availability | Track vehicle service status and assignment eligibility. |
| driver_documents | Expired certifications can create compliance risks | Centralize driver qualification and expiration records. |
| vehicle_documents | Missed inspections can block freight operations | Maintain equipment compliance records and expiration dates. |
| duty_days | Manual hours tracking can lead to overscheduling | Record daily on-duty hours for eligibility checks. |
| loads | Fragmented dispatch records across emails and spreadsheets | Maintain one shipment record from quote to invoice. |
| exceptions | Compliance risks lack clear accountability | Assign each exception an owner, due date and resolution status. |
| invoices | Duplicate billing and disconnected shipment records | Enforce one invoice per shipment. |
| audit_events | Limited traceability of operational decisions | Maintain a hash-chained record of workflow events. |
| notifications | Critical issues can be overlooked or repeated | Route actionable notifications to responsible roles. |
| webhook_outbox | Failed event delivery can disrupt integrations | Preserve outbound events for controlled retries. |
| webhook_inbox | Uncertain receipt of integration events | Record accepted inbound events. |

The query results below use synthetic records.

## Who can read an invoice?

Each customer account is a WordPress user tied to one customer record. Each load has zero or one invoice. The register uses a left join, so a shipment is visible before billing. A detail request combines the signed-in customer’s ID with the requested reference. Removing that ownership condition would expose another account.

See [the query](../wordpress/plugins/shasta-freight/includes/class-shasta-freight-rest-api.php) and [the propagation test](../wordpress/tests/test-api.php).

## Revenue and rate per mile by customer

Provides revenue and rate-per-mile insights by customer to support pricing and sales decisions.

```sql
SELECT c.name AS customer, COUNT(*) AS loads, ROUND(SUM(l.rate_usd), 2) AS revenue_usd,
	CAST(SUM(l.miles) AS SIGNED) AS miles, ROUND(SUM(l.rate_usd) / SUM(l.miles), 2) AS rate_per_mile
FROM {loads} l JOIN {customers} c ON c.id = l.customer_id
WHERE l.status IN ('DELIVERED','INVOICED')
GROUP BY c.id, c.name ORDER BY revenue_usd DESC
```

| customer | loads | revenue_usd | miles | rate_per_mile |
|---|---|---|---|---|
| Cedar Bend Foods | 3 | 8350 | 3100 | 2.69 |
| Harbor Lane Furnishings | 2 | 7150 | 2920 | 2.45 |
| Linden Paper Co. | 2 | 5550 | 2550 | 2.18 |

## Loads, miles and late deliveries by driver

Summarizes assigned workloads, shipment mileage and late deliveries to support driver performance and resource planning.

```sql
SELECT d.name AS driver, COUNT(l.id) AS loads,
	CAST(COALESCE(SUM(l.miles), 0) AS SIGNED) AS miles,
	CAST(COALESCE(SUM(l.delivered_on > l.due_on), 0) AS SIGNED) AS late
FROM {drivers} d LEFT JOIN {loads} l ON l.driver_id = d.id AND l.status <> 'CANCELLED'
GROUP BY d.id, d.name ORDER BY miles DESC, d.name
```

| driver | loads | miles | late |
|---|---|---|---|
| Aaron Brooks | 4 | 5380 | 0 |
| Tessa Lin | 3 | 2950 | 0 |
| Evan Foster | 2 | 2550 | 1 |
| Jordan Cole | 0 | 0 | 0 |
| Maya Ortiz | 0 | 0 | 0 |

## Documents expired or due within 60 days

Identifies expired and upcoming documentation requirements so compliance and fleet teams can prioritize renewals.

```sql
SELECT owner, doc_type, expires_on, DATEDIFF(expires_on, %s) AS days_left
FROM (
	SELECT d.name AS owner, x.doc_type, x.expires_on
	FROM {driver_documents} x JOIN {drivers} d ON d.id = x.driver_id WHERE x.expires_on IS NOT NULL
	UNION ALL
	SELECT v.unit, x.doc_type, x.expires_on
	FROM {vehicle_documents} x JOIN {vehicles} v ON v.id = x.vehicle_id
) docs
WHERE DATEDIFF(expires_on, %s) <= 60
ORDER BY expires_on, owner
```

| owner | doc_type | expires_on | days_left |
|---|---|---|---|
| Tractor 103 | ANNUAL_INSPECTION | 2030-05-29 | -10 |
| Maya Ortiz | MEDICAL_CERT | 2030-06-05 | -3 |
| Tessa Lin | MEDICAL_CERT | 2030-06-20 | 12 |
| Tractor 102 | ANNUAL_INSPECTION | 2030-06-29 | 21 |

## Open exceptions by rule and owner

Highlights unresolved and escalated exceptions by owner, supporting risk management and prioritization.

```sql
SELECT e.rule_code, e.severity, e.owner_role, COUNT(*) AS open_items,
	MAX(DATEDIFF(%s, e.opened_on)) AS oldest_days, CAST(SUM(e.escalation_level > 0) AS SIGNED) AS escalated
FROM {exceptions} e WHERE e.status = 'OPEN'
GROUP BY e.rule_code, e.severity, e.owner_role ORDER BY escalated DESC, oldest_days DESC, e.rule_code
```

| rule_code | severity | owner_role | open_items | oldest_days | escalated |
|---|---|---|---|---|---|
| W03 | WARN | Operations Manager | 1 | 35 | 1 |
| W01 | WARN | Compliance | 5 | 12 | 1 |
| W02 | WARN | Operations Manager | 1 | 12 | 1 |
| R03 | BLOCK | Compliance | 1 | 3 | 1 |
| R07 | BLOCK | Fleet | 1 | 3 | 1 |
| R10 | BLOCK | Dispatch | 1 | 0 | 0 |
| R12 | BLOCK | Dispatch | 1 | 0 | 0 |
| R13 | BLOCK | Dispatch | 1 | 0 | 0 |
