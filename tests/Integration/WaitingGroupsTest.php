<?php
/**
 * A group that waits on another answer: drawn disabled with its current
 * value, and left alone by the save while it waits.
 *
 * What becomes of wp-login.php and the reset wait for a sign-in page, the
 * second step's methods and its link rule wait for the step to be on, and who
 * the dashboard profile rule reaches waits for a rule that reaches anybody.
 * Each is drawn with the value the site has selected, disabled under one line
 * saying what it waits for, and a disabled control sends nothing, so the save
 * of that tab keeps what was there. How long a session lasts, with nothing
 * saved, is WordPress's: Off, with the words "WordPress decides".
 *
 * Every case starts with no setting of the plugin's saved, which is what a
 * fresh activation leaves, and runs on both topologies.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MarkupAssertions;

class WaitingGroupsTest extends IntegrationTestCase {

	use CoverSettingsSupport;
	use MarkupAssertions;

	protected bool $fresh = true;

	protected function setUp(): void {
		parent::setUp();

		do_action( 'diluxone_users_register_panels' );
	}

	protected function tearDown(): void {
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/** The rows whose "change it" link lands on one tab of Security. */
	private function security_rows_for( string $tab ): array {
		$needle = 'page=' . DILUXONE_USERS_SECURITY . '&tab=' . $tab;

		return array_values(
			array_filter(
				diluxone_users_security_rows(),
				static fn( array $row ): bool => false !== strpos( $row['url'], $needle )
			)
		);
	}

	public function test_zero_and_zero_saved_is_off_and_says_wordpress_decides(): void {
		$this->where_the_network_is_set();

		diluxone_users_update_option( 'diluxone_users_session_long_days', 0 );
		diluxone_users_update_option( 'diluxone_users_session_short_days', 0 );

		$row = $this->security_rows_for( 'sessions' )[0];

		$this->assertSame( 'off', $row['state'] );
		$this->assertSame( 'WordPress decides', $row['word'] );
		$this->assertStringContainsString( '2 days, or 14', $row['detail'] );

		diluxone_users_update_option( 'diluxone_users_session_long_days', 21 );
		$row = $this->security_rows_for( 'sessions' )[0];
		$this->assertSame( 'active', $row['state'] );
		$this->assertArrayNotHasKey( 'word', $row );
		$this->assertStringContainsString( '21 days', $row['detail'] );
	}

	public function test_the_sessions_tab_and_its_rail_say_wordpress_decides(): void {
		$this->where_the_network_is_set();
		$this->the_admin();

		$html = $this->draw( 'diluxone_users_screen_sessions' );

		$this->assertStringContainsString( 'and the plugin changes nothing', $html, 'the section' );
		$this->assertStringContainsString( 'du-state__now', $html, 'the rail’s “Right now”' );
		$this->assertStringContainsString( 'diluxone-users-state--off">WordPress decides', $html, 'nothing saved is what the site does' );
		$this->assertStringNotContainsString( 'diluxone-users-state--unset', $html );
		$this->assertStringContainsString( 'WordPress decides how long a session lasts: 2 days, or 14', $html );
	}

	public function test_what_becomes_of_wp_login_and_the_reset_wait_for_a_page(): void {
		$this->the_admin();

		$html = $this->draw( 'diluxone_users_screen_login_page' );

		$this->assertSame( 2, substr_count( $html, 'du-waits-on is-waiting' ), 'both groups wait' );
		$this->assertSame( 2, substr_count( $html, '<p class="du-waits">' ), 'each under its own line, shown' );
		$this->assertStringContainsString( 'data-diluxone-users-waits="diluxone_users_login_page"', $html );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_wp_screens', 'value' => 'auto', 'checked' => true, 'disabled' => true ), null, 'the value the site has, disabled' );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_lost_password', 'value' => 'wp', 'checked' => true, 'disabled' => true ), null, 'the value the site has, disabled' );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_wp_screens', 'disabled' => true ) );
		$this->assertStringNotContainsString( 'diluxone-users-not-now', $html, 'no pending line and no pending pill on an option' );
		$this->assertStringNotContainsString( 'there is no sign-in page to land on yet', $html );

		$page = (int) wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Fresh sign in',
			)
		);
		diluxone_users_update_option( 'diluxone_users_login_page', $page );
		diluxone_users_update_option( 'diluxone_users_login_method', 'both' );

		$html = $this->draw( 'diluxone_users_screen_login_page' );

		$this->assertStringNotContainsString( 'is-waiting', $html );
		$this->assertSame( 2, substr_count( $html, '<p class="du-waits" hidden>' ), 'the lines stay for the script, hidden' );
		$this->assertHasElement( $html, '*', array( 'value' => 'auto', 'checked' => true ), null, 'the default, read through, once a page is there' );
		$this->assertNoElement( $html, '*', array( 'name' => 'diluxone_users_wp_screens', 'disabled' => true ) );
	}

	public function test_the_page_save_leaves_a_waiting_group_alone(): void {
		$this->the_admin();

		// What the browser sends while both groups wait: the page alone.
		$this->send_panel( 'diluxone-users-login', array( 'diluxone_users_login_page' => '0' ) );
		diluxone_users_login_page_save();

		$this->assertTrue( diluxone_users_option_is_set( 'diluxone_users_login_page' ) );
		$this->assertFalse( diluxone_users_option_is_set( 'diluxone_users_wp_screens' ) );
		$this->assertFalse( diluxone_users_option_is_set( 'diluxone_users_lost_password' ) );

		$this->send_panel(
			'diluxone-users-login',
			array(
				'diluxone_users_login_page'    => '0',
				'diluxone_users_wp_screens'    => 'mine',
				'diluxone_users_lost_password' => 'site',
			)
		);
		diluxone_users_login_page_save();

		$this->assertSame( 'mine', diluxone_users_option( 'diluxone_users_wp_screens' ) );
		$this->assertSame( 'site', diluxone_users_option( 'diluxone_users_lost_password' ) );
	}

	public function test_the_second_steps_groups_wait_while_it_is_off(): void {
		$this->where_the_network_is_set();
		$this->the_admin();

		$html = $this->draw( 'diluxone_users_screen_login_2fa' );

		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_2fa_mode', 'value' => 'off', 'checked' => true ), null, 'off, as WordPress has it' );
		$this->assertSame( 2, substr_count( $html, 'du-waits-on is-waiting' ), 'with what, and the link rule' );
		$this->assertStringContainsString( 'The second step is off, so nothing below is asked of anybody.', $html );
		$this->assertStringNotContainsString( 'No second step is chosen yet', $html );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_2fa_methods[]', 'value' => 'email', 'checked' => true, 'disabled' => true ), null, 'the methods the site has, disabled' );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_panel_drawn[]', 'value' => 'diluxone_users_2fa_methods', 'disabled' => true ), null, 'the line the save reads is disabled with the boxes' );
		$this->assertStringNotContainsString( 'diluxone-users-not-now', $html );

		diluxone_users_update_option( 'diluxone_users_2fa_mode', 'optional' );

		$html = $this->draw( 'diluxone_users_screen_login_2fa' );
		$this->assertStringNotContainsString( 'is-waiting', $html );
		$this->assertHasElement( $html, '*', array( 'value' => 'email', 'checked' => true ), null, 'the default method, once the step is on' );
	}

	public function test_the_second_step_save_writes_only_what_was_asked(): void {
		$this->where_the_network_is_set();
		$this->the_admin();

		// Saved with nothing chosen: nothing is written, and nothing refused.
		$this->send_panel( DILUXONE_USERS_SECURITY, array() );
		$this->assertTrue( diluxone_users_2fa_save() );
		$this->assertFalse( diluxone_users_option_is_set( 'diluxone_users_2fa_mode' ) );
		$this->assertFalse( diluxone_users_option_is_set( 'diluxone_users_2fa_methods' ) );

		// Off, with the groups under it disabled: the mode alone.
		$this->send_panel( DILUXONE_USERS_SECURITY, array( 'diluxone_users_2fa_mode' => 'off' ) );
		$this->assertTrue( diluxone_users_2fa_save() );
		$this->assertSame( 'off', diluxone_users_option( 'diluxone_users_2fa_mode' ) );
		$this->assertFalse( diluxone_users_option_is_set( 'diluxone_users_2fa_methods' ) );

		// On, with the boxes drawn and one ticked: all three.
		$this->send_panel(
			DILUXONE_USERS_SECURITY,
			array(
				'diluxone_users_2fa_mode'    => 'optional',
				'diluxone_users_panel_drawn' => array( 'diluxone_users_2fa_methods' ),
				'diluxone_users_2fa_methods' => array( 'email' ),
			)
		);
		$this->assertTrue( diluxone_users_2fa_save() );
		$this->assertSame( 'optional', diluxone_users_option( 'diluxone_users_2fa_mode' ) );
		$this->assertSame( array( 'email' ), diluxone_users_option( 'diluxone_users_2fa_methods' ) );

		// On, with the boxes drawn and none ticked: refused, as before.
		$this->send_panel(
			DILUXONE_USERS_SECURITY,
			array(
				'diluxone_users_2fa_mode'    => 'optional',
				'diluxone_users_panel_drawn' => array( 'diluxone_users_2fa_methods' ),
			)
		);
		$this->assertFalse( diluxone_users_2fa_save() );
		$this->assertSame( array( 'email' ), diluxone_users_option( 'diluxone_users_2fa_methods' ), 'nothing written' );
	}

	public function test_for_whom_waits_until_the_profile_is_redirected_or_closed(): void {
		$this->the_admin();

		$html = $this->draw( 'diluxone_users_screen_account_dashboard' );

		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_wp_profile', 'value' => 'allow', 'checked' => true ), null, 'left as WordPress ships it' );
		$this->assertStringContainsString( 'du-waits-on is-waiting', $html );
		$this->assertStringContainsString( 'data-diluxone-users-waits="diluxone_users_wp_profile"', $html );
		$this->assertStringContainsString( 'data-diluxone-users-waits-is="redirect block"', $html );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_wp_profile_scope', 'value' => 'all', 'checked' => true, 'disabled' => true ) );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_wp_profile_roles[]', 'disabled' => true ) );
		$this->assertStringNotContainsString( 'diluxone-users-not-now', $html, 'no pending pill' );

		diluxone_users_update_option( 'diluxone_users_wp_profile', 'allow' );
		$this->assertStringContainsString( 'du-waits-on is-waiting', $this->draw( 'diluxone_users_screen_account_dashboard' ), 'left as WordPress ships it: still waiting' );

		diluxone_users_update_option( 'diluxone_users_wp_profile', 'redirect' );
		$html = $this->draw( 'diluxone_users_screen_account_dashboard' );
		$this->assertStringNotContainsString( 'is-waiting', $html );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_wp_profile_scope', 'value' => 'all', 'checked' => true ) );
	}

	public function test_the_dashboard_save_leaves_the_profile_and_its_scope_alone_while_they_wait(): void {
		$this->the_admin();

		$this->send_panel( 'diluxone-users-account', array( 'diluxone_users_admin_bar' => 'wp' ) );
		diluxone_users_account_dashboard_save();

		$this->assertTrue( diluxone_users_option_is_set( 'diluxone_users_admin_bar' ) );
		$this->assertFalse( diluxone_users_option_is_set( 'diluxone_users_wp_profile' ) );
		$this->assertFalse( diluxone_users_option_is_set( 'diluxone_users_wp_profile_scope' ) );

		$this->send_panel(
			'diluxone-users-account',
			array(
				'diluxone_users_admin_bar'        => 'wp',
				'diluxone_users_wp_profile'       => 'block',
				'diluxone_users_wp_profile_scope' => 'some',
				'diluxone_users_wp_profile_roles' => array( 'subscriber' ),
			)
		);
		diluxone_users_account_dashboard_save();

		$this->assertSame( 'block', diluxone_users_option( 'diluxone_users_wp_profile' ) );
		$this->assertSame( 'some', diluxone_users_option( 'diluxone_users_wp_profile_scope' ) );
		$this->assertSame( array( 'subscriber' ), diluxone_users_option( 'diluxone_users_wp_profile_roles' ) );
	}

	public function test_a_waiting_group_is_drawn_disabled_with_its_value_and_without_pills_and_the_line_hides_when_it_is_not(): void {
		$choices = array(
			array(
				'type'    => 'checkbox',
				'name'    => 'diluxone_users_test[]',
				'value'   => 'a',
				'checked' => true,
				'title'   => 'A',
				'state'   => 'pending',
				'note'    => 'waiting on something else',
			),
		);

		$waits = array(
			'why'     => 'What it waits for.',
			'name'    => 'diluxone_users_other',
			'is'      => array( 'yes', 'also' ),
			'waiting' => true,
		);

		$html = $this->draw( 'diluxone_users_ui_choices', $choices, '', array(), $waits );

		$this->assertHasElement( $html, 'div', array( 'class' => 'du-waits-on is-waiting', 'data-diluxone-users-waits' => 'diluxone_users_other', 'data-diluxone-users-waits-is' => 'yes also' ) );
		$this->assertMarkupContains( '<p class="du-waits">What it waits for.</p>', $html );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_test[]', 'data-diluxone-users-waited' => true, 'disabled' => true ) );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_test[]', 'checked' => true ), null, 'its current value stays selected' );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_panel_drawn[]', 'disabled' => true ) );
		$this->assertStringNotContainsString( 'diluxone-users-state--pending', $html );
		$this->assertStringNotContainsString( 'waiting on something else', $html );

		$waits['waiting'] = false;
		$html             = $this->draw( 'diluxone_users_ui_choices', $choices, '', array(), $waits );

		$this->assertHasElement( $html, 'div', array( 'class' => 'du-waits-on', 'data-diluxone-users-waits' => 'diluxone_users_other' ) );
		$this->assertMarkupContains( '<p class="du-waits" hidden>What it waits for.</p>', $html );
		$this->assertHasElement( $html, '*', array( 'name' => 'diluxone_users_test[]', 'checked' => true ) );
		$this->assertNoElement( $html, '*', array( 'name' => 'diluxone_users_test[]', 'disabled' => true ) );
		$this->assertStringContainsString( 'diluxone-users-state--pending', $html );
	}

	public function test_the_rails_right_now_takes_the_state_and_a_word(): void {
		$html = $this->draw( 'diluxone_users_ui_aside_state', 'Nothing decided.', 'unset' );
		$this->assertStringContainsString( 'diluxone-users-state--unset">Not configured', $html );

		$html = $this->draw( 'diluxone_users_ui_aside_state', 'WordPress decides.', 'off', '', 'WordPress decides' );
		$this->assertStringContainsString( 'diluxone-users-state--off">WordPress decides', $html );
	}
}
