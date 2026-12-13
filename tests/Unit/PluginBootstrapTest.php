<?php
/**
 * Regression tests for plugin runtime loading.
 *
 * B-01: PaymentProcessor::start_payment() calls Bamero\Commerce\RialConverter,
 * but the bamero-zibal entrypoint never required that file and Composer's
 * autoloader is NOT loaded in a WordPress runtime (/vendor/ is gitignored).
 * The resulting \Error was swallowed by ZibalGateway::process_payment()'s
 * catch (\Throwable), so every checkout failed while CI stayed green — PHPUnit
 * and PHPStan both resolve the class through composer.json PSR-4.
 *
 * These tests read each bootstrap file's own include list and fail whenever a
 * Bamero\* class referenced by a loaded file is not reachable at runtime.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class PluginBootstrapTest extends TestCase {

	private const ENTRYPOINT = 'wp-content/plugins/bamero-zibal/bamero-zibal.php';

	private function repo_root(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Resolve a path to its canonical form so `../` segments written by a
	 * bootstrap file compare equal to a path built from composer.json PSR-4.
	 */
	private function canonical( string $path ): string {
		$real = realpath( $path );

		return false === $real ? $path : $real;
	}

	/**
	 * @return array<string, string> PSR-4 prefix => directory (relative to repo root)
	 */
	private function psr4_map(): array {
		$raw      = (string) file_get_contents( $this->repo_root() . '/composer.json' );
		$decoded  = json_decode( $raw, true, 512, JSON_THROW_ON_ERROR );
		$autoload = is_array( $decoded ) ? ( $decoded['autoload'] ?? null ) : null;
		$psr4     = is_array( $autoload ) ? ( $autoload['psr-4'] ?? null ) : null;

		$this->assertIsArray( $psr4, 'composer.json must declare autoload.psr-4' );

		$map = array();
		foreach ( $psr4 as $prefix => $directory ) {
			$this->assertIsString( $prefix, 'PSR-4 prefixes must be strings' );
			$this->assertIsString( $directory, 'PSR-4 directories must be strings' );
			$map[ $prefix ] = $directory;
		}

		return $map;
	}

	/**
	 * Extract the `__DIR__ . '<relative>'` paths a bootstrap file loads.
	 *
	 * @return list<string> Absolute paths in declaration order (not normalized).
	 */
	private function declared_requires( string $bootstrap ): array {
		$code = (string) file_get_contents( $bootstrap );
		$hits = preg_match_all( "#__DIR__ \\. '([^']+)'#", $code, $matches );

		$this->assertNotFalse( $hits );

		$base  = dirname( $bootstrap );
		$paths = array();
		foreach ( $matches[1] as $relative ) {
			$paths[] = $base . $relative;
		}

		return $paths;
	}

	/**
	 * @param array<string, string> $psr4 Prefix => directory.
	 */
	private function resolve_psr4( string $fqcn, array $psr4 ): ?string {
		$longest_prefix = null;
		$longest_length = -1;

		foreach ( $psr4 as $prefix => $directory ) {
			if ( str_starts_with( $fqcn, $prefix ) && strlen( $prefix ) > $longest_length ) {
				$longest_prefix = $prefix;
				$longest_length = strlen( $prefix );
			}
		}

		if ( null === $longest_prefix ) {
			return null;
		}

		$relative  = substr( $fqcn, strlen( $longest_prefix ) );
		$directory = $psr4[ $longest_prefix ];

		return $this->canonical(
			$this->repo_root() . '/' . rtrim( $directory, '/' ) . '/' . str_replace( '\\', '/', $relative ) . '.php'
		);
	}

	/**
	 * Every PSR-4 prefix must point at a directory that actually exists, so a
	 * deferred namespace (e.g. Bamero\Auth for the not-yet-built Gate 4 plugin)
	 * cannot masquerade as a working autoload mapping.
	 */
	public function test_composer_psr4_paths_exist_on_disk(): void {
		$missing = array();

		foreach ( $this->psr4_map() as $prefix => $directory ) {
			if ( ! is_dir( $this->repo_root() . '/' . ltrim( $directory, '/' ) ) ) {
				$missing[] = $prefix . ' => ' . $directory;
			}
		}

		$this->assertSame(
			array(),
			$missing,
			"composer.json autoload.psr-4 entries point at missing directories:\n" . implode( "\n", $missing )
		);
	}

	/**
	 * The core B-01 guard: every Bamero\* class referenced by a file the
	 * entrypoint loads must itself be in the entrypoint's include list.
	 */
	public function test_zibal_entrypoint_requires_every_bamero_class_it_references(): void {
		$entrypoint = $this->repo_root() . '/' . self::ENTRYPOINT;
		$declared   = $this->declared_requires( $entrypoint );

		$this->assertNotEmpty( $declared, 'bamero-zibal.php must declare its includes with __DIR__ concatenation' );

		$problems = array();
		$required = array();

		foreach ( $declared as $path ) {
			$canonical = realpath( $path );
			if ( false === $canonical ) {
				$problems[] = 'declared include does not exist: ' . $path;
				continue;
			}
			$required[] = $canonical;
		}

		$psr4    = $this->psr4_map();
		$sources = array_merge( array( $this->canonical( $entrypoint ) ), $required );

		foreach ( $sources as $file ) {
			$code = (string) file_get_contents( $file );

			if ( ! preg_match_all( '/^\s*use\s+(Bamero\\\\[A-Za-z0-9_\\\\]+)\s*;/m', $code, $uses ) ) {
				continue;
			}

			foreach ( $uses[1] as $fqcn ) {
				$target = $this->resolve_psr4( (string) $fqcn, $psr4 );

				if ( null === $target ) {
					$problems[] = sprintf( '%s (referenced in %s) has no composer PSR-4 mapping', $fqcn, $file );
					continue;
				}

				if ( ! in_array( $target, $required, true ) ) {
					$problems[] = sprintf(
						"%s -> %s\n   referenced by: %s\n   required by:  %s",
						$fqcn,
						$target,
						$file,
						self::ENTRYPOINT
					);
				}
			}
		}

		$this->assertSame(
			array(),
			$problems,
			"RUNTIME GAP — a class used at runtime is never loaded in WordPress:\n" . implode( "\n", $problems )
		);
	}

	/**
	 * False-green guard (found the hard way, 2026-12-02).
	 *
	 * composer.json PSR-4 maps Bamero\Zibal\ -> includes/, so PHPUnit can
	 * autoload EVERY file in that directory. A `defined( 'ABSPATH' ) || exit;`
	 * guard - correct in a WordPress entry file - therefore terminates the
	 * PHPUnit process with exit code 0 the moment such a class is loaded.
	 *
	 * Observed: PaymentProcessorTest gained `AuditLogger $audit = new
	 * NullAuditLogger()`; NullAuditLogger.php carried the guard; PHPUnit printed
	 * its banner, autoloaded the file, exited, and the suite reported
	 * `exit=0` having run ZERO tests. Only an external summary check could
	 * catch it (see .github/workflows/ci.yml), so this test removes the cause.
	 *
	 * Entry files (bamero-zibal.php, bamero-commerce.php) are NOT scanned:
	 * they are not PSR-4 mapped, are never autoloaded, and the guard is
	 * correct and required there.
	 */
	public function test_autoloadable_includes_files_never_call_exit(): void {
		// Files allowed to keep the guard. ZibalGateway.php extends
		// WC_Payment_Gateway and is never referenced by a unit test.
		$exceptions = array( 'ZibalGateway.php' );

		$problems = array();
		$scanned  = 0;

		$roots = glob( $this->repo_root() . '/wp-content/plugins/*' );
		$this->assertIsArray( $roots );

		foreach ( $roots as $plugin_dir ) {
			$includes = glob( $plugin_dir . '/includes/*.php' );

			foreach ( ( is_array( $includes ) ? $includes : array() ) as $file ) {
				++$scanned;
				$code = (string) file_get_contents( $file );

				if ( ! str_contains( $code, "defined( 'ABSPATH' ) || exit" ) ) {
					continue;
				}

				if ( in_array( basename( $file ), $exceptions, true ) ) {
					continue;
				}

				$problems[] = str_replace( $this->repo_root() . '/', '', $file );
			}
		}

		$this->assertGreaterThan( 0, $scanned, 'No includes/*.php files were scanned.' );

		$this->assertSame(
			array(),
			$problems,
			"ABSPATH exit guard in an autoloadable class file - PHPUnit will die with exit code 0 and report a false green:\n"
				. implode( "\n", $problems )
				. "\nDrop the guard (entry files keep theirs) or add the file to \$exceptions with a reason."
		);
	}

	/**
	 * Each plugin directory must be a real plugin: an entry file at its root
	 * that loads every file under its own includes/ directory.
	 */
	public function test_every_plugin_include_file_is_required_by_its_own_entry_file(): void {
		$plugins = glob( $this->repo_root() . '/wp-content/plugins/*', GLOB_ONLYDIR );
		$this->assertIsArray( $plugins );

		$problems = array();

		foreach ( $plugins as $plugin_dir ) {
			$includes = glob( $plugin_dir . '/includes/*.php' );
			if ( ! is_array( $includes ) || array() === $includes ) {
				continue;
			}

			$entry_files = glob( $plugin_dir . '/*.php' );
			if ( ! is_array( $entry_files ) || array() === $entry_files ) {
				$problems[] = sprintf(
					'plugin %s has includes/*.php but no top-level PHP entry file',
					basename( $plugin_dir )
				);
				continue;
			}

			$required = array();
			foreach ( $entry_files as $entry_file ) {
				foreach ( $this->declared_requires( $entry_file ) as $path ) {
					$canonical  = realpath( $path );
					$required[] = false === $canonical ? $path : $canonical;
				}
			}

			foreach ( $includes as $include ) {
				$canonical = realpath( $include );
				$needle    = false === $canonical ? $include : $canonical;

				if ( ! in_array( $needle, $required, true ) ) {
					$problems[] = sprintf(
						'%s is not required by any entry file of plugin %s',
						$include,
						basename( $plugin_dir )
					);
				}
			}
		}

		$this->assertSame(
			array(),
			$problems,
			"PLUGIN BOOTSTRAP GAP:\n" . implode( "\n", $problems )
		);
	}
}
