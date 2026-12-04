<?php
/**
 * Unit tests for the real cURL transport behind the Zibal gateway.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Zibal\CurlTransport;
use Bamero\Zibal\TransportException;
use PHPUnit\Framework\TestCase;

/**
 * CurlTransport is the one class that actually puts bytes on the wire, and it
 * was at 0%: nothing in the suite had ever called it, because a fake transport
 * stands in for it everywhere else. These tests talk to a real HTTP endpoint -
 * PHP's own built-in server on 127.0.0.1 - so the request side (JSON body,
 * headers) and the response side (decode, status, failure) are both exercised
 * against actual cURL rather than a double.
 *
 * Nothing here reaches the network beyond loopback.
 */
final class CurlTransportTest extends TestCase {

	/**
	 * Handle of the built-in server, or null before it starts.
	 *
	 * @var resource|null
	 */
	private static $process = null;

	/**
	 * Port the built-in server is listening on.
	 */
	private static int $port = 0;

	/**
	 * Start a loopback HTTP server that answers the shapes Zibal can return.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		$router = self::write_router();

		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$port = self::released_port();
			$log  = tempnam( sys_get_temp_dir(), 'bamero-curl-server-' );

			if ( false === $log ) {
				self::fail( 'Could not allocate a log file for the loopback server.' );
			}

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open, WordPress.PHP.NoSilencedErrors.Discouraged -- spawning a loopback server is the test's whole method; @ is required because PHPUnit's error handler would turn the expected "port busy" failure into a test warning under failOnWarning, and the failure is already handled by the is_resource() check below.
			$process = @proc_open(
				array( self::php_binary(), '-S', '127.0.0.1:' . $port, $router ),
				array(
					0 => array( 'pipe', 'r' ),
					1 => array( 'file', $log, 'a' ),
					2 => array( 'file', $log, 'a' ),
				),
				$pipes
			);

			if ( ! is_resource( $process ) ) {
				continue;
			}

			// The server inherits our stdin; close it so it cannot block.
			if ( isset( $pipes[0] ) && is_resource( $pipes[0] ) ) {
				fclose( $pipes[0] );
			}

			if ( self::wait_for_port( $port, 5.0 ) ) {
				self::$process = $process;
				self::$port    = $port;

				return;
			}

			proc_terminate( $process );
			proc_close( $process );
		}

		self::fail(
			'Could not start the loopback PHP server after 10 attempts. '
			. 'CurlTransport cannot be tested without a local endpoint, so this '
			. 'is a failure rather than a skip: a skip would silently leave the '
			. 'class at 0% again.'
		);
	}

	/**
	 * Stop the server and clean up its files.
	 *
	 * @return void
	 */
	public static function tearDownAfterClass(): void {
		if ( is_resource( self::$process ) ) {
			proc_terminate( self::$process );
			proc_close( self::$process );
		}

		self::$process = null;
		self::$port    = 0;
	}

	/**
	 * A successful POST must hand back the decoded object and the HTTP status.
	 *
	 * Input:    POST {"merchant":"zibal"} to /echo
	 * Action:   CurlTransport::post_json()
	 * Expected: the decoded response plus last_http_code() === 200
	 * Actual:   see assertions below
	 */
	public function test_posts_json_and_decodes_the_response(): void {
		$transport = new CurlTransport( 10 );

		$response = $transport->post_json(
			self::url( '/echo' ),
			array( 'merchant' => 'zibal' )
		);

		$this->assertSame( 'ok', $response['result'] );
		$this->assertSame( 200, $transport->last_http_code() );
	}

	/**
	 * The request side matters as much as the response: Zibal only answers a
	 * payload it can read, so the body must arrive JSON-encoded with the
	 * content type cURL is told to send.
	 *
	 * Input:    POST {"merchant":"zibal","amount":150000} to /echo
	 * Action:   CurlTransport::post_json(), router echoes what it received
	 * Expected: the router saw the exact object and application/json
	 * Actual:   see assertions below
	 */
	public function test_the_request_body_reaches_the_wire_as_json(): void {
		$transport = new CurlTransport( 10 );

		$received = $transport->post_json(
			self::url( '/echo' ),
			array(
				'merchant' => 'zibal',
				'amount'   => 150000,
			)
		);

		$this->assertSame(
			array(
				'merchant' => 'zibal',
				'amount'   => 150000,
			),
			$received['body'],
			'The body did not arrive at the server as the object that was passed in.'
		);
		$this->assertStringContainsString( 'application/json', (string) $received['content_type'] );
	}

	/**
	 * AGENTS.md section 4: the outcome comes from `result`/`status`, never from
	 * the HTTP status line. A 500 carrying a valid object must still decode.
	 *
	 * Input:    POST to /boom, which answers 500 with {"result":-1}
	 * Action:   CurlTransport::post_json()
	 * Expected: decoded body returned, last_http_code() === 500
	 * Actual:   see assertions below
	 */
	public function test_a_500_is_still_decoded_because_the_json_decides_the_outcome(): void {
		$transport = new CurlTransport( 10 );

		$response = $transport->post_json( self::url( '/boom' ), array() );

		$this->assertSame( -1, $response['result'] );
		$this->assertSame( 500, $transport->last_http_code() );
	}

	/**
	 * A body that is not JSON at all must become a TransportException, not a
	 * TypeError from json_decode() leaking out of the transport.
	 *
	 * Input:    POST to /invalid, which answers "this is not json"
	 * Action:   CurlTransport::post_json()
	 * Expected: TransportException 'Zibal response is not valid JSON'
	 * Actual:   see assertions below
	 */
	public function test_a_non_json_body_raises_a_transport_exception(): void {
		$transport = new CurlTransport( 10 );

		$this->expectException( TransportException::class );
		$this->expectExceptionMessage( 'Zibal response is not valid JSON' );

		$transport->post_json( self::url( '/invalid' ), array() );
	}

	/**
	 * Valid JSON that is not an object (a bare number) must also be refused:
	 * post_json() promises array<string, mixed> and cannot widen that promise.
	 *
	 * Input:    POST to /scalar, which answers 42
	 * Action:   CurlTransport::post_json()
	 * Expected: TransportException 'did not decode to an object'
	 * Actual:   see assertions below
	 */
	public function test_a_scalar_json_body_raises_a_transport_exception(): void {
		$transport = new CurlTransport( 10 );

		$this->expectException( TransportException::class );
		$this->expectExceptionMessage( 'did not decode to an object' );

		$transport->post_json( self::url( '/scalar' ), array() );
	}

	/**
	 * Nothing listening must be reported as a transport failure with cURL's own
	 * errno and message, so an operator sees why rather than a bare false.
	 *
	 * Input:    POST to a port that was bound and then released
	 * Action:   CurlTransport::post_json()
	 * Expected: TransportException beginning 'cURL error ('
	 * Actual:   see assertions below
	 */
	public function test_a_connection_failure_raises_a_transport_exception(): void {
		$transport = new CurlTransport( 5 );

		$this->expectException( TransportException::class );
		$this->expectExceptionMessageMatches( '/^cURL error \(\d+\):/' );

		$transport->post_json( self::url_on_port( self::released_port(), '/echo' ), array() );
	}

	/**
	 * Before any request there is no status to report, and the transport must
	 * say so rather than pretending to a 200.
	 *
	 * Input:    a freshly constructed CurlTransport
	 * Action:   CurlTransport::last_http_code()
	 * Expected: 0
	 * Actual:   see assertions below
	 */
	public function test_last_http_code_is_zero_before_any_request(): void {
		$transport = new CurlTransport( 10 );

		$this->assertSame( 0, $transport->last_http_code() );
	}

	/**
	 * Build the router the built-in server runs, outside the repository so it
	 * is not part of the analysed or linted tree - it is scaffolding, not code
	 * under test.
	 *
	 * @return string Absolute path of the router script.
	 */
	private static function write_router(): string {
		$path = sys_get_temp_dir() . '/bamero-curl-router.php';

		$router = <<<'ROUTER'
<?php
$path = parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
header( 'Content-Type: application/json' );

if ( '/ok' === $path ) {
	echo json_encode( array( 'result' => 'ok' ) );
	return;
}

if ( '/invalid' === $path ) {
	echo 'this is not json';
	return;
}

if ( '/scalar' === $path ) {
	echo '42';
	return;
}

if ( '/boom' === $path ) {
	http_response_code( 500 );
	echo json_encode( array( 'result' => -1 ) );
	return;
}

// /echo and anything else: show the transport what it actually sent.
$input = file_get_contents( 'php://input' );
echo json_encode(
	array(
		'result'       => 'ok',
		'body'         => json_decode( (string) $input, true ),
		'content_type' => (string) ( $_SERVER['CONTENT_TYPE'] ?? '' ),
	)
);
ROUTER;

		if ( false === file_put_contents( $path, $router ) ) {
			self::fail( 'Could not write the loopback router script.' );
		}

		return $path;
	}

	/**
	 * The PHP binary to spawn the server with.
	 *
	 * PHP_BINARY under phpdbg would spawn phpdbg, which has no `-S`. The override
	 * exists so the suite stays runnable under phpdbg for coverage diagnostics.
	 *
	 * @return string Path of a CLI PHP.
	 */
	private static function php_binary(): string {
		$override = getenv( 'BAMERO_PHP_BINARY' );

		if ( is_string( $override ) && '' !== $override ) {
			return $override;
		}

		return PHP_BINARY;
	}

	/**
	 * Bind port 0, read back what the kernel chose, then let it go.
	 *
	 * @return int Port number that is very likely free.
	 */
	private static function released_port(): int {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- binding port 0 to learn a free port; @ is required because PHPUnit's error handler would otherwise convert the expected bind failure into a test warning under failOnWarning, and the result is handled by the false check immediately below.
		$socket = @stream_socket_server( 'tcp://127.0.0.1:0', $errno, $errstr );

		if ( false === $socket ) {
			self::fail( "Could not reserve a loopback port: $errstr ($errno)" );
		}

		$name = (string) stream_socket_get_name( $socket, false );
		$port = (int) substr( (string) strrchr( $name, ':' ), 1 );
		fclose( $socket );

		return $port;
	}

	/**
	 * Block until the server accepts a connection, or give up.
	 *
	 * @param int    $port    Port to probe.
	 * @param float  $timeout Seconds to keep trying.
	 *
	 * @return bool True once the port accepts.
	 */
	private static function wait_for_port( int $port, float $timeout ): bool {
		$deadline = microtime( true ) + $timeout;

		while ( microtime( true ) < $deadline ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- probing a port we expect to be closed; a refused connection is the normal outcome here, and @ keeps PHPUnit's error handler from turning it into a test warning under failOnWarning. The false return is what the loop branches on.
			$socket = @fsockopen( '127.0.0.1', $port, $errno, $errstr, 0.2 );

			if ( is_resource( $socket ) ) {
				fclose( $socket );

				return true;
			}

			usleep( 50_000 );
		}

		return false;
	}

	/**
	 * Absolute URL on the running server.
	 *
	 * @param string $path Path beginning with a slash.
	 *
	 * @return string
	 */
	private static function url( string $path ): string {
		return self::url_on_port( self::$port, $path );
	}

	/**
	 * Absolute URL on an arbitrary loopback port.
	 *
	 * @param int    $port Port number.
	 * @param string $path Path beginning with a slash.
	 *
	 * @return string
	 */
	private static function url_on_port( int $port, string $path ): string {
		return 'http://127.0.0.1:' . $port . $path;
	}
}
