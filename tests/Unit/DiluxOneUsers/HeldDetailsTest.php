<?php
/**
 * What server code reads of a held account: five named keys and nothing else.
 *
 * diluxone_users_held_details() is a contract for add-ons, so this test fixes
 * its shape: the keys, their types and the statuses there are. The database is
 * a double that answers reads and has no method that writes, so a read that
 * wrote anything would fail here.
 */

namespace Tests\Unit\DiluxOneUsers;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use Tests\Unit\ResetsWpStubs;

class HeldDetailsTest extends TestCase {

	use ResetsWpStubs;

	private const HANDLE = 'abcdefghijklmnopqrstuvwxyz012345';

	/** @var mixed The database object as the test found it. */
	private $wpdb_before;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		if ( ! defined( 'ARRAY_A' ) ) {
			define( 'ARRAY_A', 'ARRAY_A' );
		}

		require_once DILUXONE_USERS_DIR . 'includes/held.php';

		$this->wpdb_before = $GLOBALS['wpdb'] ?? null;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_before;
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A row as the database gives it, every column a string.
	 *
	 * @param array<string, string> $columns What this one has of its own.
	 * @return array<string, string>
	 */
	private function row( array $columns = array() ): array {
		return array_merge(
			array(
				'id'        => '7',
				'handle'    => hash( 'sha256', self::HANDLE ),
				'door'      => 'social',
				'email'     => 'ana@example.com',
				'provider'  => 'google',
				'data'      => '{"id":"sub-1","name":"Ana"}',
				'site_id'   => '2',
				'return_to' => 'https://example.test/beta/',
				'browser'   => hash( 'sha256', 'the secret' ),
				'status'    => 'held',
				'created'   => (string) ( time() - 60 ),
				'expires'   => (string) ( time() + 600 ),
			),
			$columns
		);
	}

	/**
	 * Puts a database in place that holds this row, or none.
	 *
	 * @param array<string, string>|null $row
	 */
	private function database( ?array $row, bool $table = true ): object {
		$GLOBALS['wpdb'] = new class( $row, $table ) {
			public string $base_prefix = 'wp_';

			/** How many times it was asked anything. */
			public int $asked = 0;

			/** @var array<string, string>|null */
			private ?array $row;

			private bool $table;

			/** @param array<string, string>|null $row */
			public function __construct( ?array $row, bool $table ) {
				$this->row   = $row;
				$this->table = $table;
			}

			public function esc_like( string $text ): string {
				return $text;
			}

			/** @param mixed ...$values */
			public function prepare( string $query, ...$values ): string {
				return $query . ' ' . json_encode( $values );
			}

			public function get_var( string $query ): ?string {
				++$this->asked;

				return $this->table ? 'wp_diluxone_users_held' : null;
			}

			/** @return array<string, string>|null The row, when it is asked for by its handle's hash. */
			public function get_row( string $query, string $output ): ?array {
				++$this->asked;

				return null !== $this->row && str_contains( $query, $this->row['handle'] ) ? $this->row : null;
			}
		};

		return $GLOBALS['wpdb'];
	}

	/** @return array<string, mixed>|null */
	private function read( string $handle = self::HANDLE ): ?array {
		$this->assertTrue( function_exists( 'diluxone_users_held_details' ), 'the function an add-on reads a hold with' );

		return diluxone_users_held_details( $handle );
	}

	/* ── C1: five keys, and no other ─────────────────────────────────── */

	public function test_c1_a_hold_from_google_reads_as_exactly_its_five_keys(): void {
		$row = $this->row();
		$this->database( $row );

		$this->assertSame(
			array(
				'door'     => 'social',
				'email'    => 'ana@example.com',
				'provider' => 'google',
				'status'   => 'held',
				'expires'  => (int) $row['expires'],
			),
			$this->read()
		);
	}

	public function test_c1_a_column_added_later_stays_inside(): void {
		$this->database( $this->row( array( 'secret_note' => 'not for add-ons' ) ) );

		$this->assertSame( array( 'door', 'email', 'provider', 'status', 'expires' ), array_keys( (array) $this->read() ) );
	}

	public function test_c1_the_form_and_the_link_have_no_provider(): void {
		foreach ( array( 'form', 'link' ) as $door ) {
			// Even if the row had one.
			$this->database(
				$this->row(
					array(
						'door'     => $door,
						'provider' => 'google',
					)
				)
			);

			$details = $this->read();
			$this->assertIsArray( $details );
			$this->assertSame( $door, $details['door'] );
			$this->assertSame( '', $details['provider'], $door );
		}
	}

	/* ── C3: resumed is used, refused is refused ─────────────────────── */

	public function test_c3_a_resumed_hold_is_used_and_a_refused_one_refused_even_past_its_time(): void {
		foreach ( array( 'used', 'refused' ) as $status ) {
			foreach ( array( 600, -600 ) as $left ) {
				$this->database(
					$this->row(
						array(
							'status'  => $status,
							'expires' => (string) ( time() + $left ),
						)
					)
				);

				$this->assertSame( $status, $this->read()['status'] ?? null, $status . ', ' . $left . ' seconds left' );
			}
		}
	}

	/* ── C4: past its time it is expired ─────────────────────────────── */

	public function test_c4_a_hold_is_expired_from_the_second_it_ends(): void {
		$ends = time();
		$this->database( $this->row( array( 'expires' => (string) $ends ) ) );

		$details = $this->read();
		$this->assertIsArray( $details );
		$this->assertSame( 'expired', $details['status'] );
		$this->assertSame( $ends, $details['expires'], 'and still says when that was' );

		$this->database( $this->row( array( 'expires' => (string) ( time() + 60 ) ) ) );
		$this->assertSame( 'held', $this->read()['status'] ?? null, 'a minute before, it is held' );
	}

	/* ── C5: no hold, no details ─────────────────────────────────────── */

	public function test_c5_a_handle_that_is_not_one_is_null_and_asks_the_database_nothing(): void {
		$database = $this->database( $this->row() );

		foreach ( array( '', 'short', str_repeat( '-', 32 ), self::HANDLE . '6', ' ' . substr( self::HANDLE, 1 ) ) as $malformed ) {
			$this->assertNull( $this->read( $malformed ), '"' . $malformed . '"' );
		}

		$this->assertSame( 0, $database->asked, 'no query' );
	}

	public function test_c5_a_handle_with_no_row_is_null(): void {
		// Another hold's row is there; this handle never existed, or was swept.
		$this->database( $this->row() );
		$this->assertNull( $this->read( strrev( self::HANDLE ) ) );

		$this->database( null );
		$this->assertNull( $this->read() );
	}

	public function test_c5_a_site_that_never_held_an_account_has_no_table_and_answers_null(): void {
		$this->database( $this->row(), false );

		$this->assertNull( $this->read() );
	}
}
