<?php
/**
 * Every screen shows what the site does.
 *
 * A control is the current value of its setting, saved or not: a radio group
 * always has the effective choice selected, and a box is ticked exactly when
 * the front end does the thing. Nothing tells "nobody saved this" apart from
 * "this is what the site does", because a setting nobody saved is its
 * default, and the defaults are WordPress's behaviour.
 *
 * The screens and tabs are the ones `tests/e2e/support/screens.ts` lists, the
 * list the end-to-end suites walk, drawn with nothing stored, on a single
 * site and on a network (its hub's screens and Network Admin's).
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;

class ScreenMatchesSiteTest extends IntegrationTestCase {

	use CoverSettingsSupport;

	protected bool $fresh = true;

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/admin.php';

		do_action( 'diluxone_users_register_panels' );
	}

	protected function tearDown(): void {
		$this->cover_settings_reset();

		parent::tearDown();
	}

	/**
	 * One list of screens.ts, as slug => tabs.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function screens_ts( string $name ): array {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/e2e/support/screens.ts' );

		$this->assertSame( 1, preg_match( '/export const ' . $name . '[^=]*=\s*\{(.*?)\n\};/s', $source, $block ), $name . ' is in screens.ts' );

		preg_match_all( "/'([a-z-]+)':\s*\[([^\]]*)\]/", $block[1], $rows, PREG_SET_ORDER );

		$screens = array();

		foreach ( $rows as $row ) {
			preg_match_all( "/'([a-z-]+)'/", $row[2], $tabs );
			$screens[ $row[1] ] = $tabs[1];
		}

		$this->assertNotEmpty( $screens );

		return $screens;
	}

	/**
	 * Every tab of every screen in one list, drawn.
	 *
	 * @param array<string, array<int, string>> $screens
	 * @return array<string, string> "slug › tab" => its HTML.
	 */
	private function draw_screens( array $screens, string $context = '' ): array {
		$callbacks = diluxone_users_screen_callbacks();

		if ( 'network' === $context ) {
			$callbacks[ DILUXONE_USERS_MENU ] = 'diluxone_users_screen_network_home';
		}

		$drawn = array();

		foreach ( $screens as $slug => $tabs ) {
			if ( ! isset( $callbacks[ $slug ] ) || ! diluxone_users_screen_here( $slug, $context ) ) {
				continue;
			}

			$here = array_keys( diluxone_users_panels( $slug ) );

			foreach ( $tabs as $tab ) {
				// A tab of the list that this screen does not draw here (a
				// site's tab on a network's hub) is somebody else's.
				if ( array() !== $here && ! in_array( $tab, $here, true ) ) {
					continue;
				}

				$_GET['page'] = $slug;
				$_GET['tab']  = $tab;

				$drawn[ ( '' === $context ? '' : 'network › ' ) . $slug . ' › ' . $tab ] = $this->draw( $callbacks[ $slug ] );

				diluxone_users_ui_save_queue();
			}
		}

		return $drawn;
	}

	/**
	 * Every tab this administrator has, drawn with nothing stored.
	 *
	 * @return array<string, string>
	 */
	private function every_tab(): array {
		$this->the_admin();

		$drawn = $this->draw_screens( $this->screens_ts( 'SCREENS' ) );

		if ( is_multisite() ) {
			$this->in_network_admin();
			$drawn += $this->draw_screens( $this->screens_ts( 'NETWORK_SCREENS' ), 'network' );
		}

		$this->assertGreaterThan( 20, count( $drawn ), 'every screen and tab was drawn' );

		return $drawn;
	}

	/**
	 * The inputs of one type on a page, by name: each one's value, whether it
	 * is checked, and whether it is locked for a reason of its own (disabled
	 * and not by a wait: a logo box with no logo to show).
	 *
	 * @return array<string, array<int, array{value: string, checked: bool, locked: bool}>>
	 */
	private function inputs( string $html, string $type ): array {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
		libxml_clear_errors();

		$by_name = array();

		foreach ( $doc->getElementsByTagName( 'input' ) as $input ) {
			if ( ! $input instanceof \DOMElement || $type !== strtolower( $input->getAttribute( 'type' ) ) || '' === $input->getAttribute( 'name' ) ) {
				continue;
			}

			// A Pro preview is advertising, never a setting of this plugin.
			for ( $up = $input; $up instanceof \DOMElement; $up = $up->parentNode ) {
				if ( false !== strpos( ' ' . $up->getAttribute( 'class' ) . ' ', 'diluxone-users-pro' ) ) {
					continue 2;
				}
			}

			$by_name[ $input->getAttribute( 'name' ) ][] = array(
				'value'   => $input->getAttribute( 'value' ),
				'checked' => $input->hasAttribute( 'checked' ),
				'locked'  => $input->hasAttribute( 'disabled' ) && ! $input->hasAttribute( 'data-diluxone-users-waited' ),
			);
		}

		return $by_name;
	}

	/**
	 * Whether the front end does what one box says.
	 *
	 * @param mixed $value The setting's effective value.
	 */
	private function front_does( string $setting, $value, string $box ): bool {
		// One setting, two boxes: the form reads it through these two.
		if ( 'diluxone_users_login_method' === $setting ) {
			return 'link' === $box ? diluxone_users_login_has_link() : diluxone_users_login_has_password();
		}

		return is_array( $value ) ? in_array( $box, array_map( 'strval', $value ), true ) : (bool) $value;
	}

	/** The plugin's setting a control's name posts, or '' for none. */
	private function setting_of( string $name ): string {
		$name = preg_replace( '/\[\]$/', '', $name );

		return array_key_exists( (string) $name, diluxone_users_option_defaults() ) ? (string) $name : '';
	}

	/* ── C2: nothing stored, every control shows its value ─────────── */

	public function test_with_nothing_stored_every_radio_group_has_its_effective_choice_selected(): void {
		$wrong = array();

		foreach ( $this->every_tab() as $where => $html ) {
			foreach ( $this->inputs( $html, 'radio' ) as $name => $choices ) {
				$checked = array_values( array_filter( $choices, static fn( array $c ): bool => $c['checked'] ) );

				if ( 1 !== count( $checked ) ) {
					$wrong[] = $where . ': ' . $name . ' has ' . count( $checked ) . ' chosen';
					continue;
				}

				$setting = $this->setting_of( $name );

				// Empty is "the plugin's own", drawn as the value it stands for.
				if ( '' !== $setting && '' !== (string) diluxone_users_option( $setting ) && (string) diluxone_users_option( $setting ) !== $checked[0]['value'] ) {
					$wrong[] = $where . ': ' . $name . ' shows ' . $checked[0]['value'] . ', the site does ' . wp_json_encode( diluxone_users_option( $setting ) );
				}
			}
		}

		$this->assertSame( array(), array_values( array_unique( $wrong ) ) );
	}

	public function test_with_nothing_stored_every_box_shows_the_value_the_front_end_uses(): void {
		$wrong = array();

		foreach ( $this->every_tab() as $where => $html ) {
			foreach ( $this->inputs( $html, 'checkbox' ) as $name => $boxes ) {
				$setting = $this->setting_of( $name );

				if ( '' === $setting ) {
					continue;
				}

				$value = diluxone_users_option( $setting );

				foreach ( $boxes as $box ) {
					if ( $box['locked'] ) {
						continue;
					}

					$on = $this->front_does( $setting, $value, $box['value'] );

					if ( $on !== $box['checked'] ) {
						$wrong[] = $where . ': ' . $name . ( '[]' === substr( $name, -2 ) ? '=' . $box['value'] : '' ) . ' is ' . ( $box['checked'] ? 'ticked' : 'unticked' ) . ', the site has it ' . ( $on ? 'on' : 'off' );
					}
				}
			}
		}

		$this->assertSame( array(), array_values( array_unique( $wrong ) ) );
	}
}
