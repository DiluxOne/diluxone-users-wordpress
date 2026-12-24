<?php
/**
 * "Move from Nextend Social Login": its box on Maintenance › Tools, the notice
 * on Overview that points to it, and the requests that run it a batch at a
 * time. The work itself is migrate-nextend.php's.
 *
 * Drawn only on a site whose Nextend table has at least one row, and never on
 * Network Admin: the table is each site's own.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

/** The run in progress of each person, kept between two batches. */
const DILUXONE_USERS_NEXTEND_RUN = 'diluxone_users_nextend_run_';

/** The run each person finished last, drawn once on the next load of the box. */
const DILUXONE_USERS_NEXTEND_DONE = 'diluxone_users_nextend_done_';

/** Whether the box and the notice belong where the admin is looked at. */
function diluxone_users_nextend_here(): bool {
	return 'network' !== diluxone_users_admin_context()
		&& ! is_network_admin()
		&& current_user_can( 'manage_options' )
		&& diluxone_users_nextend_present();
}

/** Where the box is: Maintenance › Tools, on this site. */
function diluxone_users_nextend_tools_url(): string {
	return diluxone_users_admin_url( DILUXONE_USERS_STATUS, array( 'tab' => 'tools' ) ) . '#diluxone-users-nextend';
}

/** The table of what is there, per provider. */
function diluxone_users_nextend_summary_table(): void {
	printf(
		'<table class="widefat striped diluxone-users-summary du-nextend__summary"><thead><tr><th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th></tr></thead><tbody>',
		esc_html__( 'Provider', 'diluxone-users' ),
		esc_html__( 'Links', 'diluxone-users' ),
		esc_html__( 'People', 'diluxone-users' ),
		esc_html__( 'What happens to them', 'diluxone-users' )
	);

	foreach ( diluxone_users_nextend_summary() as $row ) {
		printf(
			'<tr data-provider="%1$s"><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td></tr>',
			esc_attr( $row['provider'] ),
			esc_html( $row['name'] ),
			esc_html( number_format_i18n( $row['links'] ) ),
			esc_html( number_format_i18n( $row['people'] ) ),
			esc_html( diluxone_users_nextend_outcome_label( $row['outcome'] ) )
		);
	}

	echo '</tbody></table>';
}

/** The box on Maintenance › Tools. */
function diluxone_users_nextend_box(): void {
	if ( ! diluxone_users_nextend_here() ) {
		return;
	}

	echo '<div id="diluxone-users-nextend" class="du-nextend" data-diluxone-users-nextend>';

	diluxone_users_tool_box(
		__( 'Move from Nextend Social Login', 'diluxone-users' ),
		__( 'This site has the links Nextend Social Login kept. Moving them lets the same people sign in to the same accounts here. Nothing of Nextend’s is changed or deleted, and it can be run again: a second run only writes what the first did not.', 'diluxone-users' ),
		static function (): void {
			diluxone_users_nextend_summary_table();

			// The credentials and the two settings are the network's, on a
			// network: offered to whoever may change them, and dropped on the
			// server for anybody else (diluxone_users_nextend_step()).
			if ( diluxone_users_nextend_network_allowed() ) {
				echo '<p><label><input type="checkbox" name="credentials" value="1" checked> ';
				esc_html_e( 'Bring the client IDs and secrets', 'diluxone-users' );
				echo '</label><br><label><input type="checkbox" name="settings" value="1" checked> ';
				esc_html_e( 'Bring “Link accounts by email” and “Create accounts”', 'diluxone-users' );
				echo '</label></p>';
			}

			printf(
				'<p class="du-nextend__buttons" data-ajax="%1$s"><button type="submit" class="button" name="dry" value="1">%2$s</button> <button type="submit" class="button button-primary" name="dry" value="0">%3$s</button></p>',
				esc_url( admin_url( 'admin-ajax.php' ) ),
				esc_html__( 'Try it without changing anything', 'diluxone-users' ),
				esc_html__( 'Move', 'diluxone-users' )
			);

			printf(
				'<p class="du-nextend__progress" hidden><progress max="100" value="0"></progress> <span aria-live="polite">%s</span></p><div class="du-nextend__report" aria-live="polite">',
				esc_html__( 'Working…', 'diluxone-users' )
			);

			// The run that just ended, once: the page is loaded again when
			// the last batch is done, and the report is drawn here.
			$done = get_transient( DILUXONE_USERS_NEXTEND_DONE . get_current_user_id() );

			if ( is_array( $done ) ) {
				delete_transient( DILUXONE_USERS_NEXTEND_DONE . get_current_user_id() );
				diluxone_users_nextend_report_draw( $done );
			}

			echo '</div>';
		},
		false,
		'diluxone_users_nextend'
	);

	echo '</div>';
}

/**
 * The same move without JavaScript: every batch in this one request, and
 * back to Tools with the totals.
 */
function diluxone_users_nextend_post(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'diluxone-users' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'diluxone_users_nextend' );

	$allowed = diluxone_users_nextend_network_allowed();
	$run     = diluxone_users_nextend_run(
		! empty( $_POST['dry'] ),
		$allowed && ! empty( $_POST['credentials'] ),
		$allowed && ! empty( $_POST['settings'] )
	);
	$totals  = diluxone_users_nextend_totals( $run );

	set_transient( DILUXONE_USERS_NEXTEND_DONE . get_current_user_id(), $run, HOUR_IN_SECONDS );

	if ( ! empty( $run['dry'] ) ) {
		/* translators: 1: links that would be moved, 2: links read */
		$says = __( 'Nothing was changed: moving would write %1$s of %2$s links.', 'diluxone-users' );
	} else {
		/* translators: 1: links moved, 2: links read */
		$says = __( '%1$s of %2$s links moved.', 'diluxone-users' );
	}

	diluxone_users_tool_done( sprintf( $says, number_format_i18n( $totals['moved'] ), number_format_i18n( $totals['links'] ) ) );
}
add_action( 'admin_post_diluxone_users_nextend', 'diluxone_users_nextend_post' );

/** The notice on Overview, until this person dismisses it. */
function diluxone_users_nextend_home_notice(): void {
	if ( get_user_meta( get_current_user_id(), 'diluxone_users_nextend_dismissed', true ) || ! diluxone_users_nextend_here() ) {
		return;
	}

	$dismiss = wp_nonce_url( add_query_arg( 'action', 'diluxone_users_nextend_dismiss', admin_url( 'admin-post.php' ) ), 'diluxone_users_nextend_dismiss' );

	printf(
		'<div class="du-assistant-invitation du-nextend-notice" data-diluxone-users-nextend-notice><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a> <a href="%5$s">%6$s</a></p></div>',
		esc_html__( 'Nextend Social Login’s links are here.', 'diluxone-users' ),
		esc_html__( 'Move them, and the people who signed in with a social account keep signing in to the same account.', 'diluxone-users' ),
		esc_url( diluxone_users_nextend_tools_url() ),
		esc_html__( 'Move from Nextend Social Login', 'diluxone-users' ),
		esc_url( $dismiss ),
		esc_html__( 'Dismiss', 'diluxone-users' )
	);
}

/** "Dismiss": remembered for this person, and back to Overview. */
function diluxone_users_nextend_dismiss(): void {
	check_admin_referer( 'diluxone_users_nextend_dismiss' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'diluxone-users' ), '', array( 'response' => 403 ) );
	}

	update_user_meta( get_current_user_id(), 'diluxone_users_nextend_dismissed', 1 );

	wp_safe_redirect( admin_url( 'admin.php?page=' . DILUXONE_USERS_MENU ) );
	exit;
}
add_action( 'admin_post_diluxone_users_nextend_dismiss', 'diluxone_users_nextend_dismiss' );

/**
 * One batch, asked by the box: the first starts the run, the next go on with
 * it. Capability and nonce before anything of the request is read.
 */
function diluxone_users_nextend_step(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'diluxone-users' ) ), 403 );
	}

	if ( false === check_ajax_referer( 'diluxone_users_nextend', '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'The page expired. Load it again.', 'diluxone-users' ) ), 403 );
	}

	$key  = DILUXONE_USERS_NEXTEND_RUN . get_current_user_id();
	$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : 'start';

	if ( 'next' === $step ) {
		$run = get_transient( $key );

		if ( ! is_array( $run ) ) {
			wp_send_json_error( array( 'message' => __( 'The run stopped. Start it again: what was already moved stays.', 'diluxone-users' ) ), 409 );
		}
	} else {
		// The ticks are the network's on a network: whoever may not change
		// them gets the links moved and nothing else, whatever was posted.
		$allowed = diluxone_users_nextend_network_allowed();

		$run = diluxone_users_nextend_start(
			! empty( $_POST['dry'] ),
			$allowed && ! empty( $_POST['credentials'] ),
			$allowed && ! empty( $_POST['settings'] )
		);
	}

	$run = diluxone_users_nextend_batch( $run );

	if ( empty( $run['done'] ) ) {
		set_transient( $key, $run, HOUR_IN_SECONDS );
	} else {
		// Kept for the box to draw on the load that follows: counts and
		// providers, never a secret (diluxone_users_nextend_finish()).
		delete_transient( $key );
		set_transient( DILUXONE_USERS_NEXTEND_DONE . get_current_user_id(), $run, HOUR_IN_SECONDS );
	}

	$total = max( 1, (int) $run['total'] );

	wp_send_json_success(
		array(
			'done'    => ! empty( $run['done'] ),
			'percent' => min( 100, (int) floor( 100 * (int) $run['offset'] / $total ) ),
		)
	);
}
add_action( 'wp_ajax_diluxone_users_nextend_step', 'diluxone_users_nextend_step' );

/**
 * The report of a finished run, as the box shows it.
 *
 * @param array<string, mixed> $run
 */
function diluxone_users_nextend_report_html( array $run ): string {
	ob_start();
	diluxone_users_nextend_report_draw( $run );

	return (string) ob_get_clean();
}

/**
 * Prints the report of a finished run.
 *
 * @param array<string, mixed> $run
 */
function diluxone_users_nextend_report_draw( array $run ): void {
	$dry     = ! empty( $run['dry'] );
	$totals  = diluxone_users_nextend_totals( $run );
	$reasons = diluxone_users_nextend_reasons();

	if ( $dry ) {
		diluxone_users_ui_notice( esc_html__( 'Nothing was changed: this is what moving would do.', 'diluxone-users' ) );
	} elseif ( 0 === $totals['moved'] ) {
		diluxone_users_ui_notice( esc_html__( 'There was nothing new to move.', 'diluxone-users' ) );
	}

	echo '<table class="widefat striped diluxone-users-summary du-nextend__result"><thead><tr><th scope="col">' . esc_html__( 'Provider', 'diluxone-users' ) . '</th>';

	foreach ( $reasons as $label ) {
		echo '<th scope="col">' . esc_html( $label ) . '</th>';
	}

	echo '<th scope="col">' . esc_html__( 'What happens to them', 'diluxone-users' ) . '</th></tr></thead><tbody>';

	foreach ( diluxone_users_nextend_report( $run ) as $row ) {
		printf( '<tr data-provider="%1$s"><td>%2$s</td>', esc_attr( (string) $row['provider'] ), esc_html( (string) $row['name'] ) );

		foreach ( array_keys( $reasons ) as $reason ) {
			printf( '<td data-reason="%1$s">%2$s</td>', esc_attr( $reason ), esc_html( number_format_i18n( (int) $row[ $reason ] ) ) );
		}

		printf( '<td>%s</td></tr>', esc_html( (string) $row['outcome'] ) );
	}

	echo '</tbody></table>';

	diluxone_users_nextend_settings_html( (array) $run['changed'], $dry );
	diluxone_users_nextend_credentials_html( (array) $run['brought'], $dry );
}

/**
 * The two settings, before and after.
 *
 * @param array<string, array{before: int, after: int}> $changed
 */
function diluxone_users_nextend_settings_html( array $changed, bool $dry ): void {
	if ( array() === $changed ) {
		return;
	}

	$labels = array(
		'diluxone_users_sso_link_by_email' => __( 'Link accounts by email', 'diluxone-users' ),
		'diluxone_users_sso_register'      => __( 'Create accounts', 'diluxone-users' ),
	);
	$state  = static fn( int $on ): string => $on ? __( 'On', 'diluxone-users' ) : __( 'Off', 'diluxone-users' );

	printf(
		'<table class="widefat striped diluxone-users-summary du-nextend__settings"><thead><tr><th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th></tr></thead><tbody>',
		esc_html__( 'Setting', 'diluxone-users' ),
		esc_html__( 'Before', 'diluxone-users' ),
		$dry ? esc_html__( 'Would be', 'diluxone-users' ) : esc_html__( 'After', 'diluxone-users' )
	);

	foreach ( $changed as $key => $values ) {
		printf(
			'<tr data-setting="%1$s"><td>%2$s</td><td>%3$s</td><td>%4$s</td></tr>',
			esc_attr( $key ),
			esc_html( $labels[ $key ] ?? $key ),
			esc_html( $state( (int) $values['before'] ) ),
			esc_html( $state( (int) $values['after'] ) )
		);
	}

	echo '</tbody></table>';
}

/**
 * Each provider whose credentials came, and what is left to do with it.
 *
 * @param array<int, array{provider: string, name: string, status: string, tenant: bool}> $brought
 */
function diluxone_users_nextend_credentials_html( array $brought, bool $dry ): void {
	$providers = diluxone_users_sso_providers();
	$says      = array(
		'brought'      => $dry ? __( 'Would be brought', 'diluxone-users' ) : __( 'Brought', 'diluxone-users' ),
		'has_own'      => __( 'Not brought: Users+ already has a client ID', 'diluxone-users' ),
		'not_in_users' => __( 'Not brought: Users+ does not have this provider', 'diluxone-users' ),
		'empty'        => __( 'Not brought: Nextend has no secret for it', 'diluxone-users' ),
	);

	foreach ( $brought as $row ) {
		$provider = $row['provider'];

		diluxone_users_ui_section( $row['name'], $says[ $row['status'] ] ?? $row['status'] );

		if ( 'brought' !== $row['status'] || $dry || ! isset( $providers[ $provider ] ) ) {
			continue;
		}

		$address = diluxone_users_sso_redirect_uri( $provider );

		printf(
			'<div class="du-field du-nextend__address"><label class="du-field__label" for="diluxone-users-nextend-%1$s">%2$s</label><input type="text" class="regular-text code" id="diluxone-users-nextend-%1$s" value="%3$s" readonly> <button type="button" class="button" data-diluxone-users-copy="#diluxone-users-nextend-%1$s">%4$s</button></div>',
			esc_attr( $provider ),
			esc_html__( 'Callback address', 'diluxone-users' ),
			esc_attr( $address ),
			esc_html__( 'Copy', 'diluxone-users' )
		);

		echo '<ol class="du-nextend__todo">';

		printf(
			'<li>%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a></li>',
			esc_html__( 'Add this address to the app, at the provider.', 'diluxone-users' ),
			esc_url( (string) $providers[ $provider ]['console'] ),
			esc_html__( 'Open its console', 'diluxone-users' )
		);

		if ( $row['tenant'] ) {
			printf( '<li>%s</li>', esc_html__( 'The app signs in people of one organisation only. Users+ signs in through “common”: in the app, allow accounts in any organisation and personal Microsoft accounts.', 'diluxone-users' ) );
		}

		printf(
			'<li>%1$s <a href="%2$s">%3$s</a></li><li>%4$s</li>',
			esc_html__( 'Run the live test.', 'diluxone-users' ),
			esc_url( diluxone_users_admin_url( 'diluxone-users-social', array( 'tab' => 'providers' ) ) ),
			esc_html__( 'Social login', 'diluxone-users' ),
			esc_html__( 'Turn it on.', 'diluxone-users' )
		);

		echo '</ol>';
	}

	if ( ! $dry ) {
		printf(
			'<p>%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'When the people who use it can sign in here, deactivate Nextend Social Login.', 'diluxone-users' ),
			esc_url( admin_url( 'plugins.php' ) ),
			esc_html__( 'Plugins', 'diluxone-users' )
		);
	}
}

/**
 * Its script, on the screen the box is on.
 *
 * @param string $hook The screen's hook.
 */
function diluxone_users_nextend_assets( string $hook ): void {
	if ( false === strpos( $hook, DILUXONE_USERS_STATUS ) || ! diluxone_users_nextend_here() ) {
		return;
	}

	wp_enqueue_script( 'diluxone-users-migrate', DILUXONE_USERS_URL . 'assets/diluxone-users-migrate.js', array(), diluxone_users_asset_version( 'assets/diluxone-users-migrate.js' ), true );
}
add_action( 'admin_enqueue_scripts', 'diluxone_users_nextend_assets', 20 );
