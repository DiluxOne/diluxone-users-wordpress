<?php
/**
 * A new account held where an add-on said, and resumed or refused by it.
 *
 * An add-on that answers `diluxone_users_new_account` with a same-site URL
 * holds the account there: no account exists yet, the person is sent to that
 * address with a handle (`diluxone_users_signup`), and the add-on finishes it
 * later with diluxone_users_held_resume() or diluxone_users_held_refuse().
 *
 * The social round trip runs against MockProvider, so nothing leaves the
 * machine; the same-browser ending is caught at its redirect.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MockProvider;

class HeldAccountTest extends IntegrationTestCase {

	use CoverSettingsSupport;

	/** Every address and identity of this run is its own. */
	private string $run = '';

	/** How many people this test has sent through Google. */
	private int $people = 0;

	/** @var mixed What the add-on answers. */
	private $answer = null;

	protected function setUp(): void {
		parent::setUp();

		$this->run    = strtolower( wp_generate_password( 8, false ) );
		$this->answer = null;

		MockProvider::install();
		diluxone_users_update_option( 'diluxone_users_sso_register', 1 );
		diluxone_users_update_option( 'diluxone_users_login_register', 1 );
		diluxone_users_update_option( 'diluxone_users_log_levels', array( 'access' ) );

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

		$this->hook( 'diluxone_users_new_account', array( $this, 'addon' ), 10, 2 );
	}

	protected function tearDown(): void {
		MockProvider::remove();
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/**
	 * The add-on: answers what the test set.
	 *
	 * @param mixed                 $answer
	 * @param array<string, string> $context
	 * @return mixed
	 */
	public function addon( $answer, array $context ) {
		return null === $this->answer ? $answer : $this->answer;
	}

	/* ── Helpers ─────────────────────────────────────────────────────── */

	private function email( string $name ): string {
		return $name . '-' . $this->run . '@example.test';
	}

	/** The add-on holds every new account on its own page. */
	private function hold_there(): string {
		$this->answer = home_url( '/wait-here/' );

		return $this->answer;
	}

	/** @param array<string, string> $get */
	private function request( array $get, array $cookie = array() ): void {
		$_GET    = $get;
		$_COOKIE = $cookie;
		diluxone_users_sso_query_snapshot();
	}

	/** Somebody goes to Google and comes back as this address; returns where they were sent. */
	private function google( string $email ): string {
		++$this->people;

		MockProvider::$profile = array(
			'sub'            => 'sub-' . $this->run . '-' . $this->people,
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

		$this->assertSame( 0, get_current_user_id(), 'nobody is signed in while it is held' );

		return $url;
	}

	/** The handle a hold sent the person away with. */
	private function handle( string $url ): string {
		$handle = $this->queryArg( $url, 'diluxone_users_signup' );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/', $handle, 'the hold URL carries a handle' );

		return $handle;
	}

	/** The cookie that ties a hold to the browser that made it, as that browser sends it. */
	private function browser(): array {
		$value = self::$cookies['diluxone_users_held']['value'] ?? '';
		$this->assertNotSame( '', $value, 'the browser keeps a secret for the hold' );

		return array( 'diluxone_users_held' => $value );
	}

	/* ── C10: held, then resumed in the same browser ─────────────────── */

	public function test_c10_a_new_person_from_google_is_held_and_resumed_in_the_same_browser(): void {
		$wait  = $this->hold_there();
		$email = $this->email( 'google' );

		$url = $this->google( $email );

		$this->assertStringStartsWith( $wait, $url, 'sent to the add-on\'s page' );
		$this->assertFalse( get_user_by( 'email', $email ), 'no account while it is held' );

		$handle  = $this->handle( $url );
		$browser = $this->browser();
		$this->assertTrue( (bool) self::$cookies['diluxone_users_held']['options']['httponly'], 'HttpOnly' );

		// The add-on resumes it on its page, in the same browser.
		$this->answer = null;
		$_GET         = array( 'diluxone_users_signup' => $handle );
		$_COOKIE      = $browser;

		$out = $this->expectRedirect( static fn() => diluxone_users_held_resume( $handle ) );

		$user = get_user_by( 'email', $email );
		$this->assertInstanceOf( \WP_User::class, $user, 'the account exists once resumed' );
		$this->assertSame( 'sub-' . $this->run . '-' . $this->people, (string) get_user_meta( $user->ID, 'diluxone_users_sso_' . MockProvider::ID, true ), 'linked to Google' );
		$this->assertSame( 'Ada', (string) get_user_meta( $user->ID, 'first_name', true ) );
		$this->assertSame( $user->ID, get_current_user_id(), 'the session is open' );
		$this->assertNotSame( '', $out );
		$this->assertSame( '', self::$cookies['diluxone_users_held']['value'], 'the browser\'s secret is cleared' );
	}

	/* ── C11: resumed from another browser ───────────────────────────── */

	public function test_c11_a_held_account_resumed_from_another_browser_gets_its_way_in_by_mail(): void {
		$this->hold_there();
		$email  = $this->email( 'elsewhere' );
		$handle = $this->handle( $this->google( $email ) );

		// Another browser: a secret of its own, or none.
		$this->answer = null;
		self::$mail   = array();
		$_COOKIE      = array( 'diluxone_users_held' => wp_generate_password( 32, false ) );

		$user_id = diluxone_users_held_resume( $handle );

		$this->assertIsInt( $user_id, 'no redirect: the id comes back' );
		$user = get_user_by( 'email', $email );
		$this->assertInstanceOf( \WP_User::class, $user, 'the account is created' );
		$this->assertSame( $user->ID, $user_id );
		$this->assertSame( 'sub-' . $this->run . '-' . $this->people, (string) get_user_meta( $user_id, 'diluxone_users_sso_' . MockProvider::ID, true ), 'linked to Google' );
		$this->assertSame( 0, get_current_user_id(), 'no session opened there' );

		$this->assertCount( 1, self::$mail, 'one mail' );
		$this->assertSame( $email, $this->lastMail()['to'], 'to the address' );
		$this->assertStringContainsString( 'diluxone_users_login=' . $user_id, (string) $this->lastMail()['message'], 'with the way in' );
	}

	public function test_c11_a_held_account_resumed_with_no_browser_on_a_password_only_site_gets_the_password_mail(): void {
		$this->hold_there();
		$email  = $this->email( 'server' );
		$handle = $this->handle( $this->google( $email ) );

		diluxone_users_update_option( 'diluxone_users_login_method', 'password' );
		$this->assertFalse( diluxone_users_login_has_link() );

		self::$mail = array();
		$_COOKIE    = array();

		$user_id = diluxone_users_held_resume( $handle );

		$this->assertIsInt( $user_id );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertCount( 1, self::$mail, 'WordPress\'s own mail to choose a password' );
		$this->assertSame( $email, $this->lastMail()['to'] );
	}

	/* ── C12: a handle that cannot be resumed ────────────────────────── */

	/** Holds an account through the e-mail link's door directly; returns its handle. */
	private function held( string $name, string $door = 'link' ): string {
		$handle = diluxone_users_held_create( $door, $this->email( $name ), 'social' === $door ? MockProvider::ID : '' );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/', $handle );

		return $handle;
	}

	/** Moves a hold's times back, as if this many seconds had gone by. */
	private function age( string $handle, int $seconds ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created = created - %d, expires = expires - %d WHERE handle = %s', diluxone_users_held_table(), $seconds, $seconds, hash( 'sha256', $handle ) ) );
	}

	private function users(): int {
		return (int) count_users()['total_users'];
	}

	private function assert_nothing_created_and( string $code, $result, string $email ): void {
		$this->assertInstanceOf( \WP_Error::class, $result, $code );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertFalse( get_user_by( 'email', $email ), 'nothing created: ' . $code );
	}

	public function test_c12_a_handle_used_expired_refused_or_made_up_creates_nothing_and_says_which(): void {
		$_COOKIE = array();

		// Used: the second resume of the same handle.
		$used = $this->held( 'used' );
		$this->assertIsInt( diluxone_users_held_resume( $used ) );
		$before = $this->users();
		$again  = diluxone_users_held_resume( $used );
		$this->assertInstanceOf( \WP_Error::class, $again );
		$this->assertSame( 'held_used', $again->get_error_code() );
		$this->assertSame( $before, $this->users(), 'no second account' );

		// Expired: its time is over.
		$expired = $this->held( 'expired' );
		$this->age( $expired, 31 * MINUTE_IN_SECONDS );
		$this->assert_nothing_created_and( 'held_expired', diluxone_users_held_resume( $expired ), $this->email( 'expired' ) );
		$this->assertInstanceOf( \WP_Error::class, diluxone_users_held_refuse( $expired ) );

		// Refused: the add-on said no.
		$refused = $this->held( 'refused' );
		$this->assertTrue( diluxone_users_held_refuse( $refused ) );
		$this->assert_nothing_created_and( 'held_refused', diluxone_users_held_resume( $refused ), $this->email( 'refused' ) );
		$this->assertSame( 'held_refused', diluxone_users_held_refuse( $refused )->get_error_code(), 'refused once' );

		// Made up: no such handle, or not even the shape of one.
		$before = $this->users();
		foreach ( array( wp_generate_password( 32, false ), 'short', '', str_repeat( '-', 32 ) ) as $made_up ) {
			$result = diluxone_users_held_resume( $made_up );
			$this->assertInstanceOf( \WP_Error::class, $result );
			$this->assertSame( 'held_unknown', $result->get_error_code() );
			$this->assertSame( 'held_unknown', diluxone_users_held_refuse( $made_up )->get_error_code() );
		}
		$this->assertSame( $before, $this->users() );

		// The used one's resume and the refusal are in the log, without the handle.
		$rows = (array) diluxone_users_log_search( array( 'event' => 'account_held_refused' ), 1, 1 )['rows'];
		$this->assertCount( 1, $rows );
		$this->assertStringNotContainsString( $refused, (string) wp_json_encode( $rows ) );
	}

	public function test_c12_an_address_that_got_an_account_meanwhile_is_not_created_twice(): void {
		$_COOKIE = array();
		$handle  = $this->held( 'meanwhile' );

		$known = (int) wp_insert_user(
			array(
				'user_login' => $this->email( 'meanwhile' ),
				'user_email' => $this->email( 'meanwhile' ),
				'user_pass'  => wp_generate_password( 24 ),
			)
		);

		$result = diluxone_users_held_resume( $handle );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'held_taken', $result->get_error_code() );
		$this->assertSame( $known, get_user_by( 'email', $this->email( 'meanwhile' ) )->ID );
	}

	/* ── C14: the hourly limit, asked again on resume ────────────────── */

	public function test_c14_the_hourly_limit_stops_a_resume_and_the_same_handle_works_once_it_allows(): void {
		$_COOKIE = array();
		$handle  = $this->held( 'hourly' );

		diluxone_users_update_option( 'diluxone_users_register_hourly_cap', 1 );
		diluxone_users_new_accounts_charge();

		$result = diluxone_users_held_resume( $handle );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'capped_hourly', $result->get_error_code(), 'the error names the hourly limit' );
		$this->assertFalse( get_user_by( 'email', $this->email( 'hourly' ) ), 'no account' );

		// The hour is over: the same handle, before it expires.
		delete_site_transient( DILUXONE_USERS_NEW_ACCOUNTS_KEY );

		$user_id = diluxone_users_held_resume( $handle );
		$this->assertIsInt( $user_id );
		$this->assertSame( $user_id, get_user_by( 'email', $this->email( 'hourly' ) )->ID, 'created' );
		$this->assertSame( 1, diluxone_users_new_accounts_count()['n'], 'counted against the hour once it exists' );
	}

	/* ── C15: the count per machine, skipped for settings managers ───── */

	public function test_c15_an_administrator_resumes_seven_from_one_address_and_anybody_else_is_stopped_at_the_seventh(): void {
		$_COOKIE = array();
		$this->assertSame( 6, diluxone_users_register_burst() );

		wp_set_current_user( 1 );
		$this->assertTrue( current_user_can( 'manage_options' ) );

		for ( $i = 1; $i <= 7; $i++ ) {
			$this->assertIsInt( diluxone_users_held_resume( $this->held( 'admin' . $i ) ), 'the administrator resumes #' . $i );
			$this->assertNotFalse( get_user_by( 'email', $this->email( 'admin' . $i ) ) );
		}

		// Somebody who cannot manage the plugin's settings, from the same address.
		$member = $this->make_user( 'subscriber' );
		wp_set_current_user( $member );
		$this->assertFalse( current_user_can( 'manage_options' ) );

		for ( $i = 1; $i <= 6; $i++ ) {
			$this->assertIsInt( diluxone_users_held_resume( $this->held( 'member' . $i ) ), 'the member resumes #' . $i );
		}

		$seventh = $this->held( 'member7' );
		$result  = diluxone_users_held_resume( $seventh );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'capped_address', $result->get_error_code(), 'stopped by the count per machine' );
		$this->assertFalse( get_user_by( 'email', $this->email( 'member7' ) ) );
		$this->assertSame( 'held', diluxone_users_held_get( $seventh )['status'], 'still held' );
	}

	/* ── C16: how long it is held, by the add-on ─────────────────────── */

	/**
	 * Sends the registration form; returns where it went.
	 *
	 * @param array<string, string> $answers What the person filled in beside the address.
	 */
	private function form( string $email, array $answers = array() ): string {
		self::$mail = array();

		$this->postAs(
			0,
			array(
				'diluxone_users_register_nonce' => wp_create_nonce( 'diluxone_users_register' ),
				'diluxone_users_email'          => $email,
			) + $answers
		);

		return $this->expectRedirect( 'diluxone_users_register_request' );
	}

	public function test_c16_an_add_on_holds_the_form_for_thirty_days_and_google_for_the_default_thirty_minutes(): void {
		$asked = array();

		$this->hook(
			'diluxone_users_new_account_hold_for',
			static function ( $seconds, array $context ) use ( &$asked ) {
				$asked[] = array( $seconds, $context );

				return 'form' === $context['door'] ? 30 * DAY_IN_SECONDS : $seconds;
			},
			10,
			2
		);

		$wait = $this->hold_there();
		$sent = $this->form( $this->email( 'form' ) );
		$this->assertStringStartsWith( $wait, $sent, 'the form sends the person to the add-on\'s page' );

		$form = $this->handle( $sent );
		$this->assertSame( array(), self::$mail, 'no mail while it is held' );
		$social = $this->handle( $this->google( $this->email( 'social' ) ) );

		$this->assertSame(
			array(
				array( 30 * MINUTE_IN_SECONDS, array( 'door' => 'form', 'email' => $this->email( 'form' ), 'provider' => '' ) ),
				array( 30 * MINUTE_IN_SECONDS, array( 'door' => 'social', 'email' => $this->email( 'social' ), 'provider' => MockProvider::ID ) ),
			),
			$asked,
			'the filter received each one\'s door, address and provider'
		);

		$this->assertSame( 30 * DAY_IN_SECONDS, (int) diluxone_users_held_get( $form )['expires'] - (int) diluxone_users_held_get( $form )['created'] );
		$this->assertSame( 30 * MINUTE_IN_SECONDS, (int) diluxone_users_held_get( $social )['expires'] - (int) diluxone_users_held_get( $social )['created'] );

		// Thirty minutes go by: Google's has expired, the form's has not.
		$this->age( $form, 30 * MINUTE_IN_SECONDS );
		$this->age( $social, 30 * MINUTE_IN_SECONDS );
		$this->assertSame( 'held_expired', diluxone_users_held_resume( $social )->get_error_code(), 'the second expired at 30 minutes' );
		$this->assertFalse( get_user_by( 'email', $this->email( 'social' ) ) );

		// A day later the form's is still there, and resumes.
		$this->age( $form, DAY_IN_SECONDS );
		$this->answer = null;
		$_COOKIE      = array();
		$user_id      = diluxone_users_held_resume( $form );
		$this->assertIsInt( $user_id, 'the first is still there after a day' );
		$this->assertSame( $user_id, get_user_by( 'email', $this->email( 'form' ) )->ID );
	}

	public function test_a_held_form_registration_resumed_in_the_holding_browser_opens_no_session_and_mails_the_way_in(): void {
		$this->hold_there();
		$email   = $this->email( 'typed' );
		$handle  = $this->handle( $this->form( $email ) );
		$browser = $this->browser();

		// The add-on resumes it in the very browser that typed the address:
		// nobody proved it, so it ends as the ordinary form does.
		$this->answer = null;
		self::$mail   = array();
		wp_set_current_user( 0 );
		$_GET    = array( 'diluxone_users_signup' => $handle );
		$_COOKIE = $browser;

		$user_id = diluxone_users_held_resume( $handle );

		$this->assertIsInt( $user_id, 'no redirect: the id comes back' );
		$this->assertSame( $user_id, get_user_by( 'email', $email )->ID, 'the account is created' );
		$this->assertSame( 0, get_current_user_id(), 'no session for a typed address' );
		$this->assertCount( 1, self::$mail, 'one mail' );
		$this->assertSame( $email, $this->lastMail()['to'], 'to the address' );
		$this->assertStringContainsString( 'diluxone_users_login=' . $user_id, (string) $this->lastMail()['message'], 'with the way in' );
	}

	/* ── The link door: the mailed link, opened, held ────────────────── */

	/**
	 * Asks for a sign-in link as an address nobody has; returns the link mailed.
	 *
	 * @return array{diluxone_users_signup: string, diluxone_users_token: string}
	 */
	private function link_mailed( string $email ): array {
		self::$mail = array();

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
	 * Opens a pending sign-up's link, as nobody; returns where it went.
	 *
	 * @param array{diluxone_users_signup: string, diluxone_users_token: string} $link
	 */
	private function open_link( array $link ): string {
		wp_set_current_user( 0 );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		$_COOKIE                   = array();
		$_GET                      = $link;

		$url = $this->expectRedirect( 'diluxone_users_signup_consume' );

		$this->assertSame( 0, get_current_user_id(), 'nobody is signed in by the link while it is held' );

		return $url;
	}

	public function test_an_opened_link_is_spent_held_and_resumed_in_the_same_browser_with_the_link_s_session(): void {
		$email = $this->email( 'link' );
		$link  = $this->link_mailed( $email );
		$wait  = $this->hold_there();

		$url = $this->open_link( $link );

		$this->assertStringStartsWith( $wait, $url, 'sent to the add-on\'s page' );
		$this->assertFalse( get_user_by( 'email', $email ), 'no account while it is held' );
		$handle  = $this->handle( $url );
		$browser = $this->browser();

		// The link was spent before the hold: opened again, it is expired and
		// makes no second hold.
		$again = $this->open_link( $link );
		$this->assertSame( 'expired', $this->redirectState( $again ), 'one mail makes one hold at most' );
		$this->assertSame( '', $this->queryArg( $again, 'diluxone_users_signup' ) );

		// The add-on resumes it in the browser that opened the link.
		$via = '';
		$this->hook(
			'diluxone_users_logged_in',
			static function ( $user_id, $door ) use ( &$via ): void {
				$via = (string) $door;
			},
			10,
			2
		);

		$this->answer = null;
		$_GET         = array( 'diluxone_users_signup' => $handle );
		$_COOKIE      = $browser;

		$this->expectRedirect( static fn() => diluxone_users_held_resume( $handle ) );

		$user = get_user_by( 'email', $email );
		$this->assertInstanceOf( \WP_User::class, $user, 'the account exists once resumed' );
		$this->assertSame( $user->ID, get_current_user_id(), 'the session is open' );
		$this->assertSame( 'link', $via, 'opened as the link door' );
		$this->assertSame( '', self::$cookies['diluxone_users_held']['value'], 'the browser\'s secret is cleared' );
	}

	public function test_an_opened_link_whose_hold_cannot_be_kept_is_refused_with_a_note_and_creates_nothing(): void {
		global $wpdb;

		$email = $this->email( 'nohold' );
		$link  = $this->link_mailed( $email );
		$this->hold_there();

		// The database refuses the hold's row.
		$table = diluxone_users_held_table();
		$this->hook(
			'query',
			static fn( $query ) => is_string( $query ) && str_starts_with( ltrim( $query ), 'INSERT INTO `' . $table . '`' ) ? 'SELECT * FROM `' . $table . '_refused_here`' : $query
		);
		$errors = $wpdb->suppress_errors( true );

		$url = $this->open_link( $link );

		$wpdb->suppress_errors( $errors );

		$this->assertSame( 'refused', $this->redirectState( $url ), 'refused, not held' );
		$this->assertSame( '', $this->queryArg( $url, 'diluxone_users_signup' ), 'no handle' );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{20}$/', $this->queryArg( $url, 'diluxone_users_note' ), 'a note\'s key' );
		$this->assertFalse( get_user_by( 'email', $email ), 'no account' );
	}

	public function test_c16_what_the_filter_answers_is_kept_between_a_second_and_thirty_days(): void {
		$answer = null;

		$this->hook(
			'diluxone_users_new_account_hold_for',
			static function () use ( &$answer ) {
				return $answer;
			}
		);

		foreach ( array(
			array( 0, 1 ),
			array( -50, 1 ),
			array( 90 * DAY_IN_SECONDS, 30 * DAY_IN_SECONDS ),
			array( '3600', 30 * MINUTE_IN_SECONDS ),
			array( 2.5, 30 * MINUTE_IN_SECONDS ),
			array( null, 30 * MINUTE_IN_SECONDS ),
			array( 120, 120 ),
		) as $case ) {
			$answer = $case[0];
			$this->assertSame( $case[1], diluxone_users_held_for( 'form', 'a@example.test' ), wp_json_encode( $case[0] ) );
		}
	}

	/* ── What server code reads of a hold: diluxone_users_held_details() ─ */

	/** @return array<string, mixed>|null */
	private function details( string $handle ): ?array {
		$this->assertTrue( function_exists( 'diluxone_users_held_details' ), 'the function an add-on reads a hold with' );

		return diluxone_users_held_details( $handle );
	}

	public function test_details_c1_a_hold_from_google_reads_as_its_five_keys_and_no_other(): void {
		$before = time();
		$handle = diluxone_users_held_create(
			'social',
			'ana@example.com',
			'google',
			array(
				'id'   => 'sub-' . $this->run,
				'name' => 'Ana',
			),
			home_url( '/beta/' )
		);
		$after  = time();

		$details = $this->details( $handle );

		$this->assertSame(
			array(
				'door'     => 'social',
				'email'    => 'ana@example.com',
				'provider' => 'google',
				'status'   => 'held',
				'expires'  => (int) diluxone_users_held_get( $handle )['expires'],
			),
			$details
		);
		$this->assertGreaterThanOrEqual( $before + 30 * MINUTE_IN_SECONDS, $details['expires'], 'the hold\'s end' );
		$this->assertLessThanOrEqual( $after + 30 * MINUTE_IN_SECONDS, $details['expires'], 'the hold\'s end' );
	}

	public function test_details_c1_the_handle_in_the_url_reads_the_person_who_came_through_the_provider(): void {
		$this->hold_there();
		$email  = $this->email( 'reads' );
		$handle = $this->handle( $this->google( $email ) );

		$details = $this->details( $handle );

		$this->assertSame( array( 'door', 'email', 'provider', 'status', 'expires' ), array_keys( (array) $details ) );
		$this->assertSame( array( 'social', $email, MockProvider::ID, 'held' ), array( $details['door'], $details['email'], $details['provider'], $details['status'] ) );
	}

	public function test_details_c2_a_hold_from_the_registration_form_reads_the_form_and_no_provider(): void {
		$wait  = $this->hold_there();
		$email = $this->email( 'reads-form' );
		$sent  = $this->form( $email );
		$this->assertStringStartsWith( $wait, $sent, 'the form sends the person to the add-on\'s page' );

		$details = $this->details( $this->handle( $sent ) );

		$this->assertIsArray( $details );
		$this->assertSame( 'form', $details['door'] );
		$this->assertSame( '', $details['provider'], 'nobody vouched for it' );
		$this->assertSame( $email, $details['email'] );
		$this->assertSame( 'held', $details['status'] );
	}

	public function test_details_c3_a_resumed_hold_reads_used_and_a_refused_one_refused(): void {
		$_COOKIE = array();

		$used = $this->held( 'reads-used' );
		$this->assertIsInt( diluxone_users_held_resume( $used ) );
		$this->assertSame( 'used', $this->details( $used )['status'] );

		$refused = $this->held( 'reads-refused' );
		$this->assertTrue( diluxone_users_held_refuse( $refused ) );
		$this->assertSame( 'refused', $this->details( $refused )['status'] );

		// Past its time, what became of it is still what it says.
		$this->age( $used, HOUR_IN_SECONDS );
		$this->age( $refused, HOUR_IN_SECONDS );
		$this->assertSame( 'used', $this->details( $used )['status'] );
		$this->assertSame( 'refused', $this->details( $refused )['status'] );
	}

	public function test_details_c4_a_hold_past_its_time_and_not_swept_yet_reads_expired(): void {
		$handle = $this->held( 'reads-expired' );
		$this->assertSame( 'held', $this->details( $handle )['status'] );

		$this->age( $handle, 31 * MINUTE_IN_SECONDS );

		$details = $this->details( $handle );
		$this->assertSame( 'expired', $details['status'] );
		$this->assertLessThan( time(), $details['expires'] );
		$this->assertSame( $this->email( 'reads-expired' ), $details['email'], 'the rest is still there' );
		$this->assertSame( 'held', diluxone_users_held_get( $handle )['status'], 'the row says held: the time is what expired it' );
	}

	public function test_details_c5_a_handle_with_no_hold_behind_it_reads_null(): void {
		foreach ( array( '', 'short', str_repeat( '-', 32 ), wp_generate_password( 33, false ), wp_generate_password( 32, false ) ) as $made_up ) {
			$this->assertNull( $this->details( $made_up ), '"' . $made_up . '"' );
		}

		$swept = $this->held( 'reads-swept' );
		$this->age( $swept, DAY_IN_SECONDS + HOUR_IN_SECONDS );
		$this->assertSame( 'expired', $this->details( $swept )['status'], 'there until the sweep' );

		diluxone_users_held_sweep();

		$this->assertNull( $this->details( $swept ), 'swept' );
	}

	/** How many rows the activity log has. */
	private function logged(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', diluxone_users_log_table() ) );
	}

	public function test_details_only_read_the_row_is_as_it_was_and_the_log_says_nothing(): void {
		diluxone_users_update_option( 'diluxone_users_log_levels', array( 'access', 'account', 'security' ) );
		$this->assertTrue( diluxone_users_log_table_exists() );

		$handle  = $this->held( 'reads-only' );
		$expired = $this->held( 'reads-only-expired' );
		$this->age( $expired, HOUR_IN_SECONDS );
		$rows = array( diluxone_users_held_get( $handle ), diluxone_users_held_get( $expired ) );
		$log  = $this->logged();

		$this->assertNotNull( $this->details( $handle ) );
		$this->assertNotNull( $this->details( $expired ) );
		$this->assertNull( $this->details( wp_generate_password( 32, false ) ) );

		$this->assertSame( $rows, array( diluxone_users_held_get( $handle ), diluxone_users_held_get( $expired ) ), 'the rows are as they were' );
		$this->assertSame( $log, $this->logged(), 'no log entry' );
	}

	/**
	 * A hold's status and end as the table has them, not as the read says.
	 *
	 * @return array<string, string>|null
	 */
	private function stored( string $handle ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( 'SELECT status, expires FROM %i WHERE handle = %s', diluxone_users_held_table(), hash( 'sha256', $handle ) ), ARRAY_A );
	}

	/**
	 * Resumes a hold of the registration form, and says how it ended.
	 *
	 * @param array<int, string> $registered The addresses `diluxone_users_registered` fired for, filled by the test's hook.
	 * @return array<string, mixed>
	 */
	private function resumed( string $handle, string $email, array &$registered ): array {
		$registered = array();
		self::$mail = array();
		$_COOKIE    = array();
		wp_set_current_user( 0 );

		$user_id = diluxone_users_held_resume( $handle );

		$this->assertIsInt( $user_id, 'the account\'s id comes back' );
		$user = get_user_by( 'email', $email );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( $user->ID, $user_id );

		return array(
			'roles'      => array_values( $user->roles ),
			'city'       => (string) get_user_meta( $user_id, 'test_city', true ),
			'registered' => array( $email ) === $registered,
			'mailed'     => array( $email ) === wp_list_pluck( self::$mail, 'to' ),
			'way in'     => str_contains( (string) ( $this->lastMail()['message'] ?? '' ), 'diluxone_users_login=' . $user_id ),
			'session'    => get_current_user_id(),
		);
	}

	public function test_details_c6_a_form_registration_read_and_then_resumed_ends_as_one_nobody_read(): void {
		diluxone_users_update_option( 'diluxone_users_log_levels', array_keys( diluxone_users_log_groups() ) );
		$this->assertTrue( diluxone_users_log_table_exists() );

		diluxone_users_update_option(
			'diluxone_users_fields',
			array(
				array(
					'key'      => 'test_city',
					'label'    => 'City',
					'type'     => 'text',
					'required' => 1,
					'active'   => 1,
					'group'    => 'main',
					'edit'     => 'always',
				),
			)
		);

		$registered = array();
		$this->hook(
			'diluxone_users_registered',
			static function ( $user_id, $email ) use ( &$registered ): void {
				$registered[] = (string) $email;
			},
			10,
			2
		);

		$this->hold_there();
		$unread = $this->handle( $this->form( $this->email( 'unread' ), array( 'test_city' => 'Mendoza' ) ) );
		$read   = $this->handle( $this->form( $this->email( 'read' ), array( 'test_city' => 'Mendoza' ) ) );

		// One is resumed as it is.
		$without = $this->resumed( $unread, $this->email( 'unread' ), $registered );

		// The other is read first: nothing moves in the table or in the log.
		$row = $this->stored( $read );
		$log = $this->logged();

		$details = $this->details( $read );
		$this->assertIsArray( $details );
		$this->assertSame( array( 'form', 'held' ), array( $details['door'], $details['status'] ) );

		$this->assertIsArray( $row );
		$this->assertSame( 'held', $row['status'] );
		$this->assertSame( $row, $this->stored( $read ), 'the status and the end are as they were' );
		$this->assertSame( $log, $this->logged(), 'the read is not in the log' );
		$this->assertFalse( get_user_by( 'email', $this->email( 'read' ) ), 'reading creates nothing' );

		$with = $this->resumed( $read, $this->email( 'read' ), $registered );

		$this->assertGreaterThan( $log, $this->logged(), 'the resume is in the log: the count sees a row' );
		$this->assertSame( $without, $with, 'the account ends the same, read or not' );
		$this->assertSame(
			array(
				'roles'      => array( diluxone_users_register_role() ),
				'city'       => 'Mendoza',
				'registered' => true,
				'mailed'     => true,
				'way in'     => true,
				'session'    => 0,
			),
			$with
		);
	}

	/**
	 * The same expected answer on both topologies: a second site of a network,
	 * and the only site of a single one.
	 */
	public function test_details_c7_a_hold_reads_the_same_on_a_second_site_of_a_network_as_on_a_single_site(): void {
		global $wpdb;

		$site = get_current_blog_id();

		if ( is_multisite() ) {
			$site = (int) wp_insert_site(
				array(
					'domain' => (string) get_network()->domain,
					'path'   => '/held-' . $this->run . '/',
					'title'  => 'Held test site',
				)
			);
			$this->assertGreaterThan( 0, $site );
			$this->assertNotSame( get_current_blog_id(), $site );

			switch_to_blog( $site );
		}

		try {
			$handle = diluxone_users_held_create( 'form', 'ana@example.com', '', array( 'test_city' => 'Mendoza' ) );

			// An end that is the same number wherever and whenever this runs.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET expires = %d WHERE handle = %s', diluxone_users_held_table(), 4102444800, hash( 'sha256', $handle ) ) );

			$held_on = (int) ( diluxone_users_held_get( $handle )['site_id'] ?? 0 );
			$details = $this->details( $handle );
		} finally {
			// No sweep would ever take a hold with that end.
			diluxone_users_held_erase( 'ana@example.com' );

			if ( is_multisite() ) {
				restore_current_blog();
			}
		}

		$this->assertSame( $site, $held_on, 'held on that site' );
		$this->assertSame(
			array(
				'door'     => 'form',
				'email'    => 'ana@example.com',
				'provider' => '',
				'status'   => 'held',
				'expires'  => 4102444800,
			),
			$details
		);
	}

	/* ── Privacy, and the sweep ──────────────────────────────────────── */

	public function test_an_address_s_holds_are_exported_without_the_handle_and_erased(): void {
		$handle = $this->held( 'privacy' );
		$this->held( 'privacy', 'social' );
		$other = $this->held( 'someone-else' );

		$exporters = (array) apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$this->assertArrayHasKey( 'diluxone-users-held', $exporters );

		$out = call_user_func( $exporters['diluxone-users-held']['callback'], $this->email( 'privacy' ), 1 );
		$this->assertTrue( $out['done'] );
		$this->assertCount( 2, $out['data'] );
		$this->assertSame( array( 'Door', 'Provider', 'Held on', 'Held until', 'Status' ), wp_list_pluck( $out['data'][0]['data'], 'name' ) );
		$this->assertSame( MockProvider::ID, $out['data'][1]['data'][1]['value'] );

		$json = (string) wp_json_encode( $out );
		$this->assertStringNotContainsString( $handle, $json, 'no handle' );
		$this->assertStringNotContainsString( hash( 'sha256', $handle ), $json, 'not even its hash' );
		$this->assertStringNotContainsString( (string) diluxone_users_held_get( $handle )['browser'], $json, 'no browser hash' );

		$erasers = (array) apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$gone    = call_user_func( $erasers['diluxone-users-held']['callback'], $this->email( 'privacy' ), 1 );
		$this->assertTrue( $gone['items_removed'] );
		$this->assertNull( diluxone_users_held_get( $handle ), 'erased' );
		$this->assertNotNull( diluxone_users_held_get( $other ), 'nobody else\'s' );
	}

	public function test_the_sweep_deletes_holds_a_day_past_their_time_and_runs_hourly(): void {
		$_COOKIE = array();
		$old     = $this->held( 'old' );
		$recent  = $this->held( 'recent' );

		$this->age( $old, DAY_IN_SECONDS + HOUR_IN_SECONDS );
		$this->age( $recent, HOUR_IN_SECONDS );

		$this->assertSame( 'held_expired', diluxone_users_held_resume( $recent )->get_error_code(), 'expired, still answering with its code' );

		diluxone_users_held_sweep();

		$this->assertNull( diluxone_users_held_get( $old ), 'swept' );
		$this->assertSame( 'held_expired', diluxone_users_held_resume( $recent )->get_error_code(), 'kept for a day' );
		$this->assertSame( 'held_unknown', diluxone_users_held_resume( $old )->get_error_code() );

		if ( diluxone_users_held_sweeps_here() ) {
			$this->assertNotFalse( wp_next_scheduled( 'diluxone_users_held_sweep' ) );
			$this->assertSame( 'hourly', wp_get_schedule( 'diluxone_users_held_sweep' ) );
		}
	}
}
