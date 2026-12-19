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
}
