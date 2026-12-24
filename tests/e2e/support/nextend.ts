/**
 * A made-up Nextend Social Login on one site: its table of links, the people
 * behind them and, when a test asks, its options. Nobody's real data.
 *
 * Written with WP-CLI, because nothing a person does in the browser makes
 * another plugin's table: `run` is the single-site suite's `devWp` or the
 * network suite's `wp` with the site's `--url`.
 */

export type Wp = (args: string[]) => string;

export interface NextendLink {
	/** The person's address: made when it is not there yet. */
	email: string;
	type: string;
	identifier: string;
}

function evalPhp(run: Wp, php: string, data: unknown): string {
	const payload = Buffer.from(JSON.stringify(data)).toString('base64');

	return run(['eval', `$data = json_decode( base64_decode( '${payload}' ), true ); ${php}`]);
}

/** The table, with these links in it; the IDs of the people, by address. */
export function nextendTable(run: Wp, links: NextendLink[]): Record<string, number> {
	const said = evalPhp(
		run,
		`global $wpdb;
		$t = $wpdb->prefix . 'social_users';
		$wpdb->query( "DROP TABLE IF EXISTS $t" );
		$wpdb->query( "CREATE TABLE $t ( social_users_id int(11) NOT NULL AUTO_INCREMENT, ID int(11) NOT NULL, type varchar(20) NOT NULL, identifier varchar(100) NOT NULL, register_date datetime DEFAULT NULL, login_date datetime DEFAULT NULL, link_date datetime DEFAULT NULL, PRIMARY KEY (social_users_id) ) " . $wpdb->get_charset_collate() );
		$ids = array();
		foreach ( $data as $link ) {
			$user = get_user_by( 'email', $link['email'] );
			$id = $user ? $user->ID : wp_insert_user( array( 'user_login' => sanitize_user( strstr( $link['email'], '@', true ) ), 'user_email' => $link['email'], 'user_pass' => wp_generate_password( 20 ) ) );
			if ( is_multisite() ) { add_user_to_blog( get_current_blog_id(), $id, 'subscriber' ); }
			$ids[ $link['email'] ] = $id;
			$wpdb->insert( $t, array( 'ID' => $id, 'type' => $link['type'], 'identifier' => $link['identifier'] ) );
		}
		echo wp_json_encode( $ids );`,
		links,
	);

	return JSON.parse(said.split('\n').pop() ?? '{}') as Record<string, number>;
}

/** What one person's account holds under a user meta key. */
export function userMeta(run: Wp, user: number, key: string): string {
	return evalPhp(run, `echo (string) get_user_meta( (int) $data['user'], (string) $data['key'], true );`, { user, key });
}

/** Every row of the table, as text: what "unchanged" is compared on. */
export function nextendRows(run: Wp): string {
	return evalPhp(run, `global $wpdb; echo wp_json_encode( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}social_users ORDER BY social_users_id", ARRAY_A ) );`, {});
}

/** The table gone, with the people it made and whatever was written to them. */
export function nextendDrop(run: Wp, emails: string[]): void {
	evalPhp(
		run,
		`global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/user.php';
		if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}social_users" );
		foreach ( $data as $email ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) { is_multisite() ? wpmu_delete_user( $user->ID ) : wp_delete_user( $user->ID ); }
		}
		foreach ( get_users( array( 'blog_id' => 0, 'fields' => 'ID' ) ) as $id ) { delete_user_meta( (int) $id, 'diluxone_users_nextend_dismissed' ); }`,
		emails,
	);
}
