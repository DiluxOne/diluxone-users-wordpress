<?php
/**
 * Deleting the plugin takes the held accounts (includes/held.php) too.
 *
 * One table for the whole network, under the network's prefix, and its
 * hourly sweep on the main site: the same on a single site and on a
 * network, so these tests run on both. uninstall.php declares its functions
 * when it is loaded, so it can be loaded once per process: every test here
 * runs in a process of its own, and puts back what it took so the tests
 * after it find a plugin that is installed.
 */

namespace Tests\Integration;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class UninstallHeldTest extends IntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->assertTrue( diluxone_users_held_install(), 'the held accounts’ table' );
	}

	protected function tearDown(): void {
		diluxone_users_delete_option( 'diluxone_users_uninstall_wipe' );
		wp_clear_scheduled_hook( 'diluxone_users_held_sweep' );

		// Installed again, as the rest of the suite expects to find it.
		diluxone_users_activate( is_multisite() );
		diluxone_users_log_install();

		parent::tearDown();
	}

	/** What deleting the plugin runs, the way WordPress runs it. */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( DILUXONE_USERS_FILE ) );
		}

		require DILUXONE_USERS_DIR . 'uninstall.php';

		// The request that deletes a plugin ends there; the next one starts
		// with nothing in memory. The rows are what is being asked about.
		wp_cache_flush();
	}

	private function held_table_exists(): bool {
		global $wpdb;

		$table = $wpdb->base_prefix . 'diluxone_users_held';

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/** The schema's marker, where the plugin keeps it: the network's on a network. */
	private function schema(): mixed {
		return is_multisite() ? get_site_option( 'diluxone_users_held_schema' ) : get_option( 'diluxone_users_held_schema' );
	}

	public function test_the_box_ticked_takes_the_held_accounts_their_sweep_and_marker(): void {
		diluxone_users_update_option( 'diluxone_users_uninstall_wipe', 1 );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'diluxone_users_held_sweep' );
		$this->assertNotFalse( $this->schema() );

		$this->uninstall();

		$this->assertFalse( $this->held_table_exists(), 'the held accounts' );
		$this->assertFalse( wp_next_scheduled( 'diluxone_users_held_sweep' ), 'their sweep' );
		$this->assertFalse( $this->schema(), 'the table’s marker' );
	}

	public function test_the_box_unticked_keeps_the_held_accounts(): void {
		$this->uninstall();

		$this->assertTrue( $this->held_table_exists(), 'the held accounts' );
		$this->assertNotFalse( $this->schema(), 'the table’s marker' );
	}
}
