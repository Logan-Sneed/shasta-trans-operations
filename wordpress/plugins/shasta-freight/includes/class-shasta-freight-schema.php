<?php
/**
 * Tables. Constraints live in the database as well as in the code.
 *
 * CHECK constraints need MySQL 8.0.16+ or MariaDB 10.2+; older servers parse and ignore them.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and drops the plugin's tables.
 */
class Shasta_Freight_Schema {

	/** Creation order; dropped in reverse. */
	const TABLES = array( 'customers', 'drivers', 'vehicles', 'driver_documents', 'vehicle_documents', 'duty_days', 'loads', 'exceptions', 'invoices', 'audit_events', 'notifications', 'webhook_outbox', 'webhook_inbox' );

	/**
	 * Column and constraint definitions by table.
	 *
	 * @return string[]
	 */
	private static function definitions() {
		$fk = static function ( $column, $table ) {
			return "FOREIGN KEY ($column) REFERENCES {{$table}} (id)";
		};
		return array(
			'customers'         => 'id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE',
			'drivers'           => 'id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE,
				active TINYINT NOT NULL DEFAULT 1 CHECK (active IN (0,1))',
			'vehicles'          => 'id INT AUTO_INCREMENT PRIMARY KEY, unit VARCHAR(40) NOT NULL UNIQUE,
				in_service TINYINT NOT NULL DEFAULT 1 CHECK (in_service IN (0,1))',
			'driver_documents'  => "id INT AUTO_INCREMENT PRIMARY KEY, driver_id INT NOT NULL,
				doc_type VARCHAR(30) NOT NULL CHECK (doc_type IN ('LICENSE','MEDICAL_CERT','MVR_REVIEW','PRE_EMPLOYMENT_TEST')),
				issued_on DATE NOT NULL, expires_on DATE NULL, UNIQUE (driver_id, doc_type), " . $fk( 'driver_id', 'drivers' ),
			'vehicle_documents' => "id INT AUTO_INCREMENT PRIMARY KEY, vehicle_id INT NOT NULL,
				doc_type VARCHAR(30) NOT NULL CHECK (doc_type IN ('ANNUAL_INSPECTION','REGISTRATION','INSURANCE')),
				issued_on DATE NOT NULL, expires_on DATE NOT NULL, UNIQUE (vehicle_id, doc_type), " . $fk( 'vehicle_id', 'vehicles' ),
			'duty_days'         => 'driver_id INT NOT NULL, day DATE NOT NULL,
				on_duty_hours DOUBLE NOT NULL CHECK (on_duty_hours BETWEEN 0 AND 24), PRIMARY KEY (driver_id, day), ' . $fk( 'driver_id', 'drivers' ),
			'loads'             => "id INT AUTO_INCREMENT PRIMARY KEY, ref VARCHAR(16) NOT NULL UNIQUE, customer_id INT NOT NULL,
				origin VARCHAR(120) NOT NULL, destination VARCHAR(120) NOT NULL,
				miles INT NOT NULL CHECK (miles > 0), weight_lb INT NOT NULL CHECK (weight_lb > 0),
				commodity VARCHAR(120) NOT NULL, pickup_on DATE NOT NULL, due_on DATE NOT NULL,
				rate_usd DECIMAL(10,2) NULL CHECK (rate_usd IS NULL OR rate_usd > 0),
				status VARCHAR(12) NOT NULL CHECK (status IN ('REQUESTED','QUOTED','BOOKED','ASSIGNED','DISPATCHED','DELIVERED','INVOICED','CANCELLED')),
				driver_id INT NULL, vehicle_id INT NULL, delivered_on DATE NULL, pod_ref VARCHAR(40) NULL,
				CHECK (due_on >= pickup_on), KEY (status), " . $fk( 'customer_id', 'customers' ) . ', ' . $fk( 'driver_id', 'drivers' ) . ', ' . $fk( 'vehicle_id', 'vehicles' ),
			'exceptions'        => "id INT AUTO_INCREMENT PRIMARY KEY, load_id INT NULL, rule_code VARCHAR(4) NOT NULL,
				severity VARCHAR(5) NOT NULL CHECK (severity IN ('BLOCK','WARN')), message VARCHAR(255) NOT NULL,
				owner_role VARCHAR(30) NOT NULL, opened_on DATE NOT NULL, due_on DATE NOT NULL,
				escalation_level INT NOT NULL DEFAULT 0,
				status VARCHAR(10) NOT NULL DEFAULT 'OPEN' CHECK (status IN ('OPEN','RESOLVED','ACCEPTED')),
				resolution VARCHAR(300) NULL, closed_by VARCHAR(60) NULL, closed_on DATE NULL, " . $fk( 'load_id', 'loads' ),
			'invoices'          => 'id INT AUTO_INCREMENT PRIMARY KEY, load_id INT NOT NULL UNIQUE, number VARCHAR(20) NOT NULL UNIQUE,
				amount_usd DECIMAL(10,2) NOT NULL, issued_on DATE NOT NULL, due_on DATE NOT NULL, ' . $fk( 'load_id', 'loads' ),
			'audit_events'      => 'id INT AUTO_INCREMENT PRIMARY KEY, at VARCHAR(19) NOT NULL, actor VARCHAR(60) NOT NULL,
				role VARCHAR(30) NOT NULL, action VARCHAR(40) NOT NULL, load_id INT NULL, detail TEXT NOT NULL,
				prev_hash CHAR(64) NOT NULL, hash CHAR(64) NOT NULL UNIQUE, ' . $fk( 'load_id', 'loads' ),
			'notifications'     => 'id INT AUTO_INCREMENT PRIMARY KEY, at VARCHAR(19) NOT NULL, role VARCHAR(30) NOT NULL,
				load_id INT NULL, message VARCHAR(255) NOT NULL, dedupe_key VARCHAR(190) NULL UNIQUE',
			// Outbox: written in the same transaction as the change, delivered afterwards.
			'webhook_outbox'    => "id INT AUTO_INCREMENT PRIMARY KEY, event VARCHAR(40) NOT NULL, payload TEXT NOT NULL,
				status VARCHAR(10) NOT NULL DEFAULT 'PENDING' CHECK (status IN ('PENDING','DELIVERED','FAILED')),
				attempts INT NOT NULL DEFAULT 0, last_error VARCHAR(200) NULL",
			'webhook_inbox'     => 'id INT AUTO_INCREMENT PRIMARY KEY, delivery VARCHAR(20) NOT NULL, payload TEXT NOT NULL',
		);
	}

	/**
	 * Create every table and the append-only triggers.
	 */
	public static function create() {
		global $wpdb;
		$charset     = $wpdb->get_charset_collate();
		$definitions = self::definitions();
		foreach ( self::TABLES as $table ) {
			Shasta_Freight_DB::query( 'CREATE TABLE IF NOT EXISTS {' . $table . '} (' . $definitions[ $table ] . ") ENGINE=InnoDB $charset" );
		}
		self::create_triggers();
	}

	/**
	 * Refuse UPDATE and DELETE on the audit trail. Some shared hosts do not grant the
	 * TRIGGER privilege; the hash chain still detects edits there, and the option records it.
	 */
	private static function create_triggers() {
		$installed = true;
		foreach ( array( 'update', 'delete' ) as $event ) {
			$name = Shasta_Freight_DB::table( 'audit_no_' . $event );
			try {
				Shasta_Freight_DB::query( "DROP TRIGGER IF EXISTS $name" );
				Shasta_Freight_DB::query( "CREATE TRIGGER $name BEFORE " . strtoupper( $event ) . " ON {audit_events} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit trail is append-only'" );
			} catch ( RuntimeException $error ) {
				$installed = false;
			}
		}
		update_option( 'shasta_freight_triggers', $installed ? 'yes' : 'no', false );
	}

	/**
	 * Drop every table. Used by demo reset and uninstall.
	 */
	public static function drop() {
		foreach ( array_reverse( self::TABLES ) as $table ) {
			Shasta_Freight_DB::query( 'DROP TABLE IF EXISTS {' . $table . '}' );
		}
	}
}
