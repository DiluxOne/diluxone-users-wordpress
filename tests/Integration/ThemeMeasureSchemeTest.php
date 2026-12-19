<?php
/**
 * The page's scheme, said on <html> as `data-diluxone-users-scheme`.
 *
 * Both scripts that follow the theme's colours say it (the early one in the
 * head, before the first paint, and the measurer, each time it measures
 * again), wherever the colours are the theme's: also with a palette that
 * answers every part and so leaves nothing to measure. With the plugin's own
 * colours there is one light palette and neither runs.
 */

namespace Tests\Integration;

class ThemeMeasureSchemeTest extends IntegrationTestCase {

	/** @var array<string, array<string, string>> */
	private array $palette = array();

	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;

		$this->hook( 'diluxone_users_theme_palette', array( $this, 'the_palette' ), 100 );
	}

	protected function tearDown(): void {
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;

		parent::tearDown();
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	public function the_palette(): array {
		return $this->palette;
	}

	/** A palette whose names answer every part the plugin paints. */
	private function every_part_named(): void {
		foreach ( array( 'primary', 'base', 'contrast', 'contrast-2', 'base-2', 'border' ) as $slug ) {
			$this->palette[ $slug ] = array(
				'name'  => $slug,
				'color' => '#123456',
			);
		}
	}

	/**
	 * What the early script prints, inline, in the head; '' when it is not
	 * queued. On a screen the plugin draws, so with its stylesheet queued.
	 */
	private function early( bool $drawn = true ): string {
		$this->as_front_end();

		if ( $drawn ) {
			wp_register_style( 'diluxone-users', false, array(), '1' );
			wp_enqueue_style( 'diluxone-users' );
		}

		diluxone_users_measure_early();

		if ( ! wp_script_is( 'diluxone-users-theme-colors-early', 'enqueued' ) ) {
			return '';
		}

		return implode( "\n", array_filter( (array) wp_scripts()->get_data( 'diluxone-users-theme-colors-early', 'after' ) ) );
	}

	/** Whether the measurer is queued on a page with the plugin's stylesheet. */
	private function measurer(): bool {
		$this->as_front_end();
		wp_register_style( 'diluxone-users', false, array(), '1' );
		wp_enqueue_style( 'diluxone-users' );
		diluxone_users_measure();

		return wp_script_is( 'diluxone-users-theme-colors', 'enqueued' );
	}

	public function test_the_device_decides_and_the_early_script_says_the_scheme(): void {
		$this->theme_colors( true );

		$this->assertNotSame( array(), diluxone_users_color_measured_roles(), 'parts left to measure' );
		$this->assertStringContainsString( 'setAttribute("data-diluxone-users-scheme",d?"dark":"light")', $this->early() );
		$this->assertTrue( $this->measurer() );
	}

	public function test_a_palette_that_answers_every_part_still_says_the_scheme(): void {
		$this->every_part_named();
		$this->theme_colors( true );

		$this->assertSame( array(), diluxone_users_color_measured_roles(), 'nothing left to measure' );
		$early = $this->early();
		$this->assertStringContainsString( 'data-diluxone-users-scheme', $early, 'the early script runs all the same' );
		$this->assertStringNotContainsString( 'localStorage', $early, 'and paints nothing kept from before over the palette' );
		$this->assertTrue( $this->measurer(), 'and the measurer, which follows a change of scheme' );
		$this->assertStringContainsString( '"roles":[]', (string) wp_scripts()->get_data( 'diluxone-users-theme-colors', 'data' ) );
	}

	public function test_the_sites_switch_says_the_scheme_it_reads(): void {
		$this->every_part_named();
		$this->theme_colors( true );
		diluxone_users_update_option( 'diluxone_users_dark_follows', 'site' );
		diluxone_users_update_option( 'diluxone_users_dark_signal', 'html .is-dark' );

		$early = $this->early();

		$this->assertStringContainsString( 'r.setAttribute("data-diluxone-users-scheme",c);if(!paint)return;', $early );
		$this->assertStringContainsString( '"name":"is-dark"', $early );
		$this->assertStringEndsWith( ',0,0);', $early, 'not the page of its own, nothing to paint' );
		$this->assertTrue( $this->measurer() );
	}

	public function test_the_sites_switch_with_parts_to_measure_paints_what_was_kept(): void {
		$this->theme_colors( true );
		diluxone_users_update_option( 'diluxone_users_dark_follows', 'site' );
		diluxone_users_update_option( 'diluxone_users_dark_signal', 'html .is-dark' );

		$this->assertStringEndsWith( ',0,1);', $this->early() );
	}

	public function test_the_plugins_own_colours_say_no_scheme(): void {
		$this->theme_colors( false );
		diluxone_users_update_option( 'diluxone_users_dark_follows', 'site' );
		diluxone_users_update_option( 'diluxone_users_dark_signal', 'html .is-dark' );

		$this->assertSame( '', $this->early(), 'no early script' );
		$this->assertFalse( $this->measurer(), 'no measurer' );
	}

	public function test_a_page_with_nothing_of_the_plugin_says_no_scheme(): void {
		$this->theme_colors( true );

		$this->assertSame( '', $this->early( false ), 'no early script where the plugin draws nothing' );
	}

	public function test_the_admin_says_no_scheme(): void {
		$this->theme_colors( true );
		set_current_screen( 'dashboard' );

		diluxone_users_measure_early();
		$this->assertFalse( wp_script_is( 'diluxone-users-theme-colors-early', 'enqueued' ) );
	}
}
