<?php
/**
 * Bamero — real cURL transport for the Zibal REST v1 gateway.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

final class CurlTransport implements HttpTransport {

        private int $last_http_code = 0;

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

                try {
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
                } finally {
                        curl_close( $ch );
                }

                try {
                        $decoded = json_decode( (string) $raw, true, 512, JSON_THROW_ON_ERROR );
                } catch ( \JsonException $e ) {
                        throw new TransportException( 'Zibal response is not valid JSON', 0, $e );
                }

                if ( ! is_array( $decoded ) ) {
                        throw new TransportException( 'Zibal response JSON did not decode to an object' );
                }

                /** @var array<string, mixed> $decoded */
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
