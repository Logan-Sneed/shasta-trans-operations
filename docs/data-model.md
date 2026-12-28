# Data model and reporting SQL

![Entity relationships](../gallery/D03-erd.svg)

SQLite, 12 tables ([schema](../sql/schema.sql)). Foreign keys, unique and check constraints hold the
basics; triggers refuse updates and deletes on the audit table. Results below come from the seeded records.

### Who can read an invoice?

The customer account resolves to an existing customer key at startup. Account secrets and sessions are in process memory, separate from the 12 business tables. Dispatch updates one load. Each load can have zero or one invoice. The register uses a left join so shipments remain visible before billing. For a detail request, the application combines the session customer ID with the requested reference. Removing the ownership predicate would expose another account.

See [the parameterized query](../app/access.py) and [the live propagation test](../tests/test_api.py).

## Revenue and rate per mile by customer
```sql
SELECT c.name AS customer, COUNT(*) AS loads, ROUND(SUM(l.rate_usd), 2) AS revenue_usd, SUM(l.miles) AS miles,
       ROUND(SUM(l.rate_usd) / SUM(l.miles), 2) AS rate_per_mile
FROM loads l JOIN customers c ON c.id = l.customer_id
WHERE l.status IN ('DELIVERED','INVOICED')
GROUP BY c.id ORDER BY revenue_usd DESC
```

| customer | loads | revenue_usd | miles | rate_per_mile |
|---|---|---|---|---|
| Cedar Bend Foods | 3 | 8350.0 | 3100 | 2.69 |
| Harbor Lane Furnishings | 2 | 7150.0 | 2920 | 2.45 |
| Linden Paper Co. | 2 | 5550.0 | 2550 | 2.18 |

## Loads, miles and late deliveries by driver
```sql
SELECT d.name AS driver,
       COUNT(l.id) AS loads,
       COALESCE(SUM(l.miles), 0) AS miles,
       COALESCE(SUM(l.delivered_on > l.due_on), 0) AS late
FROM drivers d LEFT JOIN loads l ON l.driver_id = d.id AND l.status <> 'CANCELLED'
GROUP BY d.id ORDER BY miles DESC, d.name
```

| driver | loads | miles | late |
|---|---|---|---|
| Aaron Brooks | 5 | 5780 | 0 |
| Tessa Lin | 3 | 2950 | 0 |
| Evan Foster | 2 | 2550 | 1 |
| Jordan Cole | 0 | 0 | 0 |
| Maya Ortiz | 0 | 0 | 0 |

## Documents expired or due within 60 days
```sql
SELECT owner, doc_type, expires_on,
       CAST(julianday(expires_on) - julianday(:as_of) AS INTEGER) AS days_left
FROM (
  SELECT d.name AS owner, x.doc_type, x.expires_on
  FROM driver_documents x JOIN drivers d ON d.id = x.driver_id WHERE x.expires_on IS NOT NULL
  UNION ALL
  SELECT v.unit, x.doc_type, x.expires_on
  FROM vehicle_documents x JOIN vehicles v ON v.id = x.vehicle_id
)
WHERE julianday(expires_on) - julianday(:as_of) <= 60
ORDER BY expires_on, owner
```

| owner | doc_type | expires_on | days_left |
|---|---|---|---|
| Tractor 103 | ANNUAL_INSPECTION | 2030-05-29 | -10 |
| Maya Ortiz | MEDICAL_CERT | 2030-06-05 | -3 |
| Tessa Lin | MEDICAL_CERT | 2030-06-20 | 12 |
| Tractor 102 | ANNUAL_INSPECTION | 2030-06-29 | 21 |

## Open exceptions by rule and owner
```sql
SELECT e.rule_code, e.severity, e.owner_role, COUNT(*) AS open_items,
       CAST(MAX(julianday(:as_of) - julianday(e.opened_on)) AS INTEGER) AS oldest_days,
       SUM(e.escalation_level > 0) AS escalated
FROM exceptions e WHERE e.status = 'OPEN'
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
