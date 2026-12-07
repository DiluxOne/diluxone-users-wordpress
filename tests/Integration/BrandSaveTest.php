<?php
/**
 * Your brand: what the tab shows is what the tab saves.
 *
 * The picker for the mark above the sign-in form sat on this tab and nothing
 * on this tab's save read it: "Saved." came back, the picker came back empty,
 * and the sign-in page never showed a logo. Another screen even sent people
 * here to set it.
 */

namespace Tests\Integration;

class BrandSaveTest extends IntegrationTestCase {

	public function test_the_mark_picked_on_the_tab_is_kept(): void {
		$this->postPanel( DILUXONE_USERS_DESIGN, array( 'diluxone_users_login_logo' => '42' ) );

		diluxone_users_design_brand_save();

		$this->assertSame( 42, (int) diluxone_users_raw_get( 'diluxone_users_login_logo' ) );
	}

	public function test_removing_the_mark_clears_it(): void {
		diluxone_users_update_option( 'diluxone_users_login_logo', 42 );
		$this->postPanel( DILUXONE_USERS_DESIGN, array( 'diluxone_users_login_logo' => '' ) );

		diluxone_users_design_brand_save();

		$this->assertSame( 0, (int) diluxone_users_raw_get( 'diluxone_users_login_logo' ) );
	}

	/**
	 * #255 C3: "The plugin's own colours" saved takes the front end back to
	 * the plugin's palette and the accent chosen on the tab; "From your
	 * theme" saved again brings the theme's palette back.
	 */
	public function test_own_and_theme_saved_switch_the_colours_on_the_front_end(): void {
		$this->hook(
			'diluxone_users_theme_palette',
			static fn(): array => array(
				'primary'  => array(
					'name'  => 'Primary',
					'color' => '#ff0000',
				),
				'contrast' => array(
					'name'  => 'Contrast',
					'color' => '#111111',
				),
			)
		);

		$this->postPanel(
			DILUXONE_USERS_DESIGN,
			array(
				'diluxone_users_look'         => 'own',
				'diluxone_users_style_accent' => '#15803d',
			)
		);
		diluxone_users_design_brand_save();

		$this->assertSame( 0, (int) diluxone_users_raw_get( 'diluxone_users_colors_theme' ), 'own stores 0' );
		$this->assertFalse( diluxone_users_colors_from_theme() );
		$this->assertSame( '', diluxone_users_theme_colors_css(), 'nothing of the theme’s palette' );
		$this->assertStringContainsString( '--diluxone-users-accent:#15803d;', diluxone_users_style_tokens(), 'the accent chosen on the tab' );

		$this->postPanel( DILUXONE_USERS_DESIGN, array( 'diluxone_users_look' => 'theme' ) );
		diluxone_users_design_brand_save();

		$this->assertSame( 1, (int) diluxone_users_raw_get( 'diluxone_users_colors_theme' ), 'theme stores 1' );
		$this->assertTrue( diluxone_users_colors_from_theme() );
		$this->assertSame( ':root{--diluxone-users-accent:#ff0000;--diluxone-users-accent-bg:#ff0000;--diluxone-users-text:#111111;}', diluxone_users_theme_colors_css(), 'the theme’s palette is back' );
		$this->assertStringNotContainsString( '--diluxone-users-accent:#15803d;', diluxone_users_style_tokens(), 'and the accent chosen on the tab no longer beats it' );
		$this->assertSame( '#15803d', diluxone_users_raw_get( 'diluxone_users_style_accent' ), 'kept for the day it is chosen again' );
	}
}
