<?php
/**
 * The Registration screen: where it sits in the menu, the tabs it holds, what
 * its summary says, and where the old address of its tab lands.
 *
 * Registration is the hub's, like Access: on a network it is saved from the
 * main site's dashboard and Network Admin has neither. Every case runs on both
 * topologies unless it names its counterpart.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MarkupAssertions;

class RegistrationScreenTest extends IntegrationTestCase {

	use CoverSettingsSupport;
	use MarkupAssertions;

	/** @var array<string, mixed> The admin menu's globals before the test. */
	private array $menu_globals = array();

	/** @var mixed WordPress's own registration switch before the test. */
	private $users_can_register;

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/admin.php';

		foreach ( array( 'menu', 'submenu', '_registered_pages', '_parent_pages', 'admin_page_hooks' ) as $global ) {
			$this->menu_globals[ $global ] = $GLOBALS[ $global ] ?? null;
		}

		$this->users_can_register = get_option( 'users_can_register' );

		do_action( 'diluxone_users_register_panels' );
	}

	protected function tearDown(): void {
		foreach ( $this->menu_globals as $global => $value ) {
			if ( null === $value ) {
				unset( $GLOBALS[ $global ] );
			} else {
				$GLOBALS[ $global ] = $value;
			}
		}

		update_option( 'users_can_register', $this->users_can_register );
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/**
	 * The plugin's submenu, as the slugs it holds, in order.
	 *
	 * @return array<int, string>
	 */
	private function submenu(): array {
		$GLOBALS['submenu'] = array();

		diluxone_users_menu();

		return array_column( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ] ?? array(), 2 );
	}

	/* ── The menu ──────────────────────────────────────────────────── */

	public function test_c1_registration_is_right_above_access(): void {
		$this->the_admin();

		$slugs = $this->submenu();
		$at    = array_search( 'diluxone-users-register', $slugs, true );

		$this->assertIsInt( $at, 'Registration is in the menu' );
		$this->assertSame( 'diluxone-users-login', $slugs[ $at + 1 ] ?? '', 'and Access is the next entry' );

		$titles = array_column( $GLOBALS['submenu'][ DILUXONE_USERS_MENU ], 0 );
		$this->assertSame( 'Registration', $titles[ $at ] );
		$this->assertSame( 'manage_options', $GLOBALS['submenu'][ DILUXONE_USERS_MENU ][ $at ][1] );
	}

	public function test_c1_the_screen_draws_its_tabs_under_its_own_title(): void {
		$this->the_admin();
		$_GET = array( 'page' => 'diluxone-users-register' );

		$html = $this->draw( 'diluxone_users_screen_registration' );

		$this->assertStringContainsString( 'DiluxOne Users+ | Registration', $html );
		$this->assertArrayHasKey( 'who', diluxone_users_panels( 'diluxone-users-register' ) );
	}

	/* ── The summaries ─────────────────────────────────────────────── */

	/** Registration open through the e-mail link, and the link the way in. */
	private function open_by_the_link(): void {
		diluxone_users_update_option( 'diluxone_users_login_method', 'link' );
		diluxone_users_update_option( 'diluxone_users_login_register', 1 );
		diluxone_users_update_option( 'diluxone_users_sso_register', 0 );
		diluxone_users_update_option( 'diluxone_users_register_form', 0 );
	}

	/** One screen on one tab, drawn. */
	private function screen( string $screen, string $tab ): string {
		$_GET = array(
			'page' => $screen,
			'tab'  => $tab,
		);

		return $this->draw( 'diluxone-users-register' === $screen ? 'diluxone_users_screen_registration' : ( 'diluxone-users-login' === $screen ? 'diluxone_users_screen_login' : 'diluxone_users_screen_home' ) );
	}

	/**
	 * The labels of a summary table's rows.
	 *
	 * @return array<int, string>
	 */
	private function rows( string $html ): array {
		return array_map(
			static fn( \DOMElement $th ): string => $th->textContent,
			self::markup_elements( $html, 'th', array( 'scope' => 'row', 'class' => 'diluxone-users-summary__what' ) )
		);
	}

	public function test_c4_registrations_summary_and_rail_speak_only_of_registration(): void {
		$this->the_admin();
		$this->open_by_the_link();

		$html = $this->screen( 'diluxone-users-register', 'summary' );

		$this->assertSame( array( 'The e-mail link', 'A social account', 'The site’s own form', 'WordPress’s own form', 'The role given' ), $this->rows( $html ) );
		$this->assertStringContainsString( 'An address the site has never seen gets a link', $html );
		$this->assertStringContainsString( 'Subscriber, whichever door they came through.', $html );
		$this->assertStringNotContainsString( 'Username and password', $html, 'signing in is Access’s' );
		$this->assertStringNotContainsString( 'The sign-in page', $html );
		$this->assertStringNotContainsString( 'After the door', $html );

		$this->assertSame( 1, preg_match( '#<p class="du-state__line">([^<]*)</p>#', $html, $rail ), 'a rail with one line' );
		$this->assertStringStartsWith( 'Open: accounts are created by the e-mail link', html_entity_decode( $rail[1] ) );
		$this->assertStringContainsString( 'diluxone-users-state--active', $html );
	}

	public function test_c4_the_rail_says_nobody_registers_when_every_door_is_shut(): void {
		$this->the_admin();
		$this->open_by_the_link();
		diluxone_users_update_option( 'diluxone_users_login_register', 0 );

		if ( is_multisite() ) {
			update_site_option( 'registration', 'none' );
		}

		$html = $this->screen( 'diluxone-users-register', 'summary' );

		$this->assertStringContainsString( '<p class="du-state__line">Nobody registers themselves: accounts are made under Users.</p>', $html );
	}

	public function test_c4_access_summary_speaks_only_of_signing_in(): void {
		$this->the_admin();
		$this->open_by_the_link();

		$html = $this->screen( 'diluxone-users-login', 'summary' );
		$rows = $this->rows( $html );

		$this->assertContains( 'The e-mail link', $rows );
		$this->assertContains( 'After the door', $rows );
		$this->assertNotContains( 'Creating an account', $rows );
		$this->assertNotContains( 'Registration', $rows );
		$this->assertStringNotContainsString( 'Accounts are created by', $html );
		$this->assertStringNotContainsString( 'diluxone-users-register', $html, 'no row links to registration' );
		$this->assertStringNotContainsString( 'tab=register', $html );
	}

	public function test_c4_overview_shows_signing_in_and_registration_as_two_rows(): void {
		$this->the_admin();
		$this->open_by_the_link();

		$html = $this->draw( 'diluxone_users_panel_doors' );
		$rows = $this->rows( $html );

		$this->assertContains( 'All the doors', $rows );
		$this->assertContains( 'Registration', $rows );
		$this->assertMatchesRegularExpression( '#Open: accounts are created by the e-mail link[^<]*</td>\s*<td class="diluxone-users-summary__change">\s*<a href="[^"]*page=diluxone-users-register">Registration › Summary →</a>#u', $html );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*page=diluxone-users-login">Access › Summary →</a>#u', $html );
	}

	/* ── The old address ───────────────────────────────────────────── */

	/** Where the old address of the tab sends the admin, or '' when it stays. */
	private function old_address( array $get ): string {
		$_GET = $get;

		try {
			diluxone_users_register_old_address();
		} catch ( Support\RedirectException $e ) {
			return $e->url;
		}

		return '';
	}

	public function test_c5_the_old_address_lands_on_the_registration_screen(): void {
		$this->the_admin();

		$to = $this->old_address(
			array(
				'page'  => 'diluxone-users-login',
				'tab'   => 'register',
				'other' => 'https://evil.example/',
			)
		);

		$this->assertSame( diluxone_users_admin_url( 'diluxone-users-register', array( 'tab' => 'who' ) ), $to );
		$this->assertStringStartsWith( admin_url( 'admin.php' ), $to, is_multisite() ? 'on the hub, which this is' : 'on this site' );
		$this->assertSame( '', $this->queryArg( $to, 'other' ), 'nothing of the request travels on' );
	}

	public function test_c5_from_network_admin_the_old_address_lands_on_the_hubs_registration_screen(): void {
		$this->network_only( 'test_c5_the_old_address_lands_on_the_registration_screen' );

		$this->in_network_admin();
		$this->the_admin();

		$to = $this->old_address(
			array(
				'page' => 'diluxone-users-login',
				'tab'  => 'register',
			)
		);

		$this->assertSame( get_admin_url( diluxone_users_hub_site_id(), 'admin.php?page=diluxone-users-register&tab=who' ), $to );
	}

	/**
	 * Network Admin has no Access screen, so WordPress stops the old address
	 * before admin_init: up to 7.1 as a page refused (admin_page_access_denied),
	 * since 7.2 as a page that does not exist (wp_admin_page_not_found). The
	 * redirect is asked on both, or 7.2 answers the bookmark with a 404.
	 */
	public function test_c5_the_old_address_is_asked_where_wordpress_stops_a_page_it_does_not_have(): void {
		foreach ( array( 'admin_page_access_denied', 'wp_admin_page_not_found' ) as $hook ) {
			$this->assertSame( 10, has_action( $hook, 'diluxone_users_register_old_address' ), $hook );
		}
	}

	public function test_c5_every_other_address_stays_where_it_is(): void {
		$this->the_admin();

		$this->assertSame( '', $this->old_address( array( 'page' => 'diluxone-users-login', 'tab' => 'ways' ) ) );
		$this->assertSame( '', $this->old_address( array( 'page' => 'diluxone-users-login' ) ) );
		$this->assertSame( '', $this->old_address( array( 'page' => 'diluxone-users-design', 'tab' => 'register' ) ), 'Design › Registration stays on Design' );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertSame( '', $this->old_address( array( 'page' => 'diluxone-users-login', 'tab' => 'register' ) ), 'only a GET' );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->not_allowed();
		$this->assertSame( '', $this->old_address( array( 'page' => 'diluxone-users-login', 'tab' => 'register' ) ), 'not for somebody the screen is not for' );
	}

	public function test_c5_the_plugins_links_point_to_the_new_screen(): void {
		$this->the_admin();

		diluxone_users_update_option( 'diluxone_users_login_register', 0 );
		diluxone_users_update_option( 'diluxone_users_sso_register', 0 );
		diluxone_users_update_option( 'diluxone_users_register_form', 0 );
		update_option( 'users_can_register', 0 );

		if ( is_multisite() ) {
			update_site_option( 'registration', 'none' );
		}

		$html = $this->draw( 'diluxone_users_nobody_registers_notice', 'fields' );

		$this->assertHasElement( $html, 'a', array( 'href' => diluxone_users_admin_url( 'diluxone-users-register', array( 'tab' => 'who' ) ) ), 'Open a door →' );
		$this->assertStringNotContainsString( 'tab=register', $html );
	}
}
