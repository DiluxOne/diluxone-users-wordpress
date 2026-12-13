<?php
/**
 * The oldest PHP the plugin supports, everywhere it is written.
 *
 * The organisation's pack (kinds/wordpress-plugin/pack.yml in
 * DiluxOne/.github) decides the minimum, 8.3; the checks read the local
 * copies in this repository. One copy left behind and a check analyses, or a
 * site installs, for a PHP the plugin no longer supports.
 */

namespace Tests\Unit\DiluxOneUsers;

use PHPUnit\Framework\TestCase;

class PhpMinimumTest extends TestCase {

	private const MINIMUM = '8.3';

	private function read( string $path ): string {
		$this->assertFileExists( DILUXONE_USERS_DIR . $path );
		$contents = file_get_contents( DILUXONE_USERS_DIR . $path );
		$this->assertIsString( $contents, "{$path} could not be read." );
		return $contents;
	}

	public function test_phpcompatibility_checks_from_the_minimum(): void {
		$this->assertMatchesRegularExpression(
			'/<config\s+name="testVersion"\s+value="' . preg_quote( self::MINIMUM, '/' ) . '-"\s*\/>/',
			$this->read( 'phpcs.xml.dist' )
		);
	}

	public function test_phpstan_analyses_for_the_minimum(): void {
		$this->assertMatchesRegularExpression( '/^\s*phpVersion:\s*80300\s*$/m', $this->read( 'phpstan.neon' ) );
	}

	public function test_the_minimum_php_unit_target_runs_on_the_minimum(): void {
		$this->assertMatchesRegularExpression(
			'/^UNIT_MIN_PHP\s*:=\s*' . preg_quote( self::MINIMUM, '/' ) . '\s*$/m',
			$this->read( 'Makefile' )
		);
	}

	/**
	 * `make pre-pr` runs the unit suite on the minimum through
	 * `test-unit-min`, which resolves the tools for that PHP and runs them in
	 * its official image; the rest of pre-pr runs on the tools' PHP.
	 */
	public function test_pre_pr_runs_the_unit_suite_on_the_minimum(): void {
		$makefile = $this->read( 'Makefile' );

		$this->assertMatchesRegularExpression( '/^\t\$\(MAKE\) [^\n]*\btest-unit-min\b/m', $makefile, 'pre-pr no longer runs test-unit-min.' );
		$this->assertMatchesRegularExpression( '/^test-unit-min:.*\(' . preg_quote( self::MINIMUM, '/' ) . '\)/m', $makefile );
		$this->assertStringContainsString( 'config platform.php $(UNIT_MIN_PHP).0', $makefile );
		$this->assertStringContainsString( 'php:$(UNIT_MIN_PHP)-cli', $makefile );
	}

	public function test_the_readme_requires_the_minimum(): void {
		$this->assertMatchesRegularExpression(
			'/^Requires PHP:\s*' . preg_quote( self::MINIMUM, '/' ) . '\s*$/m',
			$this->read( 'readme.txt' )
		);
	}

	public function test_the_plugin_header_requires_the_minimum(): void {
		$this->assertMatchesRegularExpression(
			'/^\s*\*\s*Requires PHP:\s*' . preg_quote( self::MINIMUM, '/' ) . '\s*$/m',
			$this->read( 'diluxone-users.php' )
		);
	}

	/**
	 * The plugin has released no version (readme.txt's 1.0.0 still opens with
	 * `Unreleased.`), so nobody's site breaks and the entry carries no
	 * `Breaking changes:` line; the first release, written by hand with no
	 * fragment left in `changelog.d/` (#240), tells users the minimum.
	 */
	public function test_the_changelog_names_the_minimum(): void {
		$this->assertSame( 1, preg_match( '/^= 1\.0\.0 =\n(.*?)(?=^= |\z)/ms', $this->read( 'readme.txt' ), $entry ) );
		$this->assertMatchesRegularExpression( '/\bPHP ' . preg_quote( self::MINIMUM, '/' ) . '\b/', $entry[1] );
	}

	public function test_composer_resolves_for_the_minimum(): void {
		$composer = json_decode( $this->read( 'composer.json' ), true );
		$this->assertIsArray( $composer );
		$this->assertSame( '>=' . self::MINIMUM, $composer['require']['php'] ?? null );
		// A patch of 8.3: the dev tools are resolved for 8.3, never for a later
		// minor. The patch is the lowest Psalm 6 installs on (~8.3.16).
		$this->assertMatchesRegularExpression(
			'/^' . preg_quote( self::MINIMUM, '/' ) . '\.\d+$/',
			(string) ( $composer['config']['platform']['php'] ?? '' )
		);
	}
}
