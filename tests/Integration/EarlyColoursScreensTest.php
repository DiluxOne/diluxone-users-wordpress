<?php
/**
 * Every screen the plugin draws has its stylesheet and the early colour
 * script in the head (#266).
 *
 * The audit: one list of the screens, each requested as the main query, and
 * `wp_enqueue_scripts` run as WordPress runs it. A screen whose stylesheet is
 * only queued while its content is drawn gets the colours from the footer,
 * after the first paint: the white frame #266 saw on a chosen page with
 * nothing typed in it.
 *
 * @package DiluxOneUsers
 */

namespace Tests\Integration;

class EarlyColoursScreensTest extends IntegrationTestCase {

	/** Every shortcode the plugin draws in a page's content. */
	private const SHORTCODES = array( 'diluxone_users_account', 'diluxone_users_account_nav', 'diluxone_users_login', 'diluxone_users_register', 'diluxone_users_fields', 'diluxone_users_accounts', 'diluxone_users_sessions', 'diluxone_users_handle', 'diluxone_users_avatar', 'diluxone_users_notifications', 'diluxone_users_join' );

	/** @var array<int, string> Shortcodes this test registered, taken off after it. */
	private array $added = array();

	protected function setUp(): void {
		parent::setUp();

		diluxone_users_update_option( 'diluxone_users_styles', 1 );
		diluxone_users_update_option( 'diluxone_users_colors_theme', 1 );

		// A theme whose palette answers no part: every part is measured, so
		// the early script has colours kept from an earlier page to apply.
		$this->hook( 'diluxone_users_theme_palette', '__return_empty_array' );

		foreach ( self::SHORTCODES as $tag ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, '__return_empty_string' );
				$this->added[] = $tag;
			}
		}

		$this->as_front_end();
	}

	protected function tearDown(): void {
		foreach ( $this->added as $tag ) {
			remove_shortcode( $tag );
		}

		$this->added = array();

		unset( $GLOBALS['post'] );
		$GLOBALS['wp_query']     = new \WP_Query();
		$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
		$GLOBALS['wp_styles']    = null;
		$GLOBALS['wp_scripts']   = null;

		parent::tearDown();
	}

	/** A published page, with what is typed in it. */
	private function page( string $content = '' ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Screen',
				'post_content' => $content,
			)
		);
	}

	/**
	 * The page requested as the main query, the head queued as WordPress
	 * queues it, and what came out of it.
	 *
	 * @param int                  $id   The page, or 0 for a request with no page.
	 * @param array<string, mixed> $vars Query vars of the request.
	 * @return array{sheet: bool, early: bool}
	 */
	private function head( int $id, array $vars = array() ): array {
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;

		$GLOBALS['wp_query']     = new \WP_Query( $id > 0 ? array( 'page_id' => $id ) : array() );
		$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];

		foreach ( $vars as $var => $value ) {
			set_query_var( $var, $value );
		}

		if ( $id > 0 ) {
			$GLOBALS['post'] = get_post( $id );
		} else {
			unset( $GLOBALS['post'] );
		}

		do_action( 'wp_enqueue_scripts' );

		return array(
			'sheet' => wp_style_is( 'diluxone-users', 'enqueued' ),
			'early' => wp_script_is( 'diluxone-users-theme-colors-early', 'enqueued' ),
		);
	}

	/**
	 * Every screen the plugin draws, by name: what makes the request one of
	 * them is set up by its closure, which answers the page and query vars.
	 *
	 * A new screen goes here, or the colours it shows start white.
	 *
	 * @return array<string, callable(): array{0: int, 1: array<string, mixed>}>
	 */
	private function screens(): array {
		$screens = array();

		foreach ( self::SHORTCODES as $tag ) {
			$screens[ "a page with [$tag]" ] = fn(): array => array( $this->page( '<!-- wp:shortcode -->[' . $tag . ']<!-- /wp:shortcode -->' ), array() );
		}

		foreach ( array_keys( diluxone_users_page_roles() ) as $option ) {
			$screens[ "the page chosen as $option, with nothing typed in it" ] = function () use ( $option ): array {
				$id = $this->page();
				diluxone_users_update_option( $option, $id );

				return array( $id, array() );
			};
		}

		foreach ( array( 'login', 'register' ) as $view ) {
			$screens[ "the page of its own, $view" ] = static function () use ( $view ): array {
				diluxone_users_update_option( 'diluxone_users_login_template', 'own' );

				return array( 0, array( DILUXONE_USERS_DOOR_VAR => $view ) );
			};
		}

		$screens['a page a template draws on (diluxone_users_needs_styles)'] = function (): array {
			$this->hook( 'diluxone_users_needs_styles', '__return_true' );

			return array( $this->page( 'Drawn by the template.' ), array() );
		};

		if ( is_multisite() ) {
			$screens['the "Join this site" box at the top of the page'] = function (): array {
				wp_set_current_user( self::factory()->user->create() );
				$_GET['diluxone-users'] = 'join';

				return array( $this->page( 'Any page.' ), array() );
			};
		}

		return $screens;
	}

	public function test_c1_every_screen_the_plugin_draws_has_the_sheet_and_the_early_script_in_the_head(): void {
		$missing = array();

		foreach ( $this->screens() as $name => $screen ) {
			[ $id, $vars ] = $screen();

			$head = $this->head( $id, $vars );

			if ( ! $head['sheet'] || ! $head['early'] ) {
				$missing[] = $name . ( $head['sheet'] ? '' : ' (no stylesheet)' ) . ( $head['early'] ? '' : ' (no early script)' );
			}

			// The next screen starts from a site where this one is not set up.
			foreach ( array_keys( diluxone_users_page_roles() ) as $option ) {
				diluxone_users_delete_option( $option );
			}
			diluxone_users_delete_option( 'diluxone_users_login_template' );
			remove_filter( 'diluxone_users_needs_styles', '__return_true' );
			wp_set_current_user( 0 );
			$_GET = array();
		}

		$this->assertSame( array(), $missing, 'every screen the plugin draws carries its colours from the first paint' );
	}

	public function test_c3_a_page_that_is_not_chosen_and_has_no_shortcode_gets_neither(): void {
		// A page is chosen, and it is another one.
		diluxone_users_update_option( 'diluxone_users_login_page', $this->page() );

		$this->assertSame( array( 'sheet' => false, 'early' => false ), $this->head( $this->page( 'Nothing of the plugin here.' ) ) );
	}
}
