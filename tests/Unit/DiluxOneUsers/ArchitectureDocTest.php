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
		return $this->flat( $this->contents( $file ) );
	}

	private function contents( string $file ): string {
		$path = DILUXONE_USERS_DIR . 'docs/' . $file;

		$this->assertFileExists( $path );
		$contents = file_get_contents( $path );
		$this->assertIsString( $contents );

		return $contents;
	}

	/** One line per paragraph or bullet, whatever the wrapping. */
	private function flat( string $text ): string {
		return (string) preg_replace( '/\s+/', ' ', $text );
	}

	/** What a document says under one heading, up to the next one: words elsewhere in it do not count. */
	private function section( string $file, string $heading ): string {
		$found = preg_match( '/^#{2,6} ' . preg_quote( $heading, '/' ) . '$(.*?)(?=^#{1,6} |\z)/ms', $this->contents( $file ), $section );

		$this->assertSame( 1, $found, $file . ' has the section "' . $heading . '"' );

		return $this->flat( $section[1] );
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

	/* ── Reading a held account, in extending.md ─────────────────────── */

	private function holding(): string {
		return $this->section( 'extending.md', 'Holding a new account' );
	}

	public function test_extending_gives_the_signature_an_add_on_reads_a_hold_with(): void {
		$this->assertStringContainsString( '`diluxone_users_held_details( string $handle ): ?array`', $this->holding() );
	}

	public function test_extending_says_each_of_the_five_keys_of_a_hold(): void {
		$doc = $this->holding();

		$this->assertMatchesRegularExpression( '/- `door`: `form`, `link` or `social`/', $doc );
		$this->assertMatchesRegularExpression( '/- `email`: the address/', $doc );
		$this->assertMatchesRegularExpression( "/- `provider`: [^-]*`social`[^-]*`''`/", $doc );
		$this->assertMatchesRegularExpression( '/- `status`: /', $doc );
		$this->assertMatchesRegularExpression( '/- `expires`: [^-]*unix time[^-]*`int`/', $doc );
	}

	/**
	 * @dataProvider statuses
	 */
	public function test_extending_says_each_status_of_a_hold_beside_what_resume_and_refuse_answer( string $status, string $answer ): void {
		$this->assertMatchesRegularExpression( '/- `' . $status . '`: [^-]*' . $answer . '/', $this->holding() );
	}

	/** @return array<string, array{string, string}> */
	public static function statuses(): array {
		return array(
			'held'    => array( 'held', 'resumed or refused' ),
			'used'    => array( 'used', '`held_used`' ),
			'refused' => array( 'refused', '`held_refused`' ),
			'expired' => array( 'expired', '`held_expired`' ),
		);
	}

	public function test_extending_says_when_there_is_no_hold_to_read(): void {
		$this->assertSame( 1, preg_match( '/It returns `null` [^.]*\./', $this->holding(), $when ), 'a sentence says when it is null' );

		foreach ( array( 'malformed', 'unknown', 'swept', 'erased', 'never held' ) as $case ) {
			$this->assertStringContainsString( $case, $when[0] );
		}
	}

	public function test_extending_s_example_reads_a_hold_before_it_resumes_it(): void {
		$this->assertGreaterThan( 0, preg_match_all( '/```php (.*?)```/', $this->holding(), $examples ) );

		$example = implode( ' ', $examples[1] );
		$read    = strpos( $example, 'diluxone_users_held_details( $handle )' );
		$resume  = strpos( $example, 'diluxone_users_held_resume( $handle )' );

		$this->assertIsInt( $read, 'the example reads the hold' );
		$this->assertIsInt( $resume, 'and resumes it' );
		$this->assertLessThan( $resume, $read, 'in that order' );
		$this->assertMatchesRegularExpression( "/null === \\\$details \|\| 'held' !== \\\$details\['status'\]/", $example, 'it stops when there is nothing to resume' );
		$this->assertStringContainsString( 'is_wp_error( $result )', $example, 'and still handles what resume answers' );
	}
}
