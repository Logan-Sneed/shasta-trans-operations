<?php
/**
 * Small wrapper around $wpdb: typed rows, errors as exceptions, serialised writes.
 *
 * Every SQL statement in the plugin writes table names as {name}; table() expands them.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB -- custom tables, prepared below.

/**
 * Database access.
 */
class Shasta_Freight_DB {

	/** Integer and decimal mysqli column types, cast so JSON carries numbers. */
	const INTEGER_TYPES = array( 1, 2, 3, 8, 9, 16 );
	const FLOAT_TYPES   = array( 4, 5, 246 );

	/** @var int Nesting depth of transaction(). */
	private static $depth = 0;

	/**
	 * Full table name.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'sf_' . $name;
	}

	/**
	 * Expand {table} markers and bind parameters (%s, %d, %f).
	 *
	 * @param string $sql  Statement.
	 * @param array  $args Parameters; null becomes SQL NULL.
	 * @return string
	 */
	private static function build( $sql, array $args ) {
		global $wpdb;
		$sql = preg_replace_callback(
			'/\{([a-z_]+)\}/',
			static function ( $match ) {
				return self::table( $match[1] );
			},
			$sql
		);
		if ( ! $args ) {
			return $sql;
		}
		$parts = preg_split( '/(%[sdf])/', $sql, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		foreach ( $parts as $part ) {
			if ( ! in_array( $part, array( '%s', '%d', '%f' ), true ) ) {
				$out .= $part;
				continue;
			}
			$value = array_shift( $args );
			$out  .= null === $value ? 'NULL' : $wpdb->remove_placeholder_escape( $wpdb->prepare( $part, $value ) );
		}
		return $out;
	}

	/**
	 * Run a statement and return the affected row count.
	 *
	 * @param string $sql  Statement.
	 * @param mixed  ...$args Parameters.
	 * @return int
	 * @throws RuntimeException When the database refuses it.
	 */
	public static function query( $sql, ...$args ) {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		$result   = $wpdb->query( self::build( $sql, $args ) );
		$wpdb->suppress_errors( $previous );
		if ( false === $result ) {
			throw new RuntimeException( 'Database error: ' . $wpdb->last_error );
		}
		return (int) $result;
	}

	/**
	 * All rows, with numeric columns cast to int or float.
	 *
	 * @param string $sql  Query.
	 * @param mixed  ...$args Parameters.
	 * @return array[]
	 */
	public static function rows( $sql, ...$args ) {
		global $wpdb;
		self::query( $sql, ...$args );
		$rows  = array_map( 'get_object_vars', (array) $wpdb->last_result );
		$types = (array) $wpdb->get_col_info( 'type' );
		$names = (array) $wpdb->get_col_info( 'name' );
		foreach ( $rows as &$row ) {
			foreach ( $names as $i => $name ) {
				if ( null === $row[ $name ] ) {
					continue;
				}
				if ( in_array( $types[ $i ], self::INTEGER_TYPES, true ) ) {
					$row[ $name ] = (int) $row[ $name ];
				} elseif ( in_array( $types[ $i ], self::FLOAT_TYPES, true ) ) {
					$row[ $name ] = (float) $row[ $name ];
				}
			}
		}
		return $rows;
	}

	/**
	 * First row or null.
	 *
	 * @param string $sql  Query.
	 * @param mixed  ...$args Parameters.
	 * @return array|null
	 */
	public static function row( $sql, ...$args ) {
		$rows = self::rows( $sql, ...$args );
		return $rows ? $rows[0] : null;
	}

	/**
	 * First column of the first row, or null.
	 *
	 * @param string $sql  Query.
	 * @param mixed  ...$args Parameters.
	 * @return mixed
	 */
	public static function value( $sql, ...$args ) {
		$row = self::row( $sql, ...$args );
		return $row ? reset( $row ) : null;
	}

	/**
	 * Id of the last inserted row.
	 *
	 * @return int
	 */
	public static function insert_id() {
		global $wpdb;
		return (int) $wpdb->insert_id;
	}

	/**
	 * All-or-nothing write. A named lock serialises writers, so two dispatchers
	 * cannot book one truck at the same time.
	 *
	 * @param callable $work Statements to run.
	 * @return mixed What $work returned.
	 * @throws Throwable Anything $work throws, after rolling back.
	 */
	public static function transaction( callable $work ) {
		if ( self::$depth > 0 ) {
			return $work();
		}
		$lock = substr( 'sf_' . md5( DB_NAME . self::table( 'loads' ) ), 0, 60 );
		if ( 1 !== (int) self::value( 'SELECT GET_LOCK(%s, 10)', $lock ) ) {
			throw new Shasta_Freight_Rejected( 'The system is busy. Try again.', 503 );
		}
		++self::$depth;
		try {
			self::query( 'START TRANSACTION' );
			try {
				$result = $work();
			} catch ( Throwable $error ) {
				self::query( 'ROLLBACK' );
				throw $error;
			}
			self::query( 'COMMIT' );
			return $result;
		} finally {
			--self::$depth;
			self::value( 'SELECT RELEASE_LOCK(%s)', $lock );
		}
	}
}
