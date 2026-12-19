<?php
/**
 * How Nextend Social Login's options are read for the move (#269):
 * an option stored serialized twice, the client ID and secret under
 * Facebook's names, linking by e-mail when nothing is stored, and
 * `allow_register` -1, which means "as WordPress has it".
 */

namespace Tests\Unit\DiluxOneUsers;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use Tests\Unit\ResetsWpStubs;

class NextendReadTest extends TestCase {

	use ResetsWpStubs;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Functions\when( 'maybe_unserialize' )->alias(
			static function ( $value ) {
				return is_string( $value ) && false !== @unserialize( $value ) ? unserialize( $value ) : $value; // phpcs:ignore
			}
		);

		// Asserted, not required blindly: without the move's reader the test
		// fails on this assertion instead of stopping on a missing file.
		$reader = DILUXONE_USERS_DIR . 'includes/migrate-nextend.php';
		$this->assertFileExists( $reader, 'the move from Nextend has its reader' );
		require_once $reader;
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_an_option_serialized_twice_is_read_as_the_array_it_holds(): void {
		$settings = array( 'client_id' => 'abc', 'client_secret' => 'shh' );

		// get_option() unserializes once: a value stored twice comes back a string.
		$this->assertSame( $settings, diluxone_users_nextend_unpack( serialize( $settings ) ) );
		$this->assertSame( $settings, diluxone_users_nextend_unpack( $settings ), 'once is read as it is' );
		$this->assertSame( array(), diluxone_users_nextend_unpack( 'not serialized' ) );
		$this->assertSame( array(), diluxone_users_nextend_unpack( false ), 'no option at all' );
	}

	public function test_facebook_keeps_its_client_under_other_names(): void {
		$this->assertSame(
			array( 'id' => 'app', 'secret' => 'shh' ),
			diluxone_users_nextend_client( 'facebook', array( 'appid' => 'app', 'secret' => 'shh' ) )
		);
		$this->assertSame(
			array( 'id' => 'cid', 'secret' => 'csec' ),
			diluxone_users_nextend_client( 'google', array( 'client_id' => 'cid', 'client_secret' => 'csec' ) )
		);
		$this->assertSame( array( 'id' => '', 'secret' => '' ), diluxone_users_nextend_client( 'google', array( 'client_id' => array( 'x' ) ) ), 'what is not text is nothing' );
	}

	public function test_linking_by_email_is_on_only_when_every_configured_provider_links_by_email(): void {
		$this->assertSame( 1, diluxone_users_nextend_settings_from( array( 'google' => array(), 'linkedin' => array( 'auto_link' => 'email' ) ), array(), false )['diluxone_users_sso_link_by_email'], 'Nextend’s default when nothing is stored is email' );
		$this->assertSame( 0, diluxone_users_nextend_settings_from( array( 'google' => array(), 'linkedin' => array( 'auto_link' => 'disabled' ) ), array(), false )['diluxone_users_sso_link_by_email'] );
		$this->assertSame( 1, diluxone_users_nextend_settings_from( array(), array(), false )['diluxone_users_sso_link_by_email'], 'nothing configured: nothing says otherwise' );
	}

	public function test_allow_register_minus_one_reads_what_wordpress_says(): void {
		$register = static fn( array $general, bool $wp ): int => diluxone_users_nextend_settings_from( array(), $general, $wp )['diluxone_users_sso_register'];

		$this->assertSame( 1, $register( array( 'allow_register' => 1 ), false ) );
		$this->assertSame( 0, $register( array( 'allow_register' => '0' ), true ) );
		$this->assertSame( 1, $register( array( 'allow_register' => -1 ), true ) );
		$this->assertSame( 0, $register( array( 'allow_register' => '-1' ), false ) );
		$this->assertSame( 0, $register( array(), false ), 'not stored: as WordPress has it' );
		$this->assertSame( 1, $register( array(), true ) );
	}

	public function test_each_provider_s_link_goes_to_its_key(): void {
		$this->assertSame( 'diluxone_users_sso_google', diluxone_users_nextend_meta_key( 'google' ) );
		$this->assertSame( 'diluxone_users_sso_twitch', diluxone_users_nextend_meta_key( 'twitch' ), 'Twitch’s sub is the id Nextend kept' );
		$this->assertSame( 'diluxone_users_sso_legacy_microsoft', diluxone_users_nextend_meta_key( 'microsoft' ) );
		$this->assertSame( 'diluxone_users_sso_legacy_paypal', diluxone_users_nextend_meta_key( 'paypal' ) );
		$this->assertSame( '', diluxone_users_nextend_meta_key( 'legacy_google' ) );
		$this->assertSame( '', diluxone_users_nextend_meta_key( '' ) );
	}
}
