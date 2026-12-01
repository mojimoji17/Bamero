<?php
/**
 * Shared HttpTransport test double.
 *
 * Strict by design: a request for a URL with no queued response throws instead
 * of returning an empty array, so a test can never pass because a transport
 * silently answered nothing.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

use Bamero\Zibal\HttpTransport;
use Bamero\Zibal\TransportException;

final class FakeTransport implements HttpTransport {

	/** @var list<array{url: string, body: array<string, mixed>}> */
	public array $calls = array();

	/** @var array<string, array<string, mixed>> */
	private array $responses;

	/**
	 * @param array<string, array<string, mixed>> $responses URL => response map.
	 */
	public function __construct( array $responses = array() ) {
		$this->responses = $responses;
	}

	/**
	 * @param string               $url      Endpoint URL.
	 * @param array<string, mixed> $response Response to return for that URL.
	 */
	public function queue( string $url, array $response ): void {
		$this->responses[ $url ] = $response;
	}

	public function post_json( string $url, array $body ): array {
		$this->calls[] = array(
			'url'  => $url,
			'body' => $body,
		);

		if ( ! isset( $this->responses[ $url ] ) ) {
			throw new TransportException( 'No queued response for ' . $url );
		}

		return $this->responses[ $url ];
	}
}
