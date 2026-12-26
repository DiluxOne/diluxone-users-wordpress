<?php
/**
 * Where each screen and tab belongs on a network.
 *
 * The admin half of the network change is a map — which screen, which tab,
 * belongs to the network, the hub or the site — and a rule reading it from
 * four places. Both are pure, and a mistake in either is a network screen in a
 * site's menu, or a site's screen nobody can reach; so they are held here,
 * place by place.
 */

namespace Tests\Unit\DiluxOneUsers;

use Tests\Unit\ResetsWpStubs;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class NetworkPlacesTest extends TestCase {

	use ResetsWpStubs;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		require_once DILUXONE_USERS_DIR . 'includes/options.php';
		require_once DILUXONE_USERS_DIR . 'includes/options-scope.php';
		require_once DILUXONE_USERS_DIR . 'includes/admin.php';
		require_once DILUXONE_USERS_DIR . 'includes/admin-network.php';
		$GLOBALS['_test_multisite'] = false;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['_test_multisite'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_the_networks_screens_are_the_networks_alone(): void {
		foreach ( array( 'diluxone-users-security', 'diluxone-users-social', 'diluxone-users-fields' ) as $screen ) {
			$this->assertSame( 'network', diluxone_users_panel_scope( $screen ), $screen );
			$this->assertTrue( diluxone_users_screen_here( $screen, 'network' ), $screen );
			$this->assertFalse( diluxone_users_screen_here( $screen, 'hub' ), $screen );
			$this->assertFalse( diluxone_users_screen_here( $screen, 'site' ), $screen );
			$this->assertTrue( diluxone_users_screen_here( $screen, 'single' ), $screen );
		}
	}

	public function test_the_screens_people_sign_in_on_are_the_hubs(): void {
		foreach ( array( 'diluxone-users-register', 'diluxone-users-login', 'diluxone-users-design', 'diluxone-users-notices' ) as $screen ) {
			$this->assertSame( 'hub', diluxone_users_panel_scope( $screen ), $screen );
			$this->assertTrue( diluxone_users_screen_here( $screen, 'hub' ), $screen );
			$this->assertFalse( diluxone_users_screen_here( $screen, 'site' ), $screen );
			// Registration holds one setting of the network's, its Limits tab.
			$this->assertSame( 'diluxone-users-register' === $screen, diluxone_users_screen_here( $screen, 'network' ), $screen );
		}
	}

	/**
	 * Registration goes where Access's Registration tab went, the hub, every
	 * one of its tabs with it, and right above Access in the list every menu
	 * is built from.
	 */
	public function test_c6_registration_is_the_hubs_and_right_above_access(): void {
		foreach ( array( '', 'summary', 'who', 'messages' ) as $tab ) {
			$this->assertSame( diluxone_users_panel_scope( 'diluxone-users-login', 'register' ), diluxone_users_panel_scope( 'diluxone-users-register', $tab ), $tab );
			$this->assertSame( 'hub', diluxone_users_panel_scope( 'diluxone-users-register', $tab ), $tab );
		}

		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users-register', 'hub' ) );
		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users-register', 'single' ) );
		$this->assertFalse( diluxone_users_screen_here( 'diluxone-users-register', 'site' ) );

		// Except the limit on new accounts, which is the network's: saved in
		// Network Admin, and shown on the hub by a tab that saves nothing.
		$this->assertSame( 'network', diluxone_users_panel_scope( 'diluxone-users-register', 'limits' ) );
		$this->assertSame( 'hub', diluxone_users_panel_scope( 'diluxone-users-register', 'limits-hub' ) );
		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users-register', 'network' ) );

		$slugs = array_keys( diluxone_users_screens() );
		$at    = array_search( 'diluxone-users-register', $slugs, true );

		$this->assertIsInt( $at );
		$this->assertSame( 'diluxone-users-login', $slugs[ $at + 1 ] );
		$this->assertArrayHasKey( 'diluxone-users-register', diluxone_users_screen_callbacks() );
	}

	/** The tabs that do not go where their screen goes. */
	public function test_a_tab_can_belong_somewhere_else_than_its_screen(): void {
		$this->assertSame( 'site', diluxone_users_panel_scope( 'diluxone-users-account', 'menu' ) );
		$this->assertSame( 'site', diluxone_users_panel_scope( 'diluxone-users-account', 'dashboard' ) );
		$this->assertSame( 'hub', diluxone_users_panel_scope( 'diluxone-users-account', 'sections' ) );
		$this->assertSame( 'network', diluxone_users_panel_scope( 'diluxone-users-reports', 'logging' ) );
		$this->assertSame( 'site', diluxone_users_panel_scope( 'diluxone-users-reports', 'activity' ) );
		$this->assertSame( 'network', diluxone_users_panel_scope( 'diluxone-users', 'uninstall' ) );

		// So Account area is on every site, for its own two tabs, and Reports
		// is on every site and in Network Admin.
		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users-account', 'site' ) );
		$this->assertFalse( diluxone_users_screen_here( 'diluxone-users-account', 'network' ) );
		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users-reports', 'site' ) );
		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users-reports', 'network' ) );
		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users', 'network' ) );
		$this->assertTrue( diluxone_users_screen_here( 'diluxone-users-status', 'site' ) );
		$this->assertFalse( diluxone_users_screen_here( 'diluxone-users-status', 'network' ) );
	}

	/** An add-on's screen nobody placed stays on the site, where it always was. */
	public function test_an_unknown_screen_is_the_sites(): void {
		$this->assertSame( 'site', diluxone_users_panel_scope( 'addon-screen', 'tab' ) );
	}

	/** On a single site every tab is drawn: there is one place. */
	public function test_on_a_single_site_every_tab_is_here(): void {
		$panels = array(
			'usage'     => array(),
			'network'   => array(),
			'uninstall' => array(),
		);

		$this->assertSame( array_keys( $panels ), array_keys( diluxone_users_panels_here( $panels, 'diluxone-users' ) ) );
		$this->assertSame( 'manage_options', diluxone_users_admin_cap() );
	}
}
