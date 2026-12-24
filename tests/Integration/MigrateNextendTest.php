<?php
/**
 * The move from Nextend Social Login, run by the engine itself
 * (migrate-nextend.php): what a dry run leaves, what a real one writes, what
 * it refuses and why, what a second run does, and the credentials and the
 * two settings it brings. Against a made-up Nextend table and options.
 */

namespace Tests\Integration;

use Tests\Integration\Support\NextendFixture;

class MigrateNextendTest extends IntegrationTestCase {

	/** @var array<string, int> The people of the made-up site, by name. */
	private array $people = array();

	/** @var string Makes each test's identifiers its own. */
	private string $tag = '';

	protected function setUp(): void {
		parent::setUp();
		$this->tag = strtolower( wp_generate_password( 6, false ) );
	}

	protected function tearDown(): void {
		NextendFixture::drop();
		parent::tearDown();
	}

	private function id( string $what ): string {
		return $what . '-' . $this->tag;
	}

	/** Two people on Google, one on LinkedIn too, one on Microsoft. */
	private function a_site_from_nextend(): void {
		$this->people = array(
			'ada'   => $this->make_user(),
			'grace' => $this->make_user(),
		);

		NextendFixture::create();
		NextendFixture::link( $this->people['ada'], 'google', $this->id( 'g-ada' ) );
		NextendFixture::link( $this->people['grace'], 'google', $this->id( 'g-grace' ) );
		NextendFixture::link( $this->people['ada'], 'linkedin', $this->id( 'li-ada' ) );
		NextendFixture::link( $this->people['grace'], 'microsoft', $this->id( 'ms-grace' ) );

		NextendFixture::option(
			'nsl_google',
			array(
				'client_id'     => 'nextend-google-client',
				'client_secret' => 'nextend-google-secret-' . $this->tag,
			)
		);
	}

	/**
	 * Every row of a table, as stored, but the ones a request writes on its
	 * own (caches of transients and of cron): what "unchanged" is said of.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function table( string $table, string $order ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY {$order}", ARRAY_A );
	}

	/** @return array<string, mixed> What a run could change: user meta, options, Nextend's table. */
	private function snapshot(): array {
		global $wpdb;

		$options = array_values(
			array_filter(
				$this->table( $wpdb->options, 'option_name' ),
				static fn( array $row ): bool => 0 !== strpos( (string) $row['option_name'], '_transient' ) && 0 !== strpos( (string) $row['option_name'], '_site_transient' ) && 'cron' !== $row['option_name']
			)
		);

		$snapshot = array(
			'usermeta' => $this->table( $wpdb->usermeta, 'umeta_id' ),
			'options'  => $options,
			'nextend'  => NextendFixture::rows(),
		);

		if ( is_multisite() ) {
			$snapshot['sitemeta'] = array_values(
				array_filter(
					$this->table( $wpdb->sitemeta, 'meta_id' ),
					static fn( array $row ): bool => 0 !== strpos( (string) $row['meta_key'], '_site_transient' )
				)
			);
		}

		return $snapshot;
	}

	/* ── C2: trying it changes nothing, and says what moving would do ── */

	public function test_a_dry_run_says_what_a_real_run_does_and_changes_nothing(): void {
		$this->a_site_from_nextend();
		wp_set_current_user( 1 );

		$before = $this->snapshot();
		$dry    = diluxone_users_nextend_run( true, true, true );

		$this->assertEquals( $before, $this->snapshot(), 'user meta, options and Nextend’s table as they were' );

		$real = diluxone_users_nextend_run( false, true, true );

		$this->assertSame( diluxone_users_nextend_totals( $real ), diluxone_users_nextend_totals( $dry ), 'the same totals' );
		$this->assertSame( diluxone_users_nextend_report( $real ), diluxone_users_nextend_report( $dry ), 'the same report, provider by provider' );
		$this->assertSame( 4, diluxone_users_nextend_totals( $dry )['moved'] );
		$this->assertSame( array_column( $real['brought'], 'status', 'provider' ), array_column( $dry['brought'], 'status', 'provider' ), 'the same credentials' );
	}

	public function test_a_dry_run_counts_what_one_batch_would_refuse_because_of_another(): void {
		// Two rows give the same identifier to two people: a real run writes
		// the first and refuses the second, and a dry run says the same
		// without having written the first.
		$this->a_site_from_nextend();
		$other = $this->make_user();
		NextendFixture::link( $other, 'google', $this->id( 'g-ada' ) );

		$dry  = diluxone_users_nextend_totals( diluxone_users_nextend_run( true, false, false ) );
		$real = diluxone_users_nextend_totals( diluxone_users_nextend_run( false, false, false ) );

		$this->assertSame( $real, $dry );
		$this->assertSame( 1, $dry['taken'] );
	}

	/* ── C3: moving writes each link where it belongs ────────────────── */

	public function test_moving_writes_final_links_and_keeps_microsoft_s_as_legacy_leaving_nextend_alone(): void {
		$this->a_site_from_nextend();
		NextendFixture::option( 'nextend_social_login', serialize( array( 'allow_register' => 1 ) ) );

		$rows    = NextendFixture::rows();
		$options = NextendFixture::options();

		$run = diluxone_users_nextend_run( false, false, false );

		$this->assertSame( $this->id( 'g-ada' ), get_user_meta( $this->people['ada'], 'diluxone_users_sso_google', true ) );
		$this->assertSame( $this->id( 'g-grace' ), get_user_meta( $this->people['grace'], 'diluxone_users_sso_google', true ) );
		$this->assertSame( $this->id( 'li-ada' ), get_user_meta( $this->people['ada'], 'diluxone_users_sso_linkedin', true ) );
		$this->assertSame( $this->id( 'ms-grace' ), get_user_meta( $this->people['grace'], 'diluxone_users_sso_legacy_microsoft', true ) );
		$this->assertSame( '', get_user_meta( $this->people['grace'], 'diluxone_users_sso_microsoft', true ), 'Nextend’s Microsoft id is not a sub: never a link that signs in' );

		$this->assertSame( $this->people['ada'], diluxone_users_sso_owner( 'google', $this->id( 'g-ada' ) ), 'a Google link the sign-in finds' );
		$this->assertSame( 4, diluxone_users_nextend_totals( $run )['moved'] );

		$this->assertSame( $rows, NextendFixture::rows(), 'Nextend’s table unchanged' );
		$this->assertSame( $options, NextendFixture::options(), 'Nextend’s options unchanged' );
	}

	public function test_a_provider_users_plus_does_not_know_is_kept_as_legacy(): void {
		NextendFixture::create();
		$user = $this->make_user();
		NextendFixture::link( $user, 'paypal', $this->id( 'pp' ) );
		NextendFixture::link( $user, 'legacy_x', $this->id( 'odd' ) );

		$run = diluxone_users_nextend_run( false, false, false );

		$this->assertSame( $this->id( 'pp' ), get_user_meta( $user, 'diluxone_users_sso_legacy_paypal', true ) );
		$this->assertSame( '', get_user_meta( $user, 'diluxone_users_sso_paypal', true ) );
		$this->assertSame( 1, diluxone_users_nextend_totals( $run )['invalid'], 'a type that would read as a legacy key is not written' );
	}

	/* ── C7: what is not written, and why ────────────────────────────── */

	public function test_an_own_link_a_taken_identifier_and_a_missing_account_are_not_written_and_are_counted(): void {
		NextendFixture::create();

		$own = $this->make_user();
		update_user_meta( $own, 'diluxone_users_sso_google', $this->id( 'own' ) );
		NextendFixture::link( $own, 'google', $this->id( 'nextend-own' ) );

		$holder = $this->make_user();
		$asker  = $this->make_user();
		update_user_meta( $holder, 'diluxone_users_sso_google', $this->id( 'shared' ) );
		NextendFixture::link( $asker, 'google', $this->id( 'shared' ) );

		// Gone from the network, not only from this site: on a network the
		// account is the network's, and one still there gets its link.
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$gone = $this->make_user();
		if ( is_multisite() ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
			wpmu_delete_user( $gone );
		} else {
			wp_delete_user( $gone );
		}
		clean_user_cache( $gone );
		NextendFixture::link( $gone, 'google', $this->id( 'gone' ) );

		$legacy = $this->make_user();
		update_user_meta( $legacy, 'diluxone_users_sso_legacy_microsoft', $this->id( 'ms-own' ) );
		NextendFixture::link( $legacy, 'microsoft', $this->id( 'ms-nextend' ) );

		$run    = diluxone_users_nextend_run( false, false, false );
		$totals = diluxone_users_nextend_totals( $run );

		$this->assertSame( $this->id( 'own' ), get_user_meta( $own, 'diluxone_users_sso_google', true ), 'its own link kept' );
		$this->assertSame( '', get_user_meta( $asker, 'diluxone_users_sso_google', true ), 'another account’s identifier not written' );
		$this->assertSame( array(), get_user_meta( $gone ), 'nothing written for an account that is gone' );
		$this->assertSame( $this->id( 'ms-own' ), get_user_meta( $legacy, 'diluxone_users_sso_legacy_microsoft', true ) );

		$this->assertSame( 0, $totals['moved'] );
		$this->assertSame( 2, $totals['has_own'] );
		$this->assertSame( 1, $totals['taken'] );
		$this->assertSame( 1, $totals['no_user'] );

		$google = array_values( array_filter( diluxone_users_nextend_report( $run ), static fn( array $row ): bool => 'google' === $row['provider'] ) )[0];
		$this->assertSame( array( 1, 1, 1 ), array( $google['has_own'], $google['taken'], $google['no_user'] ), 'each under its reason, per provider' );

		$html = diluxone_users_nextend_report_html( $run );
		foreach ( array( 'The account already has its own', 'Already linked to another account', 'The account no longer exists' ) as $reason ) {
			$this->assertStringContainsString( $reason, $html );
		}
	}

	/* ── C8: running it again ────────────────────────────────────────── */

	public function test_a_second_run_writes_nothing_and_says_there_was_nothing_new(): void {
		$this->a_site_from_nextend();

		diluxone_users_nextend_run( false, false, false );
		$before = $this->snapshot();

		$again  = diluxone_users_nextend_run( false, false, false );
		$totals = diluxone_users_nextend_totals( $again );

		$this->assertEquals( $before['usermeta'], $this->snapshot()['usermeta'], 'nothing written' );
		$this->assertSame( 0, $totals['moved'] );
		$this->assertSame( 4, $totals['already'] );
		$this->assertStringContainsString( 'There was nothing new to move.', diluxone_users_nextend_report_html( $again ) );
	}

	public function test_a_run_cut_short_after_its_first_batch_and_run_again_moves_each_link_once(): void {
		global $wpdb;

		NextendFixture::create();

		$people = array();
		for ( $n = 0; $n < 3; $n++ ) {
			$people[] = $this->make_user();
		}

		// More rows than one batch: each person has many Nextend rows of
		// providers nobody knows, so each is its own legacy key.
		$rows = 0;
		foreach ( $people as $p => $user ) {
			for ( $n = 0; $n < 90; $n++ ) {
				NextendFixture::link( $user, 'p' . $n, $this->id( 'u' . $p . '-' . $n ) );
				++$rows;
			}
		}

		$this->assertGreaterThan( DILUXONE_USERS_NEXTEND_BATCH, $rows );

		$first = diluxone_users_nextend_batch( diluxone_users_nextend_start( false, false, false ) );
		$this->assertFalse( $first['done'], 'cut short after the first batch' );
		$this->assertSame( DILUXONE_USERS_NEXTEND_BATCH, diluxone_users_nextend_totals( $first )['moved'] );

		$again  = diluxone_users_nextend_run( false, false, false );
		$totals = diluxone_users_nextend_totals( $again );

		$this->assertSame( $rows - DILUXONE_USERS_NEXTEND_BATCH, $totals['moved'] );
		$this->assertSame( DILUXONE_USERS_NEXTEND_BATCH, $totals['already'] );

		foreach ( $people as $p => $user ) {
			for ( $n = 0; $n < 90; $n++ ) {
				$this->assertSame( array( $this->id( 'u' . $p . '-' . $n ) ), get_user_meta( $user, 'diluxone_users_sso_legacy_p' . $n ), 'once' );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( (string) $rows, (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s AND user_id IN (" . implode( ',', array_map( 'intval', $people ) ) . ')', 'diluxone\\_users\\_sso\\_legacy\\_%' ) ), 'every link written once' );
	}

	public function test_a_run_resumed_from_where_it_stopped_ends_the_same(): void {
		NextendFixture::create();
		$user = $this->make_user();
		for ( $n = 0; $n < 250; $n++ ) {
			NextendFixture::link( $user, 'q' . $n, $this->id( 'r' . $n ) );
		}

		$run = diluxone_users_nextend_start( false, false, false );
		$run = diluxone_users_nextend_batch( $run );
		$this->assertSame( DILUXONE_USERS_NEXTEND_BATCH, $run['offset'] );

		$run = diluxone_users_nextend_batch( $run );
		$this->assertTrue( $run['done'] );
		$this->assertSame( 250, diluxone_users_nextend_totals( $run )['moved'] );
	}

	/* ── C9: the credentials ─────────────────────────────────────────── */

	/** The log's rows, as text. */
	private function log_text(): string {
		return (string) wp_json_encode( diluxone_users_log_search( array(), 1, 100 )['rows'] );
	}

	public function test_google_s_credentials_are_brought_off_until_tested_and_the_secret_is_never_shown(): void {
		$this->a_site_from_nextend();
		diluxone_users_update_option( 'diluxone_users_log_levels', array( 'social' ) );
		wp_set_current_user( 1 );
		$secret = 'nextend-google-secret-' . $this->tag;

		$run = diluxone_users_nextend_run( false, true, false );

		$this->assertSame(
			array(
				'active' => false,
				'id'     => 'nextend-google-client',
				'secret' => $secret,
			),
			diluxone_users_sso_credentials( 'google' )
		);
		$this->assertSame( 'not-tested', diluxone_users_sso_state( 'google' ), 'off until its live test passes' );
		$this->assertFalse( diluxone_users_sso_ready( 'google' ) );

		$this->assertSame( 'brought', array_column( $run['brought'], 'status', 'provider' )['google'] );

		$this->assertStringNotContainsString( $secret, (string) wp_json_encode( $run ), 'not in the run, which the screen keeps between batches' );
		$this->assertStringNotContainsString( $secret, (string) wp_json_encode( diluxone_users_nextend_report( $run ) ), 'not in the report' );

		$page = diluxone_users_nextend_report_html( $run );
		$this->assertStringNotContainsString( $secret, $page, 'not on the page' );
		$this->assertStringContainsString( esc_attr( diluxone_users_sso_redirect_uri( 'google' ) ), $page, 'the callback address to add at Google' );
		$this->assertStringContainsString( esc_url( 'https://console.cloud.google.com/apis/credentials' ), $page, 'and the way to its console' );
		$this->assertStringContainsString( 'plugins.php', $page, 'and the way to deactivate Nextend' );

		$log = $this->log_text();
		$this->assertStringContainsString( 'nextend_moved', $log, 'one line in the log' );
		$this->assertStringNotContainsString( $secret, $log, 'not in the log' );
	}

	public function test_a_client_id_users_plus_already_has_is_not_changed(): void {
		$this->a_site_from_nextend();
		diluxone_users_sso_save_credentials(
			'google',
			array(
				'id'     => 'own-client',
				'secret' => 'own-secret',
			)
		);
		diluxone_users_sso_set_tested( 'google', true );

		$run = diluxone_users_nextend_run( false, true, false );

		$this->assertSame( 'own-client', diluxone_users_sso_credentials( 'google' )['id'] );
		$this->assertSame( 'own-secret', diluxone_users_sso_credentials( 'google' )['secret'] );
		$this->assertTrue( diluxone_users_sso_tested( 'google' ), 'and its test kept' );
		$this->assertSame( 'has_own', array_column( $run['brought'], 'status', 'provider' )['google'] );
	}

	public function test_a_provider_users_plus_does_not_have_is_not_brought_and_facebook_s_names_are_read(): void {
		$this->a_site_from_nextend();
		NextendFixture::option(
			'nsl_facebook',
			array(
				'appid'  => 'fb-app',
				'secret' => 'fb-secret',
			)
		);

		$run = diluxone_users_nextend_run( false, true, false );

		$this->assertSame( 'not_in_users', array_column( $run['brought'], 'status', 'provider' )['facebook'] );
		$this->assertSame( '', diluxone_users_sso_credentials( 'facebook' )['id'] );

		// The day an add-on adds it, it is brought.
		$this->hook(
			'diluxone_users_sso_providers',
			static function ( array $providers ): array {
				$providers['facebook'] = array( 'name' => 'Facebook' );

				return $providers;
			}
		);

		diluxone_users_nextend_run( false, true, false );

		$this->assertSame( 'fb-app', diluxone_users_sso_credentials( 'facebook' )['id'] );
		$this->assertSame( 'fb-secret', diluxone_users_sso_credentials( 'facebook' )['secret'] );
	}

	public function test_a_microsoft_app_of_one_tenant_is_brought_and_listed_as_left_to_do(): void {
		$this->a_site_from_nextend();
		NextendFixture::option(
			'nsl_microsoft',
			serialize(
				array(
					'client_id'     => 'ms-client',
					'client_secret' => 'ms-secret',
					'tenant'        => 'contoso.example',
				)
			)
		);

		$run = diluxone_users_nextend_run( false, true, false );

		$this->assertSame( 'ms-client', diluxone_users_sso_credentials( 'microsoft' )['id'], 'read through a second serialization' );
		$this->assertTrue( array_column( $run['brought'], 'tenant', 'provider' )['microsoft'] );
		$this->assertStringContainsString( 'organisation', diluxone_users_nextend_report_html( $run ) );
	}

	public function test_without_the_tick_no_credentials_are_brought(): void {
		$this->a_site_from_nextend();

		$run = diluxone_users_nextend_run( false, false, false );

		$this->assertSame( '', diluxone_users_sso_credentials( 'google' )['id'] );
		$this->assertSame( array(), $run['brought'] );
	}

	/* ── C10: the two settings ───────────────────────────────────────── */

	public function test_nextend_s_linking_by_email_and_registration_off_turn_both_off_and_nothing_else_changes(): void {
		$this->a_site_from_nextend();
		NextendFixture::option(
			'nsl_google',
			array(
				'client_id'     => 'nextend-google-client',
				'client_secret' => 'nextend-google-secret',
				'auto_link'     => 'disabled',
			)
		);
		NextendFixture::option( 'nextend_social_login', array( 'allow_register' => 0 ) );

		diluxone_users_update_option( 'diluxone_users_sso_link_by_email', 1 );
		diluxone_users_update_option( 'diluxone_users_sso_register', 1 );

		$others = array();
		foreach ( array_keys( diluxone_users_option_defaults() ) as $key ) {
			$others[ $key ] = diluxone_users_option( (string) $key );
		}

		$run = diluxone_users_nextend_run( false, false, true );

		$this->assertSame( 0, (int) diluxone_users_option( 'diluxone_users_sso_link_by_email' ), 'Link accounts by email: off' );
		$this->assertSame( 0, (int) diluxone_users_option( 'diluxone_users_sso_register' ), 'Create accounts: off' );

		$this->assertSame(
			array(
				'diluxone_users_sso_link_by_email' => array(
					'before' => 1,
					'after'  => 0,
				),
				'diluxone_users_sso_register'      => array(
					'before' => 1,
					'after'  => 0,
				),
			),
			$run['changed']
		);

		$page = diluxone_users_nextend_report_html( $run );
		$this->assertStringContainsString( 'data-setting="diluxone_users_sso_link_by_email"', $page, 'before and after on the page' );
		$this->assertStringContainsString( 'data-setting="diluxone_users_sso_register"', $page );

		unset( $others['diluxone_users_sso_link_by_email'], $others['diluxone_users_sso_register'] );
		foreach ( $others as $key => $value ) {
			$this->assertSame( $value, diluxone_users_option( (string) $key ), $key . ' kept its value' );
		}

		$this->assertSame( 'not-configured', diluxone_users_sso_state( 'google' ), 'and without its tick, no credentials' );
	}

	public function test_a_dry_run_of_the_settings_says_them_and_writes_neither(): void {
		$this->a_site_from_nextend();
		NextendFixture::option( 'nextend_social_login', array( 'allow_register' => 1 ) );
		diluxone_users_update_option( 'diluxone_users_sso_register', 0 );

		$run = diluxone_users_nextend_run( true, false, true );

		$this->assertSame( 1, $run['changed']['diluxone_users_sso_register']['after'] );
		$this->assertSame( 0, (int) diluxone_users_option( 'diluxone_users_sso_register' ) );
	}
}
