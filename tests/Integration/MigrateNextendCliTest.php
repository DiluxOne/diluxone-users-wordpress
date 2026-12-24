<?php
/**
 * C12 of #269: `wp diluxone-users migrate nextend`, run against the stand-in
 * for WP-CLI. With `--dry-run` it prints the report and writes nothing;
 * without it, it moves, and prints the same totals.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverSignInStop;
use Tests\Integration\Support\NextendFixture;

class MigrateNextendCliTest extends IntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		require_once __DIR__ . '/Support/CoverSignInCli.php';
		require_once __DIR__ . '/Support/MigrateNextendCli.php';

		\WP_CLI::$lines = array();
	}

	protected function tearDown(): void {
		NextendFixture::drop();
		parent::tearDown();
	}

	/**
	 * Runs the command; what it printed, and the error it ended in.
	 *
	 * @param array<string, bool> $options
	 * @return array{lines: array<int, array{0: string, 1: string}>, error: string}
	 */
	private function migrate( array $options ): array {
		\WP_CLI::$lines = array();
		$error          = '';

		try {
			diluxone_users_cli_migrate_nextend( array(), $options );
		} catch ( CoverSignInStop $e ) {
			$error = $e->getMessage();
		}

		return array(
			'lines' => \WP_CLI::$lines,
			'error' => $error,
		);
	}

	/** @param array{lines: array<int, array{0: string, 1: string}>, error: string} $ran */
	private function table( array $ran ): array {
		foreach ( $ran['lines'] as $line ) {
			if ( 'table' === $line[0] ) {
				return (array) json_decode( $line[1], true );
			}
		}

		$this->fail( 'No table printed.' );
	}

	/** @param array{lines: array<int, array{0: string, 1: string}>, error: string} $ran */
	private function said( array $ran ): string {
		return implode( "\n", array_column( $ran['lines'], 1 ) );
	}

	public function test_a_dry_run_prints_the_report_and_writes_nothing_and_the_move_prints_the_same_totals(): void {
		$ada   = $this->make_user();
		$grace = $this->make_user();

		NextendFixture::create();
		NextendFixture::link( $ada, 'google', 'cli-g-' . $ada );
		NextendFixture::link( $grace, 'microsoft', 'cli-ms-' . $grace );
		NextendFixture::option(
			'nsl_google',
			array(
				'client_id'     => 'cli-client',
				'client_secret' => 'cli-secret',
			)
		);

		$dry = $this->migrate( array( 'dry-run' => true ) );

		$this->assertSame( '', $dry['error'] );
		$this->assertSame( '', get_user_meta( $ada, 'diluxone_users_sso_google', true ), 'nothing written' );
		$this->assertSame( '', get_user_meta( $grace, 'diluxone_users_sso_legacy_microsoft', true ) );
		$this->assertSame( '', diluxone_users_sso_credentials( 'google' )['id'] );
		$this->assertStringContainsString( 'Nothing was changed: moving would write 2 of 2 links.', $this->said( $dry ) );

		$real = $this->migrate( array() );

		$this->assertSame( '', $real['error'] );
		$this->assertSame( $this->table( $dry ), $this->table( $real ), 'the same totals' );
		$this->assertSame( 'cli-g-' . $ada, get_user_meta( $ada, 'diluxone_users_sso_google', true ) );
		$this->assertSame( 'cli-ms-' . $grace, get_user_meta( $grace, 'diluxone_users_sso_legacy_microsoft', true ) );
		$this->assertSame( 'cli-client', diluxone_users_sso_credentials( 'google' )['id'] );
		$this->assertStringContainsString( '2 of 2 links moved.', $this->said( $real ) );
		$this->assertStringNotContainsString( 'cli-secret', $this->said( $dry ) . $this->said( $real ), 'the secret is never printed' );
	}

	public function test_skipping_the_credentials_and_the_settings_moves_the_links_only(): void {
		$ada = $this->make_user();

		NextendFixture::create();
		NextendFixture::link( $ada, 'google', 'cli-skip-' . $ada );
		NextendFixture::option(
			'nsl_google',
			array(
				'client_id'     => 'cli-client',
				'client_secret' => 'cli-secret',
			)
		);
		NextendFixture::option( 'nextend_social_login', array( 'allow_register' => 1 ) );
		diluxone_users_update_option( 'diluxone_users_sso_register', 0 );

		$ran = $this->migrate(
			array(
				'skip-credentials' => true,
				'skip-settings'    => true,
			)
		);

		$this->assertSame( 'cli-skip-' . $ada, get_user_meta( $ada, 'diluxone_users_sso_google', true ) );
		$this->assertSame( '', diluxone_users_sso_credentials( 'google' )['id'] );
		$this->assertSame( 0, (int) diluxone_users_option( 'diluxone_users_sso_register' ) );
		$this->assertStringNotContainsString( 'Credentials of', $this->said( $ran ) );
	}

	public function test_a_site_with_no_table_says_so(): void {
		NextendFixture::drop_table();

		$this->assertStringContainsString( 'no Nextend Social Login links', $this->migrate( array() )['error'] );
	}
}
