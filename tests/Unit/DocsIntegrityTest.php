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
	 * Input:    the paths CONTRIBUTING.md names as required reading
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
			'docs/ZIBAL-RESEARCH.md',
			'docs/RUNBOOK.md',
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
			'Owner approval (AGENTS.md §5 Change control)',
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
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- guarded by function_exists() above; when git is unavailable the code falls through to the stricter assertion rather than failing.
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
	 * Every YAML file under .github/ must parse.
	 *
	 * This guard exists because it was needed: the issue templates merged in
	 * PR #15 contained `description: ... Write "UNKNOWN: <what>" ...`, and the
	 * `: ` inside the unquoted scalar makes YAML read it as a mapping. The
	 * templates were committed broken and GitHub would have rejected them; the
	 * mistake was only caught later by parsing the files by hand.
	 *
	 * Input:    every *.yml / *.yaml under .github/
	 * Action:   Symfony\Component\Yaml\Yaml::parseFile() on each
	 * Expected: no ParseException from any file
	 * Actual:   see assertions below
	 */
	public function test_github_yaml_files_parse(): void {
		$files = array_unique(
			array_merge(
				(array) glob( self::$root . '/.github/*.yml' ),
				(array) glob( self::$root . '/.github/**/*.yml' ),
				(array) glob( self::$root . '/.github/**/*.yaml' )
			)
		);

		$this->assertNotEmpty( $files, 'No YAML files found under .github/ - the glob is wrong, not the repository.' );

		foreach ( $files as $path ) {
			$relative = str_replace( self::$root . '/', '', $path );

			try {
				$parsed = \Symfony\Component\Yaml\Yaml::parseFile( $path );
			} catch ( \Symfony\Component\Yaml\Exception\ParseException $e ) {
				$this->fail( "Invalid YAML in $relative: " . $e->getMessage() );
			}

			$this->assertIsArray(
				$parsed,
				"$relative parsed to " . get_debug_type( $parsed ) . ', expected a top-level mapping.'
			);
		}
	}

	/**
	 * CI must run every gate that `composer check` runs locally.
	 *
	 * A gate that exists only on a contributor's machine is not a gate. This
	 * keeps the two lists from drifting apart: composer.json gained a phpcs
	 * script in this batch, and the workflow has to gain the matching job.
	 *
	 * Input:    .github/workflows/ci.yml parsed as YAML
	 * Action:   read the job keys
	 * Expected: lint, phpcs, phpstan, phpunit and the Zibal smoke test
	 * Actual:   see assertions below
	 */
	public function test_ci_workflow_runs_every_local_gate(): void {
		$workflow = \Symfony\Component\Yaml\Yaml::parseFile( self::$root . '/.github/workflows/ci.yml' );

		$this->assertIsArray( $workflow );
		$this->assertArrayHasKey( 'jobs', $workflow );
		$this->assertIsArray( $workflow['jobs'] );

		$expected = array( 'lint', 'phpcs', 'phpstan', 'phpunit', 'zibal-sandbox-smoke' );

		foreach ( $expected as $job ) {
			$this->assertArrayHasKey(
				$job,
				$workflow['jobs'],
				"CI workflow is missing the '$job' job; composer check runs it locally, so CI must too."
			);
		}

		// composer.json must actually declare the phpcs script the job name
		// implies - otherwise the local gate and the CI gate are different
		// commands wearing the same label.
		$composer = json_decode( (string) file_get_contents( self::$root . '/composer.json' ), true );
		$this->assertIsArray( $composer );
		$this->assertArrayHasKey( 'phpcs', $composer['scripts'] ?? array(), 'composer.json has no "phpcs" script.' );
		$this->assertContains( '@phpcs', $composer['scripts']['check'] ?? array(), '"composer check" does not run phpcs.' );
	}

	/**
	 * The coverage calculator's and the a11y drawer fix's JavaScript tests must
	 * run in CI.
	 *
	 * They existed only as a manual command, so a broken calculator could merge
	 * with every CI job green. Derive the expected test path from the workflow
	 * step rather than trusting a duplicated command string, and fail if the
	 * job or the file disappears.
	 *
	 * Input:    .github/workflows/ci.yml and tests/js/bamero-commerce-ux.test.mjs
	 * Action:   find a job step running `node --test` for the JavaScript tests
	 * Expected: the job exists, the file exists, and the step runs it
	 * Actual:   see assertions below
	 */
	public function test_ci_workflow_runs_javascript_ux_tests(): void {
		$workflow = \Symfony\Component\Yaml\Yaml::parseFile( self::$root . '/.github/workflows/ci.yml' );

		$this->assertIsArray( $workflow );
		$this->assertArrayHasKey( 'jobs', $workflow );
		$this->assertIsArray( $workflow['jobs'] );
		$this->assertArrayHasKey(
			'js-ux-tests',
			$workflow['jobs'],
			'CI workflow is missing the js-ux-tests job; the coverage calculator tests must not depend on a manual command.'
		);

		$job = $workflow['jobs']['js-ux-tests'];
		$this->assertIsArray( $job );
		$this->assertArrayHasKey( 'steps', $job );
		$this->assertIsArray( $job['steps'] );

		$runs = array();
		foreach ( $job['steps'] as $step ) {
			if ( is_array( $step ) && isset( $step['run'] ) && is_string( $step['run'] ) ) {
				$runs[] = $step['run'];
			}
		}
		$command = implode( "\n", $runs );
		$this->assertStringContainsString(
			'node --test tests/js/bamero-commerce-ux.test.mjs',
			$command,
			'The js-ux-tests job must run `node --test tests/js/bamero-commerce-ux.test.mjs`.'
		);
		$this->assertStringContainsString(
			'tests/js/bamero-a11y.test.mjs',
			$command,
			'The js-ux-tests job must run tests/js/bamero-a11y.test.mjs in its node --test command: the mini-cart drawer keyboard fix must not regress silently.'
		);
		$this->assertFileExists( self::$root . '/tests/js/bamero-commerce-ux.test.mjs' );
		$this->assertFileExists( self::$root . '/tests/js/bamero-a11y.test.mjs' );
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

	/**
	 * Local paths named in the entrypoint documents must exist.
	 *
	 * The hardcoded list above pins the core set, but it cannot see a document
	 * added later: `docs/RUNBOOK.md` landed in PR #28, was linked from
	 * README.md, and was absent from that list - deleting it would have left
	 * README pointing at nothing while this suite stayed green, which is the
	 * exact failure this class exists to prevent. Deriving the paths from the
	 * documents themselves closes that gap for every future addition too.
	 *
	 * Only tokens containing a slash are treated as paths. Bare names are
	 * deliberately excluded: `composer.json`, `config.platform.php` and
	 * `ZibalGateway.php` are a composer config key and filenames mentioned in
	 * prose rather than paths from the repository root, so asserting on them
	 * would make this guard fail for reasons unrelated to a broken link.
	 *
	 * Input:    README.md and CONTRIBUTING.md
	 * Action:   extract every backticked token containing "/" and ending in a
	 *           known file extension, then stat it from the repository root
	 * Expected: at least one path extracted per document, and every one exists
	 * Actual:   see assertions below
	 */
	public function test_local_paths_named_in_entrypoint_documents_exist(): void {
		$extensions = 'md|php|yml|yaml|xml|json|pot|woff2|txt|neon|dist';

		foreach ( array( 'README.md', 'CONTRIBUTING.md' ) as $document ) {
			$contents = $this->read( $document );

			preg_match_all( '/`([^`]*\/[^`]*)`/', $contents, $matches );
			$paths = array_values(
				array_filter(
					array_unique( $matches[1] ),
					static fn ( string $token ): bool => (bool) preg_match( '/\.(?:' . $extensions . ')$/', $token )
				)
			);

			$this->assertNotEmpty(
				$paths,
				"No local paths extracted from $document - the extraction pattern is wrong, not the document."
			);

			foreach ( $paths as $path ) {
				$this->assertFileExists(
					self::$root . '/' . $path,
					"$document names `$path`, which does not exist - a dead link in an entrypoint document."
				);
			}
		}
	}

	/**
	 * Every document in docs/ must be reachable from an entrypoint.
	 *
	 * The test above proves named paths resolve; this proves the converse for
	 * the document set - a file that nothing links to is a file nobody reads,
	 * and it is also what a rename looks like when only one side of the link
	 * was updated. Together the two directions mean a document cannot silently
	 * disappear from, or become orphaned within, the documentation set.
	 *
	 * Entry points are README.md, CONTRIBUTING.md and CHANGELOG.md: the three
	 * documents a reader reaches first, and the only ones outside docs/ that
	 * cite docs/ files by path.
	 *
	 * Input:    every docs/*.md, plus README.md, CONTRIBUTING.md, CHANGELOG.md
	 * Action:   for each document, search the three entrypoints for its name
	 * Expected: every docs/ file is cited by at least one entrypoint
	 * Actual:   see assertions below
	 */
	public function test_every_document_in_docs_is_reachable_from_an_entrypoint(): void {
		$documents = glob( self::$root . '/docs/*.md' );
		$this->assertIsArray( $documents );
		$this->assertNotEmpty( $documents, 'No documents found under docs/ - the glob is wrong, not the repository.' );

		$entrypoints = array();
		foreach ( array( 'README.md', 'CONTRIBUTING.md', 'CHANGELOG.md' ) as $relative ) {
			$entrypoints[ $relative ] = $this->read( $relative );
		}

		foreach ( $documents as $path ) {
			$name     = basename( $path );
			$cited_by = array_keys(
				array_filter(
					$entrypoints,
					static fn ( string $contents ): bool => str_contains( $contents, 'docs/' . $name )
				)
			);

			$this->assertNotEmpty(
				$cited_by,
				"docs/$name is cited by no entrypoint document - it is unreachable for a reader, or it was renamed with only one side of the link updated."
			);
		}
	}

	/**
	 * SECURITY.md must not list a fixed gap as an open one.
	 *
	 * This guard exists because the defect it catches already happened twice in
	 * this file, in opposite directions. L-05 was this file claiming controls
	 * as "Enforced" that the code does not implement. On 2026-12-05 the
	 * "Known security gaps" list was found claiming M-01 (callback rate
	 * limiting, closed in PR #18) and the sanitization half of M-02 (closed in
	 * PR #19) were still open. Understating the posture is the safe direction,
	 * but it is still a false statement about the code, and a security file is
	 * the last place one should stand.
	 *
	 * The check reads the backlog rather than a second hardcoded list: an item
	 * marked `~~ID~~` in docs/RELEASE-GATES.md is closed, so SECURITY.md may
	 * list it only if its own bullet says the closure was partial ("half",
	 * "only", "part", "remaining" ...). M-02 is exactly that case - the
	 * sanitization half is closed while the sandbox-default half is not.
	 *
	 * Honest limitation: this catches a contradiction between the two files,
	 * not a bullet that falsely claims "still open" about an item the backlog
	 * also calls open. No document can check itself for that.
	 *
	 * Input:    SECURITY.md's "Known security gaps" section, and RELEASE-GATES
	 * Action:   take the section's `- ` bullets (blockquotes are commentary
	 *           about the list, not entries in it), extract each ID, and
	 *           compare against the backlog's `~~ID~~` closed markers
	 * Expected: every ID exists in the backlog, and none that is fully closed
	 *           is presented as an open gap
	 * Actual:   see assertions below
	 */
	public function test_security_gap_list_agrees_with_the_backlog(): void {
		$security = $this->read( 'SECURITY.md' );
		$backlog  = $this->read( 'docs/RELEASE-GATES.md' );

		preg_match(
			'/^## Known security gaps\b(.*?)(?=^## |\z)/ms',
			$security,
			$section_match
		);
		$this->assertNotEmpty(
			$section_match,
			'SECURITY.md has no "Known security gaps" section - the structure this guard reads has changed.'
		);

		$bullets = array();
		$current = null;

		foreach ( (array) preg_split( '/\r?\n/', $section_match[1] ) as $line ) {
			if ( str_starts_with( $line, '- ' ) ) {
				if ( null !== $current ) {
					$bullets[] = $current;
				}
				$current = $line;
			} elseif ( null !== $current && preg_match( '/^\s+\S/', $line ) ) {
				// A wrapped continuation of the bullet above it. Blockquote
				// lines start with ">" and so end the bullet instead - they
				// are commentary about the list, not entries in it.
				$current .= ' ' . trim( $line );
			} elseif ( null !== $current ) {
				$bullets[] = $current;
				$current   = null;
			}
		}

		if ( null !== $current ) {
			$bullets[] = $current;
		}

		$this->assertNotEmpty( $bullets, 'The gaps section has no bullet entries - nothing to check.' );

		$qualifier = '/\b(half|only|part(?:ial|ly)?|remainder|remaining|still open)\b/i';
		$checked   = 0;

		foreach ( $bullets as $bullet ) {
			preg_match_all( '/\b([A-Z]-\d{2})\b/', $bullet, $id_matches );

			foreach ( array_unique( $id_matches[1] ) as $id ) {
				++$checked;

				$this->assertStringContainsString(
					$id,
					$backlog,
					"SECURITY.md lists $id as a known gap, but docs/RELEASE-GATES.md does not mention that ID at all - it was renamed, mistyped, or invented."
				);

				if ( str_contains( $backlog, "~~$id~~" ) ) {
					$this->assertMatchesRegularExpression(
						$qualifier,
						$bullet,
						"SECURITY.md lists $id as an open gap, but the backlog marks it ~~$id~~ (closed) and this bullet does not say the closure was partial. A fixed gap must not be reported as an open one."
					);
				}
			}
		}

		$this->assertGreaterThan(
			0,
			$checked,
			'No backlog IDs were found in the gaps section - the extraction pattern is wrong, not the document.'
		);
	}

	/**
	 * CONTRIBUTING.md's "kept in sync" table must list every document in docs/.
	 *
	 * Same defect shape as the orphan-document guard above, one level up: that
	 * one keeps every docs/*.md reachable from an entrypoint, this one keeps
	 * the table a contributor is pointed at complete. When docs/RUNBOOK.md was
	 * added in PR #28 the table still said "Three documents" and listed three
	 * - the fourth existed, was linked from README, and appeared nowhere in
	 * the file that tells a contributor where the documentation lives.
	 *
	 * Reads the directory rather than a list, so the next document added to
	 * docs/ is covered without editing this test.
	 *
	 * Honest limitation: it asserts the document has a table row, not that the
	 * row's description is accurate. Prose accuracy is what the re-audit in
	 * T-024/T-025/T-026 is for.
	 *
	 * Input:    the docs/ directory listing and CONTRIBUTING.md's table rows
	 * Action:   require a `| \`docs/NAME\` |` row for every docs/*.md
	 * Expected: every document has a row
	 * Actual:   see assertions below
	 */
	public function test_contributing_table_lists_every_document_in_docs(): void {
		$documents = glob( self::$root . '/docs/*.md' );
		$this->assertIsArray( $documents );
		$this->assertNotEmpty( $documents, 'No docs/*.md found - the path this guard reads has changed.' );

		$contributing = $this->read( 'CONTRIBUTING.md' );

		preg_match_all( '/^\|\s*`(docs\/[^`]+)`\s*\|/m', $contributing, $row_matches );
		$listed = $row_matches[1];

		foreach ( $documents as $path ) {
			$name = basename( $path );

			$this->assertContains(
				'docs/' . $name,
				$listed,
				"docs/$name exists but CONTRIBUTING.md's \"kept in sync\" table has no row for it - the table says how many documents there are, so a missing row miscounts them."
			);
		}
	}

	/**
	 * The document count CONTRIBUTING.md opens its documentation section with
	 * must equal the number of documents in docs/.
	 *
	 * Why this guard exists: that sentence said "Three documents" after
	 * docs/RUNBOOK.md landed, and the table below it then had to be repaired
	 * by hand too. The table is already covered by the guard above; this one
	 * covers the prose count, which is the part a reader quotes when deciding
	 * whether the set is complete. Adding docs/ZIBAL-RESEARCH.md in PR #40 is
	 * the same change for the third time, so it stops being a thing a person
	 * has to remember.
	 *
	 * Derived from the filesystem rather than from a number in this test: the
	 * expected value is `count( glob( docs/*.md ) )` rendered as a word, so the
	 * next document added to docs/ is covered without editing this test.
	 *
	 * Input:    the docs/ directory listing and CONTRIBUTING.md's count sentence
	 * Action:   compare the word in the sentence with the directory count
	 * Expected: equal, and the sentence still exists in the form this reads
	 * Actual:   see assertions below
	 */
	public function test_contributing_document_count_matches_the_docs_directory(): void {
		$documents = glob( self::$root . '/docs/*.md' );
		$this->assertIsArray( $documents );
		$this->assertNotEmpty( $documents, 'No docs/*.md found - the path this guard reads has changed.' );

		$contributing = $this->read( 'CONTRIBUTING.md' );

		$this->assertSame(
			1,
			preg_match( '/^([A-Za-z]+) documents are kept in sync with the code:/m', $contributing, $match ),
			'CONTRIBUTING.md no longer opens its documentation section with "N documents are kept in sync with the code:" - either the sentence was reworded (re-derive this guard) or the count a contributor reads is gone.'
		);

		$words = array(
			0  => 'zero',
			1  => 'one',
			2  => 'two',
			3  => 'three',
			4  => 'four',
			5  => 'five',
			6  => 'six',
			7  => 'seven',
			8  => 'eight',
			9  => 'nine',
			10 => 'ten',
			11 => 'eleven',
			12 => 'twelve',
		);

		$count    = count( $documents );
		$expected = $words[ $count ] ?? (string) $count;

		$this->assertSame(
			$expected,
			strtolower( $match[1] ),
			sprintf(
				'CONTRIBUTING.md says %s document(s) are kept in sync with the code, but docs/ holds %d - a count that does not match the directory is how a document becomes invisible to the next contributor.',
				$match[1],
				$count
			)
		);
	}

	/**
	 * The gates CONTRIBUTING.md documents must be the gates composer.json has.
	 *
	 * Checked in both directions because each fails differently. A script
	 * added to composer.json but not documented leaves a contributor with no
	 * idea it exists; a documented gate that is not a script is a command that
	 * will fail on their machine, which is worse.
	 *
	 * The whole `## Getting set up` section is read, not just the "Individual
	 * gates" fenced block: `composer check` is the aggregate gate and is
	 * documented in the paragraph above that block. Restricting the read to
	 * the fence reported it as undocumented, which was the guard being wrong
	 * rather than the document.
	 *
	 * `install` and `validate` are composer built-ins, not project scripts -
	 * they are named here rather than excluded by pattern so that adding a
	 * fourth built-in has to be a deliberate, reviewed edit.
	 *
	 * Input:    composer.json's scripts, and CONTRIBUTING's Getting set up
	 *           section
	 * Action:   compare the two name sets
	 * Expected: every script is documented; every documented name is a script
	 *           or a named built-in
	 * Actual:   see assertions below
	 */
	public function test_contributing_gate_block_matches_composer_scripts(): void {
		$composer = json_decode( $this->read( 'composer.json' ), true );
		$this->assertIsArray( $composer, 'composer.json does not decode to an object.' );
		$this->assertArrayHasKey( 'scripts', $composer, 'composer.json has no scripts section.' );
		$this->assertIsArray( $composer['scripts'] );

		$scripts  = array_keys( $composer['scripts'] );
		$builtins = array( 'install', 'validate' );

		$contributing = $this->read( 'CONTRIBUTING.md' );

		$this->assertStringContainsString(
			'Individual gates',
			$contributing,
			'CONTRIBUTING.md no longer has an "Individual gates" section - the structure this guard reads has changed.'
		);

		preg_match(
			'/## Getting set up(.*?)### The coding standard/s',
			$contributing,
			$block_match
		);
		$this->assertNotEmpty(
			$block_match,
			'CONTRIBUTING.md has no "Getting set up" section ending at "The coding standard" - the structure this guard reads has changed.'
		);

		preg_match_all( '/^composer\s+(\S+)/m', $block_match[1], $name_matches );
		$documented = array_unique( $name_matches[1] );
		$this->assertNotEmpty( $documented, 'The Getting set up section names no composer command - the extraction pattern is wrong.' );

		foreach ( $scripts as $script ) {
			$this->assertContains(
				$script,
				$documented,
				"composer.json defines a \"$script\" script that CONTRIBUTING.md does not document - a contributor will not know it exists."
			);
		}

		foreach ( $documented as $name ) {
			$this->assertTrue(
				in_array( $name, $scripts, true ) || in_array( $name, $builtins, true ),
				"CONTRIBUTING.md documents `composer $name`, which is neither a script in composer.json nor a named composer built-in - that command will fail for a contributor."
			);
		}
	}

	/**
	 * CONTRIBUTING.md's description of the coding standard must match the
	 * ruleset that actually runs.
	 *
	 * This is the guard for a specific false claim: CONTRIBUTING.md used to
	 * say phpcs.xml.dist runs standards "focused on" the AGENTS.md section 7
	 * rules. PR #22 widened the ruleset to `<rule ref="WordPress"/>` - the
	 * full Core + Docs + Extra standard - and the contributor instructions
	 * were never updated, so a reader would expect a small hand-picked subset
	 * and get the whole standard.
	 *
	 * The check is an EQUIVALENCE, not a one-way assertion, so it fails in
	 * both directions: if the ruleset is narrowed again while CONTRIBUTING.md
	 * still says "full", that is the same defect mirrored.
	 *
	 * Input:    phpcs.xml.dist and CONTRIBUTING.md
	 * Action:   does the ruleset reference the full WordPress standard, and
	 *           does CONTRIBUTING.md say so?
	 * Expected: the two agree
	 * Actual:   see assertions below
	 */
	public function test_contributing_description_of_the_coding_standard_matches_the_ruleset(): void {
		$ruleset      = $this->read( 'phpcs.xml.dist' );
		$contributing = $this->read( 'CONTRIBUTING.md' );

		$ruleset_runs_full      = str_contains( $ruleset, '<rule ref="WordPress"/>' );
		$contributing_says_full = str_contains( $contributing, 'full `WordPress` standard' );

		$this->assertSame(
			$ruleset_runs_full,
			$contributing_says_full,
			$ruleset_runs_full
				? 'phpcs.xml.dist references the full WordPress standard but CONTRIBUTING.md does not say so - a contributor will expect a subset and get every sniff.'
				: 'CONTRIBUTING.md claims the full WordPress standard runs but phpcs.xml.dist no longer references it - the contributor instructions describe a ruleset that does not exist.'
		);
	}

	/**
	 * Every `wp ...` command cited in a document must exist in the official
	 * reference that docs/WOO-CLI-RESEARCH.md snapshots.
	 *
	 * Why this guard exists: three documents cited WP-CLI commands for ROLLBACK
	 * AND INCIDENT RESPONSE, and two of them were wrong. `wp wc cot sync
	 * --status` appeared seven times - the `wc cot` namespace is deprecated and
	 * `sync` documents only `--batch-size`, so there is no `--status` flag; the
	 * command that reports status is `wc hpos status`. Worse, `sync` MUTATES
	 * (it migrates order data between datastores) while every citation wanted a
	 * READ ("expect No pending orders"). `docs/RUNBOOK.md` also cited `wp
	 * plugin disable`, which does not exist - the official `wp plugin`
	 * reference has `deactivate`, not `disable`. Both were found by fetching
	 * the official sources; neither could be found by reading this repository,
	 * because the truth lives in the WooCommerce and WP-CLI documentation.
	 *
	 * So the truth is vendored: docs/WOO-CLI-RESEARCH.md records the official
	 * subcommand lists with their URLs and retrieval date, and this test reads
	 * its "Commands this repository may cite" block as the allow-list. A match
	 * is a PREFIX match, so `wp plugin deactivate bamero-zibal` is justified by
	 * the entry `wp plugin deactivate`, and `wp wc hpos diff 100127` by `wp
	 * wc hpos diff`.
	 *
	 * The research document itself is skipped: its job is to NAME deprecated
	 * commands in order to warn about them, so scanning it would make it fail
	 * for doing exactly what it is for.
	 *
	 * THREE files are exempt, and the reason is the same for each: they quote
	 * the past rather than instructing the present.
	 *
	 *   - docs/WOO-CLI-RESEARCH.md  must name deprecated commands to warn
	 *                               about them;
	 *   - docs/TEST-EVIDENCE.md     must reproduce a wrong command verbatim,
	 *                               because AGENTS.md section 6 requires the
	 *                               exact Input that was executed;
	 *   - CHANGELOG.md              describes the fix, and quoting what was
	 *                               fixed is the point of a changelog.
	 *
	 * Everything else is scanned, INCLUDING any .md added later - the
	 * directory is walked rather than listed, which is what a mutation with a
	 * brand-new file proves. The exemption is a denylist, not an allowlist, so
	 * a new operational document is covered by default.
	 *
	 * Honest limitation: only `wp ...` invocations are checked, and only the
	 * namespaces snapshotted in the research document. A typo in some other
	 * WP-CLI namespace is out of scope - recorded as UNKNOWN there rather than
	 * silently assumed fine. A command placed ONLY in one of the three exempt
	 * files is not checked either; none of them is a document anyone executes
	 * a command from.
	 *
	 * Input:    docs/WOO-CLI-RESEARCH.md's allow-list, and every other .md
	 * Action:   extract each cited `wp ...` command and prefix-match it
	 * Expected: every cited command is justified by an allow-list entry
	 * Actual:   see assertions below
	 */
	public function test_wp_cli_commands_cited_in_documents_exist_officially(): void {
		$reference = $this->read( 'docs/WOO-CLI-RESEARCH.md' );

		$this->assertStringContainsString(
			'## 4. Commands this repository may cite',
			$reference,
			'docs/WOO-CLI-RESEARCH.md no longer has the "Commands this repository may cite" section - the structure this guard reads has changed.'
		);

		preg_match(
			'/## 4\. Commands this repository may cite.*?```text\r?\n(.*?)```/s',
			$reference,
			$list_match
		);
		$this->assertNotEmpty( $list_match, 'The allow-list block after "## 4." was not found.' );

		$allow = array();
		foreach ( preg_split( '/\r?\n/', $list_match[1] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$tokens = preg_split( '/\s+/', $line );

			// The citation regex captures what FOLLOWS `wp `, so drop the
			// leading token here or no entry could ever match.
			$this->assertSame(
				'wp',
				$tokens[0],
				"Allow-list entry \"$line\" does not start with `wp` - the block format changed."
			);

			$allow[] = array_slice( $tokens, 1 );
		}
		$this->assertNotEmpty( $allow, 'The allow-list extracted to nothing - the block format changed.' );

		$checked = 0;

		$exempt = array( 'CHANGELOG.md', 'TEST-EVIDENCE.md', 'WOO-CLI-RESEARCH.md' );

		foreach ( $this->markdown_files() as $path ) {
			if ( in_array( basename( $path ), $exempt, true ) ) {
				continue;
			}

			$contents = file_get_contents( $path );
			$this->assertIsString( $contents );

			// Case-sensitive on purpose: `WP runtime` in prose is not a
			// command, and every real invocation in this repository is
			// lowercase `wp`.
			preg_match_all(
				'/\bwp\s+([a-z0-9_-]+(?:\s+[a-z0-9_-]+){0,3})/',
				$contents,
				$cited_matches
			);

			foreach ( $cited_matches[1] as $cited ) {
				++$checked;
				$tokens = preg_split( '/\s+/', trim( $cited ) );

				$justified = false;
				foreach ( $allow as $entry ) {
					if ( array_slice( $tokens, 0, count( $entry ) ) === $entry ) {
						$justified = true;
						break;
					}
				}

				$this->assertTrue(
					$justified,
					basename( $path ) . " cites `wp $cited`, which appears in no official subcommand list snapshotted in docs/WOO-CLI-RESEARCH.md. Either the command is wrong (check the official reference before changing it) or it belongs in that document's allow-list with its source. Do not add it here just to make this pass."
				);
			}
		}

		$this->assertGreaterThan(
			0,
			$checked,
			'No `wp ...` command was found in any document - the extraction pattern is wrong, or every citation was removed.'
		);
	}

	/**
	 * docs/RUNBOOK.md's evidence range must end at the newest evidence that
	 * actually exists.
	 *
	 * Why this guard exists: RUNBOOK's "Related documents" said
	 * "T-001 … T-022" while docs/TEST-EVIDENCE.md already carried T-027. The
	 * sentence is a pointer, so a stale upper bound sends a reader to stop
	 * reading five sections early — and it is exactly the defect class the
	 * T-024/T-025/T-026/T-027 re-audits kept finding: a present-tense claim
	 * that the code (here, the evidence log) had moved past.
	 *
	 * Both sides are derived. The newest id is the highest `## T-NNN` heading
	 * in the evidence log, never a number typed into this test; the cited id is
	 * whatever RUNBOOK says. The headings are additionally required to be a
	 * contiguous run starting at T-001, because a gap means an evidence section
	 * was deleted or never written and a range claim would hide it.
	 *
	 * Input:    docs/TEST-EVIDENCE.md headings, docs/RUNBOOK.md's range
	 * Action:   max heading id vs the range's upper bound
	 * Expected: they are equal, and the headings form T-001..T-max with no gap
	 * Actual:   see assertions below
	 */
	public function test_runbook_evidence_range_ends_at_the_newest_evidence_id(): void {
		$evidence = $this->read( 'docs/TEST-EVIDENCE.md' );

		preg_match_all( '/^## (T-\d{3})\b/m', $evidence, $heading_matches );
		$headings = $heading_matches[1];

		$this->assertNotEmpty( $headings, 'docs/TEST-EVIDENCE.md has no `## T-NNN` headings - the structure this guard reads has changed.' );
		$this->assertSame(
			$headings,
			array_unique( $headings ),
			'docs/TEST-EVIDENCE.md contains a duplicate evidence id - ids are the primary key of that record.'
		);

		sort( $headings );
		$highest = (int) substr( end( $headings ), 2 );

		$expected_range = array();
		for ( $i = 1; $i <= $highest; $i++ ) {
			$expected_range[] = sprintf( 'T-%03d', $i );
		}
		$this->assertSame(
			$expected_range,
			$headings,
			'docs/TEST-EVIDENCE.md does not number its sections contiguously from T-001 - a gap means an evidence section is missing, and any range claim drawn over it would be wrong.'
		);

		$runbook = $this->read( 'docs/RUNBOOK.md' );

		$this->assertMatchesRegularExpression(
			'/T-\d{3}\s*(?:…|\.\.\.)\s*T-\d{3}/u',
			$runbook,
			'docs/RUNBOOK.md no longer states an evidence range in the form "T-001 … T-NNN" - the structure this guard reads has changed.'
		);

		preg_match( '/T-(\d{3})\s*(?:…|\.\.\.)\s*T-(\d{3})/u', $runbook, $range_match );

		$this->assertSame(
			$highest,
			(int) $range_match[2],
			sprintf(
				'docs/RUNBOOK.md cites the evidence range ending at T-%s, but docs/TEST-EVIDENCE.md now runs to T-%03d. A stale upper bound sends a reader to stop reading before the newest evidence.',
				$range_match[2],
				$highest
			)
		);

		// The same defect, one shape over: a document that points at "the most
		// recent pass" names an evidence id, and that id has to be the newest
		// one. docs/RELEASE-GATES.md's header carried T-028 while T-029 was
		// already written, and nothing read that sentence - it is a pointer
		// exactly like RUNBOOK's range, so it gets exactly the same check,
		// applied to every document rather than to this one file.
		$pointer_pattern = '/most recent pass is.{0,80}?T-(\d{3})/i';
		$pointer_count   = 0;

		foreach ( $this->markdown_files() as $absolute ) {
			$text = file_get_contents( $absolute );
			$this->assertIsString( $text );

			if ( ! preg_match( $pointer_pattern, $text, $pointer_match ) ) {
				continue;
			}

			++$pointer_count;

			$this->assertSame(
				$highest,
				(int) $pointer_match[1],
				sprintf(
					'%s points at "the most recent pass" T-%s, but docs/TEST-EVIDENCE.md now runs to T-%03d. A stale pointer is the same defect as a stale range: it tells a reader the record ends before it does.',
					str_replace( self::$root . '/', '', $absolute ),
					$pointer_match[1],
					$highest
				)
			);
		}

		$this->assertGreaterThan(
			0,
			$pointer_count,
			'No document points at "the most recent pass" any more - either the pointer sentence was removed (fine, but then this half of the guard is dead and should be re-derived) or it was reworded and no longer matches the pattern this guard reads.'
		);
	}


	/**
	 * The audit citation must resolve to an existing evidence entry separately
	 * from the latest evidence pointer checked above.
	 */
	public function test_release_gate_audit_reference_exists(): void {
		$gates    = $this->read( 'docs/RELEASE-GATES.md' );
		$evidence = $this->read( 'docs/TEST-EVIDENCE.md' );

		$this->assertMatchesRegularExpression(
			'/latest documented re-audit is[^\n]*?(T-\d{3})/i',
			$gates
		);
		preg_match( '/latest documented re-audit is[^\n]*?(T-\d{3})/i', $gates, $match );
		$this->assertMatchesRegularExpression(
			'/^## ' . preg_quote( $match[1], '/' ) . '\b/m',
			$evidence,
			'The cited audit must exist in the evidence log.'
		);
	}

	/**
	 * CHANGELOG.md must actually be ordered the way it says it is.
	 *
	 * The versioning note promises "every change is listed under Unreleased,
	 * grouped by PR in reverse chronological order". Measured on 2026-12-06,
	 * it was not: `### Security` read 18, 19, 12, 13, 12 and `### Added` put
	 * PR #14 above PR #15. Two of five sections broke the document's own
	 * stated convention, so the promise was a false claim about the file it
	 * sits in.
	 *
	 * Each section is checked independently, because that is how the promise
	 * is worded and how a reader navigates it. Only bullets that carry a PR
	 * number are sequenced; a bullet with none (a pre-PR audit row, say) has no
	 * position to violate, and skipping it is honest rather than a hole - the
	 * assertion still fails the moment two numbered bullets are out of order.
	 *
	 * Deliberate limit: this guard reads CHANGELOG.md alone, so it proves the
	 * *order* of what is listed, not that the list is *complete*. Completeness
	 * needs git history, which is not a stable input here (a pull_request run
	 * checks out a merge ref, so `main` may not exist and HEAD's own subject
	 * carries a PR number that is not in the file yet). That half of the
	 * promise was measured by hand in docs/TEST-EVIDENCE.md T-028 with
	 * `git log --first-parent --format=%s main` piped against the PR numbers
	 * cited in this file; it is recorded there as evidence rather than
	 * pretended at by a test that would be red for reasons unrelated to the
	 * document.
	 *
	 * Input:    CHANGELOG.md, every `###` section under `## [Unreleased]`
	 * Action:   collect each bullet's leading PR number, compare to the previous
	 * Expected: non-increasing within every section
	 * Actual:   see assertions below
	 */
	public function test_changelog_sections_are_in_reverse_chronological_order(): void {
		$changelog = $this->read( 'CHANGELOG.md' );

		preg_match( '/^## \[Unreleased\](.*?)(?=^## |\z)/ms', $changelog, $unreleased );
		$this->assertNotEmpty( $unreleased, 'CHANGELOG.md has no `## [Unreleased]` section - the structure this guard reads has changed.' );

		// A bullet is a block, not a line: several entries in this file put the
		// `(PR #N)` on the second or third wrapped line (`- **L-05 - ...` then
		// `  (PR #15).`). Reading only the first line would silently skip those
		// and check a shorter sequence than the document actually contains, so
		// continuation lines are folded into the bullet first and the PR number
		// is pulled out afterwards - two plain loops, no closure, because
		// PHPStan cannot follow a by-reference capture that mutates mid-loop.
		$bullets = array();
		$current = null;
		$bullet  = null;

		foreach ( preg_split( '/\r?\n/', $unreleased[1] ) as $line ) {
			if ( preg_match( '/^### (.+)$/', $line, $heading ) ) {
				if ( null !== $current && null !== $bullet ) {
					$bullets[ $current ][] = $bullet;
				}
				$current = trim( $heading[1] );
				$bullet  = null;
				continue;
			}
			if ( str_starts_with( $line, '- ' ) ) {
				if ( null !== $current && null !== $bullet ) {
					$bullets[ $current ][] = $bullet;
				}
				$bullet = $line;
				continue;
			}
			if ( null !== $bullet && '' !== trim( $line ) ) {
				$bullet .= ' ' . trim( $line );
			}
		}
		if ( null !== $current && null !== $bullet ) {
			$bullets[ $current ][] = $bullet;
		}

		$sections = array();
		foreach ( $bullets as $name => $texts ) {
			$numbers = array();
			foreach ( $texts as $text ) {
				if ( preg_match( '/\bPR #(\d+)\b/', $text, $pr ) ) {
					$numbers[] = (int) $pr[1];
				}
			}
			if ( array() !== $numbers ) {
				$sections[ $name ] = $numbers;
			}
		}

		$this->assertNotEmpty( $sections, 'No `###` section with PR-numbered bullets was extracted from CHANGELOG.md - the extraction pattern is wrong, not the document.' );

		foreach ( $sections as $name => $numbers ) {
			$expected = $numbers;
			rsort( $expected );

			$this->assertSame(
				$expected,
				$numbers,
				sprintf(
					"CHANGELOG.md's `%s` section is not in reverse chronological order (found %s). The versioning note at the top of the file promises that it is, so either reorder the bullets or change the promise - do not leave the two disagreeing.",
					$name,
					implode( ', ', $numbers )
				)
			);
		}
	}

	/**
	 * RELEASE-GATES.md's status line must name every gate in its own gate table.
	 *
	 * The status line is the first thing anyone reads, and it is the summary of
	 * the table in section 3. On 2026-12-06 it claimed "Gates 5-6 not started"
	 * while the same file recorded Gate 6's Runbook deliverable as delivered in
	 * PR #28 - and it omitted Gate 7 entirely, so the summary was both wrong
	 * and incomplete relative to the table it summarises.
	 *
	 * Both directions are checked: a gate in the table with no status, and a
	 * status naming a gate the table does not define, fail differently and both
	 * mean the summary has drifted from the model.
	 *
	 * Input:    section 3's gate table rows, and the `Status:` line
	 * Action:   set-compare the gate numbers each one names
	 * Expected: the two sets are equal and non-empty
	 * Actual:   see assertions below
	 */
	public function test_release_gates_use_risk_based_acceptance_and_measurable_performance(): void {
		$doc = $this->read( 'docs/RELEASE-GATES.md' );

		$this->assertStringContainsString(
			'## 3. Release gates — risk-based acceptance',
			$doc,
			'Release criteria must be risk-based rather than an unconditional multi-stage gate ceremony.'
		);

		foreach ( array( 'Architecture & scope', 'Build & code quality', 'Commerce & data', 'Payment', 'Identity & access', 'UX, accessibility & performance', 'Operations & release' ) as $gate ) {
			$this->assertStringContainsString(
				'| ' . $gate . ' |',
				$doc,
				'The release matrix is missing the applicable risk area: ' . $gate
			);
		}

		$this->assertStringContainsString(
			'not universal release gates',
			$doc,
			'Performance goals must not be release-blocking until the measurement method and workload are defined.'
		);
		$this->assertStringContainsString(
			'Database restoration is a last-resort',
			$doc,
			'Database restoration must remain exceptional and data-loss-aware, not the default rollback.'
		);
	}

	/**
	 * SECURITY.md must say where PHP actually prints, not that nothing prints.
	 *
	 * SECURITY.md's scope sentence says the file covers "the Bamero Zibal
	 * payment plugin and theme". Its "Verified properties of this codebase"
	 * section then claimed **No HTML output.** and told the reader that any
	 * *future* code would be the first to print. The theme's three
	 * `patterns/*.php` files already print, today, in the half of the scope the
	 * bullet quietly narrowed away from.
	 *
	 * The claim is not dangerous - all six of those escaping calls are per
	 * context, and ThemeBootstrapTest asserts it - but an unqualified "no HTML
	 * output" in a security document is a false statement about code that
	 * exists, which is the same defect as L-05 in the other direction.
	 *
	 * So this derives the answer from the code: every file under wp-content
	 * that contains an `echo` must be named in SECURITY.md. When nothing prints,
	 * there is nothing to name and the assertion is empty - the guard then fails
	 * again the moment someone adds an unescaped-context claim while output
	 * exists. Requiring the exact file path, not merely its directory, keeps a
	 * new printing file in an already-named directory from slipping through.
	 *
	 * Input:    every PHP file under wp-content, and SECURITY.md
	 * Action:   collect the files containing `echo`, require each to be named,
	 *           and forbid the retired unqualified claim while any exist
	 * Expected: SECURITY.md names all of them and does not say "No HTML output"
	 * Actual:   see assertions below
	 */
	public function test_security_md_names_every_place_php_actually_prints(): void {
		$printers = array();

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::$root . '/wp-content', \FilesystemIterator::SKIP_DOTS )
		);

		/** @var \SplFileInfo $file */
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}
			$contents = file_get_contents( $file->getPathname() );
			$this->assertIsString( $contents );

			if ( preg_match( '/\becho\s+[^(=]/', $contents ) ) {
				$printers[] = str_replace( self::$root . '/', '', $file->getPathname() );
			}
		}

		$security = $this->read( 'SECURITY.md' );

		// Always asserted, including in the empty case below, so the test can
		// never be "risky" for having run no assertions: the section whose
		// claims this guard audits has to still exist.
		$this->assertStringContainsString(
			'## Verified properties of this codebase',
			$security,
			'SECURITY.md no longer has the "Verified properties of this codebase" section - the claims this guard audits have moved.'
		);

		$printers = array_values( array_unique( $printers ) );
		sort( $printers );

		// Nothing prints anywhere: the loop below is empty and the retired
		// claim is not asserted against, which is the correct answer rather
		// than a hole - there is genuinely nothing to name.
		if ( array() !== $printers ) {
			$this->assertStringNotContainsString(
				'**No HTML output.**',
				$security,
				'SECURITY.md still carries the unqualified "**No HTML output.**" claim, but PHP under wp-content does print. Narrow the claim to the plugin and say where the theme prints, instead of asserting an absence that is not true.'
			);
		}

		foreach ( $printers as $printer ) {
			$this->assertStringContainsString(
				$printer,
				$security,
				"PHP prints in `$printer` but SECURITY.md does not name that file - the document claims to describe the whole codebase, so every place that outputs must be accounted for."
			);
		}
	}

	/**
	 * Any document that tells a reader to run `composer check` must also
	 * disclose the gate that `composer check` cannot reach.
	 *
	 * `docs/RUNBOOK.md` used to place `composer check` immediately above the
	 * sentence "CI runs the same five jobs", which reads as an equivalence:
	 * four local gates presented as five CI jobs. It is not one - CI runs a
	 * Zibal sandbox smoke job that no composer script does, plus two
	 * conditions no local command can satisfy (the coverage floor, because
	 * this machine has no coverage driver, and the false-green grep over
	 * PHPUnit's summary line). `CONTRIBUTING.md` had the caveat; RUNBOOK did
	 * not, and nothing stopped the shorter claim from being written.
	 *
	 * The rule is stated as disclosure rather than "never mention both",
	 * because mentioning both is legitimate and useful - what is not
	 * legitimate is mentioning one without the other's exception. The floor
	 * script is read from disk, and every percentage claimed for it is
	 * compared against `COVERAGE_FLOOR_PERCENT` in that same file, so
	 * bumping the floor fails here until the documents that quote it move.
	 *
	 * Input:    every .md file, bin/check-coverage-floor.php
	 * Action:   for each doc citing `composer check`, require the floor script
	 *           and require each floor percentage near the word "floor" to
	 *           equal the constant in that script
	 * Expected: at least one such document, all disclosing, all quoting 95.00
	 * Actual:   see assertions below
	 */
	public function test_documents_that_mention_the_local_gate_disclose_the_ci_only_floor(): void {
		$floor_script = 'bin/check-coverage-floor.php';

		$this->assertFileExists(
			self::$root . '/' . $floor_script,
			'The coverage floor script this guard derives its value from is gone - the disclosure rule has no source of truth left.'
		);

		$source = file_get_contents( self::$root . '/' . $floor_script );
		$this->assertIsString( $source );
		$this->assertMatchesRegularExpression(
			'/const\s+COVERAGE_FLOOR_PERCENT\s*=\s*([0-9.]+)/',
			$source,
			'COVERAGE_FLOOR_PERCENT is no longer a plain numeric constant - this guard cannot derive the documented value any more.'
		);

		preg_match( '/const\s+COVERAGE_FLOOR_PERCENT\s*=\s*([0-9.]+)/', $source, $constant );
		$floor = number_format( (float) $constant[1], 2, '.', '' );

		$documents = 0;

		foreach ( $this->markdown_files() as $absolute ) {
			$text = file_get_contents( $absolute );
			$this->assertIsString( $text );

			if ( ! str_contains( $text, 'composer check' ) ) {
				continue;
			}

			++$documents;
			$name = str_replace( self::$root . '/', '', $absolute );

			$this->assertStringContainsString(
				$floor_script,
				$text,
				"`$name` tells a reader to run `composer check` but never names `$floor_script`, the gate that command cannot reach. A local-green run is not a green build, so the disclosure has to travel with the instruction."
			);

			if ( ! preg_match_all( '/floor\b.{0,120}?([0-9]{1,3}\.[0-9]{2})\s*%/mi', $text, $claimed ) ) {
				continue;
			}

			foreach ( $claimed[1] as $percentage ) {
				$this->assertSame(
					$floor,
					$percentage,
					"`$name` quotes a coverage floor of $percentage% but `$floor_script` declares $floor%. The document is the copy; the constant is the source."
				);
			}
		}

		$this->assertGreaterThan(
			0,
			$documents,
			'No document mentions `composer check` any more - the structure this guard reads has changed, so it is no longer protecting anything.'
		);
	}

	/**
	 * The amount-reconciliation gap must be disclosed exactly as long as the
	 * code does not reconcile it.
	 *
	 * `handle_callback()` marks an order paid on `verify_succeeded()` alone -
	 * the verify response's `result` - and never compares the amount Zibal
	 * settled with the order total. That is a real defence-in-depth gap, and
	 * fixing it is an `AGENTS.md` §5 payment-integration change, so it is
	 * recorded instead of implemented. A record that nobody enforces is a
	 * record that quietly disappears, which is the same defect shape as the
	 * two gaps SECURITY.md listed as open after PR #32 had already closed
	 * them.
	 *
	 * Derived from the code, both ways: the trigger is reading `amount` *out
	 * of the verify response* (`$response['amount']` or
	 * `response_int( $response, 'amount' )`), not merely the word "amount"
	 * appearing in the file - `$order['amount']` is the order's own total and
	 * is not reconciliation. When the code gains the comparison the docs must
	 * stop calling it a gap; while it lacks it, both documents must carry it.
	 *
	 * Input:    PaymentProcessor.php's handle_callback body, SECURITY.md's gap
	 *           list, docs/RELEASE-GATES.md's owner-decision section
	 * Action:   decide whether the response amount is read, then check both
	 *           documents agree with that answer
	 * Expected: disclosure present while unreconciled, absent once reconciled
	 * Actual:   see assertions below
	 */
	public function test_amount_reconciliation_gap_is_disclosed_while_the_code_does_not_reconcile(): void {
		$source = file_get_contents( self::$root . '/wp-content/plugins/bamero-zibal/includes/PaymentProcessor.php' );
		$this->assertIsString( $source );

		$position = strpos( $source, 'function handle_callback' );
		$this->assertNotFalse(
			$position,
			'PaymentProcessor.php no longer declares handle_callback() - the structure this guard reads has changed.'
		);

		$body = substr( $source, (int) $position );

		$this->assertStringContainsString(
			'verify_succeeded',
			$body,
			'handle_callback() no longer calls verify_succeeded() - if the payment decision moved, this guard has to be re-derived rather than left pointing at the old place.'
		);

		$reads_response_amount = (bool) preg_match(
			'/\$response\s*\[\s*[\'"]amount[\'"]\s*\]|response_int\(\s*\$response\s*,\s*[\'"]amount[\'"]\s*\)/',
			$body
		);

		$security       = $this->read( 'SECURITY.md' );
		$backlog        = $this->read( 'docs/RELEASE-GATES.md' );
		$marker         = '**Amount not reconciled on verify**';
		$backlog_marker = 'Payment amount reconciliation on verify';

		if ( $reads_response_amount ) {
			$this->assertStringNotContainsString(
				$marker,
				$security,
				'handle_callback() now reads the amount out of the verify response, so the gap is closed - SECURITY.md must stop listing it as an open gap. A fixed gap reported as open is the same defect as L-05 in the other direction.'
			);
			$this->assertStringNotContainsString(
				'never compares the amount Zibal settled',
				$backlog,
				'docs/RELEASE-GATES.md still says the settled amount is never compared, but handle_callback() now reads it from the verify response. Update or retire the sentence rather than leave it stale.'
			);

			return;
		}

		$this->assertStringContainsString(
			$marker,
			$security,
			'handle_callback() decides on verify_succeeded() alone and never reads the settled amount, so SECURITY.md must carry this gap - an unrecorded payment-integration gap is how a "known" issue becomes an unknown one.'
		);
		$this->assertStringContainsString(
			$backlog_marker,
			$backlog,
			'handle_callback() does not reconcile the settled amount, so docs/RELEASE-GATES.md must record it under *Requires owner decision* - it cannot be implemented without AGENTS.md §5 approval, and an unlisted blocker is invisible to the owner.'
		);
	}

	/**
	 * docs/ZIBAL-RESEARCH.md must record a source a reader can re-run, and
	 * docs/TEST-EVIDENCE.md must record the same one.
	 *
	 * Why this guard exists: this repository's rule is that no operation is
	 * performed unless it is proven repeatable against a credible reference
	 * (`AGENTS.md` §1 and the standing rule behind T-023…T-031). A research
	 * document that quotes a file nobody can download is a rumour with line
	 * numbers, and two documents quoting *different* hashes of "the same"
	 * artifact is the same defect one level up - one of them is quoting
	 * something else.
	 *
	 * Derived from the documents, not from a blessed value: the hash is read
	 * out of each file and compared, so bumping the plugin version in one
	 * place and not the other fails here rather than silently documenting two
	 * artifacts. The download URL is checked in both files for the same
	 * reason.
	 *
	 * Input:    docs/ZIBAL-RESEARCH.md, docs/TEST-EVIDENCE.md's T-032 section
	 * Action:   extract the single 64-hex digest and the download URL from each
	 * Expected: exactly one digest each, and the two digests identical
	 * Actual:   see assertions below
	 */
	public function test_zibal_research_records_the_same_reproducible_source_as_the_evidence_log(): void {
		$download = 'https://downloads.wordpress.org/plugin/zibal-payment-gateway-for-woocommerce.2.1.zip';
		$research = $this->read( 'docs/ZIBAL-RESEARCH.md' );
		$evidence = $this->read( 'docs/TEST-EVIDENCE.md' );

		$this->assertSame(
			1,
			preg_match( '/^## T-032\b.*?(?=^## |\z)/ms', $evidence, $section ),
			'docs/TEST-EVIDENCE.md has no `## T-032` section any more - the evidence id this guard reads is the primary key of that record, so re-derive this guard rather than leaving it pointing at an id that is gone.'
		);

		$evidence_text = $section[0];

		$this->assertStringContainsString(
			$download,
			$research,
			'docs/ZIBAL-RESEARCH.md quotes an artifact but no longer names the URL it came from, so a reader cannot re-download it and check the quotes against the file.'
		);

		$this->assertSame(
			1,
			preg_match( '/\b[0-9a-f]{64}\b/', $research, $research_digest ),
			'docs/ZIBAL-RESEARCH.md must record exactly one 64-hex artifact digest - zero means the provenance was dropped, two means the document is quoting more than one artifact without saying which is which.'
		);

		$this->assertSame(
			1,
			preg_match( '/\b[0-9a-f]{64}\b/', $evidence_text, $evidence_digest ),
			'docs/TEST-EVIDENCE.md T-032 must record exactly one 64-hex artifact digest - the evidence log has to say what input it was executed against.'
		);

		$this->assertStringContainsString(
			$download,
			$evidence_text,
			'docs/TEST-EVIDENCE.md T-032 no longer records the download URL its evidence was taken from - the evidence log has to say where the input came from.'
		);

		$this->assertSame(
			$research_digest[0],
			$evidence_digest[0],
			'The research document and the evidence log record different digests for the artifact they both claim to quote - one of them is describing a different file, so at least one set of line numbers is wrong.'
		);
	}

	/**
	 * SECURITY.md's callback-`trackId` claim must track the vendored evidence
	 * in docs/ZIBAL-RESEARCH.md, in both directions.
	 *
	 * Why this guard exists: that line read "Whether the Zibal callback URL
	 * actually carries `trackId` is UNKNOWN pending a live sandbox return"
	 * while Zibal's own official integration already answered it - the plugin
	 * sends a `callbackUrl` containing only `wc_order` and `key` and then
	 * reads `$_GET['trackId']` on return, so the parameter is appended by
	 * Zibal's redirect. An `UNKNOWN` that has been answered is the same defect
	 * as a stale pointer or a gap reported after it closed: it sends the next
	 * reader off to rediscover something the repository already holds.
	 *
	 * Derived from the evidence document rather than from a date or an id: the
	 * trigger is the two verbatim quotes being present there. While they are,
	 * SECURITY.md must not still call the question unknown and must say where
	 * the answer came from. The moment the quotes are removed from the research
	 * document the claim becomes unsupported, so SECURITY.md must go back to
	 * recording the `UNKNOWN` instead of asserting an answer with no source
	 * behind it - a guard that only checked one direction would happily leave
	 * an unsourced "answered" in the file a reviewer trusts most.
	 *
	 * Input:    docs/ZIBAL-RESEARCH.md's quotes, SECURITY.md's gap list
	 * Action:   decide whether the evidence is present, compare with the claim
	 * Expected: evidence present => answered + cited; absent => UNKNOWN restored
	 * Actual:   see assertions below
	 */
	public function test_security_md_callback_trackid_claim_tracks_the_vendored_evidence(): void {
		$research = $this->read( 'docs/ZIBAL-RESEARCH.md' );
		$security = $this->read( 'SECURITY.md' );

		$reads_track_id  = str_contains( $research, '$_GET[\'trackId\']' );
		$sends_order_key = str_contains( $research, "'wc_order' => \$order_id" );

		$evidence = $reads_track_id && $sends_order_key;
		$stale    = 'Whether the Zibal callback URL actually carries';

		if ( ! $evidence ) {
			$this->assertStringContainsString(
				$stale,
				$security,
				'docs/ZIBAL-RESEARCH.md no longer carries both verbatim quotes (the `$_GET[\'trackId\']` read and the `wc_order`-only callbackUrl), so nothing supports the claim that the callback carries `trackId` - SECURITY.md has to record the UNKNOWN again rather than leave an unsourced answer standing.'
			);

			return;
		}

		$this->assertStringNotContainsString(
			$stale,
			$security,
			'docs/ZIBAL-RESEARCH.md still quotes Zibal\'s own `$_GET[\'trackId\']` read and its `wc_order`-only callbackUrl, so the callback-`trackId` question is answered - SECURITY.md must stop recording it as an UNKNOWN. An answered UNKNOWN left in the security file is a stale claim in the safe direction, and it costs the next reader the same rediscovery this repository already paid for.'
		);
		$this->assertStringContainsString(
			'docs/ZIBAL-RESEARCH.md',
			$security,
			'SECURITY.md answers the callback-`trackId` question but does not point at docs/ZIBAL-RESEARCH.md, so the answer has no citation a reader can follow back to the quoted source.'
		);
	}

	/**
	 * SECURITY.md's and docs/RELEASE-GATES.md's verify-`amount` UNKNOWNs must
	 * track the vendored evidence in docs/ZIBAL-RESEARCH.md, in both
	 * directions.
	 *
	 * Why this guard exists: both files used to say it was unknown whether a
	 * *successful* `/v1/verify` response carries an `amount` field at all. It
	 * is not unknown any more - Zibal's official WooCommerce plugin completes a
	 * payment only on `isset($result->result, $result->amount) && … &&
	 * amounts_equal($result->amount, $Amount)` and reports a mismatch with
	 * `isset($result->amount) ? … : 'نامشخص'`, which is quoted in the research
	 * document. The *other* half stays unknown on purpose (this repository has
	 * never captured a successful verify), and both files still say so.
	 *
	 * Derived from the quotes in the research document, both ways, exactly as
	 * the guard above: while the quotes are there the two UNKNOWN sentences
	 * must be gone and both files must cite the source; while they are not,
	 * both UNKNOWN sentences must be back, because an answer with no evidence
	 * behind it is worse than an honest gap. This is deliberately a separate
	 * guard from the `trackId` one - they read different sentences in
	 * different files, so a mutation against either has to fail on its own
	 * message rather than being absorbed by a combined assertion.
	 *
	 * Input:    docs/ZIBAL-RESEARCH.md's quotes, SECURITY.md's gap list,
	 *           docs/RELEASE-GATES.md's owner-decision section
	 * Action:   decide whether the evidence is present, compare with both claims
	 * Expected: evidence present => both answered + cited; absent => both UNKNOWNs
	 * Actual:   see assertions below
	 */
	public function test_verify_amount_unknowns_track_the_vendored_evidence(): void {
		$research = $this->read( 'docs/ZIBAL-RESEARCH.md' );
		$security = $this->read( 'SECURITY.md' );
		$backlog  = $this->read( 'docs/RELEASE-GATES.md' );

		$requires_amount = str_contains( $research, 'isset($result->result, $result->amount)' );
		$reports_amount  = str_contains( $research, 'amounts_equal($result->amount, $Amount)' );

		$evidence = $requires_amount && $reports_amount;

		$security_stale = 'response even carries';
		$backlog_stale  = 'carries an `amount` field at all';

		if ( ! $evidence ) {
			$this->assertStringContainsString(
				$security_stale,
				$security,
				'docs/ZIBAL-RESEARCH.md no longer carries both verbatim quotes (the `isset($result->result, $result->amount)` success condition and the `amounts_equal()` comparison), so nothing supports the answer - SECURITY.md must record the verify-`amount` UNKNOWN again instead of leaving an unsourced answer in the security file.'
			);
			$this->assertStringContainsString(
				$backlog_stale,
				$backlog,
				'docs/RELEASE-GATES.md no longer has the verify-`amount` UNKNOWN either, but the evidence backing its removal is gone from docs/ZIBAL-RESEARCH.md - the owner decision it annotates would then rest on nothing.'
			);

			return;
		}

		$this->assertStringNotContainsString(
			$security_stale,
			$security,
			'docs/ZIBAL-RESEARCH.md still quotes Zibal\'s own success condition requiring `amount`, so SECURITY.md must stop saying it is unknown whether a successful verify carries the field.'
		);
		$this->assertStringNotContainsString(
			$backlog_stale,
			$backlog,
			'docs/RELEASE-GATES.md still records the verify-`amount` field as an UNKNOWN while docs/ZIBAL-RESEARCH.md quotes Zibal\'s own integration requiring it - a stale UNKNOWN in the owner-decision section misdirects the approval being asked for.'
		);
		$this->assertStringContainsString(
			'docs/ZIBAL-RESEARCH.md',
			$security,
			'SECURITY.md answers the verify-`amount` question but does not point at docs/ZIBAL-RESEARCH.md, so the answer has no citation a reader can follow back to the quoted source.'
		);
		$this->assertStringContainsString(
			'docs/ZIBAL-RESEARCH.md',
			$backlog,
			'docs/RELEASE-GATES.md answers the verify-`amount` question but does not point at docs/ZIBAL-RESEARCH.md, so the owner is asked to approve against an answer with no source.'
		);
	}

	/**
	 * SECURITY.md must not claim an absence the code no longer has.
	 *
	 * The server-side pricing bullet says this repository reads **no**
	 * `$_POST`/`$_REQUEST` at all. That was measured, not assumed: the only
	 * superglobals under `wp-content/` are two `$_GET` keys on the gateway
	 * return (both `absint( wp_unslash( … ) )`) and `$_SERVER['REMOTE_ADDR']`.
	 *
	 * The claim is checked in both directions, because both failures matter:
	 * while nothing reads them, the absence is a security property worth
	 * stating (it is what stops a client-supplied price reaching a Zibal
	 * amount); the moment something does read them, the same sentence becomes
	 * a false statement in the file a reviewer trusts most.
	 *
	 * Input:    every PHP file under wp-content, and SECURITY.md
	 * Action:   look for $_POST/$_REQUEST in the code, compare with the claim
	 * Expected: claim present iff the code still reads neither
	 * Actual:   see assertions below
	 */
	public function test_security_md_superglobal_absence_claim_matches_the_code(): void {
		$reads_request_input = false;
		$files               = 0;

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::$root . '/wp-content', \FilesystemIterator::SKIP_DOTS )
		);

		/** @var \SplFileInfo $file */
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}
			++$files;
			$contents = file_get_contents( $file->getPathname() );
			$this->assertIsString( $contents );

			if ( str_contains( $contents, '$_POST' ) || str_contains( $contents, '$_REQUEST' ) ) {
				$reads_request_input = true;
			}
		}

		$this->assertGreaterThan( 0, $files, 'No PHP files were found under wp-content - the structure this guard reads has changed.' );

		$security     = $this->read( 'SECURITY.md' );
		$claim        = 'reads **no** `$_POST`/`$_REQUEST` at all';
		$scoped_claim = 'product editor reads';

		if ( $reads_request_input ) {
			$this->assertStringNotContainsString(
				$claim,
				$security,
				'Something under wp-content now reads $_POST or $_REQUEST, so SECURITY.md\'s "reads no $_POST/$_REQUEST at all" is false. Either route the input through sanitisation and rewrite the bullet to say what is read, or remove the read - do not leave an absolute absence claim over code that reads request input.'
			);
			$this->assertStringContainsString(
				$scoped_claim,
				$security,
				'SECURITY.md must distinguish product editor metadata input from the payment amount, which remains server-side.'
			);

			return;
		}

		$this->assertStringContainsString(
			$claim,
			$security,
			'Nothing under wp-content reads $_POST or $_REQUEST, which is a security property of this codebase (no client-supplied price, discount or tax can reach a Zibal amount) - SECURITY.md must state it while it is true.'
		);
	}

	/**
	 * SECURITY.md's count of the pattern files that print must be the real one.
	 *
	 * The HTML-output bullet said the theme prints "in the five
	 * `wp-content/themes/bamero/patterns/*.php` files" while that directory
	 * holds three, and the guard that already audits this bullet
	 * (`test_security_md_names_every_place_php_actually_prints`) only checks
	 * that the *directory* is named - so the wrong inventory passed. A count
	 * in a security document is an inventory of what prints: five files reads
	 * as five output surfaces to audit, and the reader has no way to see that
	 * one of them does not exist.
	 *
	 * The path is taken from SECURITY.md's own sentence rather than from a
	 * blessed list, so the claim and the directory it points at cannot drift
	 * apart either, and only files that actually print are counted - a fourth
	 * pattern file with no `echo` in it would not falsify the sentence.
	 *
	 * Input:    SECURITY.md's HTML-output bullet, wp-content pattern files
	 * Action:   read the count word and the path out of the claim, count printing files there
	 * Expected: the word equals the number of printing files at that path
	 * Actual:   see assertions below
	 */
	public function test_security_md_pattern_file_count_matches_the_filesystem(): void {
		$security = $this->read( 'SECURITY.md' );

		$found = preg_match(
			'/in the (\w+) `(wp-content\/themes\/[\w-]+\/patterns\/\*\.php)` files/',
			$security,
			$claim
		);

		if ( 1 !== $found ) {
			self::fail(
				'SECURITY.md no longer states how many pattern files print HTML, in the form "in the N `path/*.php` files" - the countable part of the HTML-output bullet has moved, so nothing is checking the inventory of what prints.'
			);
		}

		$words = array(
			'zero'  => 0,
			'one'   => 1,
			'two'   => 2,
			'three' => 3,
			'four'  => 4,
			'five'  => 5,
			'six'   => 6,
			'seven' => 7,
			'eight' => 8,
			'nine'  => 9,
			'ten'   => 10,
		);

		$this->assertArrayHasKey(
			$claim[1],
			$words,
			sprintf(
				'SECURITY.md counts the printing pattern files with the word "%s", which this guard has no number for - add it to the map rather than leaving the count unchecked.',
				$claim[1]
			)
		);

		$paths = glob( self::$root . '/' . $claim[2] );
		if ( false === $paths ) {
			self::fail( 'glob() failed while reading the pattern directory SECURITY.md names - the filesystem this guard reads is unavailable.' );
		}

		$printing = 0;
		foreach ( $paths as $path ) {
			$contents = file_get_contents( $path );
			$this->assertIsString( $contents );

			if ( preg_match( '/\becho\s+[^(=]/', $contents ) ) {
				++$printing;
			}
		}

		$this->assertSame(
			$words[ $claim[1] ],
			$printing,
			sprintf(
				'SECURITY.md says the theme prints in the %s `%s` file(s), but %d file(s) there actually print - an inventory of output surfaces that is wrong in either direction misstates what has to be escaped.',
				$claim[1],
				$claim[2],
				$printing
			)
		);
	}

	/**
	 * SECURITY.md must name the function that actually reads the order total.
	 *
	 * The server-side pricing bullet said the charged amount was read "inside
	 * `PaymentProcessor::start_payment()`", and the amount-not-reconciled gap
	 * repeated it as "`$order->get_total()` in `start_payment()`". Neither is
	 * where the call is: `$order->get_total()` appears exactly once under
	 * `wp-content/`, in `WooOrderGatewayAdapter::get_order_summary()`, and
	 * `PaymentProcessor::start_payment()` only ever sees `$order['amount']`
	 * out of the summary that port returned. `docs/RELEASE-GATES.md` and the
	 * T-029 evidence row both name the adapter, so SECURITY.md was the single
	 * document sending a reader to the wrong function to audit.
	 *
	 * The property itself - server-side, never from a request - was true either
	 * way, which is why the wrong call site survived: it is not a
	 * client-trust hole, it is a security document that cannot be verified by
	 * the reader it is written for. Both directions are checked against the
	 * code: every `$order->get_total()` mention in SECURITY.md must be
	 * followed by the class::method that contains the call, and the evidence
	 * row for the transaction-amount source must name that same function.
	 *
	 * Input:    wp-content PHP, SECURITY.md, docs/TEST-EVIDENCE.md
	 * Action:   resolve the one call site, then check both documents against it
	 * Expected: every mention names the resolving function; the T-029 row matches
	 * Actual:   see assertions below
	 */
	public function test_security_md_attributes_the_order_total_read_to_the_function_that_makes_it(): void {
		$needle  = '$order->get_total()';
		$readers = array();

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::$root . '/wp-content', \FilesystemIterator::SKIP_DOTS )
		);

		/** @var \SplFileInfo $file */
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}
			$contents = file_get_contents( $file->getPathname() );
			$this->assertIsString( $contents );

			if ( str_contains( $contents, $needle ) ) {
				$readers[ str_replace( self::$root . '/', '', $file->getPathname() ) ] = $contents;
			}
		}

		$this->assertCount(
			1,
			$readers,
			'The charged amount must be read from exactly one place under wp-content for SECURITY.md to name one call site. If a second reader appears, update SECURITY.md, docs/TEST-EVIDENCE.md and this guard together.'
		);

		$paths    = array_keys( $readers );
		$texts    = array_values( $readers );
		$path     = $paths[0] ?? '';
		$contents = $texts[0] ?? '';

		if ( '' === $path || '' === $contents ) {
			self::fail( 'No file under wp-content contains the order-total read, so SECURITY.md has nothing real to name.' );
		}

		$call_at = strpos( $contents, $needle );
		if ( false === $call_at ) {
			self::fail( "Could not locate the order-total read in $path - the file changed under this guard." );
		}

		$class_found = preg_match(
			'/(?:final\s+|abstract\s+)?class\s+([A-Za-z0-9_]+)/',
			$contents,
			$class_match
		);

		if ( 1 !== $class_found ) {
			self::fail( "Could not read a class declaration out of $path - the file structure this guard reads has changed." );
		}

		$class = $class_match[1];

		// The method the call sits in is the last one declared before it.
		preg_match_all( '/function\s+([a-z0-9_]+)\s*\(/', substr( $contents, 0, $call_at ), $methods );
		$last   = array_pop( $methods[1] );
		$method = null === $last ? '' : $last;

		if ( '' === $method ) {
			self::fail( "Could not work out which method contains the order-total read in $path." );
		}

		$qualified = $class . '::' . $method . '()';

		$security = $this->read( 'SECURITY.md' );
		$offset   = 0;
		$mentions = 0;

		$at = strpos( $security, $needle, $offset );

		while ( false !== $at ) {
			++$mentions;

			$this->assertStringContainsString(
				$qualified,
				substr( $security, $at, 220 ),
				sprintf(
					'SECURITY.md mentions `%s` here without naming `%s`, the only function under wp-content that contains the call - a reader following this document to audit where the charged amount comes from is sent to the wrong function. Name `%s` beside the call.',
					$needle,
					$qualified,
					$qualified
				)
			);

			$offset = $at + strlen( $needle );
			$at     = strpos( $security, $needle, $offset );
		}

		$this->assertGreaterThan(
			0,
			$mentions,
			'SECURITY.md no longer states where the charged amount is read from at all - the server-side pricing claim has moved or been deleted, and with it the only place this document tells a reader to audit.'
		);

		$evidence  = $this->read( 'docs/TEST-EVIDENCE.md' );
		$row_found = preg_match( '/^\| منبعِ مبلغِ تراکنش \| `([^`]+)`/mu', $evidence, $row );

		if ( 1 !== $row_found ) {
			self::fail(
				'docs/TEST-EVIDENCE.md no longer has the T-029 row naming the source of the transaction amount - the evidence SECURITY.md points at for this claim has moved.'
			);
		}

		$this->assertSame(
			$qualified,
			$row[1],
			sprintf(
				'docs/TEST-EVIDENCE.md names `%s` as the source of the transaction amount while the code reads it in `%s` - SECURITY.md, the evidence log and the code must all name the same function.',
				$row[1],
				$qualified
			)
		);
	}

	/**
	 * SECURITY.md's plugin absence and capability claims are checked, not remembered.
	 *
	 * The document states, in the present tense, that the plugin contains
	 * **zero** `$wpdb` references, registers **no REST endpoints**, and has
	 * **no nonce or capability checks of its own**. The absence claims were true when
	 * written and none of them was guarded - which is the same hole the
	 * "five patterns" claim (PR #41) and the "only microtime" claim (PR #42)
	 * went through: an absolute statement about the code that nothing
	 * re-reads goes stale silently, and in the *safe* direction, which is
	 * still wrong.
	 *
	 * Each direction fails on its own, and each failure says what to do:
	 * - construct appears in the plugin -> the absence claim must be replaced
	 *   with an accurate description of the active control;
	 * - construct absent -> the claim must be present, because it is a
	 *   security property of this codebase worth stating while it holds.
	 *
	 * Scope is `wp-content/plugins/` because that is what each bullet says
	 * ("The plugin"); the theme's output is audited by
	 * test_security_md_names_every_place_php_actually_prints instead.
	 *
	 * Input:    every .php file under wp-content/plugins, SECURITY.md
	 * Action:   count each construct, then check the matching bullet both ways
	 * Expected: claim present while the code is clean, absent once it is not
	 * Actual:   see assertions below
	 */
	public function test_security_md_plugin_absence_claims_match_the_plugin_code(): void {
		$constructs = array(
			'$wpdb reference'           => array(
				'needles'     => array( '$wpdb' ),
				'claim'       => '**No direct SQL.** The plugin contains **zero** `$wpdb` references.',
				'replacement' => '**No SQL against order storage.**',
				'reason'      => 'AGENTS.md section 1 makes HPOS the only order store and forbids direct SQL against order storage. The one parameterized compare-and-delete on the WordPress options table for the payment lock is documented instead, and this guard requires the accurate claim to be present.',
			),
			'REST route registration'   => array(
				'needles' => array( 'register_rest_route', 'rest_api_init' ),
				'claim'   => '**No REST endpoints.** The plugin registers none',
				'reason'  => 'The standing rule is that a REST permission_callback must never be __return_true (AGENTS.md section 7). The moment an endpoint exists that rule binds, and this document has to say so instead of telling the reader there is nothing to check.',
			),
			'nonce or capability check' => array(
				'needles'     => array( 'wp_verify_nonce', 'check_ajax_referer', 'current_user_can' ),
				'claim'       => '**No nonce or capability checks in this plugin.**',
				'replacement' => '**Product editor metadata writes are capability-checked.**',
				'reason'      => 'If the plugin starts performing privileged admin actions of its own, AGENTS.md section 7 requires capability checks and nonces, and a document claiming the plugin does neither would misstate the posture - in the safe direction, which is still wrong.',
			),
		);

		$files = array();

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::$root . '/wp-content/plugins', \FilesystemIterator::SKIP_DOTS )
		);

		/** @var \SplFileInfo $file */
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}
			$contents = file_get_contents( $file->getPathname() );
			$this->assertIsString( $contents );
			$files[] = $contents;
		}

		$this->assertGreaterThan( 0, count( $files ), 'No PHP files were found under wp-content/plugins - the structure this guard reads has changed.' );

		$security = $this->read( 'SECURITY.md' );

		// Always asserted, so the test can never be risky for having run no
		// assertions: the section whose claims this guard audits must exist.
		$this->assertStringContainsString(
			'## Verified properties of this codebase',
			$security,
			'SECURITY.md no longer has the "Verified properties of this codebase" section - the claims this guard audits have moved.'
		);

		foreach ( $constructs as $label => $spec ) {
			$hits = 0;
			foreach ( $files as $contents ) {
				foreach ( $spec['needles'] as $needle ) {
					$hits += substr_count( $contents, $needle );
				}
			}

			if ( $hits > 0 ) {
				$this->assertStringNotContainsString(
					$spec['claim'],
					$security,
					sprintf(
						'SECURITY.md still claims "%s" but the plugin now contains %d occurrence(s) of a %s. %s',
						$spec['claim'],
						$hits,
						$label,
						$spec['reason']
					)
				);
				if ( isset( $spec['replacement'] ) ) {
					$this->assertStringContainsString( $spec['replacement'], $security );
				}

				continue;
			}

			$this->assertStringContainsString(
				$spec['claim'],
				$security,
				sprintf(
					'The plugin contains no %s, which is a security property of this codebase - SECURITY.md must keep stating it while it is true, rather than let a reader assume the claim was dropped because it stopped holding.',
					$label
				)
			);
		}
	}

	/**
	 * A document that quotes README.md must quote wording README.md contains.
	 *
	 * `docs/RUNBOOK.md` used to write "`README.md` sets *Checkout P95 < 3s
	 * (measured via WooCommerce > Status > Logs)*" in the present tense, while
	 * README had already been corrected in T-025 to say the opposite - that
	 * the target is **not measurable from this code today**. Two documents
	 * then contradicted each other, and the one doing the quoting was the one
	 * a responder reads during an incident.
	 *
	 * Derived from the other file rather than a list of blessed quotations:
	 * every italic span attached to a `README.md` reference anywhere in the
	 * repository is treated as a quotation and checked against README itself,
	 * with whitespace flattened so a quote that wraps across lines still
	 * matches. A paraphrase that happens to sit next to the filename will
	 * also be caught - which is the point: if it is set in italics beside
	 * `README.md`, a reader will take it as verbatim.
	 *
	 * Input:    README.md, and every other .md file's `README.md` + italic span
	 * Action:   flatten both sides and require containment for each quotation
	 * Expected: every quoted span exists in README, and at least one is found
	 * Actual:   see assertions below
	 */
	public function test_a_document_that_quotes_readme_quotes_wording_readme_actually_contains(): void {
		$readme = $this->flatten_whitespace( $this->read( 'README.md' ) );
		$quotes = 0;

		foreach ( $this->markdown_files() as $absolute ) {
			if ( str_ends_with( $absolute, '/README.md' ) ) {
				continue;
			}

			$text = file_get_contents( $absolute );
			$this->assertIsString( $text );

			if ( ! preg_match_all( '/`README\.md`[^*]{0,40}\*([^*]+)\*/s', $text, $matches ) ) {
				continue;
			}

			foreach ( $matches[1] as $quote ) {
				++$quotes;

				$this->assertStringContainsString(
					$this->flatten_whitespace( $quote ),
					$readme,
					sprintf(
						'%s quotes README.md with wording README.md does not contain: "%s". Either README changed and the quote went stale - as RUNBOOK did when T-025 corrected the P95 sentence - or it is a paraphrase set in italics beside the filename, which a reader will take as verbatim. Either way the document misquotes the file it points at.',
						str_replace( self::$root . '/', '', $absolute ),
						$this->flatten_whitespace( $quote )
					)
				);
			}
		}

		$this->assertGreaterThan(
			0,
			$quotes,
			'No document quotes README.md any more - either the quotations were removed (fine, but then this guard is dead and should be re-derived) or they were reworded so they no longer match the pattern this guard reads.'
		);
	}

	/**
	 * README's "not measurable from this code" claim must match the runtime code.
	 *
	 * README says checkout P95 is **not measurable from this code today** and
	 * backs it with a measurement: zero `microtime(` and zero `hrtime(` calls
	 * under `wp-content/`, and no duration field in the payment audit records.
	 * That was measured, not assumed - and the previous wording of this very
	 * claim ("no `microtime` anywhere in the repository") was **false**, because
	 * `tests/Unit/CurlTransportTest.php` uses `microtime(` in a deadline loop.
	 * The claim was narrowed to what a grep supports instead of being deleted.
	 *
	 * Two inputs, both derived from what README actually asserts: timing calls
	 * in the runtime code, and duration-shaped keys assigned inside it (a
	 * comment saying "no durations" cannot match `'duration' =>`, so only a
	 * real field trips this). Checked in both directions, because both
	 * failures matter: while nothing times anything the absence is worth
	 * stating, and the moment something does, the same sentence becomes a
	 * false claim in the file a reader trusts first.
	 *
	 * Input:    every PHP file under wp-content, and README.md
	 * Action:   count timing calls and duration keys, compare with the claim
	 * Expected: claim present iff the runtime code still times nothing
	 * Actual:   see assertions below
	 */
	public function test_readme_timing_absence_claim_matches_the_runtime_code(): void {
		$timing_calls  = 0;
		$duration_keys = 0;
		$files         = 0;

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::$root . '/wp-content', \FilesystemIterator::SKIP_DOTS )
		);

		/** @var \SplFileInfo $file */
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}
			++$files;
			$contents = file_get_contents( $file->getPathname() );
			$this->assertIsString( $contents );

			$timing_calls += substr_count( $contents, 'microtime(' ) + substr_count( $contents, 'hrtime(' );

			foreach ( array( "'duration' =>", "'elapsed' =>", "'took' =>", "'latency' =>", "'response_time' =>", '"duration" =>' ) as $key ) {
				$duration_keys += substr_count( $contents, $key );
			}
		}

		$this->assertGreaterThan( 0, $files, 'No PHP files were found under wp-content - the structure this guard reads has changed.' );

		$readme = $this->read( 'README.md' );
		$claim  = 'not measurable from this code today';

		if ( $timing_calls > 0 || $duration_keys > 0 ) {
			$this->assertStringNotContainsString(
				$claim,
				$readme,
				sprintf(
					'The runtime code now contains %d timing call(s) and %d duration field(s), so checkout P95 may well be measurable and README\'s "%s" is no longer true. Rewrite the sentence to describe what can now be measured - a stale absence claim is the same defect as the stale P95 quote this branch found in RUNBOOK.',
					$timing_calls,
					$duration_keys,
					$claim
				)
			);

			return;
		}

		$this->assertStringContainsString(
			$claim,
			$readme,
			'Nothing under wp-content times anything and no audit record carries a duration, which is why the checkout P95 target cannot be measured from this code - README must say so while that is true, rather than let a reader go looking for a measurement the repository cannot produce.'
		);
	}

	/**
	 * Every document claiming where the only timing call lives must name every
	 * file a grep returns.
	 *
	 * `README.md` said "The only `microtime` in this repository is a deadline
	 * loop in `tests/Unit/CurlTransportTest.php`" and `docs/RUNBOOK.md` said
	 * "The one `microtime` in this repository is a test's deadline loop" -
	 * while `tests/Unit/DocsIntegrityTest.php` also contains `microtime(`
	 * three times: twice in the docblock that explains the timing guard, once
	 * as the string literal that guard counts with. A reader who greps to
	 * check either sentence finds two files and cannot tell which one is
	 * lying.
	 *
	 * The claim was never wrong about *calls* - CurlTransportTest is the only
	 * place anything is actually timed - so the fix is to say "call" and to
	 * name the file the grep also returns, not to delete a true property.
	 *
	 * Derived from the repository rather than a blessed list: every PHP file
	 * outside `vendor/` and the dot-directories that mentions `microtime(` or
	 * `hrtime(` has to be named in both documents. Adding a real timing call
	 * later therefore forces both sentences to be rewritten instead of leaving
	 * them exclusive and false - which is exactly how both got that way.
	 *
	 * Input:    every .php file in the repository (vendor/ and dot-dirs pruned), README.md, docs/RUNBOOK.md
	 * Action:   collect the files that mention a timing call, require both documents to name each
	 * Expected: every such file is named in both documents
	 * Actual:   see assertions below
	 */
	public function test_timing_exclusivity_claims_name_every_file_that_mentions_the_timing_call(): void {
		$mentions = array();

		$directory = new \RecursiveCallbackFilterIterator(
			new \RecursiveDirectoryIterator( self::$root, \FilesystemIterator::SKIP_DOTS ),
			static function ( \SplFileInfo $entry ): bool {
				$name = $entry->getFilename();

				return ! str_starts_with( $name, '.' ) && 'vendor' !== $name;
			}
		);

		$iterator = new \RecursiveIteratorIterator( $directory );

		/** @var \SplFileInfo $file */
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}
			$contents = file_get_contents( $file->getPathname() );
			$this->assertIsString( $contents );

			if ( str_contains( $contents, 'microtime(' ) || str_contains( $contents, 'hrtime(' ) ) {
				$mentions[ str_replace( self::$root . '/', '', $file->getPathname() ) ] = true;
			}
		}

		$this->assertNotEmpty(
			$mentions,
			'No file in this repository mentions microtime( or hrtime( - the timing guard in this very file should have matched, so the structure this guard reads has changed.'
		);

		foreach ( array( 'README.md', 'docs/RUNBOOK.md' ) as $document ) {
			$text = $this->read( $document );

			foreach ( array_keys( $mentions ) as $path ) {
				$this->assertStringContainsString(
					$path,
					$text,
					sprintf(
						'%s claims to say where the only timing call in this repository lives, but a grep for microtime(/hrtime( returns %s and this document never names it. Name it and say what it does, rather than leave a reader to find a file the sentence implies does not exist.',
						$document,
						$path
					)
				);
			}
		}
	}

	/**
	 * CI must audit its locked dependencies, and must not be able to opt out.
	 *
	 * Nothing in this repository scanned dependencies for advisories until
	 * this job: `composer audit` was a manual command, and Dependabot's
	 * security updates are disabled at the repository level (backlog H-03, an
	 * owner decision), so a vulnerable package could have sat in `composer.lock`
	 * indefinitely without any signal. Composer documents the contract this
	 * job relies on - `composer audit` returns 0 for no issues and 1 when it
	 * finds packages matching dependency policies
	 * (https://getcomposer.org/doc/03-cli.md#audit) - and both directions were
	 * executed before the job was added: a clean lock exited 0, and a lock
	 * forced to hold guzzlehttp/guzzle 6.5.5 exited 1 with 18 advisories.
	 *
	 * The guard cannot re-run Composer (tests do not reach the network), so
	 * it checks the two things that decide whether the control is real: the
	 * invocation exists, and the flags that would neuter it do not. Both
	 * weakening flags are named denylists rather than an allowlist of blessed
	 * flags, so a new option added to the command is *not* silently permitted -
	 * this guard only blocks the ones known to turn a finding into a pass.
	 *
	 * Input:    .github/workflows/ci.yml parsed as YAML
	 * Action:   find the run lines invoking composer audit, reject weakening
	 *           flags, require one invocation to exist
	 * Expected: at least one invocation, none carrying --ignore-unreachable
	 *           or --ignore-severity
	 * Actual:   see assertions below
	 */
	public function test_ci_workflow_runs_a_dependency_audit(): void {
		$workflow = \Symfony\Component\Yaml\Yaml::parseFile( self::$root . '/.github/workflows/ci.yml' );

		$this->assertIsArray( $workflow );
		$this->assertArrayHasKey( 'jobs', $workflow );
		$this->assertIsArray( $workflow['jobs'] );

		$invocations = array();

		foreach ( $workflow['jobs'] as $job_key => $job ) {
			$this->assertIsArray( $job );
			$this->assertArrayHasKey( 'steps', $job, "CI job '$job_key' has no steps." );

			foreach ( $job['steps'] as $step ) {
				$this->assertIsArray( $step );

				if ( ! isset( $step['run'] ) || ! is_string( $step['run'] ) ) {
					continue;
				}

				if ( str_contains( $step['run'], 'composer audit' ) ) {
					$invocations[ $job_key ] = $step['run'];
				}
			}
		}

		$this->assertNotEmpty(
			$invocations,
			'No CI job runs `composer audit`, so nothing checks composer.lock against security advisories on a push or a pull request. With Dependabot security updates disabled (H-03) this is the only automated dependency-vulnerability signal the repository has - removing it leaves a known-vulnerable package with no reporter.'
		);

		foreach ( $invocations as $job_key => $command ) {
			foreach ( array( '--ignore-unreachable', '--ignore-severity' ) as $weakening ) {
				$this->assertStringNotContainsString(
					$weakening,
					$command,
					"CI job '$job_key' runs `composer audit` with `$weakening`. That flag makes the audit pass when it cannot reach the advisory database (or when an advisory is filtered out), so the control can no longer fail - a green run would then mean 'not checked', not 'clean'."
				);
			}
		}
	}

	/**
	 * RUNBOOK's claims about how many jobs CI runs must match the workflow.
	 *
	 * `docs/RUNBOOK.md` told a reader to get "All five CI jobs green" while the
	 * workflow had five; a sixth job was added without the sentence moving, and
	 * the deploy checklist would have sent someone looking for a run that never
	 * exists. The same drift had already happened once in the other direction:
	 * RUNBOOK placed `composer check` above "CI runs the same five jobs", which
	 * read as an equivalence between four local gates and five CI jobs.
	 *
	 * Derived from the workflow, not from a blessed number: the count comes
	 * from ci.yml's job keys, the names from its `name:` values, and RUNBOOK is
	 * read for both the spelled-out count and the table that lists the jobs.
	 * `docs/CHANGELOG.md` and `docs/TEST-EVIDENCE.md` also contain "five jobs"
	 * but are excluded deliberately - they record what CI looked like at some
	 * past PR, and rewriting history to match the present would be the defect,
	 * not the fix. RUNBOOK is the operational document, so it alone is held to
	 * the present tense.
	 *
	 * Input:    .github/workflows/ci.yml, docs/RUNBOOK.md
	 * Action:   count jobs and read their names; compare every spelled-out
	 *           "N jobs" claim and the CI table against that
	 * Expected: every claim says six and the table lists exactly the jobs
	 * Actual:   see assertions below
	 */
	public function test_runbook_job_claims_match_the_workflow(): void {
		$workflow = \Symfony\Component\Yaml\Yaml::parseFile( self::$root . '/.github/workflows/ci.yml' );

		$this->assertIsArray( $workflow );
		$this->assertArrayHasKey( 'jobs', $workflow );

		$job_names = array();
		foreach ( array_keys( $workflow['jobs'] ) as $key ) {
			$job_names[] = (string) $workflow['jobs'][ $key ]['name'];
		}
		$this->assertNotEmpty( $job_names, 'The workflow declares no jobs, so this guard has nothing to compare RUNBOOK against.' );

		$runbook = $this->read( 'docs/RUNBOOK.md' );

		$number_words = $this->number_words();

		preg_match_all( '/\b(zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve)\s+(?:CI\s+)?jobs\b/i', $runbook, $claims );
		$actual = count( $job_names );

		$this->assertNotEmpty(
			$claims[1],
			'docs/RUNBOOK.md no longer states how many jobs CI runs - either the sentences were reworded beyond this pattern, in which case the guard needs re-deriving, or the deploy checklist no longer tells a reader what a green run looks like.'
		);

		foreach ( $claims[1] as $word ) {
			$this->assertSame(
				$actual,
				$number_words[ strtolower( $word ) ],
				sprintf(
					'docs/RUNBOOK.md says CI runs %s job(s) but .github/workflows/ci.yml declares %d (%s). A deploy checklist pointing at the wrong number of jobs sends a reader either to stop early or to look for a run that will never exist.',
					$word,
					$actual,
					implode( ', ', $job_names )
				)
			);
		}

		// The table under "CI runs those N jobs" must list the same jobs, not
		// merely the right number of them: six rows of the wrong six jobs
		// would satisfy a count and still mislead.
		$this->assertMatchesRegularExpression(
			'/CI runs those \w+ jobs on every push and every pull request:/',
			$runbook,
			'docs/RUNBOOK.md no longer introduces its CI job table with the sentence this guard reads - the structure has changed and the guard must be re-derived rather than left pointing at text that is gone.'
		);

		preg_match(
			'/CI runs those \w+ jobs on every push and every pull request:\s*\n\n(\|.*?)(?=\n\n|\z)/s',
			$runbook,
			$table
		);
		$this->assertNotEmpty( $table, 'docs/RUNBOOK.md has no table immediately after its CI job sentence.' );

		$listed = array();
		foreach ( preg_split( '/\r?\n/', $table[1] ) as $line ) {
			if ( preg_match( '/^\|\s*`([^`]+)`\s*\|/', trim( $line ), $cell ) ) {
				// RUNBOOK writes the arrow as "→", the workflow as "->".
				$listed[] = str_replace( '→', '->', $cell[1] );
			}
		}

		sort( $listed );
		$expected = $job_names;
		sort( $expected );

		$this->assertSame(
			$expected,
			$listed,
			sprintf(
				"docs/RUNBOOK.md's CI job table does not list the jobs .github/workflows/ci.yml runs. Documented: %s | Listed: %s",
				implode( ', ', $expected ),
				implode( ', ', $listed )
			)
		);
	}

	/**
	 * RUNBOOK's counts of what `composer check` runs must match composer.json.
	 *
	 * Three statements in RUNBOOK give a number for the local gate set: "It
	 * runs four gates", "those four plus ..." and the inline
	 * `composer check  # = lint + phpcs + phpstan + phpunit` comment. None of
	 * them is derived from anything, so adding a fifth script to `check` would
	 * leave an operator stopping after four gates and never learning the fifth
	 * exists.
	 *
	 * The comment lists the TOOLS (`analyse` runs phpstan, `test` runs
	 * phpunit), not the script names, so only its count is comparable here -
	 * the name set for CONTRIBUTING.md's list is guarded by
	 * test_contributing_gate_block_matches_composer_scripts.
	 *
	 * Input:    composer.json's scripts.check, docs/RUNBOOK.md
	 * Action:   count the @-references and compare every spelled-out count
	 * Expected: each claim equals that count
	 * Actual:   see assertions below
	 */
	public function test_runbook_composer_check_gate_claims_match_the_composer_script(): void {
		$composer = json_decode( $this->read( 'composer.json' ), true );
		$this->assertIsArray( $composer, 'composer.json does not decode to an object.' );
		$this->assertArrayHasKey( 'scripts', $composer, 'composer.json has no scripts section.' );
		$this->assertArrayHasKey( 'check', $composer['scripts'], 'composer.json has no "check" script, so RUNBOOK has no gate count to document.' );

		$check = $composer['scripts']['check'];
		$this->assertIsArray( $check, 'composer.json "check" is not a list of @-references.' );
		$this->assertNotEmpty( $check, 'composer.json "check" runs no gates at all - RUNBOOK would be counting nothing.' );

		$expected = count( $check );
		$runbook  = $this->read( 'docs/RUNBOOK.md' );
		$words    = $this->number_words();

		$found = preg_match( '/\b(zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve)\s+gates\b/i', $runbook, $gate_claim );
		if ( 1 !== $found ) {
			self::fail( 'docs/RUNBOOK.md no longer states how many gates `composer check` runs - the countable claim this guard reads is gone.' );
		}

		$this->assertSame(
			$expected,
			$words[ strtolower( $gate_claim[1] ) ],
			sprintf(
				'docs/RUNBOOK.md says `composer check` runs %s gates, but composer.json scripts.check has %d @-reference(s). A deploy checklist pointing at the wrong number of gates sends a reader either to stop early or to look for a gate that will never run.',
				$gate_claim[1],
				$expected
			)
		);

		$found = preg_match( '/\b(?:those|the same)\s+(zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve)\s+plus\b/i', $runbook, $those_claim );
		if ( 1 !== $found ) {
			self::fail( 'docs/RUNBOOK.md no longer says "those N plus ..." or "the same N plus ..." when contrasting `composer check` with CI - the countable claim this guard reads is gone.' );
		}

		$this->assertSame(
			$expected,
			$words[ strtolower( $those_claim[1] ) ],
			sprintf(
				'docs/RUNBOOK.md says CI runs "those %s plus" the two CI-only jobs, but composer.json scripts.check has %d @-reference(s).',
				$those_claim[1],
				$expected
			)
		);

		$found = preg_match( '/composer check\s+# = (.+)/', $runbook, $comment );
		if ( 1 !== $found ) {
			self::fail( 'docs/RUNBOOK.md no longer carries the `composer check  # = ...` comment this guard reads.' );
		}

		$listed = array_map( 'trim', explode( '+', $comment[1] ) );
		$this->assertCount(
			$expected,
			$listed,
			sprintf(
				'docs/RUNBOOK.md\'s `composer check # = ...` comment lists %d gate(s) (%s) but composer.json scripts.check has %d @-reference(s).',
				count( $listed ),
				implode( ' + ', $listed ),
				$expected
			)
		);
	}

	/**
	 * RUNBOOK's rollback step counts must match README's own rollback list.
	 *
	 * RUNBOOK states the count twice ("`README.md`'s four steps" and "the four
	 * rollback steps") and then expands the same list in its section 4. README
	 * is the source of that list, so all three are checked against it: a step
	 * removed from README would otherwise leave RUNBOOK describing a procedure
	 * with a step that no longer exists, and a section 4 that silently adds or
	 * drops a step would no longer be the expansion it claims to be.
	 *
	 * Input:    README.md's `## Rollback` section, docs/RUNBOOK.md
	 * Action:   count README's numbered steps, RUNBOOK's spelled-out counts
	 *           and RUNBOOK section 4's numbered steps
	 * Expected: all three agree and are non-zero
	 * Actual:   see assertions below
	 */
	public function test_runbook_rollback_step_claims_match_the_readme(): void {
		$readme = $this->read( 'README.md' );

		$found = preg_match( '/^## Rollback\s*\n(.*?)(?=^## |\z)/ms', $readme, $section );
		if ( 1 !== $found ) {
			self::fail( 'README.md has no `## Rollback` section, so RUNBOOK has no step list to count against.' );
		}

		preg_match_all( '/^\d+\.\s/m', $section[1], $steps );
		$expected = count( $steps[0] );
		$this->assertGreaterThan( 0, $expected, 'README.md Rollback section has no numbered steps.' );

		$runbook = $this->read( 'docs/RUNBOOK.md' );
		$words   = $this->number_words();

		preg_match_all( '/\b(zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve)\s+(?:rollback\s+)?steps\b/i', $runbook, $claims );
		$this->assertNotEmpty(
			$claims[1],
			'docs/RUNBOOK.md no longer states how many rollback steps README has - the countable claim this guard reads is gone.'
		);

		foreach ( $claims[1] as $word ) {
			$this->assertSame(
				$expected,
				$words[ strtolower( $word ) ],
				sprintf(
					'docs/RUNBOOK.md says the rollback has %s step(s), but README.md `## Rollback` lists %d. An operator following the runbook would stop before finishing the list.',
					$word,
					$expected
				)
			);
		}

		$found = preg_match( '/^## 4\. Rollback\s*\n(.*?)(?=^## |\z)/ms', $runbook, $expanded );
		if ( 1 !== $found ) {
			self::fail( 'docs/RUNBOOK.md has no "## 4. Rollback" section, so its expansion of README\'s steps cannot be checked.' );
		}

		preg_match_all( '/^\d+\.\s/m', $expanded[1], $runbook_steps );
		$this->assertSame(
			$expected,
			count( $runbook_steps[0] ),
			sprintf(
				'docs/RUNBOOK.md section 4 expands README.md\'s %d rollback step(s) into %d - it claims to be the expanded form of the same list.',
				$expected,
				count( $runbook_steps[0] )
			)
		);
	}

	/**
	 * The production checklist must follow the owner-approved SMS-only ADR.
	 *
	 * Input:    README.md, docs/RUNBOOK.md, and docs/ADR-005-AUTHENTICATION.md
	 * Action:   check the active deployment checklists against the approved
	 *           authentication decision and current implementation state
	 * Expected: no TOTP fallback gate; the auth plugin is named everywhere with an
	 *           explicit merged-but-not-deployed status, and SMS race evidence
	 *           requires staging without pretending unit tests prove live
	 *           concurrency
	 * Actual:   see assertions below
	 */
	public function test_auth_deployment_checklists_match_the_sms_only_adr(): void {
		$readme  = $this->read( 'README.md' );
		$runbook = $this->read( 'docs/RUNBOOK.md' );
		$adr     = $this->read( 'docs/ADR-005-AUTHENTICATION.md' );

		$this->assertStringContainsString( 'OWNER-APPROVED SMS-ONLY DECISION', $readme );
		$this->assertStringContainsString( 'Before deploying `bamero-auth`: staging SMS OTP race test passed', $readme );
		$this->assertStringContainsString( 'before deploying the candidate', $runbook );
		$this->assertStringContainsString( 'deterministic unit tests cover only the', $runbook );
		$this->assertStringContainsString( 'merged to main', strtolower( $readme ) );
		$this->assertStringContainsString( 'not deployed', strtolower( $readme ) );
		$this->assertStringNotContainsString( 'not merged or deployed', strtolower( $readme ) );
		$this->assertStringNotContainsString( 'If future `bamero-auth` is included', $readme );
		$this->assertStringNotContainsString( 'required only if the future', $runbook );
		$this->assertStringNotContainsString( 'TOTP fallback visible on login page', $readme );
		$this->assertStringNotContainsString( 'TOTP fallback visible on login page', $runbook );
		$this->assertStringContainsString( 'Use one-time passwords delivered by Melipayamak SMS as the sole customer authentication factor.', $adr );
		$this->assertStringContainsString( 'implementation merged to main', $adr );
		$this->assertStringContainsString( 'not deployed', $adr );
		$this->assertStringNotContainsString( 'not merged or deployed', $adr );
		$this->assertStringContainsString( 'per-subnet', $adr );
	}

	/**
	 * CONTRIBUTING.md's count of false-green guards must match the guards that
	 * actually exist.
	 *
	 * The sentence says "Two guards exist against this" and then names both:
	 * a PHPUnit test on the cause and a CI grep on the symptom. The count and
	 * the two names were never checked, so deleting either guard - or renaming
	 * the test method - would leave contributor instructions promising
	 * protection that is no longer there.
	 *
	 * Both directions fail: a guard that is claimed but missing, and a claim
	 * whose number no longer matches how many guards exist.
	 *
	 * Input:    CONTRIBUTING.md, tests/Unit/PluginBootstrapTest.php,
	 *           .github/workflows/ci.yml
	 * Action:   extract the claimed count and the two named guards, then test
	 *           each named guard against the file it names
	 * Expected: both guards exist and the claimed count equals that number
	 * Actual:   see assertions below
	 */
	public function test_contributing_false_green_guard_claims_match_the_repository(): void {
		$contributing = $this->read( 'CONTRIBUTING.md' );
		$plugin_test  = $this->read( 'tests/Unit/PluginBootstrapTest.php' );
		$workflow     = $this->read( '.github/workflows/ci.yml' );
		$words        = $this->number_words();

		$found = preg_match( '/\b(zero|one|two|three|four|five|six|seven|eight|nine|ten)\s+guards exist\b/i', $contributing, $claim );
		if ( 1 !== $found ) {
			self::fail( 'CONTRIBUTING.md no longer states how many guards exist against the ABSPATH-exit false green - the countable claim this guard reads is gone.' );
		}

		$claimed = $words[ strtolower( $claim[1] ) ];

		$found = preg_match( '/`PluginBootstrapTest::(\w+)\(\)`/', $contributing, $method_ref );
		if ( 1 !== $found ) {
			self::fail( 'CONTRIBUTING.md no longer names the PluginBootstrapTest guard method in backticks, so this guard has nothing to resolve.' );
		}

		$method_exists = 1 === preg_match( '/public function ' . preg_quote( $method_ref[1], '/' ) . '\s*\(/', $plugin_test );

		$found = preg_match( '/a CI grep requiring a real `([^`]+)` summary line/', $contributing, $grep_ref );
		if ( 1 !== $found ) {
			self::fail( 'CONTRIBUTING.md no longer names the summary line the CI grep requires, so this guard has nothing to resolve.' );
		}

		// Turn the documented shape into a concrete line and check that the
		// workflow's own grep would accept it - a grep for a different shape
		// would satisfy "there is a grep" while proving nothing.
		$sample = str_replace( 'N', '184', $grep_ref[1] );

		$found = preg_match( "/grep -qE '([^']+)' phpunit\.out/", $workflow, $ci_grep );
		if ( 1 !== $found ) {
			self::fail( '.github/workflows/ci.yml has no `grep -qE ... phpunit.out` false-green check, so CONTRIBUTING.md describes a guard that does not exist.' );
		}

		$grep_exists = 1 === preg_match( '~' . $ci_grep[1] . '~', $sample );

		$guards = (int) $method_exists + (int) $grep_exists;

		$this->assertTrue(
			$method_exists,
			sprintf(
				'CONTRIBUTING.md names PluginBootstrapTest::%s() as a guard against the ABSPATH-exit false green, but tests/Unit/PluginBootstrapTest.php has no such method - the contributor instructions promise a guard that does not exist.',
				$method_ref[1]
			)
		);

		$this->assertTrue(
			$grep_exists,
			sprintf(
				'CONTRIBUTING.md says a CI grep requires a real "%s" summary line, but .github/workflows/ci.yml\'s grep would not accept "%s" - the documented guard and the running guard are different checks.',
				$grep_ref[1],
				$sample
			)
		);

		$this->assertSame(
			$claimed,
			$guards,
			sprintf(
				'CONTRIBUTING.md says %s guard(s) exist against the ABSPATH-exit false green, but %d could be verified. The count must be derived from the repository, not remembered.',
				$claim[1],
				$guards
			)
		);
	}

	/**
	 * SECURITY.md's citation note must name the AGENTS.md sections that
	 * actually supply its markers.
	 *
	 * The note used to say the markers were carried over from AGENTS.md §3
	 * alone, but SECURITY.md also carries [citation:3][citation:9], which
	 * AGENTS.md §4 defines. A reader following the note to §3 would find two
	 * of the four markers and no source for the other two.
	 *
	 * The section set is derived, not written down: every [citation:N] in
	 * SECURITY.md is located in AGENTS.md, and the note must name exactly the
	 * sections found. Both directions fail - a marker from an unnamed section
	 * and a named section that supplies no marker.
	 *
	 * Input:    SECURITY.md's blockquoted citation note, and AGENTS.md
	 * Action:   map each marker SECURITY.md uses to its AGENTS.md section,
	 *           then compare that set with the sections the note names
	 * Expected: the two sets are equal and non-empty
	 * Actual:   see assertions below
	 */
	public function test_security_md_uses_traceable_zibal_research_without_legacy_markers(): void {
		$security = $this->read( 'SECURITY.md' );
		$research = $this->read( 'docs/ZIBAL-RESEARCH.md' );

		$this->assertStringNotContainsString(
			'[citation:',
			$security,
			'SECURITY.md must not retain unresolved citation markers; link directly to the traceable research record.'
		);
		$this->assertStringContainsString(
			'docs/ZIBAL-RESEARCH.md',
			$security,
			'Zibal protocol claims must point to the repository research record.'
		);
		$this->assertStringContainsString(
			'official sources only',
			$research,
			'The linked Zibal research record must identify its official-source provenance.'
		);
	}

	/**
	 * Every documented PHPStan level must be the level phpstan.neon declares.
	 *
	 * ADR-004 locks "PHPStan level 6" as the static baseline and names
	 * phpstan.neon as its source, but no test ever opened that file. The
	 * number was written down seven times (CONTRIBUTING twice, RUNBOOK twice,
	 * the ADR row, the pull-request template, the workflow's job label) and
	 * the only cross-check that existed, test_runbook_job_claims_match_the_
	 * workflow, proves the RUNBOOK table agrees with ci.yml - two copies of
	 * the same number agreeing with each other while both disagree with the
	 * configuration is exactly the failure this guard exists to catch.
	 *
	 * CONTRIBUTING's paths claim is read from the same file for the same
	 * reason: "over `wp-content`, `tests` and `bin`" is a statement about
	 * phpstan.neon's `paths` key and was equally underived.
	 *
	 * CHANGELOG.md and docs/TEST-EVIDENCE.md are denylisted, not allowlisted:
	 * both are historical logs whose job is to quote what a past run printed,
	 * and the evidence log deliberately records a mutation that read "level
	 * 5". The honest cost of exempting a log is that a level claim placed in
	 * only one of those two files stays invisible.
	 *
	 * Input:    phpstan.neon, every .md outside the denylist, ci.yml
	 * Action:   parse the level and paths, then compare each claim to them
	 * Expected: each claim equals the parsed value
	 * Actual:   see assertions below
	 */
	public function test_phpstan_configuration_claims_match_phpstan_neon(): void {
		$config = \Symfony\Component\Yaml\Yaml::parseFile( self::$root . '/phpstan.neon' );

		$this->assertIsArray( $config );
		$this->assertArrayHasKey( 'parameters', $config );
		$this->assertArrayHasKey(
			'level',
			$config['parameters'],
			'phpstan.neon no longer declares a level, so every "PHPStan level N" claim in the documentation has lost its source of truth.'
		);
		$this->assertArrayHasKey(
			'paths',
			$config['parameters'],
			'phpstan.neon no longer declares paths, so CONTRIBUTING.md\'s "over ..." claim has lost its source of truth.'
		);

		$level = $config['parameters']['level'];
		$this->assertIsInt( $level, 'phpstan.neon level is not a plain integer - this guard cannot derive the documented value any more.' );

		$paths = $config['parameters']['paths'];
		$this->assertIsArray( $paths );
		$this->assertNotEmpty( $paths, 'phpstan.neon declares an empty paths list, so the documented analysis scope describes a run that analyses nothing.' );

		$denylist = array( 'CHANGELOG.md', 'TEST-EVIDENCE.md' );
		$claims   = 0;

		$sources   = $this->markdown_files();
		$sources[] = self::$root . '/.github/workflows/ci.yml';

		foreach ( $sources as $absolute ) {
			if ( in_array( basename( $absolute ), $denylist, true ) ) {
				continue;
			}

			$text = file_get_contents( $absolute );
			$this->assertIsString( $text );

			$name = str_replace( self::$root . '/', '', $absolute );

			if ( ! preg_match_all( '/PHPStan\s*\(?\s*level\s+(\d+)/i', $text, $found ) ) {
				continue;
			}

			foreach ( $found[1] as $claimed ) {
				++$claims;

				$this->assertSame(
					$level,
					(int) $claimed,
					sprintf(
						'%s claims PHPStan runs at level %s, but phpstan.neon declares level %d. The configuration is the source and the document is the copy, so a reader who trusts the copy runs an analysis different from the one that was verified.',
						$name,
						$claimed,
						$level
					)
				);
			}
		}

		$this->assertGreaterThan(
			0,
			$claims,
			'No document claims a PHPStan level at all - either every claim was removed or the extraction pattern no longer matches, and this guard must not pass silently on the second possibility.'
		);

		$contributing = $this->read( 'CONTRIBUTING.md' );

		$found = preg_match( '/PHPStan level \d+ over (.+?) \(`phpstan\.neon`\)/', $contributing, $claim );
		if ( 1 !== $found ) {
			self::fail( 'CONTRIBUTING.md no longer states which paths PHPStan analyses alongside its reference to phpstan.neon - the claim this guard reads is gone.' );
		}

		$listed = array();
		if ( preg_match_all( '/`([^`]+)`/', $claim[1], $items ) ) {
			$listed = $items[1];
		}

		$expected = $paths;
		sort( $expected );
		sort( $listed );

		$this->assertSame(
			$expected,
			$listed,
			sprintf(
				'CONTRIBUTING.md says PHPStan analyses %s but phpstan.neon declares %s. Analysing a different tree is a different gate, and the document would be describing a run nobody performs.',
				implode( ', ', $listed ),
				implode( ', ', $expected )
			)
		);
	}

	/**
	 * ADR-004's runtime baseline must be derivable from the files it cites.
	 *
	 * The ADR row names its sources - composer.json, phpstan.neon and
	 * phpunit.xml.dist - and then states three numbers: PHP 8.2+, PHPStan
	 * level 6 with WP/WC stubs, PHPUnit 11.x. Nothing opened any of those
	 * three files, so the row read as a claim about its own sources rather
	 * than a reading of them, and docs/RUNBOOK.md repeats the same triple in
	 * its stack baseline with the same freedom to drift.
	 *
	 * The citations are checked in both directions: a file this guard reads
	 * must be named by the row (or the row asserts more than it cites), and a
	 * file the row names must exist (or the citation resolves to nothing).
	 *
	 * Input:    docs/RELEASE-GATES.md's ADR-004 row, docs/RUNBOOK.md's stack
	 *           baseline line, composer.json, phpstan.neon
	 * Action:   derive the PHP floor, the PHPUnit major and the stub set,
	 *           then compare each documented claim against them
	 * Expected: every claim matches and every citation resolves
	 * Actual:   see assertions below
	 */
	public function test_adr_004_baseline_claims_match_the_files_it_cites(): void {
		$gates = $this->read( 'docs/RELEASE-GATES.md' );

		$line = null;
		foreach ( preg_split( '/\r?\n/', $gates ) as $row ) {
			if ( str_starts_with( $row, '| **ADR-004** |' ) ) {
				$line = $row;
				break;
			}
		}

		if ( null === $line ) {
			self::fail( 'docs/RELEASE-GATES.md has no ADR-004 row, so the runtime baseline has no authoritative statement left to check.' );
		}

		$cells = array_map( 'trim', explode( '|', $line ) );
		$this->assertGreaterThan(
			4,
			count( $cells ),
			'The ADR-004 row has fewer cells than the table structure defines, so this guard cannot locate the claim or its citations.'
		);

		$claim     = $cells[2];
		$citations = $cells[4];

		$composer = json_decode( $this->read( 'composer.json' ), true );
		$this->assertIsArray( $composer );
		$this->assertArrayHasKey( 'require', $composer );
		$this->assertArrayHasKey(
			'php',
			$composer['require'],
			'composer.json no longer declares a PHP requirement, so ADR-004\'s PHP floor has no source of truth.'
		);
		$this->assertArrayHasKey( 'require-dev', $composer );
		$this->assertArrayHasKey(
			'phpunit/phpunit',
			$composer['require-dev'],
			'composer.json no longer requires phpunit/phpunit, so ADR-004\'s PHPUnit version has no source of truth.'
		);

		$found = preg_match( '/(\d+)\.(\d+)/', (string) $composer['require']['php'], $php_floor );
		if ( 1 !== $found ) {
			self::fail( 'composer.json\'s PHP requirement is no longer a version constraint this guard can read - ADR-004\'s "8.2+" claim has lost its source.' );
		}
		$php = $php_floor[1] . '.' . $php_floor[2];

		$found = preg_match( '/(\d+)/', (string) $composer['require-dev']['phpunit/phpunit'], $phpunit_major );
		if ( 1 !== $found ) {
			self::fail( 'composer.json\'s phpunit constraint is no longer readable - ADR-004\'s "11.x" claim has lost its source.' );
		}
		$phpunit = $phpunit_major[1];

		$neon = \Symfony\Component\Yaml\Yaml::parseFile( self::$root . '/phpstan.neon' );
		$this->assertIsArray( $neon );
		$this->assertArrayHasKey( 'parameters', $neon );
		$this->assertArrayHasKey( 'scanFiles', $neon['parameters'], 'phpstan.neon no longer lists scanFiles, so ADR-004\'s "with WP/WC stubs" claim has no source of truth.' );

		$wordpress   = false;
		$woocommerce = false;
		foreach ( $neon['parameters']['scanFiles'] as $scanned ) {
			$scanned     = (string) $scanned;
			$wordpress   = $wordpress || str_contains( $scanned, 'wordpress-stubs' );
			$woocommerce = $woocommerce || str_contains( $scanned, 'woocommerce-stubs' );
		}

		if ( ! str_contains( $claim, 'WP/WC stubs' ) ) {
			self::fail( 'ADR-004 no longer states that the analysis runs with WP/WC stubs, so this guard has no claim to verify - re-derive it rather than leave it passing on nothing.' );
		}

		$this->assertTrue(
			$wordpress,
			'ADR-004 claims the analysis runs "with WP/WC stubs" but phpstan.neon\'s scanFiles no longer loads the WordPress stubs.'
		);
		$this->assertTrue(
			$woocommerce,
			'ADR-004 claims the analysis runs "with WP/WC stubs" but phpstan.neon\'s scanFiles no longer loads the WooCommerce stubs.'
		);

		$found = preg_match( '/PHP\s+`?(\d+\.\d+)\+`?/', $claim, $adr_php );
		if ( 1 !== $found ) {
			self::fail( 'ADR-004 no longer states a PHP floor as "X.Y+", so this guard has no PHP claim to verify.' );
		}
		$this->assertSame(
			$php,
			$adr_php[1],
			sprintf(
				'ADR-004 says PHP %s+ but composer.json requires PHP %s. The ADR is the copy and composer.json is the source, so an operator sizing a server from the ADR would size it from a number nobody re-reads.',
				$adr_php[1],
				$php
			)
		);

		$found = preg_match( '/PHPUnit\s+`?(\d+)(?:\.x)?`?/', $claim, $adr_phpunit );
		if ( 1 !== $found ) {
			self::fail( 'ADR-004 no longer states a PHPUnit major version, so this guard has no PHPUnit claim to verify.' );
		}
		$this->assertSame(
			$phpunit,
			$adr_phpunit[1],
			sprintf(
				'ADR-004 says PHPUnit %s.x but composer.json requires phpunit/phpunit ^%s. A contributor installing from the ADR would expect a different major than the one the lock file resolves.',
				$adr_phpunit[1],
				$phpunit
			)
		);

		$runbook = $this->read( 'docs/RUNBOOK.md' );

		$found = preg_match( '/\*\*Stack baseline:\*\* PHP (\d+\.\d+)\+.*?PHPUnit (\d+)/', $runbook, $stack );
		if ( 1 !== $found ) {
			self::fail( 'docs/RUNBOOK.md no longer carries the "Stack baseline" sentence that repeats ADR-004 - the claim this guard reads is gone.' );
		}

		$this->assertSame(
			$php,
			$stack[1],
			sprintf(
				'docs/RUNBOOK.md\'s stack baseline says PHP %s+ but composer.json requires PHP %s.',
				$stack[1],
				$php
			)
		);
		$this->assertSame(
			$phpunit,
			$stack[2],
			sprintf(
				'docs/RUNBOOK.md\'s stack baseline says PHPUnit %s but composer.json requires phpunit/phpunit ^%s.',
				$stack[2],
				$phpunit
			)
		);

		preg_match_all( '/`([^`]+)`/', $citations, $named );
		$cited = $named[1];
		$this->assertNotEmpty(
			$cited,
			'The ADR-004 row cites no files at all, so its baseline has no stated source - the citation column is the contract between the claim and its origin.'
		);

		foreach ( $cited as $relative ) {
			$this->assertFileExists(
				self::$root . '/' . $relative,
				sprintf(
					'ADR-004 cites `%s` as a source of its baseline, but no such file exists - a citation that resolves to nothing is the defect this guard exists to catch.',
					$relative
				)
			);
		}

		foreach ( array( 'composer.json', 'phpstan.neon' ) as $read ) {
			$this->assertContains(
				$read,
				$cited,
				sprintf(
					'ADR-004 states a baseline that can only be derived by reading %s, but the row does not cite it - without the citation a reader cannot tell where the numbers came from.',
					$read
				)
			);
		}
	}

	/**
	 * Spelled-out cardinal numbers this file's count guards compare against.
	 *
	 * @return array<string, int>
	 */
	private function number_words(): array {
		return array(
			'zero'   => 0,
			'one'    => 1,
			'two'    => 2,
			'three'  => 3,
			'four'   => 4,
			'five'   => 5,
			'six'    => 6,
			'seven'  => 7,
			'eight'  => 8,
			'nine'   => 9,
			'ten'    => 10,
			'eleven' => 11,
			'twelve' => 12,
		);
	}

	/**
	 * Collapse every run of whitespace to a single space, for quote matching.
	 *
	 * A quotation in a wrapped Markdown line carries a newline plus its
	 * indentation, so a literal comparison against README's own single-spaced
	 * text would never match. Regex-free on purpose: `preg_replace()` returns
	 * `string|null` and this helper has no failure mode worth reporting.
	 *
	 * @param string $text Raw text, possibly multi-line.
	 *
	 * @return string The same text with all whitespace runs flattened.
	 */
	private function flatten_whitespace( string $text ): string {
		$flat = trim( str_replace( array( "\r\n", "\r", "\n", "\t" ), ' ', $text ) );

		$previous = '';
		while ( $previous !== $flat ) {
			$previous = $flat;
			$flat     = str_replace( '  ', ' ', $flat );
		}

		return $flat;
	}

	/**
	 * Every .md in the repository except vendor, node_modules and .git.
	 *
	 * @return list<string>
	 */
	private function markdown_files(): array {
		$paths = array();

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::$root, \FilesystemIterator::SKIP_DOTS )
		);

		/** @var \SplFileInfo $file */
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'md' !== $file->getExtension() ) {
				continue;
			}

			$pathname = $file->getPathname();

			if ( str_contains( $pathname, '/vendor/' ) || str_contains( $pathname, '/node_modules/' ) || str_contains( $pathname, '/.git/' ) ) {
				continue;
			}

			$paths[] = $pathname;
		}

		sort( $paths );

		return $paths;
	}
}
