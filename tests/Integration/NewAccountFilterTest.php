<?php
/**
 * An add-on is asked before a new account is created, through every door.
 *
 * `diluxone_users_new_account` is asked by the registration form, the e-mail
 * link when it is opened and social sign-in, after each door's own checks and
 * right before the account would be created. `null` lets it through; a
 * `WP_Error` refuses it, and its message is shown on the form or the sign-in
 * page through a single-use note (`diluxone_users_note`). Somebody who
 * already has an account never reaches the question.
 *
 * The social round trip runs against MockProvider, so nothing leaves the
 * machine.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MarkupAssertions;
use Tests\Integration\Support\MockProvider;

class NewAccountFilterTest extends IntegrationTestCase {

	use CoverSettingsSupport;
	use MarkupAssertions;

	/** What the add-on says when it refuses, with markup it must not get to draw. */
	private const MESSAGE = 'Members of the club only. <b>Sorry</b>.';

	/** Every address and identity of this run is its own. */
	private string $run = '';

	/** How many people this test has sent through Google. */
	private int $people = 0;

	/** Who the last trip to Google signed in, 0 for nobody. */
	private int $signed_in = 0;

	/** @var array<int, array<string, string>> What the filter was asked, in order. */
	private array $asked = array();

	/** @var mixed What the add-on answers. */
	private $answer = null;

	protected function setUp(): void {
		parent::setUp();

		$this->run    = strtolower( wp_generate_password( 8, false ) );
		$this->asked  = array();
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

		add_filter( 'diluxone_users_new_account', array( $this, 'addon' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'diluxone_users_new_account', array( $this, 'addon' ), 10 );

		MockProvider::remove();
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/**
	 * The add-on: notes what it was asked and answers what the test set.
	 *
	 * @param mixed                 $answer
	 * @param array<string, string> $context
	 * @return mixed
	 */
	public function addon( $answer, array $context ) {
		$this->asked[] = $context;

		return null === $this->answer ? $answer : $this->answer;
	}

	/* ── Helpers ─────────────────────────────────────────────────────── */

	private function email( string $name ): string {
		return $name . '-' . $this->run . '@example.test';
	}

	private function refuse(): void {
		$this->answer = new \WP_Error( 'club_only', self::MESSAGE );
	}

	/** @param array<string, string> $get */
	private function request( array $get, array $cookie = array() ): void {
		$_GET    = $get;
		$_COOKIE = $cookie;
		diluxone_users_sso_query_snapshot();
	}

	/** Somebody goes to Google and comes back as this address; returns where they were sent. */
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

	/** Sends the registration form; returns where it went. */
	private function form( string $email ): string {
		self::$mail = array();

		$this->postAs(
			0,
			array(
				'diluxone_users_register_nonce' => wp_create_nonce( 'diluxone_users_register' ),
				'diluxone_users_email'          => $email,
			)
		);

		return $this->expectRedirect( 'diluxone_users_register_request' );
	}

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
	 * Opens a pending sign-up's link; returns where it went.
	 *
	 * @param array{diluxone_users_signup: string, diluxone_users_token: string} $link
	 */
	private function open_link( array $link ): string {
		wp_set_current_user( 0 );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		$_GET                      = $link;

		$url = $this->expectRedirect( 'diluxone_users_signup_consume' );

		$this->signed_in = get_current_user_id();
		wp_set_current_user( 0 );

		return $url;
	}

	/** The page a redirect lands on, drawn with its query. */
	private function land( string $url, string $draw ): string {
		$query = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$_GET = $query;

		return 'register' === $draw ? diluxone_users_shortcode_register() : diluxone_users_shortcode_login();
	}

	/** It was refused, with a note, and the page shows the add-on's words, once. */
	private function assert_refused_with_the_message( string $url, string $page, string $key ): void {
		$this->assertSame( 'refused', $this->redirectState( $url ) );

		$note = $this->queryArg( $url, 'diluxone_users_note' );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{20}$/', $note, 'a random key, not the message' );
		$this->assertStringNotContainsString( 'club', $url, 'the message is not in the address' );

		$html = $this->land( $url, $page );
		$this->assertHasElement( $html, 'p', array( 'data-diluxone-users-message' => $key ), 'Members of the club only. Sorry.' );
		$this->assertStringNotContainsString( '<b>', $html, 'shown as plain text' );

		// Single-use: drawn again, the generic sentence.
		$again = $this->land( $url, $page );
		$this->assertStringNotContainsString( 'Members of the club only', $again );
		$this->assertHasElement( $again, 'p', array( 'data-diluxone-users-message' => $key ), 'Your account could not be created.' );
	}

	/* ── The function add-ons are asked through ──────────────────────── */

	public function test_c9_the_answer_is_normalised(): void {
		$this->assertNull( diluxone_users_new_account_ask( 'form', 'a@example.test' ), 'null goes on' );
		$this->assertSame( array( 'door' => 'form', 'email' => 'a@example.test', 'provider' => '' ), $this->asked[0] );

		$this->refuse();
		$error = diluxone_users_new_account_ask( 'social', 'a@example.test', 'google' );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'club_only', $error->get_error_code(), 'a WP_Error as it is' );
		$this->assertSame( 'google', $this->asked[1]['provider'] );

		$this->answer = home_url( '/wait-here/' );
		$this->assertSame( home_url( '/wait-here/' ), diluxone_users_new_account_ask( 'link', 'a@example.test' ), 'a same-site URL holds' );

		foreach ( array( 'https://elsewhere.example/', false, 0, array( 'no' ) ) as $odd ) {
			$this->answer = $odd;
			$other        = diluxone_users_new_account_ask( 'form', 'a@example.test' );
			$this->assertInstanceOf( \WP_Error::class, $other );
			$this->assertSame( 'refused', $other->get_error_code(), 'anything else refuses' );
		}
	}

	/* ── C9: a refusal, through every door ───────────────────────────── */

	public function test_c9_the_form_refuses_a_new_account_and_shows_the_message(): void {
		$this->refuse();
		$email = $this->email( 'form' );

		$url = $this->form( $email );

		$this->assertFalse( get_user_by( 'email', $email ), 'no account' );
		$this->assertSame( array(), self::$mail, 'no mail' );
		$this->assertStringStartsWith( diluxone_users_register_url(), $url, 'back to the form' );
		$this->assertSame( 'form', $this->asked[0]['door'] ?? null );
		$this->assertSame( $email, $this->asked[0]['email'] ?? null );
		$this->assert_refused_with_the_message( $url, 'register', 'register_refused' );
	}

	public function test_c9_the_link_refuses_a_new_account_and_the_link_is_not_spent(): void {
		$email = $this->email( 'link' );
		$link  = $this->link_mailed( $email );
		$this->assertSame( array(), $this->asked, 'not asked when the link is mailed' );

		$this->refuse();
		$url = $this->open_link( $link );

		$this->assertFalse( get_user_by( 'email', $email ), 'no account' );
		$this->assertSame( 0, $this->signed_in );
		$this->assertStringStartsWith( diluxone_users_login_url(), $url, 'to the sign-in page' );
		$this->assertSame( 'link', $this->asked[0]['door'] ?? null );
		$this->assert_refused_with_the_message( $url, 'login', 'login_refused' );

		// The add-on changes its mind: the same link still works.
		$this->answer = null;
		$this->open_link( $link );
		$this->assertNotFalse( get_user_by( 'email', $email ), 'the link was not spent' );
	}

	public function test_c9_google_refuses_a_new_account_and_says_so_in_the_log(): void {
		$this->refuse();
		$email = $this->email( 'google' );

		$url = $this->google( $email );

		$this->assertFalse( get_user_by( 'email', $email ), 'no account' );
		$this->assertSame( 0, $this->signed_in );
		$this->assertStringStartsWith( diluxone_users_login_url(), $url, 'to the sign-in page' );
		$this->assertSame( 'social', $this->asked[0]['door'] ?? null );
		$this->assertSame( MockProvider::ID, $this->asked[0]['provider'] ?? null );
		$this->assert_refused_with_the_message( $url, 'login', 'login_refused' );

		$row = (array) diluxone_users_log_search( array( 'event' => 'sso_failed' ), 1, 1 )['rows'][0];
		$this->assertSame( 'refused', ( (array) $row['detail'] )['reason'] ?? null );
		$this->assertStringContainsString( 'an add-on refused the new account', diluxone_users_log_says( $row ) );
	}

	public function test_c9_an_answer_that_is_not_an_error_refuses_with_the_generic_words(): void {
		$this->answer = 'https://elsewhere.example/';
		$email        = $this->email( 'odd' );

		$url = $this->form( $email );

		$this->assertFalse( get_user_by( 'email', $email ) );
		$this->assertSame( 'refused', $this->redirectState( $url ) );
		$this->assertStringContainsString( 'Your account could not be created.', $this->land( $url, 'register' ) );

		// A same-site URL holds: sent there with a handle, and no account yet.
		$this->answer = home_url( '/wait-here/' );
		$held         = $this->email( 'held' );
		$url          = $this->form( $held );

		$this->assertStringStartsWith( home_url( '/wait-here/' ), $url );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/', $this->queryArg( $url, 'diluxone_users_signup' ) );
		$this->assertFalse( get_user_by( 'email', $held ) );
		$this->assertSame( array(), self::$mail, 'no mail while it is held' );
	}

	public function test_c9_a_forged_note_shows_only_the_generic_words(): void {
		$html = $this->land( add_query_arg( array( 'diluxone-users' => 'refused', 'diluxone_users_note' => 'notarealkeyatall1234' ), diluxone_users_login_url() ), 'login' );

		$this->assertHasElement( $html, 'p', array( 'data-diluxone-users-message' => 'login_refused' ), 'Your account could not be created.' );
	}

	/* ── C9: somebody with an account is never asked about ───────────── */

	public function test_c9_an_existing_account_gets_in_through_every_door_without_the_filter_being_asked(): void {
		$this->refuse();

		$email = $this->email( 'known' );
		$link  = $this->link_mailed( $email );

		$known = (int) wp_insert_user(
			array(
				'user_login' => $email,
				'user_email' => $email,
				'user_pass'  => wp_generate_password( 24 ),
				'role'       => 'subscriber',
			)
		);

		// The form: the address is taken, which is its way of letting them in.
		$this->assertSame( 'taken', $this->redirectState( $this->form( $email ) ) );

		// The link: the address got an account since it was mailed.
		$this->open_link( $link );
		$this->assertSame( $known, $this->signed_in, 'the link signs them in' );

		// Google: linked by e-mail the first time, by the identity the second.
		diluxone_users_update_option( 'diluxone_users_sso_link_by_email', 1 );
		$sub = 'sub-known-' . $this->run;

		foreach ( array( 'linked by e-mail', 'linked already' ) as $how ) {
			$this->google( $email, $sub );
			$this->assertSame( $known, $this->signed_in, 'Google signs them in: ' . $how );
		}

		$this->assertSame( array(), $this->asked, 'the filter was never asked' );
	}
}
