<?php
/**
 * docs/architecture.md says what the screens do.
 *
 * Defaults are WordPress's behaviour, and every control and every summary row
 * shows the setting's current value, saved or not. The rule it replaced (a
 * setting nobody saved drawn with nothing chosen, reading Not configured) is
 * gone from the code, so it has to be gone from the document too: a doc that
 * describes something the code no longer does is a bug.
 */

namespace Tests\Unit\DiluxOneUsers;

use PHPUnit\Framework\TestCase;

class ArchitectureDocTest extends TestCase {

	private function doc( string $file = 'architecture.md' ): string {
		$path = DILUXONE_USERS_DIR . 'docs/' . $file;

		$this->assertFileExists( $path );
		$contents = file_get_contents( $path );
		$this->assertIsString( $contents );

		// One line per paragraph or bullet, whatever the wrapping.
		return (string) preg_replace( '/\s+/', ' ', $contents );
	}

	public function test_it_says_the_defaults_are_wordpresss_behaviour(): void {
		$this->assertMatchesRegularExpression( "/defaults are WordPress(’|')s behaviour/i", $this->doc() );
	}

	public function test_it_says_every_control_shows_its_current_value(): void {
		$this->assertMatchesRegularExpression( '/every control [^.]*shows [^.]*current value/i', $this->doc() );
	}

	public function test_it_no_longer_says_a_setting_nobody_saved_is_drawn_with_nothing_chosen(): void {
		$doc = $this->doc();

		$this->assertStringNotContainsStringIgnoringCase( 'no box is ticked and no option chosen', $doc );
		$this->assertDoesNotMatchRegularExpression( '/nobody saved[^.]*Not configured/i', $doc, 'an unsaved setting does not read Not configured' );
	}

	public function test_extending_says_a_waiting_group_keeps_the_value_in_force(): void {
		$doc = $this->doc( 'extending.md' );

		$this->assertStringNotContainsStringIgnoringCase( 'disabled with nothing chosen', $doc );
		$this->assertMatchesRegularExpression( '/draws the group disabled with the value in force chosen/i', $doc );
	}
}
