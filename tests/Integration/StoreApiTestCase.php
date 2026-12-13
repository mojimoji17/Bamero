<?php
/**
 * Shared HTTP harness for the Store API integration suite.
 *
 * @package Bamero\Tests\Integration
 */

declare(strict_types=1);

namespace Bamero\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Base class for every integration test.
 *
 * The suite talks to a real WordPress/WooCommerce instance over HTTP. It does
 * NOT boot WordPress in-process: doing so would load site/wp-config.php, whose
 * DB_PATH points at the staging database, and the mission forbids tests
 * touching real data. Instead the target is an isolated instance on :8901
 * backed by a VACUUM INTO snapshot of staging (Gate 5, docs/RELEASE-GATES.md).
 *
 * Overriding the target is done with BAMERO_INTEGRATION_BASE.
 */
abstract class StoreApiTestCase extends TestCase {

	/**
	 * Base URL of the isolated instance, no trailing slash.
	 */
	protected static string $base = '';

	/**
	 * Cart-Token identifying this test's own session.
	 */
	protected string $cart_token = '';

	/**
	 * Resolve the target instance and open this test's own cart session.
	 *
	 * Every test gets its own Cart-Token, so no test can see another test's
	 * cart and the suite is order-independent by construction.
	 */
	protected function setUp(): void {
		parent::setUp();

		$base       = getenv( 'BAMERO_INTEGRATION_BASE' );
		self::$base = rtrim(
			is_string( $base ) && '' !== $base ? $base : 'http://127.0.0.1:8901',
			'/'
		);

		$this->cart_token = $this->freshCartToken();
	}

	/**
	 * Open a brand new cart session and return its Cart-Token.
	 *
	 * Fails the test loudly when the instance is unreachable: a skipped test
	 * would let the suite stay green while proving nothing, which is exactly
	 * the false-green this repository's CI already guards against.
	 */
	protected function freshCartToken(): string {
		$cart = $this->request( '/index.php?rest_route=/wc/store/v1/cart' );

		$token = $cart['headers']['cart-token'] ?? '';
		if ( '' === $token ) {
			$this->fail(
				'No Cart-Token from ' . self::$base . '. Is the isolated instance running? '
				. 'Start it with: php -S 127.0.0.1:8901 -t site-integration site-integration/router.php'
			);
		}

		return $token;
	}

	/**
	 * Perform one HTTP request against the isolated instance.
	 *
	 * @param string               $path   Path under the instance root, query string included.
	 * @param string               $method HTTP verb.
	 * @param array<string,mixed>|null      $body  JSON body, or null to send none.
	 * @param array<string,string>          $extra Extra request headers, lower-cased keys.
	 * @return array{status:int, headers:array<string,string>, body:array<mixed>|string|null}
	 */
	protected function request(
		string $path,
		string $method = 'GET',
		?array $body = null,
		array $extra = array()
	): array {
		$url = self::$base . $path;
		if ( '' === $url ) {
			// curl refuses an empty URL; the only way to build one is an
			// empty base and an empty path, which means setUp() never ran.
			$this->fail( 'Refusing to send a request with an empty URL.' );
		}
		if ( '' === $method ) {
			$this->fail( 'Refusing to send a request with an empty HTTP method.' );
		}

		$ch = curl_init();

		$headers = array(
			'Accept: application/json',
			'Cart-Token: ' . $this->cart_token,
		);
		if ( null !== $body ) {
			// Without this the server reads a JSON body as form-encoded and
			// every field arrives empty (woocommerce_rest_cart_invalid_product
			// with id: ""), which looks like a broken cart rather than a
			// missing header.
			$headers[] = 'Content-Type: application/json';
		}

		curl_setopt_array(
			$ch,
			array(
				CURLOPT_URL            => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HEADER         => true,
				CURLOPT_TIMEOUT        => 30,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_CUSTOMREQUEST  => $method,
				CURLOPT_HTTPHEADER     => array_merge(
					$headers,
					array_values( $extra )
				),
			)
		);

		if ( null !== $body ) {
			$encoded = json_encode( $body, JSON_UNESCAPED_UNICODE );
			if ( false === $encoded ) {
				// json_encode returns false for INF/NAN and resource handles;
				// sending that to curl would emit an empty body and read as a
				// silently truncated request.
				$this->fail( 'Request body is not JSON-encodable: ' . json_last_error_msg() );
			}
			curl_setopt( $ch, CURLOPT_POSTFIELDS, $encoded );
		}

		$raw = curl_exec( $ch );
		if ( false === $raw ) {
			$error = curl_error( $ch );
			$this->fail( 'HTTP request to ' . $url . ' failed: ' . $error );
		}

		$status      = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
		$header_size = (int) curl_getinfo( $ch, CURLINFO_HEADER_SIZE );

		// curl_close() is a no-op since PHP 8.0 and deprecated in 8.5; the
		// handle is released when $ch goes out of scope.

		$header_blob = substr( (string) $raw, 0, $header_size );
		$payload     = substr( (string) $raw, $header_size );

		return array(
			'status'  => $status,
			'headers' => $this->parseHeaders( $header_blob ),
			'body'    => $this->decode( $payload ),
		);
	}

	/**
	 * Return a response body as an array, failing the test when it is not one.
	 *
	 * request() types body as array|string|null because a non-JSON reply is
	 * possible. Callers that need offsets want the narrowed type, and the only
	 * sound way to get it is to assert at the boundary rather than cast or
	 * ignore each access site.
	 *
	 * @param array{status:int, headers:array<string,string>, body:array<mixed>|string|null} $response Response to narrow.
	 * @return array<mixed>
	 */
	protected function json_body( array $response ): array {
		$body = $response['body'];
		if ( ! is_array( $body ) ) {
			$this->fail(
				'Expected a JSON object body, got ' . gettype( $body ) . ': '
				. ( is_string( $body ) ? $body : '' )
			);
		}

		return $body;
	}

	/**
	 * Parse a raw header block into a lower-cased name => value map.
	 *
	 * Only the last block is kept, because a 1xx/3xx block can precede it.
	 *
	 * @param string $blob Raw header text.
	 * @return array<string,string>
	 */
	private function parseHeaders( string $blob ): array {
		$blocks = preg_split( "/\r?\n\r?\n/", trim( $blob ) );
		$last   = is_array( $blocks ) ? (string) end( $blocks ) : $blob;

		$headers = array();
		$lines   = preg_split( "/\r?\n/", $last );
		foreach ( ( is_array( $lines ) ? $lines : array() ) as $line ) {
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				continue;
			}
			$name             = strtolower( trim( substr( $line, 0, $pos ) ) );
			$headers[ $name ] = trim( substr( $line, $pos + 1 ) );
		}

		return $headers;
	}

	/**
	 * Decode a JSON payload, falling back to the raw string.
	 *
	 * @param string $payload Response body.
	 * @return array<mixed>|string|null
	 */
	private function decode( string $payload ) {
		if ( '' === trim( $payload ) ) {
			return null;
		}

		$decoded = json_decode( $payload, true );

		return is_array( $decoded ) ? $decoded : $payload;
	}
}
