<?php
/**
 * Issue #284: the social buttons, the Summary row "A social account", the
 * "Ways in" box and the "Right now" rail read the same state.
 *
 * The buttons on the sign-in form are a way in, and like every feature of the
 * plugin they wait for an administrator: on a site where nobody saved the
 * "Ways in" tab, Google working is no button on the form, and the screens
 * that say how each way in stands say so too.
 *
 * Runs on a single site and on a network alike: on a network the setting is
 * the network's, written from Network Admin.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MarkupAssertions;

class Issue284SocialDefaultTest extends IntegrationTestCase {

	use CoverSettingsSupport;
	use MarkupAssertions;

	protected function setUp(): void {
		parent::setUp();

		do_action( 'diluxone_users_register_panels' );
	}

	protected function tearDown(): void {
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/** Google set up and tested, so it works; whether its button shows is not touched. */
	private function google_works(): void {
		diluxone_users_update_option(
			'diluxone_users_sso',
			array(
				'google' => array(
					'active' => 1,
					'id'     => 'g-id',
					'secret' => 'g-secret',
					'tested' => 1,
				),
			),
			false
		);
	}

	/** The sign-in form as a visitor gets it. */
	private function sign_in_page(): string {
		$admin = get_current_user_id();
		wp_set_current_user( 0 );

		try {
			return diluxone_users_shortcode_login( array() );
		} finally {
			wp_set_current_user( $admin );
		}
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

	/** Access › "Ways in", as its administrator sees it. */
	private function ways_tab(): string {
		$_GET = array(
			'page' => 'diluxone-users-login',
			'tab'  => 'ways',
		);

		return $this->draw( 'diluxone_users_screen_login' );
	}

	private function assert_buttons( bool $shown, string $why ): void {
		$html = $this->sign_in_page();

		if ( $shown ) {
			$this->assertHasElement( $html, 'a', array( 'class' => 'diluxone-users-social diluxone-users-social--google' ), null, $why );
		} else {
			$this->assertStringNotContainsString( 'diluxone-users-social--google', $html, $why );
		}
	}

	private function assert_box( bool $checked, string $why ): void {
		$html = $this->ways_tab();

		$this->assertHasElement( $html, 'input', array( 'name' => 'diluxone_users_sso_login' ), null, 'the box is drawn' );

		if ( $checked ) {
			$this->assertHasElement( $html, 'input', array( 'name' => 'diluxone_users_sso_login', 'checked' => true ), null, $why );
		} else {
			$this->assertNoElement( $html, 'input', array( 'name' => 'diluxone_users_sso_login', 'checked' => true ), $why );
		}
	}

	/* ── C1 ────────────────────────────────────────────────────────── */

	public function test_c1_never_saved_the_buttons_the_row_and_the_box_agree(): void {
		$this->the_admin();
		$this->google_works();
		diluxone_users_delete_option( 'diluxone_users_sso_login' );

		$this->assertSame( array( 'google' ), array_keys( diluxone_users_sso_available() ), 'Google works' );

		$this->assert_buttons( false, 'nobody ticked the buttons: none on the form' );
		$this->assertNotSame( 'active', $this->social_row()['state'], 'and the row does not say Active' );
		$this->assert_box( false, 'and the box is not ticked' );

		diluxone_users_update_option( 'diluxone_users_sso_login', 1 );

		$this->assert_buttons( true, 'ticked and saved: the button shows' );
		$this->assertSame( 'active', $this->social_row()['state'], 'the row says Active' );
		$this->assert_box( true, 'the box is ticked' );
	}

	/* ── C2 ────────────────────────────────────────────────────────── */

	public function test_c2_the_row_and_right_now_agree_on_google_while_the_box_was_never_saved(): void {
		$this->the_admin();
		$this->google_works();
		diluxone_users_update_option( 'diluxone_users_login_method', 'password' );
		diluxone_users_delete_option( 'diluxone_users_sso_login' );

		$row   = $this->social_row();
		$state = diluxone_users_login_state();

		$this->assertSame(
			'active' === $row['state'],
			str_contains( $state['detail'], 'Google' ),
			'"Right now" names Google if and only if the row "A social account" says Active (row: ' . $row['state'] . ', right now: ' . $state['detail'] . ')'
		);
		$this->assertStringNotContainsString( 'Google', $state['detail'], 'nobody ticked the buttons: Google is not a way in' );
		$this->assertSame( 'Open: people sign in with a username and password.', $state['detail'] );

		diluxone_users_update_option( 'diluxone_users_sso_login', 1 );

		$this->assertSame( 'active', $this->social_row()['state'], 'ticked: the row says Active' );
		$this->assertStringContainsString( 'Google', diluxone_users_login_state()['detail'], 'and "Right now" names Google' );
	}

	/* ── C3 ────────────────────────────────────────────────────────── */

	public function test_c3_unticked_and_saved_on_ways_in_no_button_and_the_row_says_off(): void {
		$this->the_admin();
		$this->google_works();
		diluxone_users_update_option( 'diluxone_users_login_method', 'password' );
		diluxone_users_update_option( 'diluxone_users_sso_login', 1 );

		$this->assert_buttons( true, 'ticked: the button shows before the save' );

		if ( is_multisite() ) {
			// On a network the box is the network's: the hub's "Ways in" form
			// leaves it as it stands, and Network Admin, which has no Access
			// screen, draws it with the rules on Social and saves it there.
			$this->in_network_admin();
			$this->send_panel( 'diluxone-users-social', array( 'diluxone_users_sso_verified_only' => '1' ) );
			diluxone_users_social_rules_save();
			$GLOBALS['current_screen'] = null;
		} else {
			$this->send_panel( 'diluxone-users-login', array( 'diluxone_users_login_method' => array( 'password' ) ) );
			$this->assertTrue( diluxone_users_login_ways_save(), 'the form was taken' );
		}

		$this->assertSame( 0, (int) diluxone_users_raw_get( 'diluxone_users_sso_login' ), 'unticked is stored as off' );
		$this->assert_buttons( false, 'unticked and saved: no social button on the sign-in page' );
		$this->assertSame( 'off', $this->social_row()['state'], 'and the Summary row says Off' );
		$this->assert_box( false, 'and the box is not ticked' );
	}
}
