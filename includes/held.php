<?php
/**
 * A new account held where an add-on said, until it resumes or refuses it.
 *
 * An add-on asked about a new account (`diluxone_users_new_account`,
 * register.php) may answer with a same-site URL: the account is not created
 * and not refused, it is held. One row in a network table keeps what the door
 * needs to finish it, the person is sent to that URL with a handle
 * (`diluxone_users_signup`), and the add-on finishes it later, on its own
 * page or from its own server code, with diluxone_users_held_resume() or
 * diluxone_users_held_refuse().
 *
 * The rules are the pending sign-ins' (login.php, sso-pending.php):
 *   - Only the handle's hash is kept, so the table yields no usable handle.
 *   - What the door needs is written by the plugin, never read from the
 *     request on resume.
 *   - The session opens only in the browser that was held: it keeps a secret
 *     in a cookie, the row keeps its hash. Anywhere else the account is
 *     created and the way in goes by mail to the address the door had.
 *   - The claim is one conditional UPDATE, so a handle is resumed once.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

/**
 * The shape of the table, as a number. Bumped when a column or an index
 * changes, like the log's (log.php).
 *
 * 1: the first one.
 */
const DILUXONE_USERS_HELD_SCHEMA = 1;

/** Where the stored number lives: a network setting, like the table. */
const DILUXONE_USERS_HELD_SCHEMA_OPTION = 'diluxone_users_held_schema';

/** The hourly event that deletes holds over a day past their time. */
const DILUXONE_USERS_HELD_SWEEP = 'diluxone_users_held_sweep';

/** The cookie holding the secret that ties a hold to its browser. */
const DILUXONE_USERS_HELD_COOKIE = 'diluxone_users_held';

/** How long a hold lasts when no add-on says otherwise, in seconds. */
const DILUXONE_USERS_HELD_DEFAULT = 30 * MINUTE_IN_SECONDS;

/** The table's name: under `$wpdb->base_prefix`, one for the whole network. */
function diluxone_users_held_table(): string {
	global $wpdb;

	return $wpdb->base_prefix . 'diluxone_users_held';
}

/**
 * Creates the table, or brings it up to the current shape.
 *
 * Written the way dbDelta wants it (see diluxone_users_log_install()).
 *
 * @return bool True when the table is in place afterwards.
 */
function diluxone_users_held_install(): bool {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = diluxone_users_held_table();
	$collate = $wpdb->get_charset_collate();

	// dbDelta() reads the statement as text and cannot take placeholders; the
	// name is a table prefix and a literal, from the function above.
	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		handle char(64) NOT NULL DEFAULT '',
		door varchar(16) NOT NULL DEFAULT '',
		email varchar(100) NOT NULL DEFAULT '',
		provider varchar(32) NOT NULL DEFAULT '',
		data longtext NOT NULL,
		site_id bigint(20) unsigned NOT NULL DEFAULT 0,
		return_to text NOT NULL,
		browser char(64) NOT NULL DEFAULT '',
		status varchar(16) NOT NULL DEFAULT 'held',
		created bigint(20) unsigned NOT NULL DEFAULT 0,
		expires bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY handle (handle),
		KEY email (email),
		KEY expires (expires)
	) {$collate};";

	dbDelta( $sql );

	if ( ! diluxone_users_held_table_exists() ) {
		return false;
	}

	diluxone_users_update_option( DILUXONE_USERS_HELD_SCHEMA_OPTION, DILUXONE_USERS_HELD_SCHEMA, false );

	return true;
}

/** Whether the table is actually in the database. */
function diluxone_users_held_table_exists(): bool {
	global $wpdb;

	$table = diluxone_users_held_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check; there is no API for it and caching it would defeat the point.
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
}

/**
 * Whether the table is in the shape this code reads and writes, made so if
 * not: before the first hold, and after an update over FTP or git. Once per
 * request at most when the database refuses.
 */
function diluxone_users_held_current(): bool {
	static $refused = false;

	if ( DILUXONE_USERS_HELD_SCHEMA === (int) diluxone_users_raw_get( DILUXONE_USERS_HELD_SCHEMA_OPTION ) ) {
		return true;
	}

	if ( $refused ) {
		return false;
	}

	$refused = ! diluxone_users_held_install();

	return ! $refused;
}

/** Whether the sweep runs from this site: a single site, or a network's main site. */
function diluxone_users_held_sweeps_here(): bool {
	return ! is_multisite() || is_main_site();
}

/**
 * The table current and the hourly sweep scheduled, once a hold was ever made.
 *
 * On `admin_init`, like the log's (diluxone_users_log_ready()): a site that
 * never held an account has neither.
 */
function diluxone_users_held_ready(): void {
	$schema = (int) diluxone_users_raw_get( DILUXONE_USERS_HELD_SCHEMA_OPTION );

	if ( 0 === $schema ) {
		return;
	}

	if ( DILUXONE_USERS_HELD_SCHEMA !== $schema && ! diluxone_users_held_install() ) {
		return;
	}

	diluxone_users_held_schedule();
}
add_action( 'admin_init', 'diluxone_users_held_ready', 0 );

/** The hourly sweep, on the site it runs from and on no other. */
function diluxone_users_held_schedule(): void {
	if ( ! diluxone_users_held_sweeps_here() ) {
		if ( wp_next_scheduled( DILUXONE_USERS_HELD_SWEEP ) ) {
			wp_clear_scheduled_hook( DILUXONE_USERS_HELD_SWEEP );
		}

		return;
	}

	if ( ! wp_next_scheduled( DILUXONE_USERS_HELD_SWEEP ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', DILUXONE_USERS_HELD_SWEEP );
	}
}

/**
 * Deletes the holds that ran out over a day ago.
 *
 * For that day an expired, used or refused handle still answers with its own
 * code rather than `held_unknown`.
 *
 * @return int How many were deleted.
 */
function diluxone_users_held_sweep(): int {
	global $wpdb;

	if ( ! diluxone_users_held_table_exists() ) {
		return 0;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires < %d', diluxone_users_held_table(), time() - DAY_IN_SECONDS ) );
}

/** The hourly event: the sweep, whose count nobody reads. */
function diluxone_users_held_sweep_run(): void {
	diluxone_users_held_sweep();
}
add_action( DILUXONE_USERS_HELD_SWEEP, 'diluxone_users_held_sweep_run' );

/**
 * How long a hold lasts, in seconds: 30 minutes, or what an add-on says,
 * between 1 second and 30 days.
 */
function diluxone_users_held_for( string $door, string $email, string $provider = '' ): int {
	/**
	 * Filters how long a new account is held before it expires.
	 *
	 * Kept between 1 second and 30 days; anything but an int is 30 minutes.
	 *
	 * @since 1.2.0
	 *
	 * @param int                   $seconds 30 minutes.
	 * @param array<string, string> $context {
	 *     @type string $door     'form', 'link' or 'social'.
	 *     @type string $email    The address the account would have.
	 *     @type string $provider The network's slug for 'social', '' otherwise.
	 * }
	 */
	$seconds = apply_filters(
		'diluxone_users_new_account_hold_for',
		DILUXONE_USERS_HELD_DEFAULT,
		array(
			'door'     => $door,
			'email'    => $email,
			'provider' => $provider,
		)
	);

	if ( ! is_int( $seconds ) ) {
		return DILUXONE_USERS_HELD_DEFAULT;
	}

	return min( 30 * DAY_IN_SECONDS, max( 1, $seconds ) );
}

/** A handle as it is kept: its hash. */
function diluxone_users_held_hash( string $handle ): string {
	return hash( 'sha256', $handle );
}

/**
 * Holds a new account: one row, the browser's secret in a cookie.
 *
 * Called by a door once every check of its own passed and an add-on answered
 * with a same-site URL (diluxone_users_new_account_answer()).
 *
 * @param string               $door      'form', 'link' or 'social'.
 * @param string               $email     The address the door has for it.
 * @param string               $provider  The network's slug for 'social', '' otherwise.
 * @param array<string, mixed> $data      What the door needs to finish it.
 * @param string               $return_to Where the hub sends the person back to, or ''.
 * @return string The handle, or '' when it could not be kept.
 */
function diluxone_users_held_create( string $door, string $email, string $provider = '', array $data = array(), string $return_to = '' ): string {
	global $wpdb;

	if ( ! in_array( $door, array( 'form', 'link', 'social' ), true ) || ! is_email( $email ) || ! diluxone_users_held_current() ) {
		return '';
	}

	$handle = wp_generate_password( 32, false );
	$secret = wp_generate_password( 32, false );
	$now    = time();
	$life   = diluxone_users_held_for( $door, $email, $provider );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
	$written = $wpdb->insert(
		diluxone_users_held_table(),
		array(
			'handle'    => diluxone_users_held_hash( $handle ),
			'door'      => $door,
			'email'     => $email,
			'provider'  => sanitize_key( $provider ),
			'data'      => (string) wp_json_encode( $data ),
			'site_id'   => (int) get_current_blog_id(),
			'return_to' => $return_to,
			'browser'   => hash( 'sha256', $secret ),
			'status'    => 'held',
			'created'   => $now,
			'expires'   => $now + $life,
		),
		array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d' )
	);

	if ( 1 !== $written ) {
		return '';
	}

	diluxone_users_cookie_set( DILUXONE_USERS_HELD_COOKIE, $secret, $now + $life );

	if ( diluxone_users_held_sweeps_here() ) {
		diluxone_users_held_schedule();
	}

	return $handle;
}

/**
 * The row behind a handle, or null.
 *
 * @return array<string, mixed>|null
 */
function diluxone_users_held_get( string $handle ): ?array {
	global $wpdb;

	if ( 1 !== preg_match( '/^[A-Za-z0-9]{32}$/', $handle ) || ! diluxone_users_held_table_exists() ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read as it is now: a cached row would let a handle be used twice.
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE handle = %s', diluxone_users_held_table(), diluxone_users_held_hash( $handle ) ), ARRAY_A );

	return is_array( $row ) ? $row : null;
}

/**
 * What a row's state says, as the error resume() and refuse() return; null
 * while it is held and on time.
 *
 * @param array<string, mixed>|null $row
 */
function diluxone_users_held_state_error( ?array $row ): ?WP_Error {
	if ( null === $row ) {
		return new WP_Error( 'held_unknown', __( 'There is no such held account.', 'diluxone-users' ) );
	}

	if ( 'used' === $row['status'] ) {
		return new WP_Error( 'held_used', __( 'This held account was already resumed.', 'diluxone-users' ) );
	}

	if ( 'refused' === $row['status'] ) {
		return new WP_Error( 'held_refused', __( 'This held account was refused.', 'diluxone-users' ) );
	}

	if ( (int) $row['expires'] <= time() ) {
		return new WP_Error( 'held_expired', __( 'This held account has expired.', 'diluxone-users' ) );
	}

	return null;
}

/**
 * What an add-on may read of a held account; null when there is none.
 *
 * It only reads. The five keys are named one by one, so nothing else of the
 * row (the browser's hash, the door's data, a column added later) leaves with
 * them. The status follows the rule resume() and refuse() go by, so an
 * `expired` hold is one that neither would take. The values are raw: whoever
 * prints them escapes them.
 *
 * @param string $handle The handle the person was sent away with.
 * @return array{door: string, email: string, provider: string, status: string, expires: int}|null
 *         `door` is 'form', 'link' or 'social'; `provider` the network's slug
 *         for 'social', '' otherwise; `status` 'held', 'used', 'refused' or
 *         'expired'; `expires` a unix time.
 */
function diluxone_users_held_details( string $handle ): ?array {
	$row = diluxone_users_held_get( $handle );

	if ( null === $row ) {
		return null;
	}

	$error = diluxone_users_held_state_error( $row );
	$door  = (string) $row['door'];

	return array(
		'door'     => $door,
		'email'    => (string) $row['email'],
		'provider' => 'social' === $door ? (string) $row['provider'] : '',
		'status'   => null === $error ? 'held' : substr( (string) $error->get_error_code(), strlen( 'held_' ) ),
		'expires'  => (int) $row['expires'],
	);
}

/**
 * Moves a held row to another state, if it is still held and on time.
 *
 * @return bool Whether this call moved it.
 */
function diluxone_users_held_move( string $handle, string $to ): bool {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the claim is the one conditional UPDATE: of two at once, one moves it.
	$moved = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE handle = %s AND status = %s AND expires > %d', diluxone_users_held_table(), $to, diluxone_users_held_hash( $handle ), 'held', time() ) );

	return 1 === $moved;
}

/**
 * The error a claim that moved nothing answers: the row's state, read again.
 */
function diluxone_users_held_lost( string $handle ): WP_Error {
	$error = diluxone_users_held_state_error( diluxone_users_held_get( $handle ) );

	return $error instanceof WP_Error ? $error : new WP_Error( 'held_used', __( 'This held account was already resumed.', 'diluxone-users' ) );
}

/**
 * Is this the browser the account was held in?
 *
 * @param array<string, mixed> $row
 */
function diluxone_users_held_same_browser( array $row ): bool {
	$secret = isset( $_COOKIE[ DILUXONE_USERS_HELD_COOKIE ] ) && is_string( $_COOKIE[ DILUXONE_USERS_HELD_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ DILUXONE_USERS_HELD_COOKIE ] ) ) : '';
	$hash   = (string) ( $row['browser'] ?? '' );

	return '' !== $secret && '' !== $hash && hash_equals( $hash, hash( 'sha256', $secret ) );
}

/** Forgets this browser's secret: its hold is over. */
function diluxone_users_held_forget(): void {
	unset( $_COOKIE[ DILUXONE_USERS_HELD_COOKIE ] );
	diluxone_users_cookie_set( DILUXONE_USERS_HELD_COOKIE, '', time() - YEAR_IN_SECONDS );
}

/**
 * What a row kept for the door, as an array of strings and booleans.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function diluxone_users_held_data( array $row ): array {
	$data = json_decode( (string) ( $row['data'] ?? '' ), true );

	return is_array( $data ) ? $data : array();
}

/**
 * Writes a resume or a refusal to the activity log: the door and the
 * provider, never the handle.
 *
 * @param array<string, mixed> $row
 */
function diluxone_users_held_log( string $event, int $user_id, array $row ): void {
	diluxone_users_log_record(
		$event,
		$user_id,
		array(
			'door'     => (string) $row['door'],
			'provider' => (string) $row['provider'],
		)
	);
}

/**
 * Resumes a held account: creates it and ends it the way its door would.
 *
 * For the link and social doors, in the browser it was held in, the session
 * opens through diluxone_users_complete_login(), which ends the request with a
 * redirect. Anywhere else, with no browser at all, or for the form door in
 * any browser (its address was typed, never proved), no session opens: the
 * way in is mailed to the address, and the account's id is returned.
 *
 * The limits are asked again: the site's hourly limit always, the count per
 * machine unless whoever resumes may manage the plugin's settings. Refused by
 * one, the hold stays as it was, and the same handle works once the limit
 * allows it, before it expires.
 *
 * @param string $handle The handle the person was sent away with.
 * @return int|WP_Error The account's id; `held_unknown`, `held_used`,
 *                      `held_refused`, `held_expired`, `capped_hourly`,
 *                      `capped_address`, `held_taken` or `held_failed`.
 */
function diluxone_users_held_resume( string $handle ) {
	global $wpdb;

	$row   = diluxone_users_held_get( $handle );
	$error = diluxone_users_held_state_error( $row );

	if ( null !== $error || null === $row ) {
		return $error ?? diluxone_users_held_lost( $handle );
	}

	$door  = (string) $row['door'];
	$email = (string) $row['email'];

	$allowed = diluxone_users_new_accounts_allowed( $door, ! current_user_can( 'manage_options' ) );

	if ( true !== $allowed ) {
		return $allowed;
	}

	if ( ! diluxone_users_held_move( $handle, 'used' ) ) {
		return diluxone_users_held_lost( $handle );
	}

	// Somebody registered the address in the meantime, through any door: it
	// is theirs, and no second account is made.
	if ( diluxone_users_user_for( $email ) > 0 ) {
		return new WP_Error( 'held_taken', __( 'This address already has an account.', 'diluxone-users' ) );
	}

	$user_id = diluxone_users_create_account( $email );

	if ( $user_id <= 0 ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table: the claim is undone.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE handle = %s AND status = %s', diluxone_users_held_table(), 'held', diluxone_users_held_hash( $handle ), 'used' ) );

		return new WP_Error( 'held_failed', __( 'The account could not be created.', 'diluxone-users' ) );
	}

	$data = diluxone_users_held_data( $row );

	if ( 'social' === $door ) {
		diluxone_users_sso_link_new(
			$user_id,
			(string) $row['provider'],
			array(
				'id'        => is_scalar( $data['id'] ?? null ) ? (string) $data['id'] : '',
				'name'      => is_scalar( $data['name'] ?? null ) ? sanitize_text_field( (string) $data['name'] ) : '',
				'last_name' => is_scalar( $data['last_name'] ?? null ) ? sanitize_text_field( (string) $data['last_name'] ) : '',
			)
		);
	}

	if ( 'form' === $door ) {
		// The answers the form sent, kept as the form sanitized them, and
		// saved through the fields' own rules again.
		diluxone_users_save( $user_id, array_map( 'strval', array_filter( $data, 'is_scalar' ) ) );

		/** This action is documented in diluxone_users_register_request(). */
		do_action( 'diluxone_users_registered', $user_id, $email );
	}

	diluxone_users_held_log( 'account_held_resumed', $user_id, $row );

	// The form's address was typed, never proved: like the ordinary form, it
	// only mails the way in, in any browser. The link and social doors had
	// the address proved or vouched for, and end as they would have.
	if ( 'form' !== $door && diluxone_users_held_same_browser( $row ) ) {
		diluxone_users_held_forget();

		$return = diluxone_users_hub_on() ? diluxone_users_safe_return( (string) $row['return_to'] ) : '';

		if ( '' !== $return ) {
			diluxone_users_return_hold( $return );
		}

		/** This filter is documented in diluxone_users_login_consume(). */
		$redirect = (string) apply_filters( 'diluxone_users_login_redirect', home_url( '/' ), $user_id );

		diluxone_users_complete_login( $user_id, 'social' === $door ? 'sso' : 'link', true, $redirect );
	}

	// Anywhere else no session opens: the way in goes to the address the door
	// had, the one the site accepts, as the form chooses it.
	if ( diluxone_users_login_has_link() ) {
		diluxone_users_login_send( $user_id, $email, diluxone_users_token_create( $user_id ) );
	} else {
		wp_new_user_notification( $user_id, null, 'user' );
	}

	return $user_id;
}

/**
 * Refuses a held account: it is never created.
 *
 * @param string $handle The handle the person was sent away with.
 * @return true|WP_Error `held_unknown`, `held_used`, `held_refused` or `held_expired`.
 */
function diluxone_users_held_refuse( string $handle ) {
	$row   = diluxone_users_held_get( $handle );
	$error = diluxone_users_held_state_error( $row );

	if ( null !== $error || null === $row ) {
		return $error ?? diluxone_users_held_lost( $handle );
	}

	if ( ! diluxone_users_held_move( $handle, 'refused' ) ) {
		return diluxone_users_held_lost( $handle );
	}

	diluxone_users_held_log( 'account_held_refused', 0, $row );

	return true;
}

/**
 * Adds the held accounts to what WordPress exports.
 *
 * @param array<string, array<string, mixed>> $exporters
 * @return array<string, array<string, mixed>>
 */
function diluxone_users_held_exporter( array $exporters ): array {
	$exporters['diluxone-users-held'] = array(
		'exporter_friendly_name' => __( 'Held accounts', 'diluxone-users' ),
		'callback'               => 'diluxone_users_held_export',
	);

	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'diluxone_users_held_exporter' );

/**
 * The holds of an address, as WordPress wants them: the door, the provider,
 * when, until when and what became of it. Never the handle or the browser's
 * hash, which are keys and not data about the person.
 *
 * @return array{data: array<int, array<string, mixed>>, done: bool}
 */
function diluxone_users_held_export( string $email, int $page = 1 ): array {
	global $wpdb;

	$items = array();

	if ( 1 === max( 1, $page ) && is_email( $email ) && diluxone_users_held_table_exists() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, door, provider, status, created, expires FROM %i WHERE email = %s ORDER BY id', diluxone_users_held_table(), $email ), ARRAY_A );

		foreach ( $rows as $row ) {
			$items[] = array(
				'group_id'    => 'diluxone-users-held',
				'group_label' => __( 'Held accounts', 'diluxone-users' ),
				'item_id'     => 'diluxone-users-held-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Door', 'diluxone-users' ),
						'value' => (string) $row['door'],
					),
					array(
						'name'  => __( 'Provider', 'diluxone-users' ),
						'value' => (string) $row['provider'],
					),
					array(
						'name'  => __( 'Held on', 'diluxone-users' ),
						'value' => (string) wp_date( 'Y-m-d H:i:s', (int) $row['created'] ),
					),
					array(
						'name'  => __( 'Held until', 'diluxone-users' ),
						'value' => (string) wp_date( 'Y-m-d H:i:s', (int) $row['expires'] ),
					),
					array(
						'name'  => __( 'Status', 'diluxone-users' ),
						'value' => (string) $row['status'],
					),
				),
			);
		}
	}

	return array(
		'data' => $items,
		'done' => true,
	);
}

/**
 * Adds the held accounts to what WordPress erases.
 *
 * @param array<string, array<string, mixed>> $erasers
 * @return array<string, array<string, mixed>>
 */
function diluxone_users_held_eraser( array $erasers ): array {
	$erasers['diluxone-users-held'] = array(
		'eraser_friendly_name' => __( 'Held accounts', 'diluxone-users' ),
		'callback'             => 'diluxone_users_held_erase',
	);

	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'diluxone_users_held_eraser' );

/**
 * Deletes the holds of an address.
 *
 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
 */
function diluxone_users_held_erase( string $email, int $page = 1 ): array {
	global $wpdb;

	$removed = 0;

	if ( is_email( $email ) && diluxone_users_held_table_exists() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$removed = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email = %s', diluxone_users_held_table(), $email ) );
	}

	return array(
		'items_removed'  => $removed > 0,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}
