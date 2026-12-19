<?php
/**
 * The setup assistant's save: who may accept the review, and what a role
 * posted by hand can become.
 *
 * Accepting the review is the one request of the assistant that writes. It
 * asks for its nonce, then for the capability and the place, before it reads
 * a single answer: without either, it is refused and nothing is written. And
 * whatever arrives as the role of a new account, only a role
 * diluxone_users_register_roles() offers is ever the one saved.
 */

namespace Tests\Unit\DiluxOneUsers;

use Tests\Unit\ResetsWpStubs;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class AssistantSaveTest extends TestCase {

	use ResetsWpStubs;

	/** @var bool Whether any step was asked for: the post was read. */
	private bool $read = false;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		require_once DILUXONE_USERS_DIR . 'includes/options.php';
		require_once DILUXONE_USERS_DIR . 'includes/safe-mode.php';
		require_once DILUXONE_USERS_DIR . 'includes/options-scope.php';
		require_once DILUXONE_USERS_DIR . 'includes/multisite.php';
		require_once DILUXONE_USERS_DIR . 'includes/network-hub.php';
		require_once DILUXONE_USERS_DIR . 'includes/login.php';
		require_once DILUXONE_USERS_DIR . 'includes/passwordless.php';
		require_once DILUXONE_USERS_DIR . 'includes/admin-network.php';
		require_once DILUXONE_USERS_DIR . 'includes/admin-register.php';
		require_once DILUXONE_USERS_DIR . 'includes/admin-assistant.php';

		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'translate_user_role' )->returnArg();
		Functions\when( 'get_editable_roles' )->justReturn(
			array(
				'administrator' => array(
					'name'         => 'Administrator',
					'capabilities' => array(
						'manage_options' => true,
						'edit_posts'     => true,
					),
				),
				'editor'        => array(
					'name'         => 'Editor',
					'capabilities' => array( 'edit_posts' => true ),
				),
				'subscriber'    => array(
					'name'         => 'Subscriber',
					'capabilities' => array( 'read' => true ),
				),
			)
		);
		Functions\when( 'diluxone_users_role_self_serve' )->alias( static fn( string $role ): bool => 'subscriber' === $role );
		Functions\when( 'wp_die' )->alias(
			static function (): void {
				throw new \RuntimeException( 'refused' );
			}
		);

		// Reading the steps is reading what was posted: it must not happen.
		$GLOBALS['_test_wp_filters']['diluxone_users_assistant_steps'] = function ( $steps ) {
			$this->read = true;

			return $steps;
		};

		// What a review would write, had it been accepted.
		$_SERVER['REQUEST_METHOD']        = 'POST';
		$_POST['diluxone_users_assistant'] = array(
			'ways'         => array(
				'_seen'  => 1,
				'method' => 'link',
				'sso'    => 1,
			),
			'registration' => array(
				'_seen' => 1,
				'open'  => 1,
				'form'  => 1,
				'role'  => 'administrator',
			),
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/** Runs the accept, up to its refusal. */
	private function accept(): void {
		try {
			diluxone_users_assistant_save_request();
			$this->fail( 'the save went through' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'refused', $e->getMessage() );
		}
	}

	public function test_a_review_posted_without_a_valid_nonce_is_refused_and_writes_nothing(): void {
		Functions\when( 'check_admin_referer' )->alias(
			static function ( $action ): void {
				// WordPress answers a bad nonce with wp_die(), and so it ends here.
				throw new \RuntimeException( 'diluxone_users_assistant_save' === $action ? 'refused' : 'wrong action: ' . $action );
			}
		);
		Functions\when( 'current_user_can' )->justReturn( true );

		$this->accept();

		$this->assertSame( array(), $GLOBALS['_test_wp_options'], 'nothing is written' );
		$this->assertFalse( $this->read, 'and nothing posted was read' );
	}

	public function test_a_person_without_the_capability_is_refused_and_writes_nothing(): void {
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\expect( 'current_user_can' )->atLeast()->once()->with( 'manage_options' )->andReturn( false );

		$this->accept();

		$this->assertSame( array(), $GLOBALS['_test_wp_options'], 'nothing is written' );
		$this->assertFalse( $this->read, 'and nothing posted was read' );
	}

	public function test_another_site_of_a_network_is_refused_whatever_the_person_can_do(): void {
		$GLOBALS['_test_multisite'] = true;

		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'is_network_admin' )->justReturn( false );
		Functions\when( 'diluxone_users_on_the_hub' )->justReturn( false );

		$this->accept();

		$this->assertSame( array(), $GLOBALS['_test_wp_options'], 'nothing is written' );
		$this->assertFalse( $this->read, 'and nothing posted was read' );
	}

	public function test_a_role_the_screen_does_not_offer_is_never_the_one_saved(): void {
		$values = diluxone_users_register_values( true, array( 'diluxone_users_register_form' => 1 ), 0, null, 'administrator' );

		$this->assertIsArray( $values );
		$this->assertSame( 'subscriber', $values['diluxone_users_login_role'] );

		// Nor one that edits other people's content, typed by hand.
		$values = diluxone_users_register_values( true, array( 'diluxone_users_register_form' => 1 ), 0, null, 'editor' );

		$this->assertIsArray( $values );
		$this->assertSame( 'subscriber', $values['diluxone_users_login_role'] );
	}

	public function test_the_assistant_reads_a_role_it_does_not_offer_as_the_one_in_force(): void {
		update_option( 'diluxone_users_login_role', 'subscriber' );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_post_type' )->justReturn( 'page' );

		$answers = diluxone_users_assistant_sanitize_registration(
			array(
				'open' => 1,
				'form' => 1,
				'role' => 'administrator',
			)
		);

		$this->assertSame( 'subscriber', $answers['role'] );
	}

	public function test_open_with_no_door_is_refused(): void {
		$this->assertFalse( diluxone_users_register_values( true, array( 'diluxone_users_register_form' => 0 ), 0, null, 'subscriber' ) );
	}
}
