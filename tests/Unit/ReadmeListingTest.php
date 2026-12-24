<?php
/**
 * What the wordpress.org listing of 1.0.0 shows.
 *
 * The listing is built from readme.txt and .wordpress-org/, and is read by
 * somebody deciding whether to install the plugin: a first release, not the
 * log of how it was built. These read the files the listing is made of.
 */

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ReadmeListingTest extends TestCase {

	private static function readme(): string {
		$readme = file_get_contents( DILUXONE_USERS_DIR . 'readme.txt' );

		self::assertIsString( $readme );

		return str_replace( "\r\n", "\n", $readme );
	}

	/**
	 * The lines of the `= 1.0.0 =` entry, up to the next entry or the end.
	 *
	 * @return list<string>
	 */
	private static function first_release(): array {
		$readme = self::readme();

		self::assertSame( 1, preg_match( '/^= 1\.0\.0 =\n(.*?)(?=^= |\z)/ms', $readme, $entry ) );

		return explode( "\n", trim( $entry[1] ) );
	}

	/**
	 * Whether 1.0.0 is still waiting to be published: its entry is the
	 * newest and starts with the maintainer's `Unreleased.` line. The pull
	 * request that removes the line publishes it, and from there the
	 * fragments of later changes wait in `changelog.d/` for the next entry.
	 */
	private static function first_release_is_unpublished( string $readme ): bool {
		return 1 === preg_match( '/^== Changelog ==\n\s*= 1\.0\.0 =\nUnreleased\.\n/m', $readme );
	}

	public function test_c1_the_first_release_says_it_is_the_first(): void {
		$lines = self::first_release();

		if ( self::first_release_is_unpublished( self::readme() ) ) {
			$this->assertSame( 'Unreleased.', array_shift( $lines ) );
		}

		$lines = array_values( array_filter( $lines, static fn ( string $line ): bool => '' !== $line ) );
		$this->assertSame( 'First public release.', $lines[0] );
	}

	public function test_c1_the_pins_hold_only_until_the_maintainer_publishes_1_0_0(): void {
		$entry = "\n\nFirst public release.\n\n* User fields.\n";

		$this->assertTrue( self::first_release_is_unpublished( "== Changelog ==\n\n= 1.0.0 =\nUnreleased." . $entry ) );
		$this->assertFalse( self::first_release_is_unpublished( "== Changelog ==\n\n= 1.0.0 =" . $entry ) );
		$this->assertFalse( self::first_release_is_unpublished( "== Changelog ==\n\n= 1.0.1 =\nUnreleased.\n\n* A fix.\n\n= 1.0.0 =\nUnreleased." . $entry ) );
	}

	public function test_c1_the_first_release_names_what_it_brings_in_eight_bullets_or_fewer(): void {
		$bullets = array_values(
			array_filter(
				self::first_release(),
				static fn ( string $line ): bool => str_starts_with( $line, '* ' )
			)
		);

		$this->assertNotEmpty( $bullets );
		$this->assertLessThanOrEqual( 8, count( $bullets ) );

		foreach ( $bullets as $bullet ) {
			foreach ( array( 'no longer', 'instead of', 'as before', 'now ', 'after the update' ) as $change ) {
				$this->assertStringNotContainsStringIgnoringCase( $change, $bullet, 'A first release changed nothing: ' . $bullet );
			}
		}
	}

	public function test_c2_no_fragment_waits_to_be_added_to_the_first_release(): void {
		$fragments = glob( DILUXONE_USERS_DIR . 'changelog.d/*.md' );

		if ( ! self::first_release_is_unpublished( self::readme() ) ) {
			// Published: a later change's fragment waits for the next entry.
			$this->assertIsArray( $fragments );
			return;
		}

		$this->assertSame( array(), $fragments );
	}

	/**
	 * README without its `== Changelog ==` section, from its heading up to
	 * the next `== ... ==` heading or the end: the listing a visitor reads,
	 * which the changelog, growing with each release, does not weigh on.
	 */
	private static function listing_outside_changelog( string $readme ): string {
		$listing = preg_replace( '/^== Changelog ==\n.*?(?=^== .+ ==$|\z)/ms', '', $readme );

		self::assertIsString( $listing );

		return $listing;
	}

	public function test_c3_the_readme_is_short_enough_to_be_read(): void {
		$this->assertLessThan( 14000, strlen( self::listing_outside_changelog( self::readme() ) ) );
	}

	public function test_c3_a_long_changelog_entry_does_not_count_against_the_listing(): void {
		$bullets = '';
		for ( $i = 1; $i <= 60; $i++ ) {
			$bullets .= "* A fix a release writes into the changelog, number {$i}, long enough to weigh on the file.\n";
		}

		$readme = preg_replace( '/^== Changelog ==\n/m', "== Changelog ==\n\n= 1.0.1 =\n\n" . $bullets . "\n", self::readme(), 1 );

		$this->assertIsString( $readme );
		$this->assertStringContainsString( '= 1.0.1 =', $readme );
		$this->assertGreaterThan( 14000, strlen( $readme ) );
		$this->assertLessThan( 14000, strlen( self::listing_outside_changelog( $readme ) ) );
	}

	public function test_c3_a_listing_too_long_outside_the_changelog_is_still_caught(): void {
		$readme  = self::readme();
		$padding = str_repeat( "A sentence the Description grows by, which a visitor has to read.\n", (int) ceil( ( 14000 - strlen( self::listing_outside_changelog( $readme ) ) ) / 66 ) + 1 );

		$padded = preg_replace( '/^== Description ==\n/m', "== Description ==\n\n" . $padding . "\n", $readme, 1 );

		$this->assertIsString( $padded );
		$this->assertStringContainsString( $padding, self::listing_outside_changelog( $padded ) );
		$this->assertGreaterThanOrEqual( 14000, strlen( self::listing_outside_changelog( $padded ) ) );
	}

	/**
	 * A caption as the readme and the spec both write it: no capital to
	 * start, one kind of apostrophe, no full stop to end.
	 */
	private static function caption( string $caption ): string {
		$caption = rtrim( str_replace( "\u{2019}", "'", trim( $caption ) ), '.' );

		return strtolower( substr( $caption, 0, 1 ) ) . substr( $caption, 1 );
	}

	public function test_c5_each_of_the_fourteen_pictures_has_the_caption_its_spec_gives_it(): void {
		$readme = self::readme();

		$this->assertSame( 1, preg_match( '/^== Screenshots ==\n(.*?)(?=^== )/ms', $readme, $section ) );
		preg_match_all( '/^(\d+)\. (.+)$/m', $section[1], $lines, PREG_SET_ORDER );

		$readme_captions = array();
		foreach ( $lines as $line ) {
			$readme_captions[ (int) $line[1] ] = self::caption( $line[2] );
		}

		$this->assertSame( range( 1, 14 ), array_keys( $readme_captions ) );

		$spec = file_get_contents( DILUXONE_USERS_DIR . 'tests/e2e/specs/listing-screenshots.spec.ts' );
		$this->assertIsString( $spec );

		// The dashboard's pictures, from the SCREENS table; the rest, from the
		// titles of their own tests.
		preg_match_all( "/n: (\\d+),\\s*screen: '[^']*',\\s*tab: '[^']*',\\s*caption: '([^']*)'/", $spec, $rows, PREG_SET_ORDER );
		preg_match_all( "/test\\('(\\d+) · ([^']*)'/u", $spec, $titles, PREG_SET_ORDER );

		$spec_captions = array();
		foreach ( array_merge( $rows, $titles ) as $match ) {
			$spec_captions[ (int) $match[1] ] = self::caption( $match[2] );
		}
		ksort( $spec_captions );

		$this->assertSame( $spec_captions, $readme_captions );

		foreach ( array_keys( $readme_captions ) as $n ) {
			$this->assertFileExists( DILUXONE_USERS_DIR . ".wordpress-org/screenshot-{$n}.png" );
		}

		$this->assertStringContainsString( 'the setup assistant', $readme_captions[14] );
	}

	/**
	 * `make screenshots` says how many pictures it takes, in its comment and
	 * in its help: the same number the readme captions.
	 */
	public function test_c5_the_makefile_counts_the_fourteen_pictures(): void {
		$makefile = file_get_contents( DILUXONE_USERS_DIR . 'Makefile' );

		$this->assertIsString( $makefile );
		$this->assertStringContainsString( '.wordpress-org/screenshot-1..14.png', $makefile );
		$this->assertStringContainsString( '## Retake the 14 listing screenshots', $makefile );
	}

	/**
	 * Runs git in the plugin's checkout; null when it fails.
	 *
	 * @return list<string>|null
	 */
	private static function git( string $args ): ?array {
		exec( 'git -C ' . escapeshellarg( DILUXONE_USERS_DIR ) . ' ' . $args . ' 2>/dev/null', $out, $code );

		return 0 === $code ? array_values( array_filter( array_map( 'trim', $out ), static fn ( string $line ): bool => '' !== $line ) ) : null;
	}

	/**
	 * The files of the change that retook the listing and added picture 14
	 * (#327): while it is a pull request, everything its branch changed since
	 * main; once squash-merged, the one commit that added screenshot-14.png.
	 *
	 * @return list<string>|null Null when this checkout cannot tell (no git, a shallow clone, no main).
	 */
	private static function listing_change_files(): ?array {
		if ( array( 'false' ) !== self::git( 'rev-parse --is-shallow-repository' ) ) {
			return null;
		}

		$main = null;
		foreach ( array( 'origin/main', 'main' ) as $ref ) {
			if ( null !== self::git( 'rev-parse --verify --quiet ' . escapeshellarg( $ref . '^{commit}' ) ) ) {
				$main = $ref;
				break;
			}
		}

		$added = self::git( 'log --diff-filter=A --format=%H -- .wordpress-org/screenshot-14.png' );
		if ( null === $main || null === $added || array() === $added ) {
			return null;
		}

		$commit = (string) end( $added );
		if ( null !== self::git( 'merge-base --is-ancestor ' . escapeshellarg( $commit ) . ' ' . escapeshellarg( $main ) ) ) {
			return self::git( 'diff-tree --no-commit-id --name-only -r ' . escapeshellarg( $commit ) );
		}

		$base = self::git( 'merge-base HEAD ' . escapeshellarg( $main ) );

		return null === $base ? null : self::git( 'diff --name-only ' . escapeshellarg( $base[0] ) . ' HEAD' );
	}

	/**
	 * Retaking the listing changes nothing a site runs: the pull request's
	 * files are tests, pictures, the readme's captions, the Makefile and docs,
	 * and none is under includes/, assets/ or languages/ (#327, C4).
	 */
	public function test_c4_retaking_the_listing_changes_nothing_of_the_plugin_itself(): void {
		$files = self::listing_change_files();

		if ( null === $files ) {
			$this->markTestSkipped( 'This checkout has no full git history and main to list the change\'s files from.' );
		}

		$this->assertContains( '.wordpress-org/screenshot-14.png', $files );

		$plugin_files = array_values( array_filter( $files, static fn ( string $file ): bool => 1 === preg_match( '#^(includes|assets|languages)/#', $file ) ) );
		$this->assertSame( array(), $plugin_files );
	}
}
