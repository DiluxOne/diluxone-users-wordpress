<?php
/**
 * Network Admin: its menu, its front page, the decision about deleting the
 * plugin, and the Membership screen.
 *
 * The network's screens exist on a network only, are drawn for whoever has
 * the network's capability, and save only behind their screen's nonce and
 * that capability. A site administrator in Network Admin saves nothing. On a
 * single site there is no network: no menu, no tabs, nothing registered.
 *
 * Most cases are a network's; each says which single-site case is its
 * counterpart, and those skip on a network naming theirs.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverAdminSupport;

class CoverAdminNetworkTest extends IntegrationTestCase {

	use CoverAdminSupport;

	/** @var array<string, mixed> The admin menu's globals before the test. */
	private array $menu_globals = array();

	/** @var array<int, int> Sites the test made. */
	private array $sites = array();

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/admin.php';

		foreach ( array( 'menu', 'submenu', '_registered_pages', '_parent_pages', 'admin_page_hooks' ) as $global ) {
			$this->menu_globals[ $global ] = $GLOBALS[ $global ] ?? null;
		}
	}

	protected function tearDown(): void {
		foreach ( $this->menu_globals as $global => $value ) {
			if ( null === $value ) {
				unset( $GLOBALS[ $global ] );
			} else {
				$GLOBALS[ $global ] = $value;
			}
		}

		remove_filter( 'diluxone_users_membership_inline', '__return_zero', 20 );

		if ( is_multisite() ) {
			diluxone_users_membership_queue_save( array() );
			diluxone_users_membership_unlock();
			diluxone_users_membership_unschedule();
		}

		$this->cover_admin_reset();

		foreach ( $this->sites as $site ) {
			wp_delete_site( $site );
		}

		$this->sites = array();

		parent::tearDown();
	}

	/** A site of the network with a domain of its own. */
	private function mapped_site(): int {
		$site = (int) wp_insert_site(
			array(
				'domain' => 'cover-' . strtolower( wp_generate_password( 6, false, false ) ) . '.example.org',
				'path'   => '/',
				'title'  => 'Mapped one',
			)
		);

		$this->sites[] = $site;

		return $site;
	}

	/**
	 * Whether the test runs on a network, where its case is.
	 *
	 * On a single site the case is the file's first line: there is no
	 * network, so no network menu. That is asserted, and the test ends there
	 * instead of being skipped; its single-site half is the counterpart named.
	 */
	private function on_a_network( string $counterpart ): bool {
		if ( is_multisite() ) {
			return true;
		}

		$this->the_admin();
		$GLOBALS['submenu'] = array();
		diluxone_users_network_menu();

		$this->assertArrayNotHasKey( DILUXONE_USERS_MENU, $GLOBALS['submenu'], 'a single site has no network menu; its own case is ' . $counterpart );

		return false;
	}

	/* ── The menu ──────────────────────────────────────────────────── */

	public function test_the_network_menu_holds_the_networks_screens(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_has_no_network_menu_and_the_whole_menu_on_its_own' ) ) {
			return;
		}

		$this->in_network_admin();
		$this->the_admin();

		diluxone_users_network_menu();

		$slugs = array_column( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ] ?? array(), 2 );

		$this->assertContains( 'diluxone-users-security', $slugs );
		$this->assertContains( 'diluxone-users-fields', $slugs );
		$this->assertContains( 'diluxone-users-membership', $slugs );
		$this->assertNotContains( 'diluxone-users-design', $slugs, 'the hub’s screens are on the hub' );

		foreach ( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ] as $item ) {
			$this->assertSame( DILUXONE_USERS_NETWORK_CAP, $item[1] );
		}
	}

	public function test_a_single_site_has_no_network_menu_and_the_whole_menu_on_its_own(): void {
		$this->single_only( 'test_the_network_menu_holds_the_networks_screens' );

		$this->the_admin();
		$GLOBALS['submenu'] = array();

		diluxone_users_network_menu();
		$this->assertArrayNotHasKey( DILUXONE_USERS_MENU, $GLOBALS['submenu'] );

		diluxone_users_menu();
		$slugs = array_column( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ], 2 );

		$this->assertContains( 'diluxone-users-security', $slugs );
		$this->assertContains( 'diluxone-users-design', $slugs );
		$this->assertNotContains( 'diluxone-users-membership', $slugs, 'membership is a network’s' );
		$this->assertSame( 'diluxone-users-login', $slugs[ (int) array_search( 'diluxone-users-register', $slugs, true ) + 1 ] ?? '', 'Registration right above Access' );
	}

	public function test_on_a_network_the_hubs_menu_leaves_the_networks_screens_out(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_has_no_network_menu_and_the_whole_menu_on_its_own' ) ) {
			return;
		}

		$this->the_admin();
		$GLOBALS['submenu'] = array();

		diluxone_users_menu();
		$slugs = array_column( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ], 2 );

		$this->assertContains( 'diluxone-users-design', $slugs );
		$this->assertNotContains( 'diluxone-users-security', $slugs );
		$this->assertNotContains( 'diluxone-users-fields', $slugs );
	}

	public function test_c6_on_the_hub_registration_is_right_above_access(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_has_no_network_menu_and_the_whole_menu_on_its_own' ) ) {
			return;
		}

		$this->the_admin();
		$GLOBALS['submenu'] = array();

		diluxone_users_menu();
		$slugs = array_column( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ], 2 );
		$at    = array_search( 'diluxone-users-register', $slugs, true );

		$this->assertIsInt( $at, 'Registration is on the hub, where Access’s Registration tab was' );
		$this->assertSame( 'diluxone-users-login', $slugs[ $at + 1 ] ?? '', 'right above Access' );

		do_action( 'diluxone_users_register_panels' );
		$this->assertSame( array( 'summary', 'who', 'limits-hub', 'messages' ), array_keys( diluxone_users_panels( 'diluxone-users-register' ) ), 'every tab drawn on the hub' );
	}

	public function test_c6_network_admin_and_another_site_have_neither_and_send_to_the_hub(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_has_no_network_menu_and_the_whole_menu_on_its_own' ) ) {
			return;
		}

		$this->in_network_admin();
		$this->the_admin();

		diluxone_users_network_menu();
		$slugs = array_column( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ] ?? array(), 2 );

		// Registration is the hub's, like Access, except its limit on new
		// accounts, which is the network's: Network Admin has that tab alone.
		$this->assertContains( 'diluxone-users-register', $slugs, 'for its Limits tab' );
		do_action( 'diluxone_users_register_panels' );
		$this->assertSame( array( 'limits' ), array_keys( diluxone_users_panels( 'diluxone-users-register' ) ), 'and nothing else of it' );
		$this->assertNotContains( 'diluxone-users-login', $slugs );
		$this->assertStringStartsWith( get_admin_url( diluxone_users_hub_site_id(), 'admin.php' ), diluxone_users_admin_url( 'diluxone-users-register' ), 'a link to it from here goes to the hub' );

		$this->assertFalse( diluxone_users_screen_here( 'diluxone-users-register', 'site' ), 'another site of the network has no Registration either' );
		$this->assertFalse( diluxone_users_screen_here( 'diluxone-users-login', 'site' ) );
	}

	/* ── The network's front page ─────────────────────────────────── */

	public function test_the_overview_names_the_sites_with_a_domain_of_their_own(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_registers_none_of_the_networks_tabs' ) ) {
			return;
		}

		$this->mapped_site();

		$this->in_network_admin();
		$this->the_admin();

		$html = $this->draw( 'diluxone_users_screen_network_overview' );

		$this->assertStringContainsString( 'These sites have a domain of their own', $html );
		$this->assertMatchesRegularExpression( '#<code>cover-[a-z0-9]+\.example\.org</code>#', $html );
		$this->assertStringNotContainsString( 'diluxone-users-studio__aside', $html, 'no rail: the cards and the table are the whole of it' );
	}

	/* ── Deleting the plugin ───────────────────────────────────────── */

	public function test_the_network_saves_its_answer_about_deleting_the_plugin_behind_its_nonce(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_registers_none_of_the_networks_tabs' ) ) {
			return;
		}

		$this->in_network_admin();
		$this->the_admin();

		$this->postPanel( DILUXONE_USERS_MENU, array( 'diluxone_users_uninstall_wipe' => '1' ) );
		$this->assertSame( 'returned', $this->ended( 'diluxone_users_network_uninstall_save' )[0] );
		$this->assertSame( 1, (int) get_site_option( 'diluxone_users_uninstall_wipe' ) );

		$html = $this->draw( 'diluxone_users_screen_network_uninstall' );
		$this->assertStringContainsString( 'Deleting the plugin removes everything it wrote, on every site.', $html );
		$this->assertMatchesRegularExpression( '/name="diluxone_users_uninstall_wipe"\s+value="1"\s+checked/', $html );

		$this->postPanel( DILUXONE_USERS_MENU, array() );
		$this->ended( 'diluxone_users_network_uninstall_save' );
		$this->assertSame( 0, (int) get_site_option( 'diluxone_users_uninstall_wipe' ) );
		$this->assertStringContainsString( 'leaves the data where it is', $this->draw( 'diluxone_users_screen_network_uninstall' ) );
	}

	public function test_a_site_administrator_in_network_admin_cannot_change_it(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_registers_none_of_the_networks_tabs' ) ) {
			return;
		}

		$this->in_network_admin();
		$admin = $this->site_admin();

		$this->postAs( $admin, array( 'diluxone_users_uninstall_wipe' => '1', 'diluxone_users_panel_nonce' => wp_create_nonce( 'diluxone_users_panel_' . DILUXONE_USERS_MENU ) ) );
		$this->expectDie( 'diluxone_users_network_uninstall_save', 'You are not allowed to do this.', 403 );

		$this->the_admin();
		$this->postAs( get_current_user_id(), array( 'diluxone_users_uninstall_wipe' => '1', 'diluxone_users_panel_nonce' => 'nope' ) );
		$this->expectDie( 'diluxone_users_network_uninstall_save', self::EXPIRED, 403 );

		$this->assertSame( 0, (int) get_site_option( 'diluxone_users_uninstall_wipe', 0 ) );
	}

	public function test_a_single_site_registers_none_of_the_networks_tabs(): void {
		$this->single_only( 'test_the_network_saves_its_answer_about_deleting_the_plugin_behind_its_nonce' );

		$this->the_admin();
		do_action( 'diluxone_users_register_panels' );

		$this->assertArrayNotHasKey( 'network', diluxone_users_panels( DILUXONE_USERS_MENU ) );
		$this->assertArrayNotHasKey( 'uninstall', diluxone_users_panels( DILUXONE_USERS_MENU ) );
		$this->assertSame( array(), diluxone_users_panels( DILUXONE_USERS_MEMBERSHIP_SCREEN ) );
	}

	/* ── Membership ────────────────────────────────────────────────── */

	public function test_confirming_every_site_on_a_big_network_queues_the_work_and_says_so(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_registers_none_of_the_networks_tabs' ) ) {
			return;
		}

		add_filter( 'diluxone_users_membership_inline', '__return_zero', 20 );

		$this->in_network_admin();
		$this->the_admin();

		$this->postPanel( DILUXONE_USERS_MEMBERSHIP_SCREEN, array( DILUXONE_USERS_MEMBERSHIP => 'all' ) );
		$html = $this->draw( 'diluxone_users_membership_save' );

		$this->assertStringContainsString( 'notice-info', $html );
		$this->assertStringContainsString( 'it goes on in the background', $html );
		$this->assertTrue( diluxone_users_membership_confirmed() );
		$this->assertNotSame( array(), diluxone_users_membership_queue(), 'the work is queued, not done' );
	}

	public function test_the_policy_tab_shows_the_queue_and_the_sync_button_once_confirmed(): void {
		if ( ! $this->on_a_network( 'test_a_single_site_registers_none_of_the_networks_tabs' ) ) {
			return;
		}

		$this->in_network_admin();
		$this->the_admin();

		$person = $this->make_user();
		$site   = $this->mapped_site();

		diluxone_users_save_options(
			array(
				DILUXONE_USERS_MEMBERSHIP           => 'all',
				DILUXONE_USERS_MEMBERSHIP_CONFIRMED => 1,
			)
		);
		diluxone_users_membership_queue_save(
			array(
				array( 'kind' => 'user', 'id' => $person, 'after' => 0, 'done' => 1, 'total' => 4 ),
				array( 'kind' => 'user', 'id' => 999999, 'after' => 0, 'done' => 0, 'total' => 2 ),
				array( 'kind' => 'site', 'id' => $site, 'after' => 0, 'done' => 2, 'total' => 2 ),
				array( 'kind' => 'all', 'id' => 0, 'after' => 0, 'done' => 0, 'total' => 10 ),
			)
		);

		$_GET = array( 'diluxone-users-synced' => 'queued' );
		$html = $this->draw( 'diluxone_users_screen_membership_policy' );

		$this->assertStringContainsString( 'Adding everybody to every site has started.', $html );
		$this->assertStringContainsString( 'A new account, ' . get_userdata( $person )->user_email . ', on every site — 25%', $html );
		$this->assertStringContainsString( 'A new account, #999999, on every site', $html, 'an account gone since is named by its number' );
		$this->assertStringContainsString( 'Every account on a new site, Mapped one — 100%', $html );
		$this->assertStringContainsString( 'Everybody on every site', $html );
		$this->assertStringContainsString( 'action=diluxone_users_membership_sync', $html );
		$this->assertStringContainsString( 'data-diluxone-users-confirm=', $html );
		$this->assertStringContainsString( '4 jobs are adding people in the background.', $html );

		diluxone_users_membership_queue_save( array() );
		$_GET = array( 'diluxone-users-synced' => 'done' );
		$html = $this->draw( 'diluxone_users_screen_membership_policy' );

		$this->assertStringContainsString( 'Everybody is a member of every live site now.', $html );
		$this->assertStringNotContainsString( 'data-diluxone-users-job', $html );
		$this->assertMatchesRegularExpression( '/live sites?\./', $html );
	}
}
