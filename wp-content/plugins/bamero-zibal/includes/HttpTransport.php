<?php
/**
 * Bamero — Zibal payment integration (custom REST v1, per AGENTS.md §2 architecture lock).
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

/**
 * JSON POST transport abstraction.
 *
 * Isolating the transport behind this interface allows the request/verify/inquiry
 * decision logic (the security-critical part) to be unit-tested without any
 * network access, while production always uses the real cURL transport.
 */
interface HttpTransport {

        /**
         * Send a JSON POST request and decode the JSON response body.
         *
         * @param string               $url  Absolute endpoint URL.
         * @param array<string, mixed> $body Request payload, encoded as JSON.
         *
         * @return array<string, mixed> Decoded JSON response.
         *
         * @throws TransportException When the request fails or the body is not a valid JSON object.
         */
        public function post_json( string $url, array $body ): array;
}
