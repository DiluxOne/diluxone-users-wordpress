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

use Tests\Integration\Support\MockProvider;

class NewAccountCapTest extends IntegrationTestCase {

	/** Every address and identity of this run is its own. */
	private string $run = '';

	/** How many people this test has sent through Google, to give each its own identity. */
	private int $people = 0;

	protected function setUp(): void {
		parent::setUp();

		$this->run = strtolower( wp_generate_password( 8, false ) );

		MockProvider::install();
		diluxone_users_update_option( 'diluxone_users_sso_register', 1 );
	}

	protected function tearDown(): void {
		MockProvider::remove();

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

		wp_set_current_user( 0 );

		return $url;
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
}
