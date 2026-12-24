<?php
/**
 * A made-up Nextend Social Login: its table of links and its options, with
 * nobody's real data in them.
 *
 * The shape is Nextend 3.1's: one row per link in `{prefix}social_users`, each
 * provider's settings in `nsl_{provider}` and the general ones in
 * `nextend_social_login`. Each test makes what it needs and drop() takes it
 * all away.
 */

namespace Tests\Integration\Support;

final class NextendFixture {

	/** @var array<int, string> The options a test wrote. */
	private static array $options = array();

	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'social_users';
	}

	/** The table, empty. */
	public static function create(): void {
		global $wpdb;

		self::drop_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			'CREATE TABLE ' . self::table() . ' (
				social_users_id int(11) NOT NULL AUTO_INCREMENT,
				ID int(11) NOT NULL,
				type varchar(20) NOT NULL,
				identifier varchar(100) NOT NULL,
				register_date datetime DEFAULT NULL,
				login_date datetime DEFAULT NULL,
				link_date datetime DEFAULT NULL,
				PRIMARY KEY (social_users_id),
				KEY ID (ID, type)
			) ' . $wpdb->get_charset_collate()
		);
	}

	/** One link. */
	public static function link( int $user, string $type, string $identifier ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			self::table(),
			array(
				'ID'            => $user,
				'type'          => $type,
				'identifier'    => $identifier,
				'register_date' => '2025-01-01 00:00:00',
				'link_date'     => '2025-01-01 00:00:00',
			)
		);
	}

	/**
	 * Every row, as it is stored.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY social_users_id', ARRAY_A );
	}

	/**
	 * One of Nextend's options, the way it stores it.
	 *
	 * @param mixed $value
	 */
	public static function option( string $name, $value ): void {
		update_option( $name, $value );
		self::$options[] = $name;
	}

	/**
	 * Nextend's options as they are stored, raw.
	 *
	 * @return array<string, mixed>
	 */
	public static function options(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'nsl\\_%' OR option_name = 'nextend_social_login' ORDER BY option_name", ARRAY_A );

		return array_column( $rows, 'option_value', 'option_name' );
	}

	public static function drop_table(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() );
	}

	/** The table and the options gone. */
	public static function drop(): void {
		self::drop_table();

		foreach ( self::$options as $name ) {
			delete_option( $name );
		}

		self::$options = array();
	}
}
