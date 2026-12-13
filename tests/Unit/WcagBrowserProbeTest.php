<?php
/**
 * Guards tests/wcag/probe.js - the half of the browser audit that runs in the
 * page - against closing over the module that drives it.
 *
 * The probe is moved into the page with Function.prototype.toString(), which
 * serializes the function's own source and nothing else. Before this file
 * existed, probeImpl referenced AA_NORMAL_TEXT, AA_LARGE_TEXT, LARGE_SIZE_PX
 * and LARGE_BOLD_PX while they were declared in browser-audit.mjs: the probe
 * would have arrived in every page as four undeclared identifiers, thrown
 * ReferenceError on the first text node, and the audit would have reported
 * every page as "probe-failed" without ever measuring anything.
 *
 * So this file runs the real probe against a stub DOM that contains exactly
 * one visible text leaf - enough to reach the branch that reads those names -
 * and separately proves the guard has teeth by breaking the probe on purpose
 * and requiring that to fail.
 *
 * @package Bamero\Tests\Unit
 */

declare( strict_types=1 );

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class WcagBrowserProbeTest extends TestCase {

	private const PROBE  = 'tests/wcag/probe.js';
	private const DRIVER = 'tests/wcag/browser-audit.mjs';
	private const PAGES  = 'tests/wcag/pages.t040.json';

	private static string $root = '';

	/** @var string|null Resolved once; null until the preconditions are checked. */
	private static ?string $node = null;

	public static function setUpBeforeClass(): void {
		self::$root = dirname( __DIR__, 2 );
		self::$node = self::find_node();
	}

	private static function path( string $relative ): string {
		return self::$root . '/' . $relative;
	}

	/**
	 * Locate a node binary.
	 *
	 * Deliberately not a silent skip: a guard that quietly does not run is the
	 * false green this whole file exists to prevent. If node is missing the
	 * preconditions below fail with the reason spelled out.
	 */
	private static function find_node(): ?string {
		$override = getenv( 'NODE_BINARY' );

		$candidates = array();
		if ( false !== $override && '' !== $override ) {
			$candidates[] = $override;
		}
		$candidates[] = 'node';
		$candidates[] = 'nodejs';

		foreach ( $candidates as $candidate ) {
			$output = array();
			$status = 0;
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- this test must prove a node binary exists before it claims the probe guard ran; probing with exec() is the only way, and a silent skip is the false green this file exists to prevent.
			exec( escapeshellarg( $candidate ) . ' --version 2>&1', $output, $status );
			if ( 0 === $status ) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * @param string $script JavaScript source, CommonJS style.
	 * @return array{code: int, out: string}
	 */
	private static function run_node( string $script ): array {
		$tmp = tempnam( sys_get_temp_dir(), 'wcagprobe' );
		if ( false === $tmp ) {
			self::fail( 'Could not create a temporary file for the probe harness.' );
		}

		file_put_contents( $tmp, $script );

		$output = array();
		$status = 0;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- running the real probe in a real node process is the only way to prove it does not close over the module that drives it; calling the function instead would leave the ReferenceError this file exists to catch untested.
		exec(
			escapeshellarg( (string) self::$node ) . ' ' . escapeshellarg( $tmp ) . ' 2>&1',
			$output,
			$status
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- wp_delete_file() does not exist in the PHPUnit process; this deletes the harness the test itself just wrote to the system temp dir.
		unlink( $tmp );

		return array(
			'code' => $status,
			'out'  => implode( "\n", $output ),
		);
	}

	/**
	 * The stub DOM the probe is exercised against: one visible text leaf, so
	 * the SC 1.4.3 branch - the one that reads the four threshold names -
	 * actually executes.
	 */
	private static function harness( string $probe_path ): string {
		$probe_path_js = json_encode( $probe_path );

		return <<<JS
import { readFileSync } from 'node:fs';

const src = readFileSync({$probe_path_js}, 'utf8').replace(/^export\\s*\\{[^}]*\\};?\\s*\$/m, '');
const probe = new Function(src + '\\nreturn probeImpl;')();

const leaf = {
  children: [],
  textContent: 'sample',
  tagName: 'SPAN',
  className: 'kicker',
  id: '',
  getBoundingClientRect: () => ({ width: 80, height: 14, top: 10, bottom: 24, left: 10, right: 90 }),
};

globalThis.window = { innerWidth: 411, innerHeight: 690 };
globalThis.location = { href: 'http://stub.test/' };
globalThis.document = {
  title: 'stub',
  querySelectorAll: (sel) => (sel === 'body *' ? [leaf] : []),
};
globalThis.getComputedStyle = (el) =>
  el === leaf
    ? { color: 'rgb(26, 31, 38)', fontSize: '9.2px', fontWeight: '400', backgroundColor: 'rgb(255,255,255)' }
    : { backgroundColor: 'rgb(255,255,255)' };

console.log(JSON.stringify(probe()));
JS;
	}

	private function require_node(): void {
		$this->assertNotNull(
			self::$node,
			'node is not on PATH (and NODE_BINARY is not set). The WCAG browser probe guard cannot run without it, so this is a failure rather than a skip: a guard that silently does not run reports the same green as one that never found a bug.'
		);
	}

	/**
	 * Input:    tests/wcag/probe.js evaluated against the stub DOM
	 * Action:   serialize it, build a Function from it, call it
	 * Expected: exit 0 and a JSON object with controlCount/textCount keys
	 * Actual:   see assertions
	 */
	public function test_the_probe_is_self_contained_and_returns_the_expected_shape(): void {
		$this->require_node();

		$result = self::run_node( self::harness( self::path( self::PROBE ) ) );

		$this->assertSame(
			0,
			$result['code'],
			"The probe threw instead of returning a measurement:\n" . $result['out']
		);

		$decoded = json_decode( $result['out'], true );
		$this->assertIsArray( $decoded, 'Probe output was not JSON: ' . $result['out'] );

		foreach ( array( 'viewport', 'url', 'title', 'controls', 'text', 'controlCount', 'textCount' ) as $key ) {
			$this->assertArrayHasKey( $key, $decoded, "Probe result is missing {$key}." );
		}
		$this->assertSame( 411, $decoded['viewport']['w'] );
		$this->assertIsArray( $decoded['controls'] );
		$this->assertIsArray( $decoded['text'] );
	}

	/**
	 * The stub leaf is #1a1f26 on white, the pair T-040 measured at 16.56:1 on
	 * the product page. Reproducing it here ties the probe to the recorded
	 * evidence instead of to whatever the probe happens to compute today.
	 *
	 * Input:    a text leaf coloured rgb(26, 31, 38) on rgb(255, 255, 255)
	 * Action:   run the probe and read text[0].ratio
	 * Expected: 16.56, pass=true, required=4.5
	 * Actual:   see assertions
	 */
	public function test_the_probe_reproduces_the_t040_text_figure(): void {
		$this->require_node();

		$result = self::run_node( self::harness( self::path( self::PROBE ) ) );
		$this->assertSame( 0, $result['code'], $result['out'] );

		$decoded = json_decode( $result['out'], true );
		$this->assertIsArray( $decoded );
		$this->assertNotEmpty( $decoded['text'], 'The stub leaf was not measured.' );

		$first = $decoded['text'][0];
		$this->assertSame( '#1a1f26', $first['fg'] );
		$this->assertSame( '#ffffff', $first['bg'] );
		$this->assertSame( 16.56, $first['ratio'] );
		$this->assertTrue( $first['pass'] );
		$this->assertSame( 4.5, $first['required'] );
		$this->assertFalse( $first['large'], '9.2px at weight 400 is not large text.' );
	}

	/**
	 * A guard that cannot fail is not a guard. This deletes the four threshold
	 * declarations from a copy of the probe - restoring the exact defect the
	 * file originally shipped with - and requires the harness to go red.
	 *
	 * Input:    a copy of probe.js with its four inner constants removed
	 * Action:   run the same harness against the broken copy
	 * Expected: non-zero exit and a ReferenceError naming one of the four
	 * Actual:   see assertions
	 */
	public function test_the_guard_has_teeth_by_breaking_the_probe_on_purpose(): void {
		$this->require_node();

		$source = (string) file_get_contents( self::path( self::PROBE ) );
		$broken = preg_replace(
			'/\n  const AA_NORMAL_TEXT = 4\.5;\n  const AA_LARGE_TEXT = 3\.0;\n  const LARGE_SIZE_PX = 24;\n  const LARGE_BOLD_PX = 18\.66;\n/',
			"\n",
			$source,
			1,
			$count
		);

		$this->assertSame(
			1,
			$count,
			'The four threshold constants were not found where this test expects them - the probe changed shape, so this guard no longer describes it.'
		);

		$tmp = self::path( self::PROBE ) . '.broken';
		file_put_contents( $tmp, (string) $broken );

		try {
			$result = self::run_node( self::harness( $tmp ) );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- wp_delete_file() does not exist in the PHPUnit process; removing the deliberately broken probe copy is the whole cleanup.
			unlink( $tmp );
		}

		$this->assertNotSame( 0, $result['code'], 'The broken probe still ran - the guard would pass on a broken probe.' );
		$this->assertStringContainsString( 'ReferenceError', $result['out'] );
		$this->assertMatchesRegularExpression(
			'/AA_NORMAL_TEXT|AA_LARGE_TEXT|LARGE_SIZE_PX|LARGE_BOLD_PX/',
			$result['out'],
			'The failure was not about the threshold names, so it is not proving what this test claims.'
		);
	}

	/**
	 * Input:    tests/wcag/browser-audit.mjs
	 * Action:   read it
	 * Expected: it imports probe.js rather than carrying a second copy, and
	 *           its only imports are node: builtins plus that local file
	 * Actual:   see assertions
	 */
	public function test_the_driver_imports_the_probe_and_adds_no_dependencies(): void {
		$driver = (string) file_get_contents( self::path( self::DRIVER ) );

		$this->assertStringContainsString(
			"import { probeImpl } from './probe.js'",
			$driver,
			'The driver must use the shared probe; a second inline copy would drift from it silently.'
		);
		$this->assertStringNotContainsString(
			'function probeImpl()',
			$driver,
			'The driver still carries its own copy of the probe.'
		);

		preg_match_all( '/^import\s[^;]*?from\s+[\'"]([^\'"]+)[\'"]/m', $driver, $m );
		$specifiers = $m[1];

		$this->assertNotEmpty( $specifiers, 'The driver imports nothing at all, which cannot be right.' );

		foreach ( $specifiers as $specifier ) {
			$this->assertTrue(
				str_starts_with( $specifier, 'node:' ) || './' === substr( $specifier, 0, 2 ),
				"The driver imports \"{$specifier}\", which is neither a node builtin nor a file in this repository - that would be a new dependency."
			);
		}
	}

	/**
	 * Input:    tests/wcag/browser-audit.mjs
	 * Action:   read the CDP plumbing
	 * Expected: every page-scoped command carries the flat-session id from
	 *           Target.attachToTarget, as a top-level sessionId field and not
	 *           as a Runtime contextId
	 * Actual:   see assertions
	 *
	 * The driver used to accept sessionId and then drop it, so Page.enable was
	 * sent to the browser target and came back as -32601 'Page.enable' wasn't
	 * found: zero pages measured, exit 2. This pins the fix to the shape that
	 * produced the failure.
	 */
	public function test_the_driver_routes_page_commands_through_the_attached_session(): void {
		$driver = (string) file_get_contents( self::path( self::DRIVER ) );

		$this->assertStringContainsString(
			'send(method, params = {}, sessionId)',
			$driver,
			'send() no longer accepts a session id, so page commands would go to the browser target again.'
		);
		$this->assertStringContainsString(
			'payload.sessionId = sessionId',
			$driver,
			'The session id must ride at the top level of the CDP message, not inside params.'
		);
		$this->assertStringContainsString(
			"cdp.send('Page.navigate', { url }, sessionId)",
			$driver,
			'Navigation without the session id fails on the browser target with -32601.'
		);
		$this->assertStringNotContainsString(
			'contextId: sessionId',
			$driver,
			'A session id is not an execution context id; Runtime.evaluate rejects it with "Cannot find context with specified id".'
		);
	}

	/**
	 * Input:    tests/wcag/pages.t040.json
	 * Action:   decode it
	 * Expected: a viewport plus at least one named page with a path
	 * Actual:   see assertions
	 */
	public function test_the_page_list_is_valid_and_names_every_page(): void {
		$decoded = json_decode( (string) file_get_contents( self::path( self::PAGES ) ), true );

		$this->assertIsArray( $decoded, 'pages.t040.json is not valid JSON.' );
		$this->assertArrayHasKey( 'viewport', $decoded );
		$this->assertArrayHasKey( 'pages', $decoded );
		$this->assertNotEmpty( $decoded['pages'] );

		$names = array();
		foreach ( $decoded['pages'] as $page ) {
			$this->assertArrayHasKey( 'name', $page );
			$this->assertArrayHasKey( 'path', $page );
			$this->assertStringStartsWith( '/', $page['path'], 'Each page path must be relative to --base-url.' );
			$names[] = $page['name'];
		}

		// The six pages T-040 audited. A page dropped here silently shrinks
		// the audit, so the set is pinned rather than merely non-empty.
		$this->assertSame(
			array( 'home', 'shop', 'product', 'cart', 'checkout', 'account' ),
			$names,
			'The page set no longer matches the six pages T-040 audited.'
		);
	}
}
