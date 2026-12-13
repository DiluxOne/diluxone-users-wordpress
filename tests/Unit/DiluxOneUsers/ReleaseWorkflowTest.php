<?php
/**
 * The release workflow runs for real, and what holds the release stays.
 *
 * Every push to main publishes the "Development build" pre-release on the
 * moving tag `dev` (#279): the job passes `dry-run: false`. What keeps 1.0.0
 * from wordpress.org is the line `Unreleased.` in readme.txt and the
 * approval in the `wordpress-org` environment, never a rehearsal.
 */

namespace Tests\Unit\DiluxOneUsers;

use PHPUnit\Framework\TestCase;

class ReleaseWorkflowTest extends TestCase {

	private const WORKFLOW = '.github/workflows/release.yml';

	private function read( string $path ): string {
		$this->assertFileExists( DILUXONE_USERS_DIR . $path );
		$contents = file_get_contents( DILUXONE_USERS_DIR . $path );
		$this->assertIsString( $contents, "{$path} could not be read." );
		return $contents;
	}

	/**
	 * The `release` job's block: from its key to the next job's key.
	 */
	private function release_job(): string {
		$workflow = $this->read( self::WORKFLOW );
		$at       = strpos( $workflow, "\njobs:\n" );
		$this->assertNotFalse( $at, self::WORKFLOW . ' has no `jobs:`.' );
		$matched = preg_match( '/^  release:\n(.*?)(?=^  \S|\z)/ms', substr( $workflow, $at ), $job );
		$this->assertSame( 1, $matched, 'The release job is missing from ' . self::WORKFLOW . '.' );
		return $job[1];
	}

	/**
	 * The header comment: every line before `on:`.
	 */
	private function header(): string {
		$workflow = $this->read( self::WORKFLOW );
		$at       = strpos( $workflow, "\non:" );
		$this->assertNotFalse( $at, self::WORKFLOW . ' has no `on:`.' );
		return substr( $workflow, 0, $at );
	}

	public function test_the_release_job_publishes_for_real(): void {
		$job = $this->release_job();

		$this->assertStringContainsString( 'plugin-release-wp.yml@', $job );
		$this->assertMatchesRegularExpression( '/^\s+with:\n(?:\s{6,}\S[^\n]*\n)*?\s{6,}dry-run:\s*false\s*$/m', $job );
		$this->assertDoesNotMatchRegularExpression( '/dry-run:\s*true/', $job );
	}

	public function test_the_header_describes_no_rehearsal(): void {
		$header = $this->header();

		$this->assertStringNotContainsStringIgnoringCase( 'rehearsal', $header );
		$this->assertDoesNotMatchRegularExpression( '/dry-run:\s*true/', $header );
	}
}
