<?php
/**
 * A request the business rules refuse.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Carries the HTTP status and any rule findings back to the caller.
 */
class Shasta_Freight_Rejected extends Exception {

	/** @var int HTTP status to return. */
	public $status;

	/** @var array Findings, each with code, severity and message. */
	public $findings;

	/**
	 * @param string $message  Reason shown to the user.
	 * @param int    $status   HTTP status.
	 * @param array  $findings Rule findings.
	 */
	public function __construct( $message, $status = 422, array $findings = array() ) {
		parent::__construct( $message );
		$this->status   = $status;
		$this->findings = $findings;
	}
}
