<?php
/**
 * C11 of #269: who may run the move from Nextend Social Login.
 *
 * The step the box posts (`wp_ajax_diluxone_users_nextend_step`) and the
 * same move without JavaScript (`admin_post_diluxone_users_nextend`) refuse
 * somebody without the capability and a request without the nonce, with
 * nothing written; and on a network, where the credentials and the two
 * settings are the network's, a site's administrator moves the links and
 * nothing else, whatever was posted.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverAdminSupport;
use Tests\Integration\Support\NextendFixture;

class MigrateNextendAccessTest extends IntegrationTestCase {

	use CoverAdminSupport;

	private int $person = 0;

	protected function setUp(): void {
		parent::setUp();

		$this->person = $this->make_user();

		NextendFixture::create();
		NextendFixture::link( $this->person, 'google', 'g-access-' . $this->person );
		NextendFixture::option(
			'nsl_google',
			array(
				'client_id'     => 'nextend-client',
				'client_secret' => 'nextend-secret',
				'auto_link'     => 'disabled',
			)
		);
		NextendFixture::option( 'nextend_social_login', array( 'allow_register' => 1 ) );
		diluxone_users_update_option( 'diluxone_users_sso_register', 0 );
	}

	protected function tearDown(): void {
		NextendFixture::drop();
		delete_transient( DILUXONE_USERS_NEXTEND_RUN . get_current_user_id() );
		delete_transient( DILUXONE_USERS_NEXTEND_DONE . get_current_user_id() );
		$this->cover_admin_reset();
		parent::tearDown();
	}

	/**
	 * Posts one step as whoever is signed in, and returns the JSON answer.
	 *
	 * @param array<string, string> $post
	 * @return array<string, mixed>
	 */
	private function step( array $post ): array {
		$_POST    = $post + array( 'action' => 'diluxone_users_nextend_step' );
		$_REQUEST = $_POST;
		$_SERVER['REQUEST_METHOD'] = 'POST';

		ob_start();

		try {
			diluxone_users_nextend_step();
		} catch ( \WPAjaxDieContinueException $e ) {
			// wp_send_json_*() ends in wp_die(): the answer is what was printed.
			unset( $e );
		} finally {
			$out = (string) ob_get_clean();
		}

		return (array) json_decode( $out, true );
	}

	/** The whole move, step after step, as the box runs it. */
	private function move( array $post ): array {
		$answer = $this->step( $post + array( 'step' => 'start' ) );

		while ( ! empty( $answer['success'] ) && empty( $answer['data']['done'] ) ) {
			$answer = $this->step(
				array(
					'step'     => 'next',
					'_wpnonce' => $post['_wpnonce'],
				)
			);
		}

		return $answer;
	}

	private function nothing_written(): void {
		$this->assertSame( '', get_user_meta( $this->person, 'diluxone_users_sso_google', true ), 'no link written' );
		$this->assertSame( '', diluxone_users_sso_credentials( 'google' )['id'], 'no credentials' );
		$this->assertSame( 0, (int) diluxone_users_option( 'diluxone_users_sso_register' ), 'no setting' );
	}

	private function everything(): array {
		return array(
			'_wpnonce'    => wp_create_nonce( 'diluxone_users_nextend' ),
			'credentials' => '1',
			'settings'    => '1',
		);
	}

	public function test_somebody_without_the_capability_is_refused_with_nothing_written(): void {
		wp_set_current_user( $this->make_user( 'editor' ) );

		$answer = $this->move( $this->everything() );

		$this->assertFalse( $answer['success'] );
		$this->nothing_written();
	}

	public function test_a_request_without_a_valid_nonce_is_refused_with_nothing_written(): void {
		$this->the_admin();

		$answer = $this->move( array( '_wpnonce' => 'not-a-nonce' ) + $this->everything() );

		$this->assertFalse( $answer['success'] );
		$this->nothing_written();
	}

	public function test_the_post_without_javascript_is_refused_the_same_way(): void {
		wp_set_current_user( $this->make_user( 'editor' ) );
		$_POST = $this->everything();
		$_REQUEST = $_POST;
		$this->expectDie( 'diluxone_users_nextend_post', null, 403 );

		$this->the_admin();
		$_POST    = array( '_wpnonce' => 'not-a-nonce' ) + $this->everything();
		$_REQUEST = $_POST;
		$this->expectDie( 'diluxone_users_nextend_post' );

		$this->nothing_written();
	}

	public function test_whoever_may_moves_everything_step_by_step(): void {
		$this->the_admin();

		$answer = $this->move( $this->everything() );

		$this->assertTrue( $answer['success'] );
		$this->assertTrue( $answer['data']['done'] );
		$this->assertSame( 100, $answer['data']['percent'] );
		$this->assertSame( 'g-access-' . $this->person, get_user_meta( $this->person, 'diluxone_users_sso_google', true ) );
		$this->assertSame( 'nextend-client', diluxone_users_sso_credentials( 'google' )['id'] );
		$this->assertSame( 1, (int) diluxone_users_option( 'diluxone_users_sso_register' ) );
		$this->assertStringNotContainsString( 'nextend-secret', (string) wp_json_encode( $answer ), 'the secret is not in the answer' );
	}

	public function test_the_post_without_javascript_moves_too(): void {
		$this->the_admin();
		$_POST    = array( '_wpnonce' => wp_create_nonce( 'diluxone_users_nextend' ) );
		$_REQUEST = $_POST;

		$this->expectRedirect( 'diluxone_users_nextend_post' );

		$this->assertSame( 'g-access-' . $this->person, get_user_meta( $this->person, 'diluxone_users_sso_google', true ) );
		$this->assertSame( '', diluxone_users_sso_credentials( 'google' )['id'], 'without its tick, no credentials' );
		delete_transient( DILUXONE_USERS_TOOL_RESULT . '_' . get_current_user_id() );
	}

	public function test_on_a_network_a_site_administrator_moves_the_links_and_not_the_network_s_credentials_or_settings(): void {
		$this->network_only( 'test_whoever_may_moves_everything_step_by_step' );
		$this->site_admin();
		$this->assertFalse( current_user_can( 'manage_network_options' ) );

		$answer = $this->move( $this->everything() );

		$this->assertTrue( $answer['success'] );
		$this->assertSame( 'g-access-' . $this->person, get_user_meta( $this->person, 'diluxone_users_sso_google', true ), 'the links moved' );
		$this->assertSame( '', diluxone_users_sso_credentials( 'google' )['id'], 'the network’s credentials untouched, though posted' );
		$this->assertSame( 0, (int) diluxone_users_option( 'diluxone_users_sso_register' ), 'the network’s setting untouched, though posted' );
	}

	public function test_the_box_draws_the_finished_run_s_report_once_on_the_load_that_follows(): void {
		$this->the_admin();
		$this->move( $this->everything() );

		$box = $this->draw( 'diluxone_users_nextend_box' );
		$this->assertStringContainsString( 'du-nextend__result', $box, 'the report, after the page is loaded again' );
		$this->assertStringContainsString( esc_attr( diluxone_users_sso_redirect_uri( 'google' ) ), $box, 'with the callback address of the provider brought' );
		$this->assertStringNotContainsString( 'nextend-secret', $box, 'never the secret' );

		$this->assertStringNotContainsString( 'du-nextend__result', $this->draw( 'diluxone_users_nextend_box' ), 'once' );
	}
}
