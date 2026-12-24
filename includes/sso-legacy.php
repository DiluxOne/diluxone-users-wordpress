<?php
/**
 * Links kept from Nextend Social Login that sign nobody in by themselves.
 *
 * For Microsoft, Nextend kept the `id` of Graph's `/me`, while this plugin
 * matches on the OpenID `sub`, which is different for each app and cannot be
 * worked out from the `id`. So the move from Nextend (migrate-nextend.php)
 * keeps that `id` as `diluxone_users_sso_legacy_microsoft`, and here, on the
 * person's first sign-in, it becomes their real link: when Microsoft returns a
 * `sub` linked to nobody and a legacy link exists, Graph's `/me` is asked
 * once with the access token just issued, and an `id` that is exactly one
 * account's legacy link gives that account the `sub`.
 *
 * Only while legacy links exist: with none left, the authorize request asks
 * for no more than it did, and Graph is never called.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

/** Where Microsoft says who the token's owner is, with the `id` Nextend kept. */
const DILUXONE_USERS_GRAPH_ME = 'https://graph.microsoft.com/v1.0/me';

/** Whether any account of the network holds a legacy link of this provider. */
function diluxone_users_sso_legacy_any( string $provider ): bool {
	$found = get_users(
		array(
			'meta_key' => 'diluxone_users_sso_legacy_' . $provider, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup, on a Microsoft sign-in, of whether anybody is still waiting for theirs.
			'number'   => 1,
			'fields'   => 'ID',
			'blog_id'  => 0,
		)
	);

	return array() !== $found;
}

/**
 * The scope the authorize request asks for: Microsoft's, plus `User.Read`
 * while somebody's legacy link waits for Graph's `/me`.
 */
function diluxone_users_sso_legacy_scope( string $id, string $scope ): string {
	if ( 'microsoft' !== $id || in_array( 'User.Read', explode( ' ', $scope ), true ) || ! diluxone_users_sso_legacy_any( 'microsoft' ) ) {
		return $scope;
	}

	return trim( $scope . ' User.Read' );
}

/**
 * A Microsoft `sub` nobody has, made the link of the account Nextend linked
 * to the same person, when Graph says it is them.
 *
 * Exactly one account must hold the `id` Graph answers, and it must have no
 * Microsoft link of its own. Graph not answering, or answering an `id` no
 * account holds, changes nothing.
 *
 * @param string $sub   The `sub` Microsoft returned, cleaned.
 * @param string $token The access token of this sign-in.
 * @return int The account that got its link, or 0.
 */
function diluxone_users_sso_legacy_claim( string $sub, string $token ): int {
	if ( '' === $sub || '' === $token || ! diluxone_users_sso_legacy_any( 'microsoft' ) ) {
		return 0;
	}

	$me    = diluxone_users_sso_get( DILUXONE_USERS_GRAPH_ME, $token );
	$graph = is_scalar( $me['id'] ?? null ) ? sanitize_text_field( (string) $me['id'] ) : '';

	if ( '' === $graph ) {
		return 0;
	}

	$found = get_users(
		array(
			'meta_key'   => 'diluxone_users_sso_legacy_microsoft', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup, on a first Microsoft sign-in, of who Nextend linked.
			'meta_value' => $graph, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the same lookup.
			'number'     => 2,
			'fields'     => 'ID',
			'blog_id'    => 0,
		)
	);

	if ( 1 !== count( $found ) ) {
		return 0;
	}

	$user = (int) $found[0];

	if ( '' !== (string) get_user_meta( $user, 'diluxone_users_sso_microsoft', true ) ) {
		return 0;
	}

	update_user_meta( $user, 'diluxone_users_sso_microsoft', $sub );
	delete_user_meta( $user, 'diluxone_users_sso_legacy_microsoft' );

	return $user;
}
