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
}
