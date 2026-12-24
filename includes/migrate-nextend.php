<?php
/**
 * Moving from Nextend Social Login: its links, its credentials and two of its
 * settings, read and brought over.
 *
 * Nextend keeps each link as a row of `{prefix}social_users` (the account,
 * the provider, the identifier), each provider's settings in the option
 * `nsl_{provider}` and its general settings in `nextend_social_login`. All of
 * it is only read here: nothing of Nextend's is written or deleted, and the
 * plugin knows nothing of Nextend's code, only of the data it left.
 *
 * A link becomes one of two things. For the providers whose identifier is the
 * same in both plugins it is a Users+ link, `diluxone_users_sso_{provider}`,
 * that signs in the day the provider is on. For Microsoft, where Nextend kept
 * Graph's `id` and Users+ keeps the OpenID `sub`, and for any provider this
 * plugin does not know, it is kept as `diluxone_users_sso_legacy_{provider}`,
 * which signs nobody in by itself (sso-legacy.php turns a Microsoft one into
 * a real link on the person's first sign-in).
 *
 * The move goes in batches of DILUXONE_USERS_NEXTEND_BATCH rows, each its own
 * request from the Tools screen (admin-migrate-nextend.php) or one loop from
 * WP-CLI (cli.php). Every write is checked against what is stored, so a run
 * cut short and started again ends with each link written once.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

/** How many of Nextend's rows one batch reads. */
const DILUXONE_USERS_NEXTEND_BATCH = 200;

/** The prefix of a link kept but not used to sign in. */
const DILUXONE_USERS_SSO_LEGACY = 'diluxone_users_sso_legacy_';

/**
 * The providers whose identifier is the same in Nextend and in Users+: the
 * one Nextend kept is the one the provider answers on a sign-in here.
 *
 * @return array<int, string>
 */
function diluxone_users_nextend_final(): array {
	return array( 'google', 'linkedin', 'yahoo', 'twitter', 'facebook', 'github', 'wordpress', 'discord', 'amazon', 'twitch' );
}

/**
 * What each of Nextend's providers is called, for the ones this plugin does
 * not register itself. Brand names: not translated.
 *
 * @return array<string, string>
 */
function diluxone_users_nextend_names(): array {
	return array(
		'google'    => 'Google',
		'microsoft' => 'Microsoft',
		'linkedin'  => 'LinkedIn',
		'yahoo'     => 'Yahoo',
		'twitter'   => 'X (Twitter)',
		'facebook'  => 'Facebook',
		'github'    => 'GitHub',
		'wordpress' => 'WordPress.com',
		'discord'   => 'Discord',
		'amazon'    => 'Amazon',
		'twitch'    => 'Twitch',
	);
}

/** A provider's name, as this plugin or Nextend calls it. */
function diluxone_users_nextend_name( string $type ): string {
	$providers = diluxone_users_sso_providers();

	if ( isset( $providers[ $type ] ) ) {
		return (string) $providers[ $type ]['name'];
	}

	return diluxone_users_nextend_names()[ $type ] ?? $type;
}

/** Nextend's table of links, on this site. */
function diluxone_users_nextend_table(): string {
	global $wpdb;

	return $wpdb->prefix . 'social_users';
}

/** Whether this site has Nextend's table. */
function diluxone_users_nextend_table_exists(): bool {
	global $wpdb;

	$table = diluxone_users_nextend_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another plugin's table, asked whether it is there; nothing to cache.
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

/** How many links Nextend's table holds, 0 when there is no table. */
function diluxone_users_nextend_count(): int {
	global $wpdb;

	if ( ! diluxone_users_nextend_table_exists() ) {
		return 0;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another plugin's table, counted when its box is drawn; nothing to cache.
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', diluxone_users_nextend_table() ) );
}

/** Whether there is anything to move: the table, with at least one row. */
function diluxone_users_nextend_present(): bool {
	return diluxone_users_nextend_count() > 0;
}

/**
 * One batch of Nextend's rows, in an order that does not change between two
 * requests.
 *
 * @return array<int, array{user: int, type: string, identifier: string}>
 */
function diluxone_users_nextend_rows( int $offset, int $limit = DILUXONE_USERS_NEXTEND_BATCH ): array {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another plugin's table, read once per batch.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT ID, type, identifier FROM %i ORDER BY ID, type, identifier LIMIT %d OFFSET %d', diluxone_users_nextend_table(), $limit, $offset ), ARRAY_A );

	return array_map(
		static fn( $row ): array => array(
			'user'       => (int) ( (array) $row )['ID'],
			'type'       => sanitize_key( (string) ( (array) $row )['type'] ),
			'identifier' => sanitize_text_field( (string) ( (array) $row )['identifier'] ),
		),
		$rows
	);
}

/**
 * What becomes of a provider's links.
 *
 * @return string `now` (they sign in as soon as the provider is on), `pro`
 *                (they will, once Users+ Pro adds the provider),
 *                `first_sign_in` (Microsoft: they become links on the first
 *                sign-in) or `kept` (kept, and nothing signs in with them).
 */
function diluxone_users_nextend_outcome( string $type ): string {
	if ( in_array( $type, diluxone_users_nextend_final(), true ) ) {
		return isset( diluxone_users_sso_providers()[ $type ] ) ? 'now' : 'pro';
	}

	return 'microsoft' === $type ? 'first_sign_in' : 'kept';
}

/** What an outcome is called on the screen. */
function diluxone_users_nextend_outcome_label( string $outcome ): string {
	$labels = array(
		'now'           => __( 'Work now', 'diluxone-users' ),
		'pro'           => __( 'Work with Users+ Pro', 'diluxone-users' ),
		'first_sign_in' => __( 'Work from the first sign-in', 'diluxone-users' ),
		'kept'          => __( 'Kept', 'diluxone-users' ),
	);

	return $labels[ $outcome ] ?? $outcome;
}

/**
 * The user meta a Nextend link becomes, or '' for a provider that cannot be
 * stored: none, or one whose key would read as a legacy key.
 */
function diluxone_users_nextend_meta_key( string $type ): string {
	if ( '' === $type || 0 === strpos( $type, 'legacy_' ) ) {
		return '';
	}

	return in_array( $type, diluxone_users_nextend_final(), true )
		? 'diluxone_users_sso_' . $type
		: DILUXONE_USERS_SSO_LEGACY . $type;
}

/**
 * Per provider: how many links, how many people, what becomes of them.
 *
 * @return array<int, array{provider: string, name: string, links: int, people: int, outcome: string}>
 */
function diluxone_users_nextend_summary(): array {
	global $wpdb;

	if ( ! diluxone_users_nextend_table_exists() ) {
		return array();
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another plugin's table, read when its box is drawn.
	$rows    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT type, COUNT(*) AS links, COUNT(DISTINCT ID) AS people FROM %i GROUP BY type ORDER BY type', diluxone_users_nextend_table() ), ARRAY_A );
	$summary = array();

	foreach ( $rows as $row ) {
		$row  = (array) $row;
		$type = sanitize_key( (string) $row['type'] );

		$summary[] = array(
			'provider' => $type,
			'name'     => diluxone_users_nextend_name( $type ),
			'links'    => (int) $row['links'],
			'people'   => (int) $row['people'],
			'outcome'  => diluxone_users_nextend_outcome( $type ),
		);
	}

	return $summary;
}

/* ── Nextend's options ─────────────────────────────────────────────── */

/**
 * One of Nextend's options, as an array. Nextend may store it serialized
 * twice: what comes back as a string is unserialized once more.
 *
 * @param mixed $value What get_option() returned.
 * @return array<string, mixed>
 */
function diluxone_users_nextend_unpack( $value ): array {
	if ( is_string( $value ) ) {
		$value = maybe_unserialize( $value );
	}

	return is_array( $value ) ? $value : array();
}

/**
 * A provider's settings in Nextend.
 *
 * @return array<string, mixed>
 */
function diluxone_users_nextend_settings( string $provider ): array {
	return diluxone_users_nextend_unpack( get_option( 'nsl_' . $provider, array() ) );
}

/**
 * The client ID and secret a provider's settings hold. Facebook keeps them
 * under other names.
 *
 * @param array<string, mixed> $settings
 * @return array{id: string, secret: string}
 */
function diluxone_users_nextend_client( string $provider, array $settings ): array {
	$id     = 'facebook' === $provider ? 'appid' : 'client_id';
	$secret = 'facebook' === $provider ? 'secret' : 'client_secret';

	return array(
		'id'     => sanitize_text_field( is_scalar( $settings[ $id ] ?? null ) ? (string) $settings[ $id ] : '' ),
		'secret' => sanitize_text_field( is_scalar( $settings[ $secret ] ?? null ) ? (string) $settings[ $secret ] : '' ),
	);
}

/**
 * The providers whose settings Nextend may keep: its own, this plugin's and
 * whatever type its table names.
 *
 * @return array<int, string>
 */
function diluxone_users_nextend_candidates(): array {
	$types = array_merge( array_keys( diluxone_users_nextend_names() ), array_keys( diluxone_users_sso_providers() ) );

	foreach ( diluxone_users_nextend_summary() as $row ) {
		$types[] = $row['provider'];
	}

	return array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );
}

/**
 * The providers configured in Nextend: those with a client ID.
 *
 * @return array<int, string>
 */
function diluxone_users_nextend_configured(): array {
	return array_values(
		array_filter(
			diluxone_users_nextend_candidates(),
			static fn( string $p ): bool => '' !== diluxone_users_nextend_client( $p, diluxone_users_nextend_settings( $p ) )['id']
		)
	);
}

/**
 * What Nextend's settings say the two Users+ settings should be.
 *
 * Linking by e-mail: only when every provider configured in Nextend links by
 * e-mail, which is Nextend's default when nothing is stored. Creating
 * accounts: Nextend's `allow_register`, where -1 means "as WordPress has it".
 *
 * @param array<string, array<string, mixed>> $providers Each configured provider's settings.
 * @param array<string, mixed>                $general   Nextend's general settings.
 * @return array{diluxone_users_sso_link_by_email: int, diluxone_users_sso_register: int}
 */
function diluxone_users_nextend_settings_from( array $providers, array $general, bool $wordpress_registers ): array {
	$link = 1;

	foreach ( $providers as $settings ) {
		if ( 'email' !== (string) ( $settings['auto_link'] ?? 'email' ) ) {
			$link = 0;
		}
	}

	$allow = (int) ( $general['allow_register'] ?? -1 );

	if ( 1 === $allow ) {
		$register = 1;
	} elseif ( 0 === $allow ) {
		$register = 0;
	} else {
		$register = $wordpress_registers ? 1 : 0;
	}

	return array(
		'diluxone_users_sso_link_by_email' => $link,
		'diluxone_users_sso_register'      => $register,
	);
}

/**
 * The two settings as this site's Nextend has them.
 *
 * @return array{diluxone_users_sso_link_by_email: int, diluxone_users_sso_register: int}
 */
function diluxone_users_nextend_settings_plan(): array {
	$providers = array();

	foreach ( diluxone_users_nextend_configured() as $provider ) {
		$providers[ $provider ] = diluxone_users_nextend_settings( $provider );
	}

	return diluxone_users_nextend_settings_from(
		$providers,
		diluxone_users_nextend_unpack( get_option( 'nextend_social_login', array() ) ),
		(bool) get_option( 'users_can_register' )
	);
}

/* ── The run ───────────────────────────────────────────────────────── */

/**
 * Whether whoever is here may bring the credentials and the two settings:
 * they are the network's, on a network.
 */
function diluxone_users_nextend_network_allowed(): bool {
	return ! is_multisite() || current_user_can( 'manage_network_options' );
}

/**
 * A new run, at its first row.
 *
 * Who may bring the credentials and the settings is decided before this is
 * called: the screen drops a tick the person may not use, the command line
 * is the server's.
 *
 * @return array<string, mixed>
 */
function diluxone_users_nextend_start( bool $dry, bool $credentials, bool $settings ): array {
	return array(
		'offset'      => 0,
		'total'       => diluxone_users_nextend_count(),
		'dry'         => $dry,
		'credentials' => $credentials,
		'settings'    => $settings,
		'done'        => false,
		'tally'       => array(),
		'would'       => array(),
		'brought'     => array(),
		'changed'     => array(),
	);
}

/**
 * The reasons a row is counted under, in the order the report lists them.
 *
 * @return array<string, string>
 */
function diluxone_users_nextend_reasons(): array {
	return array(
		'moved'   => __( 'Moved', 'diluxone-users' ),
		'already' => __( 'Already there', 'diluxone-users' ),
		'has_own' => __( 'The account already has its own', 'diluxone-users' ),
		'taken'   => __( 'Already linked to another account', 'diluxone-users' ),
		'no_user' => __( 'The account no longer exists', 'diluxone-users' ),
		'invalid' => __( 'Not readable', 'diluxone-users' ),
	);
}

/**
 * The account a stored link belongs to, among the network's, or 0.
 */
function diluxone_users_nextend_owner( string $key, string $identifier ): int {
	$found = get_users(
		array(
			'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup per row moved, of who already holds an identifier.
			'meta_value' => $identifier, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the same lookup.
			'number'     => 1,
			'orderby'    => 'ID',
			'order'      => 'ASC',
			'fields'     => 'ID',
			'blog_id'    => 0,
		)
	);

	return array() === $found ? 0 : (int) $found[0];
}

/**
 * What one row comes to, and the write when it is one.
 *
 * @param array{user: int, type: string, identifier: string} $row
 * @param array<string, mixed>                               $run
 */
function diluxone_users_nextend_row( array $row, array &$run ): string {
	$key   = diluxone_users_nextend_meta_key( $row['type'] );
	$ident = $row['identifier'];
	$user  = $row['user'];

	if ( '' === $key || '' === $ident ) {
		return 'invalid';
	}

	if ( $user <= 0 || ! get_userdata( $user ) ) {
		return 'no_user';
	}

	$would   = (array) ( $run['would'][ $key ] ?? array() );
	$current = (string) get_user_meta( $user, $key, true );

	if ( '' === $current && isset( $would[ $user ] ) ) {
		$current = (string) $would[ $user ];
	}

	if ( $current === $ident ) {
		return 'already';
	}

	if ( '' !== $current ) {
		return 'has_own';
	}

	$owner = diluxone_users_nextend_owner( $key, $ident );

	if ( 0 === $owner ) {
		$owner = (int) array_search( $ident, $would, true );
	}

	if ( $owner > 0 && $owner !== $user ) {
		return 'taken';
	}

	if ( empty( $run['dry'] ) ) {
		update_user_meta( $user, $key, $ident );
	} else {
		$run['would'][ $key ][ $user ] = $ident;
	}

	return 'moved';
}

/**
 * One batch: the next rows read, each written or counted with its reason.
 * The last one brings the credentials and the settings, when asked, and
 * writes the line in the activity log.
 *
 * @param array<string, mixed> $run What diluxone_users_nextend_start() or the batch before returned.
 * @return array<string, mixed> The run, one batch further.
 */
function diluxone_users_nextend_batch( array $run ): array {
	if ( ! empty( $run['done'] ) ) {
		return $run;
	}

	$offset = (int) ( $run['offset'] ?? 0 );
	$rows   = diluxone_users_nextend_rows( $offset );

	foreach ( $rows as $row ) {
		$reason = diluxone_users_nextend_row( $row, $run );
		$type   = '' !== $row['type'] ? $row['type'] : '-';

		$run['tally'][ $type ][ $reason ] = (int) ( $run['tally'][ $type ][ $reason ] ?? 0 ) + 1;
	}

	$run['offset'] = $offset + count( $rows );

	if ( count( $rows ) < DILUXONE_USERS_NEXTEND_BATCH ) {
		$run = diluxone_users_nextend_finish( $run );
	}

	return $run;
}

/**
 * Every batch, one after the other, in this request: what WP-CLI and the
 * tests run.
 *
 * @return array<string, mixed>
 */
function diluxone_users_nextend_run( bool $dry, bool $credentials, bool $settings ): array {
	$run = diluxone_users_nextend_start( $dry, $credentials, $settings );

	while ( empty( $run['done'] ) ) {
		$run = diluxone_users_nextend_batch( $run );
	}

	return $run;
}

/**
 * The end of a run: the credentials, the settings, the line in the log.
 *
 * @param array<string, mixed> $run
 * @return array<string, mixed>
 */
function diluxone_users_nextend_finish( array $run ): array {
	$dry = ! empty( $run['dry'] );

	$run['done']    = true;
	$run['would']   = array();
	$run['brought'] = ! empty( $run['credentials'] ) ? diluxone_users_nextend_credentials( $dry ) : array();
	$run['changed'] = ! empty( $run['settings'] ) ? diluxone_users_nextend_apply_settings( $dry ) : array();

	if ( ! $dry ) {
		$totals = diluxone_users_nextend_totals( $run );

		diluxone_users_log_record(
			'nextend_moved',
			get_current_user_id(),
			array(
				'moved'       => $totals['moved'],
				'skipped'     => $totals['links'] - $totals['moved'],
				'credentials' => count( array_filter( $run['brought'], static fn( array $b ): bool => 'brought' === $b['status'] ) ),
				'settings'    => count( $run['changed'] ),
			)
		);
	}

	return $run;
}

/**
 * Each of Nextend's configured providers this plugin has, brought when it has
 * no client ID of its own yet. Untested and off, as any new credentials are:
 * the provider is turned on once its live test passes.
 *
 * What comes back names the provider and what happened, never the secret.
 *
 * @return array<int, array{provider: string, name: string, status: string, tenant: bool}>
 */
function diluxone_users_nextend_credentials( bool $dry ): array {
	$providers = diluxone_users_sso_providers();
	$report    = array();

	foreach ( diluxone_users_nextend_configured() as $provider ) {
		$settings = diluxone_users_nextend_settings( $provider );
		$client   = diluxone_users_nextend_client( $provider, $settings );

		if ( ! isset( $providers[ $provider ] ) ) {
			$status = 'not_in_users';
		} elseif ( '' !== diluxone_users_sso_credentials( $provider )['id'] ) {
			$status = 'has_own';
		} elseif ( '' === $client['secret'] ) {
			$status = 'empty';
		} else {
			$status = 'brought';

			if ( ! $dry ) {
				diluxone_users_sso_save_credentials(
					$provider,
					array(
						'id'     => $client['id'],
						'secret' => $client['secret'],
						'active' => 0,
					)
				);
			}
		}

		$tenant = (string) ( $settings['tenant'] ?? 'common' );

		$report[] = array(
			'provider' => $provider,
			'name'     => diluxone_users_nextend_name( $provider ),
			'status'   => $status,
			// Users+ signs in to Microsoft through `common`: an app of one
			// tenant is brought, and what is left to do says so.
			'tenant'   => 'microsoft' === $provider && 'brought' === $status && '' !== $tenant && 'common' !== $tenant,
		);
	}

	return $report;
}

/**
 * The two settings, as Nextend has them: before and after, written unless dry.
 *
 * @return array<string, array{before: int, after: int}>
 */
function diluxone_users_nextend_apply_settings( bool $dry ): array {
	$changed = array();

	foreach ( diluxone_users_nextend_settings_plan() as $key => $after ) {
		$before = (int) diluxone_users_option( $key );

		if ( ! $dry && $before !== $after ) {
			diluxone_users_update_option( $key, $after );
		}

		$changed[ $key ] = array(
			'before' => $before,
			'after'  => $after,
		);
	}

	return $changed;
}

/**
 * The run's totals: links read, and how many under each reason.
 *
 * @param array<string, mixed> $run
 * @return array<string, int>
 */
function diluxone_users_nextend_totals( array $run ): array {
	$totals = array_fill_keys( array_keys( diluxone_users_nextend_reasons() ), 0 );

	foreach ( (array) $run['tally'] as $reasons ) {
		foreach ( (array) $reasons as $reason => $n ) {
			$totals[ $reason ] = (int) ( $totals[ $reason ] ?? 0 ) + (int) $n;
		}
	}

	$totals['links'] = array_sum( $totals );

	return $totals;
}

/**
 * The report, a row per provider with the count under each reason.
 *
 * @param array<string, mixed> $run
 * @return array<int, array<string, int|string>>
 */
function diluxone_users_nextend_report( array $run ): array {
	$rows = array();

	foreach ( (array) $run['tally'] as $type => $reasons ) {
		$row = array(
			'provider' => (string) $type,
			'name'     => diluxone_users_nextend_name( (string) $type ),
			'outcome'  => diluxone_users_nextend_outcome_label( diluxone_users_nextend_outcome( (string) $type ) ),
		);

		foreach ( array_keys( diluxone_users_nextend_reasons() ) as $reason ) {
			$row[ $reason ] = (int) ( ( (array) $reasons )[ $reason ] ?? 0 );
		}

		$rows[] = $row;
	}

	return $rows;
}
