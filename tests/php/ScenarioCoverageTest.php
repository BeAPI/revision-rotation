<?php
/**
 * Traceability between the OpenSpec scenarios and the test suite.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Every `#### Scenario:` of the specs must be covered by a test whose docblock
 * carries `Scenario: <exact name>`, and every such docblock must name a real scenario.
 */
class ScenarioCoverageTest extends TestCase {

	/**
	 * Scenario names declared in the specs, main specs and active changes.
	 *
	 * @return string[]
	 */
	private function specified(): array {
		$root  = dirname( __DIR__, 2 ) . '/openspec';
		$files = array_merge( $this->glob( $root . '/specs/*/spec.md' ), $this->glob( $root . '/changes/*/specs/*/spec.md' ) );

		$names = array();
		foreach ( $files as $file ) {
			preg_match_all( '/^#### Scenario: (.+)$/m', (string) file_get_contents( $file ), $matches ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			$names = array_merge( $names, array_map( 'trim', $matches[1] ) );
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * Scenario names referenced by tests.
	 *
	 * @return string[]
	 */
	private function tested(): array {
		$names = array();
		foreach ( $this->glob( __DIR__ . '/*Test.php' ) as $file ) {
			preg_match_all( '/^\s*\* Scenario: (.+)$/m', (string) file_get_contents( $file ), $matches ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			$names = array_merge( $names, array_map( 'trim', $matches[1] ) );
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * Lists the files matching a pattern.
	 *
	 * @param string $pattern Glob pattern.
	 *
	 * @return string[]
	 */
	private function glob( string $pattern ): array {
		$files = glob( $pattern );

		return false === $files ? array() : $files;
	}

	/**
	 * The specs are parsed: an empty result means the pattern or the format drifted.
	 */
	public function test_specs_declare_scenarios(): void {
		$this->assertNotEmpty( $this->specified(), 'No OpenSpec scenario found.' );
	}

	/**
	 * Every specified scenario is covered by at least one test.
	 */
	public function test_every_scenario_has_a_test(): void {
		$this->assertSame( array(), array_values( array_diff( $this->specified(), $this->tested() ) ), 'Scenarios without a test.' );
	}

	/**
	 * No test points to a renamed or deleted scenario.
	 */
	public function test_every_scenario_reference_exists_in_the_specs(): void {
		$this->assertSame( array(), array_values( array_diff( $this->tested(), $this->specified() ) ), 'Tests referencing an unknown scenario.' );
	}
}
