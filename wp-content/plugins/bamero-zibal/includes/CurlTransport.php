<?php
/**
 * Bamero — real cURL transport for the Zibal REST v1 gateway.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

// This class exists precisely to BE the cURL transport behind the HttpTransport
// interface - raw curl is the point, not an accident. wp_remote_get()/post()
// would be a different architecture and would change how the payment request
// reaches Zibal, which is an AGENTS.md section 5 payment-integration change
// (and is what backlog item M-07 is about). Disabling AlternativeFunctions
// here therefore covers curl_* and json_encode() for this file only.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * HTTP transport that talks to Zibal over raw cURL.
 *
 * Implements HttpTransport so the gateway can be handed a fake in tests
 * while production still uses this class; see the file header above for why
 * curl_* is the deliberate choice here rather than wp_remote_post().
 */
final class CurlTransport implements HttpTransport {

	/**
	 * HTTP status of the most recent request.
	 *
	 * @var int 0 before any request has been sent.
	 */
	private int $last_http_code = 0;

	/**
	 * Build a transport with a fixed whole-request timeout.
	 *
	 * @param int $timeout_seconds Whole-request cURL timeout, in seconds.
	 */
	public function __construct( private readonly int $timeout_seconds = 30 ) {
	}

	/**
	 * Send a JSON POST request via cURL and decode the JSON response.
	 *
	 * @param string               $url  Absolute endpoint URL.
	 * @param array<string, mixed> $body Request payload, encoded as JSON.
	 *
	 * @return array<string, mixed> Decoded JSON response.
	 *
	 * @throws TransportException On connection failure, invalid JSON, or non-object JSON.
	 */
	public function post_json( string $url, array $body ): array {
		$payload = json_encode( $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE );

		$ch = curl_init( $url );
		if ( false === $ch ) {
			throw new TransportException( 'curl_init() failed' );
		}

		curl_setopt_array(
			$ch,
			array(
				CURLOPT_POST           => true,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => $this->timeout_seconds,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_HTTPHEADER     => array(
					'Content-Type: application/json',
					'Accept: application/json',
				),
				CURLOPT_POSTFIELDS     => $payload,
			)
		);

		$raw                  = curl_exec( $ch );
		$this->last_http_code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );

		if ( false === $raw ) {
			throw new TransportException(
				sprintf( 'cURL error (%d): %s', curl_errno( $ch ), curl_error( $ch ) )
			);
		}

		// No curl_close() here. It has been a no-op since PHP 8.0 - the handle
		// is released with $ch when this method returns or throws - and it is
		// deprecated as of PHP 8.5. AGENTS.md section 2 locks PHP 8.2+, so no
		// runtime this plugin supports needs the call, and the try/finally that
		// existed only to guarantee it went with it.

		try {
			$decoded = json_decode( (string) $raw, true, 512, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $e ) {
			throw new TransportException( 'Zibal response is not valid JSON', 0, $e );
		}

		if ( ! is_array( $decoded ) ) {
			throw new TransportException( 'Zibal response JSON did not decode to an object' );
		}

		/**
		 * Decoded payload, asserted to the shape post_json() promises.
		 *
		 * The is_array() guard above has proved it is an array; this states the
		 * key/value types json_decode() cannot express on its own.
		 *
		 * @var array<string, mixed> $decoded
		 */
		return $decoded;
	}

	/**
	 * HTTP status code of the most recent request (informational; outcome logic
	 * must rely on the JSON `result`/`status` fields per AGENTS.md §4).
	 */
	public function last_http_code(): int {
		return $this->last_http_code;
	}
}
