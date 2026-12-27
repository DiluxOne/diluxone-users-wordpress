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
}
