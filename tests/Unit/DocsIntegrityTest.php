<?php
/**
 * Structural guards for the documentation set.
 *
 * The audit that produced docs/RELEASE-GATES.md found several defects of the
 * same shape: references to files that do not exist (a `tests/Integration`
 * suite that was never declared, a `/languages` directory with no `.pot`, a
 * dangling PSR-4 mapping). This test applies that lesson to the docs
 * themselves, so a renamed or deleted document fails the suite instead of
 * quietly becoming a broken link.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DocsIntegrityTest extends TestCase {

	private static string $root;

	public static function setUpBeforeClass(): void {
		self::$root = dirname( __DIR__, 2 );
	}

	private function read( string $relative ): string {
		$path = self::$root . '/' . $relative;

		$this->assertFileExists( $path, "Referenced document is missing: $relative" );

		$contents = file_get_contents( $path );
		$this->assertIsString( $contents );

		return $contents;
	}

	/**
	 * The core documents referenced by CONTRIBUTING.md must exist, or the
	 * contributor instructions point at nothing.
	 *
	 * Input:    the five paths CONTRIBUTING.md names as required reading
	 * Action:   stat each one from the repository root
	 * Expected: every file exists and is non-empty
	 * Actual:   see assertions below
	 */
	public function test_documents_referenced_by_contributing_exist_and_are_non_empty(): void {
		$required = array(
			'AGENTS.md',
			'README.md',
			'SECURITY.md',
			'CONTRIBUTING.md',
			'CHANGELOG.md',
			'docs/RELEASE-GATES.md',
			'docs/TEST-EVIDENCE.md',
			'docs/WOO-TEMPLATES-RESEARCH.md',
		);

		foreach ( $required as $relative ) {
			$path = self::$root . '/' . $relative;

			$this->assertFileExists( $path, "CONTRIBUTING.md relies on $relative, which does not exist." );
			$this->assertGreaterThan(
				0,
				filesize( $path ),
				"$relative exists but is empty - a hollow document is worse than a missing one."
			);
		}
	}

	/**
	 * The PR template must carry the AGENTS.md §5 change gate sections.
	 *
	 * Without them a payment/auth/schema PR can be opened with no problem
	 * statement, no evidence and no rollback - the exact failure mode §5
	 * exists to prevent.
	 *
	 * Input:    .github/PULL_REQUEST_TEMPLATE.md
	 * Action:   search for each mandatory heading
	 * Expected: all present
	 * Actual:   see assertions below
	 */
	public function test_pull_request_template_carries_the_change_gate_sections(): void {
		$template = $this->read( '.github/PULL_REQUEST_TEMPLATE.md' );

		$mandatory = array(
			'Change gate (AGENTS.md §5)',
			'Problem statement',
			'Evidence',
			'Impact assessment',
			'Rollback command',
			'UNKNOWN',
		);

		foreach ( $mandatory as $heading ) {
			$this->assertStringContainsString(
				$heading,
				$template,
				"PR template is missing the mandatory section '$heading' (AGENTS.md §5)."
			);
		}
	}

	/**
	 * At least one issue template must exist, and blank issues must be off.
	 *
	 * Input:    .github/ISSUE_TEMPLATE/
	 * Action:   glob *.yml and read config.yml
	 * Expected: a non-empty template set, and blank_issues_enabled: false
	 * Actual:   see assertions below
	 */
	public function test_issue_templates_exist_and_blank_issues_are_disabled(): void {
		$dir = self::$root . '/.github/ISSUE_TEMPLATE';

		$this->assertDirectoryExists( $dir );

		$templates = glob( $dir . '/*.yml' );
		$this->assertIsArray( $templates );
		$this->assertNotEmpty( $templates, 'No issue templates found.' );

		$names = array_map(
			static fn ( string $path ): string => basename( $path ),
			$templates
		);
		$this->assertContains( 'bug_report.yml', $names );
		$this->assertContains( 'task.yml', $names );

		$config = $this->read( '.github/ISSUE_TEMPLATE/config.yml' );
		$this->assertStringContainsString(
			'blank_issues_enabled: false',
			$config,
			'Blank issues must be disabled so reports carry the required fields.'
		);
	}

	/**
	 * CHANGELOG.md must not claim a released version while no git tag exists.
	 *
	 * Asserting "Unreleased" is the only versioned section keeps the changelog
	 * honest about the fact that nothing has been cut yet, instead of implying
	 * a 1.0 that no tag backs.
	 *
	 * Input:    CHANGELOG.md, plus `git tag -l`
	 * Action:   collect every level-2 heading, and check tags when git is available
	 * Expected: no numbered version section unless a tag exists
	 * Actual:   see assertions below
	 */
	public function test_changelog_has_no_version_section_without_a_git_tag(): void {
		$changelog = $this->read( 'CHANGELOG.md' );

		preg_match_all( '/^## \[([^\]]+)\]/m', $changelog, $matches );
		$sections = $matches[1];

		$this->assertNotEmpty( $sections, 'CHANGELOG.md has no level-2 version sections at all.' );
		$this->assertContains(
			'Unreleased',
			$sections,
			'CHANGELOG.md must keep an Unreleased section while nothing has been tagged.'
		);

		// `exec` can be disabled by disable_functions. Guarding it means an
		// environment without it degrades to the conservative assertion
		// (no version may be claimed that a tag cannot back) rather than
		// fataling the whole suite for a reason unrelated to the changelog.
		$tags = array();
		if ( function_exists( 'exec' ) ) {
			$root = escapeshellarg( self::$root );
			exec( "git -C $root tag -l 2>/dev/null", $tags );
			$tags = array_values( array_filter( $tags ) );
		}

		$numbered = array_values(
			array_filter(
				$sections,
				static fn ( string $s ): bool => 'Unreleased' !== $s && preg_match( '/^\d+\.\d+/', $s ) === 1
			)
		);

		if ( array() === $tags ) {
			$this->assertSame(
				array(),
				$numbered,
				'CHANGELOG.md claims released version(s) (' . implode( ', ', $numbered ) . ') but the repository has no git tags to back them.'
			);

			return;
		}

		$this->assertNotEmpty(
			$numbered,
			'Git tags exist but CHANGELOG.md has no numbered version section to describe them.'
		);
	}

	/**
	 * The backlog must not cite branch SHAs as evidence.
	 *
	 * Batches are squash-merged, so a feature branch's commits are unreachable
	 * from main after the merge - citing one produces a dangling reference.
	 * Closed rows must cite a PR number instead.
	 *
	 * Input:    docs/RELEASE-GATES.md closed-item table rows
	 * Action:   find rows ending in a bare 7-40 hex SHA with no "PR #" nearby
	 * Expected: zero such rows
	 * Actual:   see assertions below
	 */
	public function test_release_gates_does_not_cite_dangling_branch_shas(): void {
		$doc = $this->read( 'docs/RELEASE-GATES.md' );

		preg_match_all( '/^\| [A-Z]-\d{2} \|.*$/m', $doc, $matches );
		$rows = $matches[0];

		$this->assertNotEmpty( $rows, 'No closed-item rows found in the backlog table.' );

		foreach ( $rows as $row ) {
			// A trailing bare SHA with no PR number on the same row is the
			// dangling-reference case: squash makes branch commits unreachable.
			$cites_pr = str_contains( $row, 'PR #' );
			$ends_sha = (bool) preg_match( '/\b[0-9a-f]{7,40}\s*\|\s*$/', $row );

			$this->assertFalse(
				$ends_sha && ! $cites_pr,
				"Backlog row cites a bare SHA with no PR number - squash merges make branch commits unreachable from main:\n$row"
			);
		}
	}
}
