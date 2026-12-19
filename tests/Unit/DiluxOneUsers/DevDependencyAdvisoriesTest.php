<?php
/**
 * No development tool installs a version with an open security advisory.
 *
 * The packages below come in through @wordpress/env, wp-playground and
 * Playwright, most of them indirectly, so Dependabot opens no pull request
 * for them; `overrides` in package.json pins them to a fixed version. This
 * reads package-lock.json, which is what `npm ci` installs, and fails if any
 * copy of them falls in a range an advisory names. Nothing here ships: these
 * are the dev tools, and node_modules is in .distignore.
 */

namespace Tests\Unit\DiluxOneUsers;

use PHPUnit\Framework\TestCase;

class DevDependencyAdvisoriesTest extends TestCase {

	/**
	 * The advised ranges, as `[ lowest affected, highest affected ]`, both
	 * inclusive; null when the range is open at that end.
	 *
	 * @var array<string, list<array{0: ?string, 1: string}>>
	 */
	private const ADVISED = array(
		'ws'              => array( array( '8.0.0', '8.22.2' ) ),
		'isomorphic-git'  => array( array( null, '1.38.7' ) ),
		'cross-spawn'     => array( array( '7.0.0', '7.1.0' ) ),
		'fast-xml-parser' => array( array( null, '5.12.0' ) ),
		'minimatch'       => array( array( '7.0.0', '11.0.7' ) ),
		'glob'            => array( array( null, '14.0.5' ) ),
		'rimraf'          => array( array( '4.2.0', '6.1.1' ) ),
	);

	/**
	 * Every installed copy of the advised packages, by its path in the lock.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private function installed(): array {
		$this->assertFileExists( DILUXONE_USERS_DIR . 'package-lock.json' );
		$lock = json_decode( (string) file_get_contents( DILUXONE_USERS_DIR . 'package-lock.json' ), true );
		$this->assertIsArray( $lock );
		$this->assertIsArray( $lock['packages'] ?? null );

		$found = array();
		foreach ( $lock['packages'] as $path => $package ) {
			$at = strrpos( (string) $path, 'node_modules/' );
			if ( false === $at ) {
				continue;
			}
			$name = substr( (string) $path, $at + strlen( 'node_modules/' ) );
			if ( isset( self::ADVISED[ $name ] ) && is_array( $package ) && isset( $package['version'] ) ) {
				$found[ (string) $path ] = array( $name, (string) $package['version'] );
			}
		}
		return $found;
	}

	public function test_the_lock_installs_the_packages_it_checks(): void {
		$names = array_unique( array_column( $this->installed(), 0 ) );
		// If the tools stop pulling one of them in, the check for it is moot,
		// not failed; but the lock must still be read, so some must be there.
		$this->assertNotEmpty( $names );
	}

	public function test_no_installed_copy_falls_in_an_advised_range(): void {
		$vulnerable = array();
		foreach ( $this->installed() as $path => list( $name, $version ) ) {
			foreach ( self::ADVISED[ $name ] as list( $low, $high ) ) {
				if ( ( null === $low || version_compare( $version, $low, '>=' ) ) && version_compare( $version, $high, '<=' ) ) {
					$vulnerable[] = "{$path} {$version}";
				}
			}
		}
		$this->assertSame( array(), $vulnerable, 'These copies have an open advisory; bump their parent or add an override in package.json.' );
	}
}
