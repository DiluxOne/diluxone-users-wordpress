<?php
/**
 * The development tools install at least the versions the suites are run with.
 *
 * Reads package-lock.json, which is what `npm ci` installs, and checks the
 * end-to-end runner and the local environment: @playwright/test and
 * @wordpress/env at least the versions last brought in by Dependabot, and
 * `playwright` (the browsers' package) exactly the runner's version, since a
 * runner and a browser package out of step break every end-to-end run.
 * Nothing here ships: these are the dev tools, and node_modules is in
 * .distignore.
 */

namespace Tests\Unit\DiluxOneUsers;

use PHPUnit\Framework\TestCase;

class DevDependencyVersionsTest extends TestCase {

	/**
	 * The lowest version installed of each tool.
	 *
	 * @var array<string, string>
	 */
	private const MINIMUM = array(
		'@playwright/test' => '1.66.1',
		'@wordpress/env'   => '12.4.1',
	);

	/**
	 * The lock's packages, by their path in it.
	 *
	 * @return array<string, mixed>
	 */
	private function packages(): array {
		$this->assertFileExists( DILUXONE_USERS_DIR . 'package-lock.json' );
		$lock = json_decode( (string) file_get_contents( DILUXONE_USERS_DIR . 'package-lock.json' ), true );
		$this->assertIsArray( $lock );
		$this->assertIsArray( $lock['packages'] ?? null );
		return $lock['packages'];
	}

	/**
	 * The version installed at the top of node_modules, or '' when none is.
	 */
	private function installed( string $name ): string {
		$package = $this->packages()[ 'node_modules/' . $name ] ?? null;
		return is_array( $package ) && isset( $package['version'] ) ? (string) $package['version'] : '';
	}

	public function test_the_tools_install_at_least_their_minimum(): void {
		foreach ( self::MINIMUM as $name => $minimum ) {
			$version = $this->installed( $name );
			$this->assertNotSame( '', $version, "package-lock.json installs no {$name}." );
			$this->assertTrue(
				version_compare( $version, $minimum, '>=' ),
				"package-lock.json installs {$name} {$version}, below {$minimum}."
			);
		}
	}

	public function test_the_browsers_match_the_runner(): void {
		$runner   = $this->installed( '@playwright/test' );
		$browsers = $this->installed( 'playwright' );
		$this->assertNotSame( '', $browsers, 'package-lock.json installs no playwright.' );
		$this->assertSame( $runner, $browsers, 'playwright must be the same version as @playwright/test.' );
	}

	public function test_package_json_asks_for_at_least_the_minimum(): void {
		$manifest = json_decode( (string) file_get_contents( DILUXONE_USERS_DIR . 'package.json' ), true );
		$this->assertIsArray( $manifest );
		foreach ( self::MINIMUM as $name => $minimum ) {
			$range = (string) ( $manifest['devDependencies'][ $name ] ?? '' );
			$this->assertMatchesRegularExpression( '/^[\^~]?\d+\.\d+\.\d+$/', $range, "package.json's range for {$name}." );
			$this->assertTrue(
				version_compare( ltrim( $range, '^~' ), $minimum, '>=' ),
				"package.json asks for {$name} {$range}, below {$minimum}."
			);
		}
	}
}
