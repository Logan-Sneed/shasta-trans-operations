<?php
/**
 * Outbound webhooks from the outbox, signed with HMAC-SHA256.
 *
 * By default events go to the built-in receiver, so the demonstration has no live
 * integration. A developer can point the "shasta_freight_webhook_url" filter at an
 * HTTPS endpoint.
 *
 * @package ShastaFreight
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signing, delivery and the built-in receiver.
 */
class Shasta_Freight_Webhooks {

	const MAX_ATTEMPTS = 3;

	/**
	 * Shared secret, created on first use.
	 *
	 * @return string
	 */
	public static function secret() {
		$secret = get_option( 'shasta_freight_webhook_secret' );
		if ( ! $secret ) {
			$secret = bin2hex( random_bytes( 16 ) );
			update_option( 'shasta_freight_webhook_secret', $secret, false );
		}
		return $secret;
	}

	/**
	 * Signature header value.
	 *
	 * @param string $secret Shared secret.
	 * @param string $body   Exact bytes sent.
	 * @return string
	 */
	public static function sign( $secret, $body ) {
		return 'sha256=' . hash_hmac( 'sha256', $body, $secret );
	}

	/**
	 * Built-in receiver: verify, then keep.
	 *
	 * @param string $body      Raw payload.
	 * @param string $signature Header value.
	 * @param string $delivery  Delivery id.
	 * @return bool Whether the signature matched.
	 */
	public static function receive( $body, $signature, $delivery ) {
		if ( ! hash_equals( self::sign( self::secret(), $body ), (string) $signature ) ) {
			return false;
		}
		Shasta_Freight_DB::query( 'INSERT INTO {webhook_inbox} (delivery, payload) VALUES (%s,%s)', $delivery, $body );
		return true;
	}

	/**
	 * Send one event to the configured target.
	 *
	 * @param string $body    Payload.
	 * @param array  $headers Headers.
	 * @throws RuntimeException When delivery fails.
	 */
	private static function send( $body, array $headers ) {
		$url = (string) apply_filters( 'shasta_freight_webhook_url', '' );
		if ( '' === $url ) {
			if ( ! self::receive( $body, $headers['X-Demo-Signature'], $headers['X-Demo-Delivery'] ) ) {
				throw new RuntimeException( 'Bad signature' );
			}
			return;
		}
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			throw new RuntimeException( 'Webhook target must use https' );
		}
		$response = wp_safe_remote_post(
			$url,
			array(
				'body'        => $body,
				'headers'     => $headers,
				'timeout'     => 5,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $response ) ) {
			throw new RuntimeException( $response->get_error_message() );
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			throw new RuntimeException( "Receiver returned $code" );
		}
	}

	/**
	 * Send pending outbox rows in order. A failure stays PENDING until MAX_ATTEMPTS.
	 *
	 * @param callable|null $send Transport, replaceable in tests.
	 * @return int Rows delivered.
	 */
	public static function deliver( $send = null ) {
		return Shasta_Freight_DB::transaction(
			static function () use ( $send ) {
				$sent = 0;
				foreach ( Shasta_Freight_DB::rows( "SELECT * FROM {webhook_outbox} WHERE status='PENDING' ORDER BY id" ) as $row ) {
					$headers = array(
						'Content-Type'     => 'application/json',
						'X-Demo-Event'     => $row['event'],
						'X-Demo-Delivery'  => (string) $row['id'],
						'X-Demo-Signature' => self::sign( self::secret(), $row['payload'] ),
					);
					try {
						if ( $send ) {
							$send( $row['payload'], $headers );
						} else {
							self::send( $row['payload'], $headers );
						}
					} catch ( Exception $error ) {
						$attempts = $row['attempts'] + 1;
						Shasta_Freight_DB::query( 'UPDATE {webhook_outbox} SET attempts=%d, last_error=%s, status=%s WHERE id=%d', $attempts, mb_substr( $error->getMessage(), 0, 200 ), $attempts >= self::MAX_ATTEMPTS ? 'FAILED' : 'PENDING', $row['id'] );
						continue;
					}
					++$sent;
					Shasta_Freight_DB::query( "UPDATE {webhook_outbox} SET attempts=attempts+1, status='DELIVERED', last_error=NULL WHERE id=%d", $row['id'] );
				}
				return $sent;
			}
		);
	}
}
