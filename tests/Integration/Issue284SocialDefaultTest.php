<?php
/**
 * Issue #284: the social buttons, Access › Summary's row "A social account",
 * the "Ways in" box and the "Right now" rail read the same state.
 *
 * With `diluxone_users_sso_login` never saved the sign-in page showed Google's
 * button while the row said not set up and the box was unticked. A setting
 * nobody saved now leaves the buttons off, as every other default leaves the
 * site as WordPress has it, and every reader says so.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MarkupAssertions;

class Issue284SocialDefaultTest extends IntegrationTestCase {

	use CoverSettingsSupport;
	use MarkupAssertions;

	protected function setUp(): void {
		parent::setUp();

		// Google set up and tested: it works.
		diluxone_users_update_option(
			'diluxone_users_sso',
			array(
				'google' => array(
					'active' => 1,
					'id'     => 'client-id',
					'secret' => 'client-secret',
					'tested' => 1,
				),
			),
			false
		);
	}

	protected function tearDown(): void {
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/** The sign-in page, as somebody signed out sees it. */
	private function sign_in_page(): string {
		$user = get_current_user_id();
		wp_set_current_user( 0 );

		try {
			return diluxone_users_shortcode_login();
		} finally {
			wp_set_current_user( $user );
		}
	}

	/** Whether the sign-in page shows a social button. */
	private function buttons_show(): bool {
		return str_contains( $this->sign_in_page(), 'diluxone-users-social--google' );
	}

	/**
	 * Access › Summary's row "A social account".
	 *
	 * @return array<string, string>
	 */
	private function social_row(): array {
		foreach ( diluxone_users_doors() as $row ) {
			if ( 'A social account' === ( $row['label'] ?? '' ) ) {
				return $row;
			}
		}

		$this->fail( 'Access › Summary has no row "A social account".' );
	}

	/** Whether the "Ways in" tab draws the social box ticked. */
	private function box_ticked(): bool {
		$html = $this->draw( 'diluxone_users_screen_login_ways' );

		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_sso_login' ), null, 'the box is drawn' );

		return array() !== self::markup_elements( $html, '*', array( 'name' => 'diluxone_users_sso_login', 'checked' => true ) );
	}

	public function test_c1_never_saved_the_buttons_the_row_and_the_box_agree(): void {
		$this->the_admin();
		diluxone_users_delete_option( 'diluxone_users_sso_login' );

		$this->assertNotSame( array(), diluxone_users_sso_available(), 'Google works' );

		$shows = $this->buttons_show();
		$row   = $this->social_row();

		$this->assertSame( 'active' === $row['state'], $shows, 'the buttons show if and only if the row says Active' );
		$this->assertSame( $shows, $this->box_ticked(), 'the box is ticked if and only if the buttons show' );
		$this->assertFalse( $shows, 'nobody ticked the buttons: none shows' );
		$this->assertNotSame( 'active', $row['state'] );

		diluxone_users_update_option( 'diluxone_users_sso_login', 1 );

		$this->assertTrue( $this->buttons_show(), 'ticked and saved, the button shows' );
		$this->assertSame( 'active', $this->social_row()['state'] );
		$this->assertTrue( $this->box_ticked() );
	}

	public function test_c2_the_rail_names_google_if_and_only_if_the_row_is_active(): void {
		$this->the_admin();
		diluxone_users_update_option( 'diluxone_users_login_method', 'password' );
		diluxone_users_delete_option( 'diluxone_users_sso_login' );

		$state  = diluxone_users_login_state();
		$active = 'active' === $this->social_row()['state'];

		$this->assertSame( $active, str_contains( $state['detail'], 'Google' ), 'the rail and the row agree on Google' );
		$this->assertFalse( $active, 'nobody ticked the buttons' );

		diluxone_users_update_option( 'diluxone_users_sso_login', 1 );

		$this->assertSame( 'active', $this->social_row()['state'] );
		$this->assertStringContainsString( 'Google', diluxone_users_login_state()['detail'] );
	}

	public function test_c3_unticked_and_saved_no_button_and_the_row_says_off(): void {
		$this->the_admin();
		diluxone_users_update_option( 'diluxone_users_login_method', 'password' );
		diluxone_users_update_option( 'diluxone_users_sso_login', 1 );

		$this->assertTrue( $this->buttons_show(), 'ticked, the button shows' );

		if ( is_multisite() ) {
			// On a network the buttons are the network's, switched on the
			// Social screen of Network Admin.
			$this->in_network_admin();
			$this->send_panel( 'diluxone-users-social', array( 'diluxone_users_sso_link_by_email' => '1' ) );
			diluxone_users_social_rules_save();
			$this->as_front_end();
		} else {
			$this->send_panel( 'diluxone-users-login', array( 'diluxone_users_login_method' => array( 'password' ) ) );
			$this->assertTrue( diluxone_users_login_ways_save() );
		}

		$this->assertSame( 0, (int) diluxone_users_raw_get( 'diluxone_users_sso_login' ), 'the box unticked is saved as off' );
		$this->assertFalse( $this->buttons_show(), 'no social button on the sign-in page' );
		$this->assertSame( 'off', $this->social_row()['state'], 'the row says Off' );
	}
}
