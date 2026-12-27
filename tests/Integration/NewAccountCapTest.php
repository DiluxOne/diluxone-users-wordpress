<?php
/**
 * New accounts are limited through every door that makes them.
 *
 * Three doors create an account: the registration form, the e-mail link when
 * it is opened, and social sign-in. Each one is counted per machine, six an
 * hour, and all three together against the network's hourly limit
 * (`diluxone_users_register_hourly_cap`). A refusal says "busy" and is
 * written once to the activity log, whatever the flood behind it.
 *
 * The social round trip runs against MockProvider, so nothing leaves the
 * machine.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MarkupAssertions;
use Tests\Integration\Support\MockProvider;

class NewAccountCapTest extends IntegrationTestCase {

	use CoverSettingsSupport;
	use MarkupAssertions;

	/** Every address and identity of this run is its own. */
	private string $run = '';

	/** How many people this test has sent through Google, to give each its own identity. */
	private int $people = 0;

	/** Who the last trip to Google signed in, 0 for nobody. */
	private int $signed_in = 0;

	protected function setUp(): void {
		parent::setUp();

		$this->run = strtolower( wp_generate_password( 8, false ) );

		MockProvider::install();
		diluxone_users_update_option( 'diluxone_users_sso_register', 1 );
		diluxone_users_update_option( 'diluxone_users_login_register', 1 );
	}

	protected function tearDown(): void {
		// The suite's database is the network end-to-end suite's too, which
		// runs after it and sets no limit of its own: a limit of 1 left here
		// would refuse its second new account.
		diluxone_users_delete_option( 'diluxone_users_register_hourly_cap' );

		MockProvider::remove();
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/* ── Helpers ─────────────────────────────────────────────────────── */

	/** An address nobody has, of this run. */
	private function email( string $name ): string {
		return $name . '-' . $this->run . '@example.test';
	}

	/** @param array<string, string> $get */
	private function request( array $get, array $cookie = array() ): void {
		$_GET    = $get;
		$_COOKIE = $cookie;
		diluxone_users_sso_query_snapshot();
	}

	/**
	 * Somebody goes to the provider and comes back with this profile; returns
	 * where the plugin sent them. Signed out again afterwards, as the next
	 * person would be.
	 */
	private function google( string $email, string $sub = '' ): string {
		++$this->people;

		MockProvider::$profile = array(
			'sub'            => '' !== $sub ? $sub : 'sub-' . $this->run . '-' . $this->people,
			'email'          => $email,
			'email_verified' => true,
			'given_name'     => 'Ada',
			'family_name'    => 'Lovelace',
		);

		wp_set_current_user( 0 );

		$this->request(
			array(
				'diluxone_users_sso' => MockProvider::ID,
				'diluxone_users_go'  => '1',
			)
		);

		$out    = $this->expectRedirect( 'diluxone_users_sso_handle' );
		$state  = $this->queryArg( $out, 'state' );
		$cookie = self::$cookies[ diluxone_users_sso_cookie() ]['value'] ?? '';

		$this->request(
			array(
				'diluxone_users_sso' => MockProvider::ID,
				'code'               => 'the-code',
				'state'              => $state,
			),
			array( diluxone_users_sso_cookie() => $cookie )
		);

		$url = $this->expectRedirect( 'diluxone_users_sso_handle' );

		$this->signed_in = get_current_user_id();
		wp_set_current_user( 0 );

		return $url;
	}

	/** The registration form open, on a page of its own, asking for nothing but the address. */
	private function open_the_form(): void {
		$page = (int) wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Register',
				'post_content' => '[diluxone_users_register]',
			)
		);

		diluxone_users_update_option( 'diluxone_users_register_page', $page );
		diluxone_users_update_option( 'diluxone_users_register_form', 1 );
		diluxone_users_update_option( 'diluxone_users_fields', array() );
	}

	/** Sends the registration form as this address, from this machine; returns the state it ended in. */
	private function form( string $email, string $ip ): string {
		$_SERVER['REMOTE_ADDR'] = $ip;

		$this->postAs(
			0,
			array(
				'diluxone_users_register_nonce' => wp_create_nonce( 'diluxone_users_register' ),
				'diluxone_users_email'          => $email,
			)
		);

		return $this->redirectState( $this->expectRedirect( 'diluxone_users_register_request' ) );
	}

	/**
	 * Asks for a sign-in link as an address nobody has, from this machine,
	 * and returns the link of the pending sign-up it mailed.
	 *
	 * @return array{diluxone_users_signup: string, diluxone_users_token: string}
	 */
	private function link_mailed( string $email, string $ip ): array {
		$_SERVER['REMOTE_ADDR'] = $ip;
		self::$mail             = array();

		$this->postAs(
			0,
			array(
				'diluxone_users_nonce' => wp_create_nonce( 'diluxone_users_login' ),
				'diluxone_users_email' => $email,
			)
		);
		$this->expectRedirect( 'diluxone_users_login_request' );

		$this->assertSame( 1, preg_match( '/diluxone_users_signup=([a-z0-9]+)(?:&amp;|&#038;|&)diluxone_users_token=([A-Za-z0-9]+)/', (string) ( $this->lastMail()['message'] ?? '' ), $link ), 'the mail carries the sign-up link' );

		return array(
			'diluxone_users_signup' => $link[1],
			'diluxone_users_token'  => $link[2],
		);
	}

	/**
	 * Opens a pending sign-up's link, signed out; returns where it went.
	 *
	 * @param array{diluxone_users_signup: string, diluxone_users_token: string} $link
	 */
	private function open_link( array $link ): string {
		wp_set_current_user( 0 );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		$_GET                      = $link;

		$url = $this->expectRedirect( 'diluxone_users_signup_consume' );

		wp_set_current_user( 0 );

		return $url;
	}

	/** The hour of the count of new accounts is over, as if an hour had passed. */
	private function an_hour_later(): void {
		$count = get_site_transient( 'diluxone_users_new_accounts' );

		$this->assertIsArray( $count, 'the new accounts are counted' );

		$count['until'] = time() - 1;
		set_site_transient( 'diluxone_users_new_accounts', $count, HOUR_IN_SECONDS );
	}

	/** The sign-in page, as it is drawn with this notice. */
	private function sign_in_page( string $state ): string {
		$_GET = array( 'diluxone-users' => $state );

		return diluxone_users_shortcode_login();
	}

	/* ── C1: social sign-in counts per address ───────────────────────── */

	public function test_c1_a_seventh_new_account_from_google_from_one_address_is_not_created(): void {
		for ( $i = 1; $i <= 6; $i++ ) {
			$email = $this->email( 'google-' . $i );

			$this->google( $email );

			$this->assertNotFalse( get_user_by( 'email', $email ), 'person ' . $i . ' of six gets an account' );
		}

		$seventh = $this->email( 'google-7' );
		$url     = $this->google( $seventh );

		$this->assertFalse( get_user_by( 'email', $seventh ), 'the seventh from the same address gets none' );
		$this->assertSame( 'busy', $this->redirectState( $url ) );
		$this->assertStringStartsWith( diluxone_users_login_url(), $url, 'back to the sign-in page' );
		$this->assertStringContainsString( 'Too many new accounts right now. Try again later.', $this->sign_in_page( 'busy' ) );
	}

	/* ── C2: people with an account are not stopped ──────────────────── */

	public function test_c2_somebody_with_an_account_signs_in_with_google_from_an_address_at_its_limit(): void {
		$known = (int) wp_insert_user(
			array(
				'user_login' => $this->email( 'known' ),
				'user_email' => $this->email( 'known' ),
				'user_pass'  => wp_generate_password( 24 ),
				'role'       => 'subscriber',
			)
		);

		for ( $i = 1; $i <= 6; $i++ ) {
			$this->google( $this->email( 'filler-' . $i ) );
		}

		$at_limit = diluxone_users_new_accounts_allowed( 'social' );
		$this->assertWPError( $at_limit, 'the address is at its limit' );
		$this->assertSame( 'capped_address', $at_limit->get_error_code() );

		// Linked by e-mail the first time, by the identity the second.
		diluxone_users_update_option( 'diluxone_users_sso_link_by_email', 1 );
		$sub = 'sub-known-' . $this->run;

		foreach ( array( 'linked by e-mail', 'linked already' ) as $how ) {
			$url = $this->google( $this->email( 'known' ), $sub );

			$this->assertSame( $known, $this->signed_in, 'they get in: ' . $how );
			$this->assertNotSame( 'busy', $this->redirectState( $url ) );
		}
	}

	/* ── C3: the hourly limit, through every door together ────────────── */

	public function test_c3_with_the_hourly_limit_at_3_a_fourth_new_account_is_refused_through_every_door_until_the_hour_is_over(): void {
		$this->open_the_form();
		diluxone_users_update_option( 'diluxone_users_register_hourly_cap', 3 );
		$this->assertSame( 3, diluxone_users_register_hourly_cap() );

		// Three new accounts, from three addresses, through three doors.
		$this->assertSame( 'registered', $this->form( $this->email( 'form' ), '198.51.100.1' ) );
		$this->assertNotFalse( get_user_by( 'email', $this->email( 'form' ) ), 'the form makes the first' );

		$link = $this->link_mailed( $this->email( 'link' ), '198.51.100.2' );
		$this->open_link( $link );
		$this->assertNotFalse( get_user_by( 'email', $this->email( 'link' ) ), 'the link makes the second' );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.3';
		$this->google( $this->email( 'google' ) );
		$this->assertNotFalse( get_user_by( 'email', $this->email( 'google' ) ), 'Google makes the third' );

		// The fourth, from a fourth address, through each door: none is made.
		$this->assertSame( 'busy', $this->form( $this->email( 'fourth-form' ), '198.51.100.4' ) );
		$this->assertFalse( get_user_by( 'email', $this->email( 'fourth-form' ) ), 'not through the form' );

		$fourth = $this->link_mailed( $this->email( 'fourth-link' ), '198.51.100.4' );
		$url    = $this->open_link( $fourth );
		$this->assertSame( 'busy', $this->redirectState( $url ) );
		$this->assertStringStartsWith( diluxone_users_login_url(), $url, 'the link goes to the sign-in page' );
		$this->assertFalse( get_user_by( 'email', $this->email( 'fourth-link' ) ), 'not through the link' );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.4';
		$this->assertSame( 'busy', $this->redirectState( $this->google( $this->email( 'fourth-google' ) ) ) );
		$this->assertFalse( get_user_by( 'email', $this->email( 'fourth-google' ) ), 'not through Google' );

		$this->assertStringContainsString( 'Too many new accounts right now. Try again later.', $this->sign_in_page( 'busy' ) );

		// An hour later: the link refused before was not spent, and works.
		$this->an_hour_later();

		$this->open_link( $fourth );
		$this->assertNotFalse( get_user_by( 'email', $this->email( 'fourth-link' ) ), 'an hour later a new one is created' );
	}

	/* ── C4: 0 is no limit ─────────────────────────────────────────── */

	public function test_c4_with_the_hourly_limit_at_0_more_than_200_new_accounts_in_an_hour_are_all_created(): void {
		$this->open_the_form();
		diluxone_users_update_option( 'diluxone_users_register_hourly_cap', 0 );
		$this->assertSame( 0, diluxone_users_register_hourly_cap() );

		for ( $i = 1; $i <= 201; $i++ ) {
			$email = $this->email( 'many-' . $i );

			$this->assertSame( 'registered', $this->form( $email, '10.' . intdiv( $i, 250 ) . '.' . ( $i % 250 ) . '.1' ), 'account ' . $i );
		}

		$this->assertNotFalse( get_user_by( 'email', $this->email( 'many-201' ) ), 'the 201st is created' );
		$this->assertTrue( diluxone_users_new_accounts_allowed( 'form', false ), 'and the next one would be too' );
	}

	/* ── C5: the setting, on the Registration screen ─────────────────── */

	/** The Registration screen's tab, as it is drawn from here. */
	private function limits_tab( string $tab ): string {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		$_GET                      = array(
			'page' => 'diluxone-users-register',
			'tab'  => $tab,
		);

		return $this->draw( 'diluxone_users_screen_registration' );
	}

	public function test_c5_the_hourly_limit_is_saved_on_the_registration_screen_and_on_a_network_only_in_network_admin(): void {
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		$this->the_admin();
		do_action( 'diluxone_users_register_panels' );
		$this->where_the_network_is_set();

		$this->assertSame( 200, diluxone_users_register_hourly_cap(), '200 until somebody says otherwise' );

		$this->send_panel( 'diluxone-users-register', array( 'diluxone_users_register_hourly_cap' => '50' ) );
		$this->ended( 'diluxone_users_register_limits_save' );

		$this->assertSame( 50, diluxone_users_register_hourly_cap() );
		$this->assertSame( 50, (int) ( is_multisite() ? get_site_option( 'diluxone_users_register_hourly_cap' ) : get_option( 'diluxone_users_register_hourly_cap' ) ), 'stored where the setting lives' );

		$html = $this->limits_tab( 'limits' );
		$this->assertHasElement( $html, 'input', array( 'name' => 'diluxone_users_register_hourly_cap', 'value' => '50' ) );
		$this->assertNoElement( $html, 'input', array( 'name' => 'diluxone_users_register_hourly_cap', 'disabled' => true ) );

		if ( ! is_multisite() ) {
			return;
		}

		// On the hub: shown, not changed.
		unset( $GLOBALS['current_screen'] );
		$this->assertSame( 'hub', diluxone_users_admin_context() );

		$this->send_panel( 'diluxone-users-register', array( 'diluxone_users_register_hourly_cap' => '75' ) );
		$this->ended( 'diluxone_users_register_limits_save' );
		$this->assertSame( 50, diluxone_users_register_hourly_cap(), 'the hub saves nothing' );

		$html = $this->limits_tab( 'limits-hub' );
		$this->assertHasElement( $html, 'input', array( 'name' => 'diluxone_users_register_hourly_cap', 'value' => '50', 'disabled' => true ) );
		$this->assertStringContainsString( esc_url( network_admin_url( 'admin.php' ) ), $html, 'with the way to where it is set' );
	}

	/* ── C6: a flood is one row of the activity log ──────────────────── */

	public function test_c6_twenty_new_accounts_stopped_in_an_hour_through_the_form_are_one_register_capped_row(): void {
		$this->open_the_form();
		diluxone_users_update_option( 'diluxone_users_log_levels', array( 'access' ) );
		diluxone_users_update_option( 'diluxone_users_register_hourly_cap', 1 );

		// The table is shared with whatever ran before: only this test's rows count.
		$before = array_map( static fn( $row ): int => (int) ( (array) $row )['id'], (array) diluxone_users_log_search( array( 'event' => 'register_capped' ), 1, 500 )['rows'] );

		$this->assertSame( 'registered', $this->form( $this->email( 'first' ), '192.0.2.1' ) );

		for ( $i = 1; $i <= 20; $i++ ) {
			$this->assertSame( 'busy', $this->form( $this->email( 'stopped-' . $i ), '192.0.2.' . ( $i + 1 ) ), 'stopped ' . $i );
		}

		$rows = array_values(
			array_filter(
				(array) diluxone_users_log_search( array( 'event' => 'register_capped' ), 1, 500 )['rows'],
				static fn( $row ): bool => ! in_array( (int) ( (array) $row )['id'], $before, true )
			)
		);

		$this->assertCount( 1, $rows, 'one row for the twenty' );

		$row = (array) $rows[0];

		$this->assertSame( 'form', ( (array) $row['detail'] )['door'] ?? null );
		$this->assertSame( 'hourly', ( (array) $row['detail'] )['limit'] ?? null );
		$this->assertSame( 0, (int) $row['user_id'] );

		// As the Activity tab says it.
		$this->assertSame( 'New account stopped by a limit', diluxone_users_log_label( 'register_capped' ) );
		$this->assertSame( 'the registration form · the limit an hour for the whole site', diluxone_users_log_says( $row ) );
	}

	/* ── C13: with no add-on, every door as it was ───────────────────── */

	public function test_c13_with_no_add_on_a_new_account_through_each_door_ends_as_before(): void {
		$this->open_the_form();
		$this->assertFalse( has_filter( 'diluxone_users_new_account' ), 'no add-on is asked anything' );

		// The form: registered, the account made and its link mailed.
		$form       = $this->email( 'c13-form' );
		self::$mail = array();
		$this->assertSame( 'registered', $this->form( $form, '203.0.113.1' ) );
		$this->assertNotFalse( get_user_by( 'email', $form ), 'the form makes the account' );
		$this->assertNotSame( array(), self::$mail, 'and mails the way in' );

		// The link: opened, the account is made and signed in.
		$link    = $this->email( 'c13-link' );
		$url     = $this->open_link( $this->link_mailed( $link, '203.0.113.2' ) );
		$account = get_user_by( 'email', $link );
		$this->assertNotFalse( $account, 'the link makes the account' );
		$this->assertNotSame( 'refused', $this->redirectState( $url ) );
		$this->assertStringNotContainsString( 'diluxone_users_note', $url );

		// Google: the account is made and signed in.
		$_SERVER['REMOTE_ADDR'] = '203.0.113.3';
		$google                 = $this->email( 'c13-google' );
		$url                    = $this->google( $google );
		$made                   = get_user_by( 'email', $google );
		$this->assertNotFalse( $made, 'Google makes the account' );
		$this->assertSame( $made->ID, $this->signed_in, 'and signs them in' );
		$this->assertNotSame( 'refused', $this->redirectState( $url ) );
	}

	/** @param mixed $actual */
	private function assertWPError( $actual, string $message = '' ): void {
		$this->assertInstanceOf( \WP_Error::class, $actual, $message );
	}
}
