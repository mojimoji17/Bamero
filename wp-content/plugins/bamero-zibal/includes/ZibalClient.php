<?php
/**
 * Bamero — Zibal REST v1 client with deterministic, unit-tested outcome decoders.
 *
 * Security contract (AGENTS.md §4, SECURITY.md):
 *  - The verify outcome is decided ONLY by the `result` field (100 or 201 = success).
 *  - The inquiry outcome is decided ONLY by the `status` field; `result` in an
 *    inquiry response merely says the inquiry call itself succeeded and MUST
 *    never be read as a payment status. This rule is enforced by inquiry_is_paid()
 *    and locked by unit tests using a real captured sandbox response.
 *  - Order mutations happen exclusively through WooCommerce CRUD in the gateway
 *    layer; this class never touches the database.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

/**
 * Thin, dependency-injected client for the Zibal REST v1 API.
 *
 * Holds no WordPress code and no database access, so every outcome rule in
 * it can be unit-tested against captured sandbox payloads. The constructor
 * takes the merchant code and an HttpTransport, which is how tests substitute
 * a fake wire for the real cURL one.
 */
final class ZibalClient {

	public const REQUEST_URL        = 'https://gateway.zibal.ir/v1/request';
	public const VERIFY_URL         = 'https://gateway.zibal.ir/v1/verify';
	public const INQUIRY_URL        = 'https://gateway.zibal.ir/v1/inquiry';
	public const START_URL_TEMPLATE = 'https://gateway.zibal.ir/start/%d';

	/**
	 * `result` codes (Zibal REST v1). Evidence: real sandbox transactions,
	 * see docs/TEST-EVIDENCE.md.
	 */
	public const RESULT_OK                 = 100;
	public const RESULT_ALREADY_VERIFIED   = 201;
	public const RESULT_PAYMENT_FAILED     = 202;
	public const RESULT_TRACK_NOT_FOUND    = 203;
	public const RESULT_MERCHANT_NOT_FOUND = 102;
	public const RESULT_MERCHANT_INACTIVE  = 103;
	public const RESULT_AMOUNT_TOO_SMALL   = 105;
	public const RESULT_INVALID_CALLBACK   = 106;

	/**
	 * `status` codes (transaction state, returned by verify/inquiry).
	 */
	public const STATUS_WAITING_FOR_PAYMENT = -1;
	public const STATUS_PAID_VERIFIED       = 1;
	public const STATUS_PAID_UNVERIFIED     = 2;
	public const STATUS_CANCELED_BY_USER    = 3;

	/**
	 * Official API constraint: amount must be greater than 1000 Rial
	 * (result 105 otherwise).
	 */
	public const MIN_AMOUNT_RIAL = 1000;

	/**
	 * Bind a merchant code and a transport for every subsequent request.
	 *
	 * @param string        $merchant Merchant code sent with every request.
	 * @param HttpTransport $http     Transport used to reach Zibal.
	 */
	public function __construct(
		private readonly string $merchant,
		private readonly HttpTransport $http,
	) {
	}

	/**
	 * Create a new payment transaction; returns the raw Zibal response.
	 *
	 * @param int    $amount_rial Amount in Rial (must be strictly greater than 1000).
	 * @param string $callback_url Customer-return/callback URL (http/https).
	 * @param string $order_id    Merchant-side order identifier (echoed back by Zibal).
	 * @param string $description Optional transaction description.
	 * @param string $mobile      Optional customer mobile number.
	 *
	 * @return array<string, mixed> Raw response; on success contains
	 *                              `result` = 100, `message`, `trackId`.
	 *
	 * @throws \InvalidArgumentException On invalid amount or callback URL.
	 * @throws TransportException        On network/JSON failure.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- TransportException propagates from HttpTransport::post_json(); this method has no literal `throw new TransportException`, and the sniff counts only literal throws, so it sees one thrown class against two tags. Dropping the tag would hide from callers the one exception they are most likely to catch.
	 */
	public function request_transaction( int $amount_rial, string $callback_url, string $order_id = '', string $description = '', string $mobile = '' ): array {
		if ( $amount_rial <= self::MIN_AMOUNT_RIAL ) {
			throw new \InvalidArgumentException(
				sprintf( 'amount must be greater than %d Rial (result 105); got %d', self::MIN_AMOUNT_RIAL, $amount_rial )
			);
		}
		if ( ! $this->is_valid_callback_url( $callback_url ) ) {
			throw new \InvalidArgumentException( 'callbackUrl must be an absolute http(s) URL (result 106)' );
		}

		$payload = array(
			'merchant'    => $this->merchant,
			'amount'      => $amount_rial,
			'callbackUrl' => $callback_url,
		);
		if ( '' !== $order_id ) {
			$payload['orderId'] = $order_id;
		}
		if ( '' !== $description ) {
			$payload['description'] = $description;
		}
		if ( '' !== $mobile ) {
			$payload['mobile'] = $mobile;
		}

		return $this->http->post_json( self::REQUEST_URL, $payload );
	}

	/**
	 * Verify a transaction. Outcome decided ONLY by `result` (see verify_succeeded()).
	 *
	 * @param int $track_id Zibal trackId of the transaction.
	 *
	 * @return array<string, mixed> Raw response.
	 *
	 * @throws \InvalidArgumentException On non-positive trackId.
	 * @throws TransportException        On network/JSON failure.
	 */
	public function verify( int $track_id ): array {
		return $this->call( self::VERIFY_URL, $track_id );
	}

	/**
	 * Inquiry a transaction without consuming the verify. Outcome decided ONLY
	 * by `status` (see inquiry_is_paid()).
	 *
	 * @param int $track_id Zibal trackId of the transaction.
	 *
	 * @return array<string, mixed> Raw response.
	 *
	 * @throws \InvalidArgumentException On non-positive trackId.
	 * @throws TransportException        On network/JSON failure.
	 */
	public function inquiry( int $track_id ): array {
		return $this->call( self::INQUIRY_URL, $track_id );
	}

	/**
	 * Customer-facing payment page URL for a trackId.
	 *
	 * @param int $track_id Zibal trackId returned by request_transaction().
	 *
	 * @return string Absolute URL on the Zibal hosted payment page.
	 *
	 * @throws \InvalidArgumentException On non-positive trackId.
	 */
	public function start_url( int $track_id ): string {
		if ( $track_id <= 0 ) {
			throw new \InvalidArgumentException( 'trackId must be a positive integer' );
		}
		return sprintf( self::START_URL_TEMPLATE, $track_id );
	}

	/**
	 * Verify outcome decoder — the ONLY authoritative rule for marking an order paid.
	 *
	 * Per AGENTS.md §4: `result` 100 (verified) or 201 (already verified) = success.
	 * Strict integer comparison: a string "100" must never pass.
	 *
	 * @param array<string, mixed> $response Raw verify response.
	 */
	public static function verify_succeeded( array $response ): bool {
		$result = $response['result'] ?? null;

		return self::RESULT_OK === $result || self::RESULT_ALREADY_VERIFIED === $result;
	}

	/**
	 * Inquiry outcome decoder — the ONLY authoritative rule for inquiry.
	 *
	 * Per AGENTS.md §4: `status` 1 = paid and verified. `result` is deliberately
	 * ignored here: a real sandbox inquiry on an UNPAID transaction returned
	 * `result: 100` with `status: -1` (see docs/TEST-EVIDENCE.md), which is
	 * exactly why reading `result` from an inquiry is prohibited.
	 *
	 * @param array<string, mixed> $response Raw inquiry response.
	 */
	public static function inquiry_is_paid( array $response ): bool {
		return ( $response['status'] ?? null ) === self::STATUS_PAID_VERIFIED;
	}

	/**
	 * Safely extract an integer field from a Zibal response; returns null when
	 * the key is absent or the value is not an integer (no silent coercion).
	 *
	 * @param array<string, mixed> $response Raw response.
	 * @param string               $key      Field to read.
	 *
	 * @return int|null The value when it is an integer, null otherwise.
	 */
	public static function response_int( array $response, string $key ): ?int {
		$value = $response[ $key ] ?? null;

		return is_int( $value ) ? $value : null;
	}

	/**
	 * Shared POST body for verify and inquiry: merchant code plus trackId.
	 *
	 * TransportException is documented here even though this method contains no
	 * `throw new TransportException`: it propagates from $this->http->post_json().
	 * The Squiz throw-tag sniff counts only literal `throw` statements in the
	 * method body, so it cannot see that one, and its "one tag per literal
	 * thrown class" rule would then reject the tag a caller genuinely needs.
	 *
	 * @param string $url      Endpoint URL.
	 * @param int    $track_id Zibal trackId.
	 *
	 * @return array<string, mixed> Raw response.
	 *
	 * @throws \InvalidArgumentException On non-positive trackId.
	 * @throws TransportException        On network/JSON failure.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- TransportException propagates from HttpTransport::post_json() and is never thrown literally here, so the sniff counts one thrown class against two tags. The tag stays because a caller must know the transport can fail.
	 */
	private function call( string $url, int $track_id ): array {
		if ( $track_id <= 0 ) {
			throw new \InvalidArgumentException( 'trackId must be a positive integer' );
		}

		return $this->http->post_json(
			$url,
			array(
				'merchant' => $this->merchant,
				'trackId'  => $track_id,
			)
		);
	}

	/**
	 * Accept only an absolute http(s) URL that names a host.
	 *
	 * Zibal rejects anything else with result 106, so the client refuses it
	 * before spending a round trip. The scheme check is case-insensitive and
	 * deliberately does not restrict the host: the caller supplies this URL.
	 *
	 * @param string $url Candidate callback URL.
	 *
	 * @return bool True when the URL is an absolute http(s) URL with a host.
	 */
	private function is_valid_callback_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return false;
		}
		$parsed = parse_url( $url );

		return is_array( $parsed ) && ! empty( $parsed['host'] );
	}
}
