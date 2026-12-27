<?php
/**
 * The registration form's hidden field, a trap for scripts.
 *
 * A person never sees `diluxone_users_homepage`: it is off-screen, out of the
 * accessibility tree and out of the tab order. A script filling every field
 * fills it, and gets the answer of a successful registration with nothing
 * behind it: no account, no mail, one `register_trapped` row in the log.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MarkupAssertions;

class RegisterTrapTest extends IntegrationTestCase {

	use CoverSettingsSupport;
	use MarkupAssertions;

	/** Every address of this run is its own. */
	private string $run = '';

	protected function setUp(): void {
		parent::setUp();

		$this->run = strtolower( wp_generate_password( 8, false ) );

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
		diluxone_users_update_option( 'diluxone_users_log_levels', array( 'access' ) );
	}

	protected function tearDown(): void {
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/** An address nobody has, of this run. */
	private function email( string $name ): string {
		return $name . '-' . $this->run . '@example.test';
	}

	/**
	 * Sends the registration form; returns where it went.
	 *
	 * @param array<string, string> $extra
	 */
	private function send( string $email, array $extra = array() ): string {
		self::$mail = array();

		$this->postAs(
			0,
			array_merge(
				array(
					'diluxone_users_register_nonce' => wp_create_nonce( 'diluxone_users_register' ),
					'diluxone_users_email'          => $email,
				),
				$extra
			)
		);

		return $this->expectRedirect( 'diluxone_users_register_request' );
	}

	/** @return array<int, int> The ids of the `register_trapped` rows there are now. */
	private function trapped_rows(): array {
		return array_map(
			static fn( $row ): int => (int) ( (array) $row )['id'],
			(array) diluxone_users_log_search( array( 'event' => 'register_trapped' ), 1, 500 )['rows']
		);
	}

	public function test_c7_the_form_draws_the_hidden_field_off_screen_and_out_of_reach(): void {
		$_GET = array();
		$html = diluxone_users_shortcode_register();

		$this->assertHasElement( $html, 'div', array( 'class' => 'diluxone-users-field diluxone-users-field--trap', 'aria-hidden' => 'true' ) );
		$this->assertHasElement( $html, 'input', array( 'name' => 'diluxone_users_homepage', 'tabindex' => '-1', 'autocomplete' => 'off' ) );
		$this->assertMatchesRegularExpression( '/class="[^"]*diluxone-users-field--trap[^"]*"[^>]*style="[^"]*left:\s*-9999px/', $html, 'hidden by an inline style too' );
	}

	public function test_c7_a_filled_in_hidden_field_gets_the_success_answer_and_nothing_else(): void {
		delete_site_transient( 'diluxone_users_capped_' . md5( 'register_trapped|form|' ) );
		$before  = $this->trapped_rows();
		$counted = diluxone_users_new_accounts_count()['n'];
		$fired   = did_action( 'diluxone_users_registered' );
		$email   = $this->email( 'script' );

		$url = $this->send( $email, array( 'diluxone_users_homepage' => 'https://spam.example/' ) );

		$this->assertSame( 'registered', $this->redirectState( $url ), 'the same answer as a registration' );
		$this->assertStringStartsWith( diluxone_users_register_url(), $url, 'on the same page' );
		$this->assertFalse( get_user_by( 'email', $email ), 'no account exists' );
		$this->assertSame( array(), self::$mail, 'no e-mail was sent' );
		$this->assertSame( $fired, did_action( 'diluxone_users_registered' ), 'no add-on hears of a registration' );
		$this->assertSame( $counted, diluxone_users_new_accounts_count()['n'], 'nothing is counted against the hour' );

		$new = array_values( array_diff( $this->trapped_rows(), $before ) );
		$this->assertCount( 1, $new, 'one register_trapped row' );

		$row = (array) diluxone_users_log_search( array( 'event' => 'register_trapped' ), 1, 500 )['rows'][0];
		$this->assertSame( 'form', ( (array) $row['detail'] )['door'] ?? null );
	}

	public function test_c7_with_the_hidden_field_empty_the_registration_works_as_today(): void {
		$email = $this->email( 'person' );

		$url = $this->send( $email, array( 'diluxone_users_homepage' => '' ) );

		$this->assertSame( 'registered', $this->redirectState( $url ) );
		$this->assertNotFalse( get_user_by( 'email', $email ), 'the account is created' );
		$this->assertNotSame( array(), self::$mail, 'and its link is mailed' );

		// A theme's own copy of the form without the field: no trap, same result.
		$other = $this->email( 'theme' );
		$this->assertSame( 'registered', $this->redirectState( $this->send( $other ) ) );
		$this->assertNotFalse( get_user_by( 'email', $other ) );
	}
}
