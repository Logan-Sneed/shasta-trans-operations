<?php
/**
 * Dashboard queries.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Named SQL reports.
 */
class Shasta_Freight_Reports {

	/** Name: SQL. Every %s is the as-of date. */
	const QUERIES = array(
		'loads_by_status'  => 'SELECT status, COUNT(*) AS loads, ROUND(COALESCE(SUM(rate_usd), 0), 2) AS value_usd
			FROM {loads} GROUP BY status ORDER BY loads DESC, status',
		'on_time'          => 'SELECT COUNT(*) AS delivered,
				CAST(SUM(delivered_on <= due_on) AS SIGNED) AS on_time,
				ROUND(100.0 * SUM(delivered_on <= due_on) / NULLIF(COUNT(*), 0), 1) AS on_time_pct
			FROM {loads} WHERE delivered_on IS NOT NULL',
		'customer_revenue' => "SELECT c.name AS customer, COUNT(*) AS loads, ROUND(SUM(l.rate_usd), 2) AS revenue_usd,
				CAST(SUM(l.miles) AS SIGNED) AS miles, ROUND(SUM(l.rate_usd) / SUM(l.miles), 2) AS rate_per_mile
			FROM {loads} l JOIN {customers} c ON c.id = l.customer_id
			WHERE l.status IN ('DELIVERED','INVOICED')
			GROUP BY c.id, c.name ORDER BY revenue_usd DESC",
		'driver_activity'  => "SELECT d.name AS driver, COUNT(l.id) AS loads,
				CAST(COALESCE(SUM(l.miles), 0) AS SIGNED) AS miles,
				CAST(COALESCE(SUM(l.delivered_on > l.due_on), 0) AS SIGNED) AS late
			FROM {drivers} d LEFT JOIN {loads} l ON l.driver_id = d.id AND l.status <> 'CANCELLED'
			GROUP BY d.id, d.name ORDER BY miles DESC, d.name",
		'documents_due'    => 'SELECT owner, doc_type, expires_on, DATEDIFF(expires_on, %s) AS days_left
			FROM (
				SELECT d.name AS owner, x.doc_type, x.expires_on
				FROM {driver_documents} x JOIN {drivers} d ON d.id = x.driver_id WHERE x.expires_on IS NOT NULL
				UNION ALL
				SELECT v.unit, x.doc_type, x.expires_on
				FROM {vehicle_documents} x JOIN {vehicles} v ON v.id = x.vehicle_id
			) docs
			WHERE DATEDIFF(expires_on, %s) <= 60
			ORDER BY expires_on, owner',
		'exception_aging'  => "SELECT e.rule_code, e.severity, e.owner_role, COUNT(*) AS open_items,
				MAX(DATEDIFF(%s, e.opened_on)) AS oldest_days, CAST(SUM(e.escalation_level > 0) AS SIGNED) AS escalated
			FROM {exceptions} e WHERE e.status = 'OPEN'
			GROUP BY e.rule_code, e.severity, e.owner_role ORDER BY escalated DESC, oldest_days DESC, e.rule_code",
		'receivables'      => 'SELECT i.number, c.name AS customer, i.amount_usd, i.due_on,
				GREATEST(0, DATEDIFF(%s, i.due_on)) AS days_overdue
			FROM {invoices} i JOIN {loads} l ON l.id = i.load_id JOIN {customers} c ON c.id = l.customer_id
			ORDER BY i.due_on',
	);

	/**
	 * Run every report.
	 *
	 * @param string $as_of Current date.
	 * @return array
	 */
	public static function dashboard( $as_of ) {
		$board = array();
		foreach ( self::QUERIES as $name => $sql ) {
			$board[ $name ] = Shasta_Freight_DB::rows( $sql, ...array_fill( 0, substr_count( $sql, '%s' ), $as_of ) );
		}
		return $board;
	}
}
