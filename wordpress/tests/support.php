<?php
/** Shared fixtures, assertions and a small HTTP client. */

const AS_OF = '2030-06-08';
const OPS   = array( 'Test Manager', 'Operations Manager' );

class Tests {
	/** @var array<string,callable> */
	public static $all = array();
}

function test( $name, callable $body ) {
	Tests::$all[ $name ] = $body;
}

/** Same fictional data before every test, and no leftover login counters. */
function fresh( $as_of = AS_OF ) {
	global $wpdb;
	wp_cache_flush();
	Shasta_Freight_Seed::reset( $as_of );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%sf\_login\_%'" );
	wp_cache_flush();
}

function check( $condition, $message = 'assertion failed' ) {
	if ( ! $condition ) {
		throw new Exception( $message );
	}
}

function same( $expected, $actual, $message = '' ) {
	if ( $expected !== $actual ) {
		throw new Exception( trim( "$message expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) ) );
	}
}

/** The refusal thrown by $work. */
function refused( callable $work ) {
	try {
		$work();
	} catch ( Shasta_Freight_Rejected $error ) {
		return $error;
	}
	throw new Exception( 'expected a refusal' );
}

function day( $offset ) {
	return Shasta_Freight_Service::add_days( AS_OF, $offset );
}

function quote_request( array $overrides = array() ) {
	return array_merge(
		array(
			'customer'    => 'Northgate Supply',
			'origin'      => 'St. Louis, MO',
			'destination' => 'Tulsa, OK',
			'miles'       => 400,
			'weight_lb'   => 30000,
			'commodity'   => 'Dry goods',
			'pickup_on'   => day( 20 ),
			'due_on'      => day( 21 ),
		),
		$overrides
	);
}

function db_value( $sql, ...$args ) {
	return Shasta_Freight_DB::value( $sql, ...$args );
}

function start_server( $root ) {
	$parts  = wp_parse_url( home_url() );
	$listen = $parts['host'] . ':' . ( $parts['port'] ?? 80 );
	$server = proc_open(
		array( PHP_BINARY, '-S', $listen, '-t', $root, __DIR__ . '/router.php' ),
		array( 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) ),
		$pipes,
		null,
		array_merge( getenv(), array( 'PHP_CLI_SERVER_WORKERS' => '4' ) )
	);
	for ( $i = 0; $i < 50; $i++ ) {
		usleep( 100000 );
		if ( @fsockopen( $parts['host'], $parts['port'] ?? 80 ) ) {
			return $server;
		}
	}
	throw new Exception( "Could not serve $listen. Is something else using it?" );
}

/** One browser: its own cookies and, after sign-in, its own REST nonce. */
class Browser {
	public $cookies = array();
	public $nonce   = '';
	public $headers = array();

	public static function demo( $name ) {
		$browser = new self();
		$portal  = in_array( $name, array( 'harbor', 'cedar' ), true ) ? 'customer' : 'employee';
		list( $status, $body ) = $browser->login( $name, $portal );
		same( 200, $status, "sign in $name: " . wp_json_encode( $body ) );
		return $browser;
	}

	public static function password( $name ) {
		return get_option( 'shasta_freight_demo_passwords' )[ "demo-$name" ];
	}

	public function login( $name, $portal, $password = null ) {
		$this->nonce = ''; // The sign-in page sends no nonce.
		$result = $this->post( '/login', array( 'username' => "demo-$name", 'password' => $password ?? self::password( $name ), 'portal' => $portal ) );
		if ( 200 === $result[0] ) {
			$page = $this->page( Shasta_Freight_Portals::url( 'customer' === $portal ? 'shipments' : 'operations' ) );
			check( (bool) preg_match( '/data-nonce="([a-f0-9]+)"/', $page[1], $found ), 'portal page carries a nonce' );
			$this->nonce = $found[1];
		}
		return $result;
	}

	public function get( $path ) {
		return $this->api( 'GET', $path );
	}

	public function post( $path, $body = array() ) {
		return $this->api( 'POST', $path, wp_json_encode( $body ) );
	}

	/** Returns array( status, decoded body, headers ). */
	public function api( $method, $path, $raw = null, array $headers = array() ) {
		$sent = array( 'Content-Type' => 'application/json' );
		if ( $this->nonce ) {
			$sent['X-WP-Nonce'] = $this->nonce;
		}
		if ( 'POST' === $method && '' === ( $raw ?? '' ) ) {
			$raw = '{}';
		}
		if ( '[]' === $raw ) {
			$raw = '{}';
		}
		$response = $this->request( $method, rest_url( 'shasta/v1' . $path ), $raw, array_merge( $sent, $this->headers, $headers ) );
		return array( $response[0], json_decode( $response[1], true ), $response[2] );
	}

	/** Returns array( status, body, headers ). Redirects are not followed. */
	public function page( $url ) {
		return $this->request( 'GET', $url, null, array() );
	}

	private function request( $method, $url, $raw, array $headers ) {
		$curl     = curl_init( $url );
		$received = array();
		if ( $this->cookies ) {
			$pairs = array();
			foreach ( $this->cookies as $key => $value ) {
				$pairs[] = "$key=$value";
			}
			$headers['Cookie'] = implode( '; ', $pairs );
		}
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_CUSTOMREQUEST  => $method,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 20,
				CURLOPT_PROXY          => '',
				CURLOPT_HTTPHEADER     => array_map(
					static function ( $key, $value ) {
						return "$key: $value";
					},
					array_keys( $headers ),
					$headers
				),
				CURLOPT_HEADERFUNCTION => function ( $curl, $line ) use ( &$received ) {
					$pair = explode( ':', $line, 2 );
					if ( 2 === count( $pair ) ) {
						$name  = strtolower( $pair[0] );
						$value = trim( $pair[1] );
						if ( 'set-cookie' === $name ) {
							list( $key, $cookie ) = explode( '=', explode( ';', $value )[0], 2 );
							if ( '+' === $cookie || ' ' === urldecode( $cookie ) ) {
								unset( $this->cookies[ $key ] );
							} else {
								$this->cookies[ $key ] = $cookie;
							}
							$received['set-cookie'][] = $value;
						} else {
							$received[ $name ] = $value;
						}
					}
					return strlen( $line );
				},
			)
		);
		if ( null !== $raw ) {
			curl_setopt( $curl, CURLOPT_POSTFIELDS, $raw );
		}
		$body = curl_exec( $curl );
		if ( false === $body ) {
			throw new Exception( curl_error( $curl ) );
		}
		return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), $body, $received );
	}
}
