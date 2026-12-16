<?php
/**
 * Issue #273: `make i18n` leaves the .pot out of the form that merges.
 *
 * `wp i18n make-pot` writes source references, today's POT-Creation-Date and
 * an X-Generator line. `make i18n` must pass its output through the
 * organisation's form (`plugin-i18n.sh form`), so a run with no new string
 * changes nothing, and `make i18n-check` must check against today's code
 * without writing to `languages/`.
 *
 * The Makefile, the dx.mk it includes and `languages/` are copied into a temporary directory and
 * `make` runs there with WP_CLI pointed at a stub that writes a raw template
 * the way `wp i18n make-pot` does. Where gettext is missing (the composer
 * image the unit suite runs in), the recipe is asserted through `make -n`.
 */

namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;

class Issue273Test extends TestCase {

	private const POT = 'languages/diluxone-users.pot';

	private string $dir = '';

	private string $central = '';

	protected function setUp(): void {
		parent::setUp();
		if ( ! self::has( 'make' ) ) {
			$this->markTestSkipped( 'make is not installed.' );
		}
		$this->central = self::central();
		$this->dir     = sys_get_temp_dir() . '/dx-issue273-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir . '/languages', 0777, true );
		copy( DILUXONE_USERS_DIR . 'Makefile', $this->dir . '/Makefile' );
		// The Makefile includes the organisation's part of pre-pr.
		copy( DILUXONE_USERS_DIR . 'dx.mk', $this->dir . '/dx.mk' );
		foreach ( (array) glob( DILUXONE_USERS_DIR . 'languages/*.po*' ) as $file ) {
			copy( (string) $file, $this->dir . '/languages/' . basename( (string) $file ) );
		}
	}

	protected function tearDown(): void {
		if ( '' !== $this->dir && is_dir( $this->dir ) ) {
			exec( 'rm -rf ' . escapeshellarg( $this->dir ) );
		}
		parent::tearDown();
	}

	private static function has( string $command ): bool {
		exec( 'command -v ' . escapeshellarg( $command ) . ' 2>/dev/null', $out, $code );
		return 0 === $code;
	}

	/** The organisation's checkout, where plugin-i18n.sh lives ('' when none is here). */
	private static function central(): string {
		$candidates = array(
			(string) getenv( 'DX_CENTRAL' ),
			DILUXONE_USERS_DIR . '.dx-central',
			DILUXONE_USERS_DIR . 'build/dx-central',
		);
		foreach ( $candidates as $candidate ) {
			if ( '' !== $candidate && is_file( $candidate . '/scripts/plugin-i18n.sh' ) ) {
				return (string) realpath( $candidate );
			}
		}
		return '';
	}

	/** gettext and the organisation's script: what running the targets for real needs. */
	private function can_run(): bool {
		return '' !== $this->central && self::has( 'msgcat' ) && self::has( 'msgmerge' ) && self::has( 'msgfmt' );
	}

	/**
	 * The committed template as `wp i18n make-pot` writes it: a source line
	 * before every entry, today's date and the generator's name, plus any
	 * extra entry at the end (where the code would have it, not sorted).
	 */
	private function raw_template( string $extra = '' ): string {
		$pot = (string) file_get_contents( DILUXONE_USERS_DIR . self::POT );
		$pot = (string) preg_replace(
			'/^"POT-Creation-Date: .*\\\\n"$/m',
			'"POT-Creation-Date: ' . gmdate( 'Y-m-d\TH:i:s+00:00' ) . '\\n"' . "\n" . '"X-Generator: WP-CLI 2.11.0\\n"',
			$pot,
			1
		);
		$n   = 0;
		$pot = (string) preg_replace_callback(
			'/\n\n(?=(#[.,] |msgid "[^"]))/',
			static function () use ( &$n ): string {
				++$n;
				return "\n\n#: includes/file-" . $n . '.php:' . ( 10 * $n ) . "\n";
			},
			$pot
		);
		return $pot . $extra;
	}

	/** Runs make in the temporary directory with the stub as WP-CLI. */
	private function make( string $target, string $raw, bool $dry = false ): array {
		$raw_file = $this->dir . '/../' . basename( $this->dir ) . '.raw';
		file_put_contents( $raw_file, $raw );
		$stub = $this->dir . '.wp';
		// `wp i18n make-pot <source> <destination> …`: the destination is the fourth argument.
		file_put_contents( $stub, "#!/bin/sh\nmkdir -p \"\$(dirname \"\$4\")\"\ncp " . escapeshellarg( $raw_file ) . " \"\$4\"\n" );
		chmod( $stub, 0755 );
		$command = 'cd ' . escapeshellarg( $this->dir ) . ' && make --no-print-directory ' . ( $dry ? '-n ' : '' )
			. escapeshellarg( $target )
			. ' DOCKER=0 WP_CLI=' . escapeshellarg( $stub )
			. ' DX_CENTRAL=' . escapeshellarg( '' !== $this->central ? $this->central : $this->dir . '/no-central' )
			. ' 2>&1';
		exec( $command, $out, $code );
		@unlink( $raw_file );
		@unlink( $stub );
		return array( $code, implode( "\n", $out ) );
	}

	/** Every file under languages/, name => content. */
	private function languages(): array {
		$files = array();
		foreach ( (array) glob( $this->dir . '/languages/*' ) as $file ) {
			$files[ basename( (string) $file ) ] = (string) file_get_contents( (string) $file );
		}
		ksort( $files );
		return $files;
	}

	/** The recipe, where it cannot run: the template goes through the organisation's form. */
	private function assert_recipe_forms_the_template( string $target ): string {
		[ $code, $out ] = $this->make( $target, $this->raw_template(), true );
		$this->assertSame( 0, $code, $out );
		$this->assertStringContainsString( 'plugin-i18n.sh" form', $out, 'The template made by WP-CLI is not passed through plugin-i18n.sh form.' );
		return $out;
	}

	/** C1: unchanged strings, `make i18n` leaves the committed .pot byte for byte. */
	public function test_make_i18n_with_no_new_string_changes_nothing(): void {
		if ( ! $this->can_run() ) {
			$out = $this->assert_recipe_forms_the_template( 'i18n' );
			$this->assertStringContainsString( self::POT, $out );
			return;
		}
		[ $code, $out ] = $this->make( 'i18n', $this->raw_template() );
		$this->assertSame( 0, $code, $out );
		$this->assertSame(
			(string) file_get_contents( DILUXONE_USERS_DIR . self::POT ),
			(string) file_get_contents( $this->dir . '/' . self::POT ),
			'make i18n changed the committed .pot though no string changed.'
		);
	}

	/** C2: `make i18n-check` writes nothing under languages/, and every locale is complete. */
	public function test_make_i18n_check_leaves_languages_untouched(): void {
		if ( ! $this->can_run() ) {
			$out = $this->assert_recipe_forms_the_template( 'i18n-check' );
			$this->assertStringNotContainsString( self::POT, $out, 'make i18n-check writes the committed .pot.' );
			return;
		}
		$before         = $this->languages();
		[ $code, $out ] = $this->make( 'i18n-check', $this->raw_template() );
		$this->assertSame( 0, $code, $out );
		$this->assertStringContainsString( 'every locale complete', $out );
		$this->assertSame( $before, $this->languages(), 'make i18n-check changed a file under languages/.' );
	}

	/** C3: a new string reaches the .pot, which stays in the form plugin-i18n.sh check accepts. */
	public function test_make_i18n_adds_a_new_string_in_the_form_that_merges(): void {
		if ( ! $this->can_run() ) {
			$this->assert_recipe_forms_the_template( 'i18n' );
			return;
		}
		$extra          = "\n#: includes/new.php:1\nmsgid \"A string issue 273 adds\"\nmsgstr \"\"\n";
		[ $code, $out ] = $this->make( 'i18n', $this->raw_template( $extra ) );
		$this->assertSame( 0, $code, $out );
		$this->assertStringContainsString( 'msgid "A string issue 273 adds"', (string) file_get_contents( $this->dir . '/' . self::POT ) );
		exec( 'bash ' . escapeshellarg( $this->central . '/scripts/plugin-i18n.sh' ) . ' check ' . escapeshellarg( $this->dir ) . ' 2>&1', $check, $check_code );
		$this->assertSame( 0, $check_code, implode( "\n", $check ) );
	}
}
