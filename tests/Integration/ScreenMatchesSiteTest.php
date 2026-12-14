<?php
/**
 * Every screen shows what the site does.
 *
 * A control is drawn with the value the front end uses: a box is ticked when
 * the site does the thing, a radio group always has the choice in effect
 * selected, saved or not. A summary row reads Active, Off or Pending from the
 * same value, never "Not configured": nobody having saved a setting is not a
 * fourth way for the site to behave.
 *
 * The screens and tabs walked are the ones `tests/e2e/support/screens.ts`
 * lists, the list the end-to-end suites walk, so a tab added there is checked
 * here the same day. On both topologies.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;

class ScreenMatchesSiteTest extends IntegrationTestCase {

	use CoverSettingsSupport;

	protected bool $fresh = true;

	protected function setUp(): void {
		parent::setUp();

		// What the dashboard has loaded by the time a screen is drawn.
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		do_action( 'diluxone_users_register_panels' );
	}

	protected function tearDown(): void {
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/**
	 * One list of screens.ts: screen slug => its tabs.
	 *
	 * @return array<string, array<int, string>>
	 */
	private static function screens_ts( string $name ): array {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/e2e/support/screens.ts' );

		if ( ! preg_match( '/export const ' . preg_quote( $name, '/' ) . '[^=]*=\s*\{(.*?)\n\};/s', $source, $block ) ) {
			self::fail( $name . ' is not in screens.ts' );
		}

		preg_match_all( "/'([a-z-]+)':\s*\[([^\]]*)\]/", $block[1], $rows, PREG_SET_ORDER );

		$screens = array();

		foreach ( $rows as $row ) {
			preg_match_all( "/'([a-z0-9-]+)'/", $row[2], $tabs );
			$screens[ $row[1] ] = $tabs[1];
		}

		return $screens;
	}

	/**
	 * What every screen and tab of the list prints, one entry each.
	 *
	 * @param array<string, array<int, string>> $screens
	 * @return array<string, string> "screen › tab" => its HTML.
	 */
	private function draw_screens( array $screens, string $context = '' ): array {
		$callbacks = diluxone_users_screen_callbacks();

		if ( 'network' === $context ) {
			$callbacks[ DILUXONE_USERS_MENU ] = 'diluxone_users_screen_network_home';
		}

		$drawn = array();

		foreach ( $screens as $slug => $tabs ) {
			if ( ! diluxone_users_screen_here( $slug, $context ) ) {
				continue;
			}

			$_GET['page'] = $slug;

			foreach ( $tabs as $tab ) {
				$_GET['tab'] = $tab;

				$drawn[ $slug . ' › ' . $tab ] = $this->draw( $callbacks[ $slug ] );

				diluxone_users_ui_save_queue();
			}
		}

		$this->assertNotSame( array(), $drawn, 'the screens were drawn' );

		return $drawn;
	}

	/**
	 * The inputs of a page that set something: radio buttons and checkboxes
	 * that are not disabled previews of Users+ Pro.
	 *
	 * @return array<int, \DOMElement>
	 */
	private static function inputs( string $html, string $type ): array {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();

		$xpath = new \DOMXPath( $doc );
		$found = array();

		foreach ( $xpath->query( '//input[@type="' . $type . '"][@name]' ) as $input ) {
			if ( ! $input instanceof \DOMElement ) {
				continue;
			}

			// A Pro preview is the control it would be, disabled and named
			// nothing the free plugin stores: it shows no value of this site.
			if ( null !== $xpath->query( 'ancestor::*[contains(concat(" ", normalize-space(@class), " "), " du-pro ")]', $input )->item( 0 ) ) {
				continue;
			}

			$found[] = $input;
		}

		return $found;
	}

	/**
	 * Every radio group has one choice selected, and every box the plugin
	 * stores is ticked exactly when the value the front end reads is on.
	 *
	 * @param array<string, string> $drawn
	 */
	private function assert_controls_show_the_site( array $drawn ): void {
		$defaults = diluxone_users_option_defaults();
		$wrong    = array();

		foreach ( $drawn as $where => $html ) {
			$groups = array();

			foreach ( self::inputs( $html, 'radio' ) as $radio ) {
				$name = $radio->getAttribute( 'name' );

				$groups[ $name ] = ( $groups[ $name ] ?? 0 ) + ( $radio->hasAttribute( 'checked' ) ? 1 : 0 );
			}

			foreach ( $groups as $name => $checked ) {
				if ( 1 !== $checked ) {
					$wrong[] = $where . ': the radio group ' . $name . ' has ' . $checked . ' choices selected';
				}
			}

			foreach ( self::inputs( $html, 'checkbox' ) as $box ) {
				$name = $box->getAttribute( 'name' );

				// The two ways the sign-in form takes are one setting.
				if ( 'diluxone_users_login_method[]' === $name ) {
					$on = 'link' === $box->getAttribute( 'value' ) ? diluxone_users_login_has_link() : diluxone_users_login_has_password();
				} elseif ( 'diluxone_users_login_logo_show' === $name ) {
					// The front end shows a logo only once there is one.
					$on = (int) diluxone_users_option( 'diluxone_users_login_logo' ) > 0 && (bool) diluxone_users_option( $name );
				} elseif ( array_key_exists( $name, $defaults ) && ! is_array( $defaults[ $name ] ) ) {
					$on = (bool) diluxone_users_option( $name );
				} else {
					continue;
				}

				if ( $on !== $box->hasAttribute( 'checked' ) ) {
					$wrong[] = $where . ': the box ' . $name . ' is ' . ( $box->hasAttribute( 'checked' ) ? 'ticked' : 'unticked' ) . ' and the front end reads it ' . ( $on ? 'on' : 'off' );
				}
			}
		}

		$this->assertSame( array(), array_values( array_unique( $wrong ) ), 'every control shows the value the site uses' );
	}

	/* ── C2: every control, with nothing saved ─────────────────────── */

	public function test_with_nothing_saved_every_screen_shows_the_value_the_site_uses(): void {
		$this->the_admin();

		if ( is_multisite() ) {
			$screens = array_intersect_key( self::screens_ts( 'SCREENS' ), array_flip( self::screens_ts_hub() ) );
		} else {
			$screens = self::screens_ts( 'SCREENS' );
		}

		$this->assert_controls_show_the_site( $this->draw_screens( $screens ) );
	}

	public function test_with_nothing_saved_every_network_screen_shows_the_value_the_site_uses(): void {
		$this->network_only( 'test_with_nothing_saved_every_screen_shows_the_value_the_site_uses' );
		$this->the_admin();
		$this->in_network_admin();

		$this->assert_controls_show_the_site( $this->draw_screens( self::screens_ts( 'NETWORK_SCREENS' ), 'network' ) );
	}

	/**
	 * The screens the hub keeps in its own menu, from screens.ts.
	 *
	 * @return array<int, string>
	 */
	private static function screens_ts_hub(): array {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/e2e/support/screens.ts' );

		preg_match( '/hub:\s*\[(.*?)\]/s', $source, $hub );
		preg_match_all( "/'([a-z-]+)'/", $hub[1] ?? '', $slugs );

		return $slugs[1];
	}
}
