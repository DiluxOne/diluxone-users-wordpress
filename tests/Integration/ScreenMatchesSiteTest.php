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
 * site and on a network (its hub's screens and Network Admin's). The four
 * summaries — Access, Registration, Security and the account area — are read
 * for every setting they report on, unsaved and then saved at each value, and
 * each row has to say what the front end does with it.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSettingsSupport;
use Tests\Integration\Support\MockProvider;

class ScreenMatchesSiteTest extends IntegrationTestCase {

	use CoverSettingsSupport;

	protected bool $fresh = true;

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/admin.php';

		do_action( 'diluxone_users_register_panels' );
	}

	protected function tearDown(): void {
		MockProvider::remove();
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

	/* ── C3: every summary row is what the front end does ──────────── */

	/** One row of a list of summary rows, by its label. */
	private function row( array $rows, string $label ): array {
		foreach ( $rows as $row ) {
			if ( $label === $row['label'] ) {
				return $row;
			}
		}

		$this->fail( 'No row "' . $label . '" in ' . implode( ', ', array_column( $rows, 'label' ) ) );
	}

	/**
	 * Every row of the four summaries, as their builders hand them over.
	 *
	 * @return array<string, array<int, array<string, string>>>
	 */
	private function summaries(): array {
		$this->where_the_network_is_set();

		return array(
			'access'       => diluxone_users_doors(),
			'registration' => diluxone_users_register_summary_rows(),
			'security'     => diluxone_users_security_rows(),
		);
	}

	/** The account area's summary, as drawn. */
	private function account_summary(): string {
		return $this->draw( 'diluxone_users_screen_account_summary' );
	}

	/** No row of any of the four says Not configured. */
	private function assert_nothing_unset( string $when ): void {
		foreach ( $this->summaries() as $which => $rows ) {
			$this->assertNotContains( 'unset', array_column( $rows, 'state' ), $which . ', ' . $when );
		}

		$this->assertStringNotContainsString( 'diluxone-users-state--unset', $this->account_summary(), 'account area, ' . $when );
	}

	/** What the front end does, against what each row of the summaries says. */
	private function assert_rows_match_the_front_end( string $when ): void {
		$summaries = $this->summaries();
		$access    = $summaries['access'];
		$register  = $summaries['registration'];
		$security  = $summaries['security'];

		// Access › Summary: the ways the sign-in form offers.
		$this->assertSame( diluxone_users_login_has_link() ? 'active' : 'off', $this->row( $access, 'The e-mail link' )['state'], 'access link, ' . $when );
		$this->assertSame( diluxone_users_login_has_password() ? 'active' : 'off', $this->row( $access, 'Username and password' )['state'], 'access password, ' . $when );
		$social = array() !== diluxone_users_sso_for_login() ? 'active' : ( diluxone_users_option( 'diluxone_users_sso_login' ) ? 'pending' : 'off' );
		$this->assertSame( $social, $this->row( $access, 'A social account' )['state'], 'access social, ' . $when );
		$two_step = 'off' !== diluxone_users_option( 'diluxone_users_2fa_mode' ) ? 'active' : 'off';
		$this->assertSame( $two_step, $this->row( $access, 'After the door' )['state'], 'access second step, ' . $when );

		// Registration › Summary: the doors that create an account.
		$link = (bool) diluxone_users_option( 'diluxone_users_login_register' );
		$this->assertSame( ! $link ? 'off' : ( diluxone_users_login_has_link() ? 'active' : 'pending' ), $this->row( $register, 'The e-mail link' )['state'], 'registration link, ' . $when );
		$sso = (bool) diluxone_users_option( 'diluxone_users_sso_register' );
		$this->assertSame( ! $sso ? 'off' : ( array() !== diluxone_users_sso_for_login() ? 'active' : 'pending' ), $this->row( $register, 'A social account' )['state'], 'registration social, ' . $when );

		// Security: the second step and the sessions.
		// On, it is Active, or Pending while it reaches nobody: never Off.
		$this->assertSame( 'off' === diluxone_users_option( 'diluxone_users_2fa_mode' ), 'off' === $this->row( $security, 'Two-step verification' )['state'], 'security second step, ' . $when );
		$lasts = (int) diluxone_users_option( 'diluxone_users_session_long_days' ) > 0 || (int) diluxone_users_option( 'diluxone_users_session_short_days' ) > 0;
		$this->assertSame( $lasts ? 'active' : 'off', $this->row( $security, 'How long a session lasts' )['state'], 'security session length, ' . $when );
		$this->assertSame( diluxone_users_option( 'diluxone_users_sessions_show' ) ? 'active' : 'off', $this->row( $security, 'Their own sessions' )['state'], 'security own sessions, ' . $when );

		// The account area: whether the dashboard profile is reachable.
		$html = $this->account_summary();
		$this->assertStringContainsString( 'allow' === diluxone_users_option( 'diluxone_users_wp_profile' ) ? 'Reachable' : 'Kept out', $html, 'account profile, ' . $when );
	}

	public function test_with_nothing_stored_every_summary_row_says_what_the_site_does(): void {
		$this->the_admin();

		$this->assert_nothing_unset( 'nothing saved' );
		$this->assert_rows_match_the_front_end( 'nothing saved' );

		// And what that is: WordPress's own behaviour.
		$access = $this->summaries()['access'];
		$this->assertSame( 'active', $this->row( $access, 'Username and password' )['state'] );
		$this->assertSame( 'off', $this->row( $access, 'The e-mail link' )['state'] );
		$this->assertSame( 'off', $this->row( $access, 'A social account' )['state'] );
		$this->assertSame( 'off', $this->row( $access, 'After the door' )['state'] );
		$this->assertStringContainsString( 'Reachable', $this->account_summary() );
	}

	public function test_a_working_provider_never_saved_on_ways_in_is_off_in_every_summary(): void {
		$this->the_admin();
		MockProvider::install();

		$this->assertSame( array(), diluxone_users_sso_for_login(), 'the form offers no button' );
		$this->assert_nothing_unset( 'a provider working, Ways in never saved' );
		$this->assert_rows_match_the_front_end( 'a provider working, Ways in never saved' );
		$this->assertSame( 'off', $this->row( $this->summaries()['access'], 'A social account' )['state'] );
	}

	/**
	 * Every setting the summaries read, and the values it can be saved at.
	 *
	 * @return array<string, array{0: string, 1: array<int, mixed>}>
	 */
	public function settings(): array {
		return array(
			'login method'    => array( 'diluxone_users_login_method', array( 'link', 'password', 'both' ) ),
			'social buttons'  => array( 'diluxone_users_sso_login', array( 0, 1 ) ),
			'second step'     => array( 'diluxone_users_2fa_mode', array( 'off', 'optional', 'required' ) ),
			'link registers'  => array( 'diluxone_users_login_register', array( 0, 1 ) ),
			'social registers' => array( 'diluxone_users_sso_register', array( 0, 1 ) ),
			'profile'         => array( 'diluxone_users_wp_profile', array( 'allow', 'redirect', 'block' ) ),
			'session length'  => array( 'diluxone_users_session_long_days', array( 0, 21 ) ),
			'own sessions'    => array( 'diluxone_users_sessions_show', array( 0, 1 ) ),
		);
	}

	/**
	 * @dataProvider settings
	 *
	 * @param array<int, mixed> $values
	 */
	public function test_each_setting_unsaved_and_saved_at_each_value_reads_as_the_front_end_does( string $setting, array $values ): void {
		$this->the_admin();

		foreach ( array( false, true ) as $working ) {
			$working ? MockProvider::install() : MockProvider::remove();
			$with = $working ? ', a provider working' : '';

			diluxone_users_delete_option( $setting );
			$this->assert_nothing_unset( $setting . ' unsaved' . $with );
			$this->assert_rows_match_the_front_end( $setting . ' unsaved' . $with );

			foreach ( $values as $value ) {
				diluxone_users_update_option( $setting, $value );

				$this->assert_nothing_unset( $setting . ' = ' . wp_json_encode( $value ) . $with );
				$this->assert_rows_match_the_front_end( $setting . ' = ' . wp_json_encode( $value ) . $with );
			}
		}
	}
}
