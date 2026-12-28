-- name: loads_by_status
SELECT status, COUNT(*) AS loads, ROUND(COALESCE(SUM(rate_usd), 0), 2) AS value_usd
FROM loads GROUP BY status ORDER BY loads DESC, status;

-- name: on_time
SELECT COUNT(*) AS delivered,
       SUM(delivered_on <= due_on) AS on_time,
       ROUND(100.0 * SUM(delivered_on <= due_on) / NULLIF(COUNT(*), 0), 1) AS on_time_pct
FROM loads WHERE delivered_on IS NOT NULL;

-- name: customer_revenue
SELECT c.name AS customer, COUNT(*) AS loads, ROUND(SUM(l.rate_usd), 2) AS revenue_usd, SUM(l.miles) AS miles,
       ROUND(SUM(l.rate_usd) / SUM(l.miles), 2) AS rate_per_mile
FROM loads l JOIN customers c ON c.id = l.customer_id
WHERE l.status IN ('DELIVERED','INVOICED')
GROUP BY c.id ORDER BY revenue_usd DESC;

-- name: driver_activity
SELECT d.name AS driver,
       COUNT(l.id) AS loads,
       COALESCE(SUM(l.miles), 0) AS miles,
       COALESCE(SUM(l.delivered_on > l.due_on), 0) AS late
FROM drivers d LEFT JOIN loads l ON l.driver_id = d.id AND l.status <> 'CANCELLED'
GROUP BY d.id ORDER BY miles DESC, d.name;

-- name: documents_due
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
ORDER BY expires_on, owner;

-- name: exception_aging
SELECT e.rule_code, e.severity, e.owner_role, COUNT(*) AS open_items,
       CAST(MAX(julianday(:as_of) - julianday(e.opened_on)) AS INTEGER) AS oldest_days,
       SUM(e.escalation_level > 0) AS escalated
FROM exceptions e WHERE e.status = 'OPEN'
GROUP BY e.rule_code, e.severity, e.owner_role ORDER BY escalated DESC, oldest_days DESC, e.rule_code;

-- name: receivables
SELECT i.number, c.name AS customer, i.amount_usd, i.due_on,
       MAX(0, CAST(julianday(:as_of) - julianday(i.due_on) AS INTEGER)) AS days_overdue
FROM invoices i JOIN loads l ON l.id = i.load_id JOIN customers c ON c.id = l.customer_id
ORDER BY i.due_on;
