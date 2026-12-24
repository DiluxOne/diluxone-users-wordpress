<?php
/**
 * Signing in with the links brought from Nextend Social Login.
 *
 * A Google link brought over is a link like any other: the same identifier
 * opens the same account, whatever the e-mail says. A Microsoft one is kept
 * as legacy and becomes a link on the first sign-in, when Graph's `/me` says
 * the `sub` is that person's (sso-legacy.php).
 *
 * The round trip runs against MockProvider's endpoints, with Google's and
 * Microsoft's rows pointed at them; Graph's `/me` is answered by this class.
 */

namespace Tests\Integration;

use Tests\Integration\Support\MockProvider;
use Tests\Integration\Support\NextendFixture;

class SsoLegacyMicrosoftTest extends IntegrationTestCase {

	/** @var array<string, mixed>|null What Graph's `/me` answers; null when it does not answer. */
	private ?array $graph = null;

	/** @var array<int, string> Every request to Graph. */
	private array $graph_asked = array();

	/** @var string Makes each test's identifiers its own. */
	private string $tag = '';

	protected function setUp(): void {
		parent::setUp();
		MockProvider::install();

		$this->tag = strtolower( wp_generate_password( 6, false ) );

		add_filter( 'diluxone_users_sso_providers', array( $this, 'providers' ), 20 );
		add_filter( 'pre_http_request', array( $this, 'graph' ), 5, 3 );

		$ready = array(
			'active' => 1,
			'id'     => 'client-id',
			'secret' => 'client-secret',
			'tested' => 1,
		);

		diluxone_users_update_option(
			'diluxone_users_sso',
			array(
				'google'    => $ready,
				'microsoft' => $ready,
			)
		);
		diluxone_users_update_option( 'diluxone_users_sso_register', 1 );
	}

	protected function tearDown(): void {
		remove_filter( 'diluxone_users_sso_providers', array( $this, 'providers' ), 20 );
		remove_filter( 'pre_http_request', array( $this, 'graph' ), 5 );
		MockProvider::remove();
		NextendFixture::drop();
		parent::tearDown();
	}

	private function id( string $what ): string {
		return $what . '-' . $this->tag;
	}

	/**
	 * Google's and Microsoft's rows, with MockProvider's endpoints.
	 *
	 * @param array<string, array<string, mixed>> $providers
	 * @return array<string, array<string, mixed>>
	 */
	public function providers( array $providers ): array {
		foreach ( array( 'google', 'microsoft' ) as $id ) {
			$providers[ $id ]['authorize'] = MockProvider::BASE . 'authorize';
			$providers[ $id ]['token']     = MockProvider::BASE . 'token';
			$providers[ $id ]['profile']   = MockProvider::BASE . 'profile';
		}

		return $providers;
	}

	/**
	 * Graph's `/me`, answered here.
	 *
	 * @param mixed                $pre
	 * @param array<string, mixed> $args
	 * @return mixed
	 */
	public function graph( $pre, array $args, string $url ) {
		if ( 0 !== strpos( $url, 'https://graph.microsoft.com/' ) ) {
			return $pre;
		}

		$this->graph_asked[] = $url;

		if ( null === $this->graph ) {
			return new \WP_Error( 'http_request_failed', 'down' );
		}

		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $this->graph ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/** @param array<string, string> $get */
	private function request( array $get, array $cookie = array() ): void {
		$_GET    = $get;
		$_COOKIE = $cookie;
		diluxone_users_sso_query_snapshot();
	}

	/**
	 * Out to the provider.
	 *
	 * @return array{state: string, cookie: string, url: string}
	 */
	private function start( string $provider ): array {
		$this->request(
			array(
				'diluxone_users_sso' => $provider,
				'diluxone_users_go'  => '1',
			)
		);

		$url = $this->expectRedirect( 'diluxone_users_sso_handle' );

		return array(
			'state'  => $this->queryArg( $url, 'state' ),
			'cookie' => self::$cookies[ diluxone_users_sso_cookie() ]['value'] ?? '',
			'url'    => $url,
		);
	}

	/** A whole sign-in with a provider: out and back. Where it ended. */
	private function sign_in( string $provider ): string {
		$trip = $this->start( $provider );

		$this->request(
			array(
				'diluxone_users_sso' => $provider,
				'code'               => 'the-code',
				'state'              => $trip['state'],
			),
			array( diluxone_users_sso_cookie() => $trip['cookie'] )
		);

		return $this->expectRedirect( 'diluxone_users_sso_handle' );
	}

	/** What the provider says about the person coming back. */
	private function profile( string $sub, string $email ): void {
		MockProvider::$profile = array(
			'sub'            => $sub,
			'email'          => $email,
			'email_verified' => true,
			'given_name'     => 'Ada',
			'family_name'    => 'Lovelace',
		);
	}

	/** One person's link moved from a made-up Nextend table. */
	private function moved( string $type, string $identifier ): int {
		$user = $this->make_user();

		NextendFixture::create();
		NextendFixture::link( $user, $type, $identifier );
		diluxone_users_nextend_run( false, false, false );

		return $user;
	}

	/* ── C4: a Google link brought over signs in ─────────────────────── */

	public function test_a_google_link_brought_from_nextend_signs_in_to_the_same_account_whatever_the_email(): void {
		$user = $this->moved( 'google', $this->id( 'g' ) );
		$this->assertSame( $this->id( 'g' ), get_user_meta( $user, 'diluxone_users_sso_google', true ) );

		$this->profile( $this->id( 'g' ), 'another-' . $this->tag . '@example.test' );
		wp_set_current_user( 0 );

		$this->sign_in( 'google' );

		$this->assertSame( $user, get_current_user_id(), 'signed in to the account Nextend had linked' );
		$this->assertFalse( get_user_by( 'email', 'another-' . $this->tag . '@example.test' ), 'and no account made for the other address' );
	}

	/* ── C5: a Microsoft legacy link becomes a link on the first sign-in ─ */

	public function test_graph_saying_it_is_them_gives_the_account_its_sub_and_signs_them_in(): void {
		$user = $this->moved( 'microsoft', $this->id( 'graph-id' ) );
		$this->assertSame( $this->id( 'graph-id' ), get_user_meta( $user, 'diluxone_users_sso_legacy_microsoft', true ) );

		$this->profile( $this->id( 'sub' ), 'elsewhere-' . $this->tag . '@example.test' );
		$this->graph = array( 'id' => $this->id( 'graph-id' ) );
		wp_set_current_user( 0 );

		$this->sign_in( 'microsoft' );

		$this->assertSame( $user, get_current_user_id(), 'signed in to the account Nextend had linked' );
		$this->assertSame( $this->id( 'sub' ), get_user_meta( $user, 'diluxone_users_sso_microsoft', true ), 'the sub is its link now' );
		$this->assertSame( '', get_user_meta( $user, 'diluxone_users_sso_legacy_microsoft', true ), 'and the legacy one is gone' );
		$this->assertSame( array( 'https://graph.microsoft.com/v1.0/me' ), $this->graph_asked, 'Graph asked once' );
	}

	public function test_a_claimed_sign_in_still_meets_the_second_step(): void {
		$user = $this->moved( 'microsoft', $this->id( 'graph-id' ) );
		update_user_meta( $user, 'diluxone_users_totp', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP' );
		update_user_meta( $user, 'diluxone_users_2fa_on', 1 );
		diluxone_users_update_option( 'diluxone_users_2fa_mode', 'required' );
		diluxone_users_update_option( 'diluxone_users_2fa_methods', array( 'totp' ) );

		$this->profile( $this->id( 'sub' ), 'elsewhere-' . $this->tag . '@example.test' );
		$this->graph = array( 'id' => $this->id( 'graph-id' ) );
		wp_set_current_user( 0 );

		$url = $this->sign_in( 'microsoft' );

		$this->assertSame( (string) $user, $this->queryArg( $url, 'diluxone_users_2fa' ), 'sent to the second step' );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_an_id_graph_gives_that_no_legacy_link_holds_changes_nothing_and_the_sign_in_goes_on_as_today(): void {
		$user = $this->moved( 'microsoft', $this->id( 'graph-id' ) );

		$email = 'newcomer-' . $this->tag . '@example.test';
		$this->profile( $this->id( 'sub' ), $email );
		$this->graph = array( 'id' => $this->id( 'somebody-else' ) );
		wp_set_current_user( 0 );

		$this->sign_in( 'microsoft' );

		$this->assertSame( $this->id( 'graph-id' ), get_user_meta( $user, 'diluxone_users_sso_legacy_microsoft', true ), 'the legacy link as it was' );
		$this->assertSame( '', get_user_meta( $user, 'diluxone_users_sso_microsoft', true ) );

		$made = get_user_by( 'email', $email );
		$this->assertInstanceOf( \WP_User::class, $made, 'as today: a new account, the site makes them' );
		$this->assertSame( $made->ID, get_current_user_id() );
		$this->assertNotSame( $user, get_current_user_id() );
	}

	public function test_graph_not_answering_changes_nothing(): void {
		$user = $this->moved( 'microsoft', $this->id( 'graph-id' ) );

		$this->profile( $this->id( 'sub' ), 'down-' . $this->tag . '@example.test' );
		$this->graph = null;
		wp_set_current_user( 0 );

		$this->sign_in( 'microsoft' );

		$this->assertSame( $this->id( 'graph-id' ), get_user_meta( $user, 'diluxone_users_sso_legacy_microsoft', true ) );
		$this->assertNotSame( $user, get_current_user_id() );
	}

	public function test_an_account_with_its_own_microsoft_link_is_not_given_another(): void {
		$user = $this->moved( 'microsoft', $this->id( 'graph-id' ) );
		update_user_meta( $user, 'diluxone_users_sso_microsoft', $this->id( 'own-sub' ) );

		$this->graph = array( 'id' => $this->id( 'graph-id' ) );

		$this->assertSame( 0, diluxone_users_sso_legacy_claim( $this->id( 'sub' ), 'token' ) );
		$this->assertSame( $this->id( 'own-sub' ), get_user_meta( $user, 'diluxone_users_sso_microsoft', true ) );
		$this->assertSame( $this->id( 'graph-id' ), get_user_meta( $user, 'diluxone_users_sso_legacy_microsoft', true ) );
	}

	public function test_an_id_two_accounts_hold_gives_it_to_neither(): void {
		$one = $this->make_user();
		$two = $this->make_user();
		update_user_meta( $one, 'diluxone_users_sso_legacy_microsoft', $this->id( 'twice' ) );
		update_user_meta( $two, 'diluxone_users_sso_legacy_microsoft', $this->id( 'twice' ) );

		$this->graph = array( 'id' => $this->id( 'twice' ) );

		$this->assertSame( 0, diluxone_users_sso_legacy_claim( $this->id( 'sub' ), 'token' ) );
		$this->assertSame( '', get_user_meta( $one, 'diluxone_users_sso_microsoft', true ) );
		$this->assertSame( '', get_user_meta( $two, 'diluxone_users_sso_microsoft', true ) );
	}

	/* ── C6: with no legacy link left, nothing more is asked ─────────── */

	/** The scope an authorize request asked for. */
	private function scope_asked( string $provider ): array {
		wp_set_current_user( 0 );

		return explode( ' ', $this->queryArg( $this->start( $provider )['url'], 'scope' ) );
	}

	public function test_with_no_legacy_link_the_authorize_request_asks_no_more_and_graph_is_not_called(): void {
		$this->assertFalse( diluxone_users_sso_legacy_any( 'microsoft' ) );
		$this->assertNotContains( 'User.Read', $this->scope_asked( 'microsoft' ) );

		$this->profile( $this->id( 'sub' ), 'plain-' . $this->tag . '@example.test' );
		$this->graph = array( 'id' => 'anything' );

		$this->sign_in( 'microsoft' );

		$this->assertGreaterThan( 0, get_current_user_id(), 'signed in as today' );
		$this->assertSame( array(), $this->graph_asked, 'Graph never asked' );
	}

	public function test_while_a_legacy_link_waits_the_authorize_request_asks_for_user_read_for_microsoft_only(): void {
		$this->moved( 'microsoft', $this->id( 'graph-id' ) );

		$this->assertContains( 'User.Read', $this->scope_asked( 'microsoft' ) );
		$this->assertNotContains( 'User.Read', $this->scope_asked( 'google' ) );
	}

	public function test_a_sub_already_linked_does_not_ask_graph(): void {
		$this->moved( 'microsoft', $this->id( 'graph-id' ) );
		$linked = $this->make_user();
		update_user_meta( $linked, 'diluxone_users_sso_microsoft', $this->id( 'sub' ) );

		$this->profile( $this->id( 'sub' ), 'linked-' . $this->tag . '@example.test' );
		$this->graph = array( 'id' => $this->id( 'graph-id' ) );
		wp_set_current_user( 0 );

		$this->sign_in( 'microsoft' );

		$this->assertSame( $linked, get_current_user_id() );
		$this->assertSame( array(), $this->graph_asked );
	}
}
