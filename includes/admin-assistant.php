<?php
/**
 * The setup assistant: Users+ configured one question at a time.
 *
 * Getting from WordPress's own behaviour to the setup a site wants is six or
 * more screens in an order nobody states. The assistant asks the same things
 * in that order, one per step, starting from what the site has, and writes
 * nothing until the person has read the list of what changes and accepted it.
 * It can be run again: a second run starts from the settings the first left.
 *
 * Every step is drawn by the server inside one form posted back to this same
 * screen. The answers of the steps already seen travel in that form as hidden
 * fields, each run through its step's `sanitize` every time it comes back, so
 * moving between steps writes nothing anywhere: no option, no user meta, no
 * transient, no post. Only the review's "Accept" writes, and it writes only
 * the settings whose value changes, through the same rules the screen that
 * owns each one runs (the shared helpers: diluxone_users_login_ways_values(),
 * diluxone_users_register_values(), diluxone_users_2fa_values(),
 * diluxone_users_look_values(), diluxone_users_create_page_for()).
 *
 * An add-on brings a step of its own through `diluxone_users_assistant_steps`
 * and a preset through `diluxone_users_assistant_presets` (docs/extending.md).
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

const DILUXONE_USERS_ASSISTANT = 'diluxone-users-assistant';

/* ── Where it is ───────────────────────────────────────────────────── */

/**
 * Whether the assistant runs from here: a single site, the hub, or Network
 * Admin. Any other site of a network has nothing of its own to set up here.
 */
function diluxone_users_assistant_here(): bool {
	return in_array( diluxone_users_admin_context(), array( 'single', 'hub', 'network' ), true );
}

/**
 * The assistant's address, from wherever it is asked: Network Admin's from
 * Network Admin, the hub's from anywhere else.
 */
function diluxone_users_assistant_url(): string {
	$context = diluxone_users_admin_context();

	if ( 'network' === $context ) {
		return network_admin_url( 'admin.php?page=' . DILUXONE_USERS_ASSISTANT );
	}

	if ( 'single' === $context ) {
		return admin_url( 'admin.php?page=' . DILUXONE_USERS_ASSISTANT );
	}

	return get_admin_url( diluxone_users_hub_site_id(), 'admin.php?page=' . DILUXONE_USERS_ASSISTANT );
}

/** The hub's assistant, for Network Admin's link to the rest. */
function diluxone_users_assistant_hub_url(): string {
	return get_admin_url( diluxone_users_hub_site_id(), 'admin.php?page=' . DILUXONE_USERS_ASSISTANT );
}

/** Where "Leave" goes: Summary, here. */
function diluxone_users_assistant_leave_url(): string {
	return 'network' === diluxone_users_admin_context()
		? network_admin_url( 'admin.php?page=' . DILUXONE_USERS_MENU )
		: admin_url( 'admin.php?page=' . DILUXONE_USERS_MENU );
}

/**
 * The screen, registered with no menu item: the ways in are the "Set up
 * Users+" button on Summary and the invitation.
 */
function diluxone_users_assistant_menu(): void {
	if ( is_network_admin() && ! diluxone_users_scoped_storage_active() ) {
		return;
	}

	$title = __( 'Set up Users+', 'diluxone-users' );

	// No parent: WordPress's way of a screen with an address and no menu item.
	$hook = add_submenu_page( '', $title, $title, diluxone_users_admin_cap(), DILUXONE_USERS_ASSISTANT, 'diluxone_users_screen_assistant' );

	if ( is_string( $hook ) && '' !== $hook ) {
		add_action( 'load-' . $hook, 'diluxone_users_assistant_load' );
	}
}
add_action( 'admin_menu', 'diluxone_users_assistant_menu', 20 );
add_action( 'network_admin_menu', 'diluxone_users_assistant_menu', 20 );

/**
 * Before anything is drawn: the place and the capability, then — on a post —
 * the nonce, and the save when it is the review being accepted.
 */
function diluxone_users_assistant_load(): void {
	if ( ! diluxone_users_assistant_here() || ! current_user_can( diluxone_users_admin_cap() ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'diluxone-users' ), '', array( 'response' => 403 ) );
	}

	// The page is out of the menu, so WordPress cannot find its title there.
	$GLOBALS['title'] = __( 'Set up Users+', 'diluxone-users' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screen's title, which the menu no longer holds.

	add_filter( 'admin_body_class', 'diluxone_users_assistant_body_class' );

	if ( 'POST' !== strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) {
		return;
	}

	check_admin_referer( 'diluxone_users_assistant_step', 'diluxone_users_assistant_step_nonce' );

	if ( 'save' === sanitize_key( wp_unslash( $_POST['diluxone_users_assistant_go'] ?? '' ) ) ) {
		$GLOBALS['diluxone_users_assistant_result'] = diluxone_users_assistant_save_request();
	}
}

/**
 * The class that hides WordPress's menu, toolbar and footer while it is open.
 *
 * @param string $classes The classes already there.
 */
function diluxone_users_assistant_body_class( $classes ): string {
	return (string) $classes . ' diluxone-users-assistant-open';
}

/**
 * Its stylesheet and its script, on its own screen only.
 *
 * @param string $hook The screen's hook.
 */
function diluxone_users_assistant_assets( string $hook ): void {
	if ( false === strpos( $hook, DILUXONE_USERS_ASSISTANT ) ) {
		return;
	}

	wp_enqueue_style( 'diluxone-users-assistant', DILUXONE_USERS_URL . 'assets/diluxone-users-assistant.css', array( 'diluxone-users-admin' ), diluxone_users_asset_version( 'assets/diluxone-users-assistant.css' ) );
	wp_enqueue_script( 'diluxone-users-assistant', DILUXONE_USERS_URL . 'assets/diluxone-users-assistant.js', array(), diluxone_users_asset_version( 'assets/diluxone-users-assistant.js' ), true );
}
add_action( 'admin_enqueue_scripts', 'diluxone_users_assistant_assets', 20 );

/* ── The steps ─────────────────────────────────────────────────────── */

/**
 * The steps that run from here, in order: the plugin's and an add-on's.
 *
 * Each one is `title`, `position`, `scope` ('network', 'hub' or 'site') and
 * the callables `render( array $values )`, `current(): array`,
 * `sanitize( array $posted ): array`, `review( array $values ): array` and
 * `save( array $values ): void`; optionally `pending( array $values ): array`
 * (what is left to do, for `done`), `shown( array $values ): bool` (whether it
 * is asked at all) and `complaint( array $values ): string` (why it cannot be
 * passed yet, '' when it can). `$values` is every step's answers, by step id.
 *
 * @param string $context Where they run, one of diluxone_users_admin_context()'s
 *                        answers; here when left out.
 * @return array<string, array<string, mixed>> Id => step, sorted by position.
 */
function diluxone_users_assistant_steps( string $context = '' ): array {
	/**
	 * Filters the steps of the setup assistant.
	 *
	 * The review and `done` are not steps of this list: they always close it.
	 * A step whose scope is not set from where the assistant runs is left out
	 * (on a network, a `network` step runs in Network Admin and a `hub` one on
	 * the hub). Its `sanitize` is the only thing between what the browser
	 * sends and what its `save` writes.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, array<string, mixed>> $steps Id => step.
	 */
	$steps = (array) apply_filters( 'diluxone_users_assistant_steps', diluxone_users_assistant_own_steps() );
	$clean = array();

	foreach ( $steps as $id => $step ) {
		if ( ! is_string( $id ) || '' === $id || sanitize_key( $id ) !== $id || in_array( $id, array( 'review', 'done' ), true ) || ! is_array( $step ) ) {
			continue;
		}

		if ( ! isset( $step['title'], $step['position'], $step['scope'] ) || ! is_numeric( $step['position'] ) || ! in_array( $step['scope'], array( 'network', 'hub', 'site' ), true ) ) {
			continue;
		}

		foreach ( array( 'render', 'current', 'sanitize', 'review', 'save' ) as $callable ) {
			if ( ! isset( $step[ $callable ] ) || ! is_callable( $step[ $callable ] ) ) {
				continue 2;
			}
		}

		foreach ( array( 'pending', 'shown', 'complaint' ) as $callable ) {
			if ( isset( $step[ $callable ] ) && ! is_callable( $step[ $callable ] ) ) {
				unset( $step[ $callable ] );
			}
		}

		if ( ! diluxone_users_admin_owns( (string) $step['scope'], $context ) ) {
			continue;
		}

		$step['title']    = (string) $step['title'];
		$step['position'] = (float) $step['position'];
		$clean[ $id ]     = $step;
	}

	uasort( $clean, static fn( array $a, array $b ): int => $a['position'] <=> $b['position'] );

	return $clean;
}

/**
 * The plugin's own steps, in the shape an add-on's has.
 *
 * @return array<string, array<string, mixed>>
 */
function diluxone_users_assistant_own_steps(): array {
	$steps = array(
		'start'        => array(
			'title'    => __( 'Where to start', 'diluxone-users' ),
			'position' => 10,
			'scope'    => 'hub',
			'render'   => 'diluxone_users_assistant_render_start',
			'current'  => static fn(): array => array( 'preset' => 'keep' ),
			'sanitize' => 'diluxone_users_assistant_sanitize_start',
			'review'   => static fn( array $values ): array => array(),
			'save'     => static function ( array $values ): void {},
		),
		'ways'         => array(
			'title'    => __( 'How people sign in', 'diluxone-users' ),
			'position' => 20,
			'scope'    => 'hub',
			'render'   => 'diluxone_users_assistant_render_ways',
			'current'  => 'diluxone_users_assistant_current_ways',
			'sanitize' => 'diluxone_users_assistant_sanitize_ways',
			'settings' => 'diluxone_users_assistant_settings_ways',
			'pending'  => 'diluxone_users_assistant_pending_ways',
		),
		'providers'    => array(
			'title'    => __( 'Social buttons', 'diluxone-users' ),
			'position' => 30,
			'scope'    => 'network',
			'render'   => 'diluxone_users_assistant_render_providers',
			'current'  => 'diluxone_users_assistant_current_providers',
			'sanitize' => 'diluxone_users_assistant_sanitize_providers',
			'settings' => 'diluxone_users_assistant_settings_providers',
			'pending'  => 'diluxone_users_assistant_pending_providers',
			// In Network Admin it is where the social buttons are switched on,
			// so it is always asked there; elsewhere only when they are on.
			'shown'    => static fn( array $values ): bool => 'network' === diluxone_users_admin_context() || diluxone_users_assistant_sso_answer( $values ),
		),
		'registration' => array(
			'title'     => __( 'Who can create an account', 'diluxone-users' ),
			'position'  => 40,
			'scope'     => 'hub',
			'render'    => 'diluxone_users_assistant_render_registration',
			'current'   => 'diluxone_users_assistant_current_registration',
			'sanitize'  => 'diluxone_users_assistant_sanitize_registration',
			'settings'  => 'diluxone_users_assistant_settings_registration',
			'complaint' => 'diluxone_users_assistant_complaint_registration',
			'pending'   => static fn( array $values ): array => ! empty( $values['registration']['open'] ) && ! empty( $values['registration']['form'] ) ? diluxone_users_assistant_pending_page( 'diluxone_users_register_page' ) : array(),
		),
		'signin-page'  => array(
			'title'     => __( 'Where people sign in', 'diluxone-users' ),
			'position'  => 50,
			'scope'     => 'hub',
			'render'    => 'diluxone_users_assistant_render_signin_page',
			'current'   => 'diluxone_users_assistant_current_signin_page',
			'sanitize'  => 'diluxone_users_assistant_sanitize_signin_page',
			'settings'  => 'diluxone_users_assistant_settings_signin_page',
			'complaint' => 'diluxone_users_assistant_complaint_signin_page',
			'pending'   => static fn( array $values ): array => diluxone_users_assistant_pending_page( 'diluxone_users_login_page' ),
		),
		'account'      => array(
			'title'     => __( 'The account area', 'diluxone-users' ),
			'position'  => 60,
			'scope'     => 'hub',
			'render'    => 'diluxone_users_assistant_render_account',
			'current'   => 'diluxone_users_assistant_current_account',
			'sanitize'  => 'diluxone_users_assistant_sanitize_account',
			'settings'  => 'diluxone_users_assistant_settings_account',
			'complaint' => 'diluxone_users_assistant_complaint_account',
			'pending'   => static fn( array $values ): array => diluxone_users_assistant_pending_page( 'diluxone_users_account_page' ),
		),
		'second-step'  => array(
			'title'     => __( 'A second step after signing in', 'diluxone-users' ),
			'position'  => 70,
			'scope'     => 'network',
			'render'    => 'diluxone_users_assistant_render_second_step',
			'current'   => static fn(): array => array( 'mode' => (string) diluxone_users_option( 'diluxone_users_2fa_mode' ) ),
			'sanitize'  => static fn( array $posted ): array => array( 'mode' => in_array( $posted['mode'] ?? '', array( 'off', 'optional', 'required' ), true ) ? (string) $posted['mode'] : (string) diluxone_users_option( 'diluxone_users_2fa_mode' ) ),
			'settings'  => 'diluxone_users_assistant_settings_second_step',
			// `required` with nowhere to answer it is refused, unless it is
			// what the site already has: that is written nowhere.
			'complaint' => static fn( array $values ): string => (string) ( $values['second-step']['mode'] ?? 'off' ) !== (string) diluxone_users_option( 'diluxone_users_2fa_mode' ) && false === diluxone_users_2fa_values( (string) ( $values['second-step']['mode'] ?? 'off' ), array() ) ? diluxone_users_2fa_needs_a_surface() : '',
		),
		'look'         => array(
			'title'    => __( 'How it looks', 'diluxone-users' ),
			'position' => 80,
			'scope'    => 'hub',
			'render'   => 'diluxone_users_assistant_render_look',
			'current'  => 'diluxone_users_assistant_current_look',
			'sanitize' => 'diluxone_users_assistant_sanitize_look',
			'settings' => 'diluxone_users_assistant_settings_look',
		),
	);

	/*
	 * The steps that change settings say which, and with which values, in one
	 * callable: the review lists those whose value changes and the save
	 * writes them. A step whose answers are what the site has contributes
	 * nothing, whatever the other steps changed around it.
	 */
	foreach ( $steps as $id => $step ) {
		if ( ! isset( $step['settings'] ) ) {
			continue;
		}

		$settings = $step['settings'];
		$current  = $step['current'];
		$sanitize = $step['sanitize'];

		$steps[ $id ]['review'] = static fn( array $values ): array => diluxone_users_assistant_lines( diluxone_users_assistant_step_settings( $id, $values, $settings, $current, $sanitize ) );
		$steps[ $id ]['save']   = static function ( array $values ) use ( $id, $settings, $current, $sanitize ): void {
			diluxone_users_assistant_write( diluxone_users_assistant_step_settings( $id, $values, $settings, $current, $sanitize ) );
		};

		unset( $steps[ $id ]['settings'] );
	}

	return $steps;
}

/**
 * What one of the plugin's steps writes: nothing while its answers are what
 * the site has; otherwise its settings, cut down to those set from here.
 *
 * @param string                              $id       Step id.
 * @param array<string, array<string, mixed>> $values   Every step's answers.
 * @param callable                            $settings The step's settings( $values ).
 * @param callable                            $current  The step's current().
 * @param callable                            $sanitize The step's sanitize().
 * @return array<string, mixed>
 */
function diluxone_users_assistant_step_settings( string $id, array $values, $settings, $current, $sanitize ): array {
	$mine = (array) ( $values[ $id ] ?? array() );

	if ( diluxone_users_assistant_same( (array) call_user_func( $sanitize, (array) call_user_func( $current ) ), $mine ) ) {
		return array();
	}

	$wanted = call_user_func( $settings, $values );

	return array_filter(
		is_array( $wanted ) ? $wanted : array(),
		static fn( $key ): bool => is_string( $key ) && ( 'users_can_register' === $key ? ! is_multisite() : diluxone_users_option_editable_here( $key ) ),
		ARRAY_FILTER_USE_KEY
	);
}

/**
 * The presets: a preset only fills in the steps, every step can be changed
 * before the review, and a setting it does not name keeps the site's value.
 *
 * @return array<string, array{label: string, description: string, values: array<string, array<string, mixed>>}>
 */
function diluxone_users_assistant_presets(): array {
	$presets = array(
		'keep'                => array(
			'label'       => __( 'Keep what the site has', 'diluxone-users' ),
			'description' => __( 'Every step starts from the settings in force. Nothing changes unless you change it.', 'diluxone-users' ),
			'values'      => array(),
		),
		'wordpress'           => array(
			'label'       => __( 'WordPress as it is', 'diluxone-users' ),
			'description' => __( 'A username and password on wp-login.php, no account area, no second step. Pages already made are not deleted.', 'diluxone-users' ),
			'values'      => array(
				'ways'         => array(
					'method' => 'password',
					'sso'    => 0,
				),
				'registration' => array(
					'open'   => 'auto',
					'form'   => 0,
					'link'   => 0,
					'social' => 0,
				),
				'signin-page'  => array( 'choice' => 'wp' ),
				'account'      => array( 'choice' => 'none' ),
				'second-step'  => array( 'mode' => 'off' ),
			),
		),
		'passwordless'        => array(
			'label'       => __( 'Passwordless', 'diluxone-users' ),
			'description' => __( 'People sign in with a link sent by e-mail, on a sign-in page of the site.', 'diluxone-users' ),
			'values'      => array(
				'ways'        => array(
					'method' => 'link',
					'sso'    => 0,
				),
				'signin-page' => array( 'choice' => 'page' ),
			),
		),
		'passwordless-social' => array(
			'label'       => __( 'Passwordless with Google and Microsoft', 'diluxone-users' ),
			'description' => __( 'A link by e-mail, or a Google or Microsoft account. Passwords are not a way in.', 'diluxone-users' ),
			'values'      => array(
				'ways'        => array(
					'method' => 'link',
					'sso'    => 1,
				),
				'providers'   => array( 'providers' => array( 'google', 'microsoft' ) ),
				'signin-page' => array( 'choice' => 'page' ),
			),
		),
		'members'             => array(
			'label'       => __( 'Members’ site with an account area', 'diluxone-users' ),
			'description' => __( 'People sign up on the site’s own form, sign in with a password or a link, and have an account area. A second step they can turn on.', 'diluxone-users' ),
			'values'      => array(
				'ways'         => array(
					'method' => 'both',
					'sso'    => 0,
				),
				'registration' => array(
					'open'        => 1,
					'form'        => 1,
					'role'        => 'subscriber',
					'page_choice' => 'page',
				),
				'signin-page'  => array( 'choice' => 'page' ),
				'account'      => array( 'choice' => 'page' ),
				'second-step'  => array( 'mode' => 'optional' ),
				'look'         => array( 'look' => 'theme' ),
			),
		),
	);

	/**
	 * Filters the presets of the setup assistant's first step.
	 *
	 * Each one is `label`, `description` and `values`: the answers it fills
	 * in, by step id and then by the step's own keys. An add-on adds a preset
	 * of its own, or fills in its own step in one of the plugin's.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, array<string, mixed>> $presets Id => preset.
	 */
	$presets = (array) apply_filters( 'diluxone_users_assistant_presets', $presets );
	$clean   = array();

	foreach ( $presets as $id => $preset ) {
		if ( ! is_string( $id ) || sanitize_key( $id ) !== $id || ! is_array( $preset ) || ! isset( $preset['label'] ) ) {
			continue;
		}

		$clean[ $id ] = array(
			'label'       => (string) $preset['label'],
			'description' => (string) ( $preset['description'] ?? '' ),
			'values'      => array_filter( (array) ( $preset['values'] ?? array() ), 'is_array' ),
		);
	}

	return $clean;
}

/* ── The answers ───────────────────────────────────────────────────── */

/**
 * What the form brought back: the answers as posted, the step it was on and
 * the button pressed. Nothing at all unless the navigation nonce is valid
 * (diluxone_users_assistant_load() has already refused the request when it is
 * not; this asks again so that nothing here is read without it).
 *
 * @return array{answers: array<string, mixed>, at: string, go: string}
 */
function diluxone_users_assistant_request(): array {
	$nothing = array(
		'answers' => array(),
		'at'      => '',
		'go'      => '',
	);

	if ( 'POST' !== strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) {
		return $nothing;
	}

	$nonce = isset( $_POST['diluxone_users_assistant_step_nonce'] ) && is_string( $_POST['diluxone_users_assistant_step_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['diluxone_users_assistant_step_nonce'] ) ) : '';

	if ( ! wp_verify_nonce( $nonce, 'diluxone_users_assistant_step' ) ) {
		return $nothing;
	}

	return array(
		'answers' => isset( $_POST['diluxone_users_assistant'] ) && is_array( $_POST['diluxone_users_assistant'] ) ? (array) map_deep( wp_unslash( $_POST['diluxone_users_assistant'] ), 'sanitize_text_field' ) : array(),
		'at'      => isset( $_POST['diluxone_users_assistant_at'] ) && is_string( $_POST['diluxone_users_assistant_at'] ) ? sanitize_key( wp_unslash( $_POST['diluxone_users_assistant_at'] ) ) : '',
		'go'      => isset( $_POST['diluxone_users_assistant_go'] ) && is_string( $_POST['diluxone_users_assistant_go'] ) ? sanitize_key( wp_unslash( $_POST['diluxone_users_assistant_go'] ) ) : '',
	);
}

/**
 * The answers that came back in the form, by step, each through its step's
 * sanitize. Only steps the person has seen: each one drawn leaves a `_seen`.
 *
 * @param array<string, array<string, mixed>> $steps The steps.
 * @return array<string, array<string, mixed>>
 */
function diluxone_users_assistant_posted( array $steps ): array {
	$raw    = diluxone_users_assistant_request()['answers'];
	$posted = array();

	foreach ( $steps as $id => $step ) {
		if ( ! isset( $raw[ $id ] ) || ! is_array( $raw[ $id ] ) || empty( $raw[ $id ]['_seen'] ) ) {
			continue;
		}

		$mine = $raw[ $id ];
		unset( $mine['_seen'] );

		$posted[ $id ] = (array) call_user_func( $step['sanitize'], $mine );
	}

	return $posted;
}

/**
 * Every step's answers: what the person answered; else what the preset
 * fills in over what the site has; else what the site has.
 *
 * @param array<string, array<string, mixed>> $steps  The steps.
 * @param array<string, array<string, mixed>> $posted What came back, sanitized.
 * @return array<string, array<string, mixed>>
 */
function diluxone_users_assistant_values( array $steps, array $posted ): array {
	$presets = diluxone_users_assistant_presets();
	$preset  = (string) ( $posted['start']['preset'] ?? 'keep' );
	$fill    = isset( $steps['start'], $presets[ $preset ] ) ? $presets[ $preset ]['values'] : array();
	$values  = array();

	foreach ( $steps as $id => $step ) {
		if ( isset( $posted[ $id ] ) ) {
			$values[ $id ] = $posted[ $id ];
			continue;
		}

		$now = (array) call_user_func( $step['current'] );

		$values[ $id ] = isset( $fill[ $id ] )
			? (array) call_user_func( $step['sanitize'], array_merge( $now, $fill[ $id ] ) )
			: (array) call_user_func( $step['sanitize'], $now );
	}

	return $values;
}

/**
 * The steps that are asked, given the answers so far.
 *
 * @param array<string, array<string, mixed>> $steps  The steps.
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<int, string> Step ids, in order.
 */
function diluxone_users_assistant_shown( array $steps, array $values ): array {
	$shown = array();

	foreach ( $steps as $id => $step ) {
		if ( isset( $step['shown'] ) && ! call_user_func( $step['shown'], $values ) ) {
			continue;
		}

		$shown[] = (string) $id;
	}

	return $shown;
}

/**
 * Why a step cannot be passed yet, or ''.
 *
 * @param array<string, mixed>                $step   The step.
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_complaint( array $step, array $values ): string {
	return isset( $step['complaint'] ) ? (string) call_user_func( $step['complaint'], $values ) : '';
}

/**
 * Two answers, compared as answers: '1' and 1 are the same, and so are two
 * lists with the same entries.
 *
 * @param mixed $a One.
 * @param mixed $b The other.
 */
function diluxone_users_assistant_same( $a, $b ): bool {
	if ( is_array( $a ) || is_array( $b ) ) {
		$a = (array) $a;
		$b = (array) $b;

		if ( array_keys( $a ) !== range( 0, count( $a ) - 1 ) || array_keys( $b ) !== range( 0, count( $b ) - 1 ) ) {
			ksort( $a );
			ksort( $b );

			if ( array_keys( $a ) !== array_keys( $b ) ) {
				return false;
			}

			foreach ( $a as $key => $one ) {
				if ( ! diluxone_users_assistant_same( $one, $b[ $key ] ) ) {
					return false;
				}
			}

			return true;
		}

		$a = array_map( 'strval', array_filter( $a, 'is_scalar' ) );
		$b = array_map( 'strval', array_filter( $b, 'is_scalar' ) );
		sort( $a );
		sort( $b );

		return $a === $b;
	}

	return (string) ( is_bool( $a ) ? (int) $a : $a ) === (string) ( is_bool( $b ) ? (int) $b : $b );
}

/* ── Review, save, what is left ────────────────────────────────────── */

/**
 * The review's lines for a set of settings: only those whose value changes.
 *
 * @param array<string, mixed> $settings Setting => new value.
 * @return array<int, array{key: string, label: string, now: string, new: string}>
 */
function diluxone_users_assistant_lines( array $settings ): array {
	$lines = array();

	foreach ( $settings as $key => $value ) {
		$now = 'users_can_register' === $key ? (int) get_option( 'users_can_register' ) : diluxone_users_option( $key );

		if ( diluxone_users_assistant_is_page( $key ) ? ( -1 !== (int) $value && (int) $now === (int) $value ) || ( -1 === (int) $value && (int) $now > 0 ) : diluxone_users_assistant_same( $now, $value ) ) {
			continue;
		}

		$lines[] = array(
			'key'   => (string) $key,
			'label' => diluxone_users_assistant_label( (string) $key ),
			'now'   => diluxone_users_assistant_word( (string) $key, $now ),
			'new'   => diluxone_users_assistant_word( (string) $key, $value ),
		);
	}

	return $lines;
}

/**
 * Writes the settings whose value changes, through the plugin's own save:
 * the same checks of type and of place every screen's save goes through.
 * A page of -1 is a page to create, or the one already chosen.
 *
 * @param array<string, mixed> $settings Setting => new value.
 * @return array<int, string> The settings written.
 */
function diluxone_users_assistant_write( array $settings ): array {
	$written = array();
	$pages   = false;

	foreach ( diluxone_users_assistant_lines( $settings ) as $line ) {
		$key   = $line['key'];
		$value = $settings[ $key ];

		if ( 'users_can_register' === $key ) {
			if ( ! is_multisite() ) {
				update_option( 'users_can_register', (int) $value );
				$written[] = $key;
			}

			continue;
		}

		if ( ! diluxone_users_option_editable_here( $key ) ) {
			continue;
		}

		if ( diluxone_users_assistant_is_page( $key ) && -1 === (int) $value ) {
			if ( ! is_wp_error( diluxone_users_create_page_for( $key ) ) ) {
				$written[] = $key;
			}

			continue;
		}

		diluxone_users_save_options( array( $key => $value ) );
		$written[] = $key;
		$pages     = $pages || diluxone_users_assistant_is_page( $key );
	}

	// A page changed, and with it the addresses under it.
	if ( $pages ) {
		diluxone_users_delete_option( 'diluxone_users_rewrite_version' );
	}

	return $written;
}

/**
 * Whether a setting holds one of the plugin's pages.
 *
 * @param string $key Setting.
 */
function diluxone_users_assistant_is_page( string $key ): bool {
	return isset( diluxone_users_page_roles()[ $key ] );
}

/**
 * The name of a setting, in the review.
 *
 * @param string $key Setting.
 */
function diluxone_users_assistant_label( string $key ): string {
	$labels = array(
		'diluxone_users_login_method'   => __( 'Ways in', 'diluxone-users' ),
		'diluxone_users_sso_login'      => __( 'Social buttons', 'diluxone-users' ),
		'diluxone_users_wp_screens'     => __( 'wp-login.php', 'diluxone-users' ),
		'users_can_register'            => __( 'WordPress’s registration form', 'diluxone-users' ),
		'diluxone_users_register_form'  => __( 'The site’s registration form', 'diluxone-users' ),
		'diluxone_users_login_register' => __( 'An account made by the e-mail link', 'diluxone-users' ),
		'diluxone_users_sso_register'   => __( 'An account made by a social button', 'diluxone-users' ),
		'diluxone_users_login_role'     => __( 'Role of a new account', 'diluxone-users' ),
		'diluxone_users_register_page'  => __( 'Registration page', 'diluxone-users' ),
		'diluxone_users_login_page'     => __( 'Sign-in page', 'diluxone-users' ),
		'diluxone_users_account_page'   => __( 'Account page', 'diluxone-users' ),
		'diluxone_users_2fa_mode'       => __( 'Second step', 'diluxone-users' ),
		'diluxone_users_2fa_methods'    => __( 'Ways of sending the code', 'diluxone-users' ),
		'diluxone_users_styles'         => __( 'The plugin’s stylesheet', 'diluxone-users' ),
		'diluxone_users_colors_theme'   => __( 'Colours', 'diluxone-users' ),
		'diluxone_users_style_accent'   => __( 'Accent colour', 'diluxone-users' ),
	);

	return $labels[ $key ] ?? $key;
}

/**
 * A setting's value, in words.
 *
 * @param string $key   Setting.
 * @param mixed  $value Its value.
 */
function diluxone_users_assistant_word( string $key, $value ): string {
	$on_off = static fn( $v ): string => (int) $v ? __( 'On', 'diluxone-users' ) : __( 'Off', 'diluxone-users' );

	switch ( $key ) {
		case 'diluxone_users_login_method':
			$words = array(
				'password' => __( 'A username and password', 'diluxone-users' ),
				'link'     => __( 'A link by e-mail', 'diluxone-users' ),
				'both'     => __( 'A password or a link by e-mail', 'diluxone-users' ),
			);

			return $words[ (string) $value ] ?? (string) $value;
		case 'diluxone_users_sso_login':
			return (int) $value ? __( 'Shown', 'diluxone-users' ) : __( 'Not shown', 'diluxone-users' );
		case 'diluxone_users_wp_screens':
			return 'wp' === $value ? __( 'Kept as a second sign-in screen', 'diluxone-users' ) : __( 'Sends people to the sign-in page', 'diluxone-users' );
		case 'diluxone_users_login_role':
			$roles = diluxone_users_register_roles();

			return $roles[ (string) $value ] ?? (string) $value;
		case 'diluxone_users_register_page':
		case 'diluxone_users_login_page':
		case 'diluxone_users_account_page':
			if ( -1 === (int) $value ) {
				return sprintf(
					/* translators: %s: the title of the page to be created */
					__( 'A new page, “%s”', 'diluxone-users' ),
					diluxone_users_page_roles()[ $key ]['title']
				);
			}

			return (int) $value > 0 ? (string) get_the_title( (int) $value ) : __( 'None', 'diluxone-users' );
		case 'diluxone_users_2fa_mode':
			$words = diluxone_users_assistant_2fa_modes();

			return $words[ (string) $value ]['title'] ?? (string) $value;
		case 'diluxone_users_2fa_methods':
			$offered = diluxone_users_2fa_methods_offered();
			$names   = array_map( static fn( $m ): string => (string) ( $offered[ (string) $m ]['label'] ?? $m ), (array) $value );

			return array() === $names ? __( 'None', 'diluxone-users' ) : implode( ', ', $names );
		case 'diluxone_users_styles':
			return (int) $value ? __( 'Loaded', 'diluxone-users' ) : __( 'Not loaded: the site styles the forms', 'diluxone-users' );
		case 'diluxone_users_colors_theme':
			return (int) $value ? __( 'The theme’s', 'diluxone-users' ) : __( 'The plugin’s palette', 'diluxone-users' );
		case 'diluxone_users_style_accent':
			foreach ( diluxone_users_accent_palette() as $color ) {
				if ( strtolower( $color['color'] ) === strtolower( (string) $value ) ) {
					return $color['name'];
				}
			}

			return '' === (string) $value ? __( 'None', 'diluxone-users' ) : (string) $value;
		default:
			return $on_off( $value );
	}
}

/**
 * Accepting the review: the nonce, then the capability and the place, then
 * — only then — what was posted, every step sanitized again, each one's
 * `save` in order. Nothing is written when any step still has a complaint or
 * when nothing changes.
 *
 * @return array{state: string, values: array<string, array<string, mixed>>, shown: array<int, string>, step?: string}
 *         state: 'saved', 'nothing' or 'refused'.
 */
function diluxone_users_assistant_save_request(): array {
	check_admin_referer( 'diluxone_users_assistant_save', 'diluxone_users_assistant_save_nonce' );

	if ( ! diluxone_users_assistant_here() || ! current_user_can( diluxone_users_admin_cap() ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'diluxone-users' ), '', array( 'response' => 403 ) );
	}

	$steps  = diluxone_users_assistant_steps();
	$values = diluxone_users_assistant_values( $steps, diluxone_users_assistant_posted( $steps ) );
	$shown  = diluxone_users_assistant_shown( $steps, $values );
	$lines  = 0;

	foreach ( $shown as $id ) {
		if ( '' !== diluxone_users_assistant_complaint( $steps[ $id ], $values ) ) {
			return array(
				'state'  => 'refused',
				'values' => $values,
				'shown'  => $shown,
				'step'   => $id,
			);
		}

		$lines += count( diluxone_users_assistant_review_lines( $steps[ $id ], $values ) );
	}

	if ( 0 === $lines ) {
		return array(
			'state'  => 'nothing',
			'values' => $values,
			'shown'  => $shown,
		);
	}

	foreach ( $shown as $id ) {
		call_user_func( $steps[ $id ]['save'], $values );
	}

	return array(
		'state'  => 'saved',
		'values' => $values,
		'shown'  => $shown,
	);
}

/**
 * One step's review lines, only those that change.
 *
 * @param array<string, mixed>                $step   The step.
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<int, array{key: string, label: string, now: string, new: string}>
 */
function diluxone_users_assistant_review_lines( array $step, array $values ): array {
	$lines = array();

	foreach ( (array) call_user_func( $step['review'], $values ) as $line ) {
		if ( ! is_array( $line ) || ! isset( $line['label'] ) ) {
			continue;
		}

		$now = (string) ( $line['now'] ?? '' );
		$new = (string) ( $line['new'] ?? '' );

		if ( $now === $new ) {
			continue;
		}

		$lines[] = array(
			'key'   => (string) ( $line['key'] ?? $line['label'] ),
			'label' => (string) $line['label'],
			'now'   => $now,
			'new'   => $new,
		);
	}

	return $lines;
}

/**
 * What is left to do once the assistant is done, each with where it is done.
 *
 * @param array<string, array<string, mixed>> $steps  The steps.
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @param array<int, string>                  $shown  The steps asked.
 * @return array<int, array{label: string, url: string}>
 */
function diluxone_users_assistant_pending( array $steps, array $values, array $shown ): array {
	$items = array();

	foreach ( $shown as $id ) {
		if ( isset( $steps[ $id ]['pending'] ) ) {
			foreach ( (array) call_user_func( $steps[ $id ]['pending'], $values ) as $item ) {
				if ( is_array( $item ) && isset( $item['label'], $item['url'] ) ) {
					$items[] = array(
						'label' => (string) $item['label'],
						'url'   => (string) $item['url'],
					);
				}
			}
		}
	}

	// On the hub, what the preset would have set that is the network's.
	if ( 'hub' === diluxone_users_admin_context() ) {
		$presets = diluxone_users_assistant_presets();
		$fill    = $presets[ (string) ( $values['start']['preset'] ?? 'keep' ) ]['values'] ?? array();

		foreach ( diluxone_users_assistant_steps( 'network' ) as $id => $step ) {
			if ( ! isset( $fill[ $id ] ) ) {
				continue;
			}

			$now  = (array) call_user_func( $step['current'] );
			$want = (array) call_user_func( $step['sanitize'], array_merge( $now, $fill[ $id ] ) );

			if ( diluxone_users_assistant_same( (array) call_user_func( $step['sanitize'], $now ), $want ) ) {
				continue;
			}

			$items[] = array(
				'label' => sprintf(
					/* translators: %s: the title of a step of the assistant, e.g. "Social buttons" */
					__( '%s: what the preset asks for is the network’s, and is answered in Network Admin’s assistant.', 'diluxone-users' ),
					(string) $step['title']
				),
				'url'   => is_multisite() && current_user_can( DILUXONE_USERS_NETWORK_CAP ) ? network_admin_url( 'admin.php?page=' . DILUXONE_USERS_ASSISTANT ) : '',
			);
		}
	}

	// E-mail that has never been seen to go out, while something sends it.
	$mails = diluxone_users_login_has_link() || ( 'off' !== (string) diluxone_users_option( 'diluxone_users_2fa_mode' ) && in_array( 'email', array_map( 'strval', (array) diluxone_users_option( 'diluxone_users_2fa_methods' ) ), true ) );

	if ( $mails && 'ok' !== diluxone_users_mail_status()['state'] ) {
		$items[] = array(
			'label' => __( 'Send a test e-mail: sign-in links and codes go out by e-mail, and this site has not been seen to send one yet.', 'diluxone-users' ),
			'url'   => diluxone_users_admin_url( DILUXONE_USERS_STATUS, array( 'tab' => 'tools' ) ),
		);
	}

	return $items;
}

/**
 * A chosen page that is not published, as something left to do.
 *
 * @param string $option The page's setting.
 * @return array<int, array{label: string, url: string}>
 */
function diluxone_users_assistant_pending_page( string $option ): array {
	$page = (int) diluxone_users_option( $option );

	if ( $page <= 0 || 'publish' === get_post_status( $page ) ) {
		return array();
	}

	return array(
		array(
			'label' => sprintf(
				/* translators: %s: the page's title */
				__( 'Publish the page “%s”: until it is, nobody can reach it.', 'diluxone-users' ),
				get_the_title( $page )
			),
			'url'   => (string) get_edit_post_link( $page, 'raw' ),
		),
	);
}

/* ── The screen ────────────────────────────────────────────────────── */

/** Draws the step the person is on, or the review, or `done`. */
function diluxone_users_screen_assistant(): void {
	$steps  = diluxone_users_assistant_steps();
	$result = $GLOBALS['diluxone_users_assistant_result'] ?? null;
	$error  = '';

	// Nothing of it without a valid navigation nonce (checked on load too).
	$request = diluxone_users_assistant_request();
	$posted  = diluxone_users_assistant_posted( $steps );
	$at      = $request['at'];
	$go      = $request['go'];

	// Leaving the first step is choosing a preset: what the steps after it
	// were filled in with before is filled in again from the new one.
	if ( 'start' === $at && 'next' === $go ) {
		$posted = array_intersect_key( $posted, array( 'start' => true ) );
	}

	$values = diluxone_users_assistant_values( $steps, $posted );
	$shown  = diluxone_users_assistant_shown( $steps, $values );
	$order  = array_merge( $shown, array( 'review' ) );
	$here   = in_array( $at, $order, true ) ? $at : (string) reset( $order );

	if ( is_array( $result ) ) {
		$values = $result['values'];
		$shown  = $result['shown'];
		$here   = 'refused' === $result['state'] ? (string) ( $result['step'] ?? 'review' ) : 'done';
		$error  = 'refused' === $result['state'] ? diluxone_users_assistant_complaint( $steps[ $here ] ?? array(), $values ) : '';
	} elseif ( 'next' === $go && isset( $steps[ $here ] ) ) {
		$error = diluxone_users_assistant_complaint( $steps[ $here ], $values );

		if ( '' === $error ) {
			$here = $order[ (int) array_search( $here, $order, true ) + 1 ] ?? 'review';
		}
	} elseif ( 'back' === $go ) {
		$here = $order[ max( 0, (int) array_search( $here, $order, true ) - 1 ) ];
	}

	echo '<div class="wrap diluxone-users-admin du-assistant">';

	printf(
		'<p class="du-assistant__top"><strong>%1$s</strong> <a class="du-assistant__leave" data-diluxone-users-leave href="%2$s">%3$s</a></p>',
		esc_html( diluxone_users_plugin_name() ),
		esc_url( diluxone_users_assistant_leave_url() ),
		esc_html__( 'Leave', 'diluxone-users' )
	);

	if ( 'network' === diluxone_users_admin_context() ) {
		printf(
			'<p class="du-assistant__elsewhere" data-diluxone-users-hub-assistant>%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'Network Admin sets what is the network’s: the social providers and the second step. How people sign in, register and what they see is the main site’s.', 'diluxone-users' ),
			esc_url( diluxone_users_assistant_hub_url() ),
			esc_html__( 'Set up the main site →', 'diluxone-users' )
		);
	}

	if ( 'done' === $here && is_array( $result ) ) {
		diluxone_users_assistant_render_done( $steps, $result );
		echo '</div>';

		return;
	}

	$position = (int) array_search( $here, $order, true );
	$forward  = array(
		'value' => 'next',
		'label' => __( 'Next', 'diluxone-users' ),
	);

	printf(
		'<form method="post" class="du-assistant__form" action="%s">',
		esc_url( diluxone_users_assistant_url() )
	);

	wp_nonce_field( 'diluxone_users_assistant_step', 'diluxone_users_assistant_step_nonce' );
	printf( '<input type="hidden" name="diluxone_users_assistant_at" value="%s">', esc_attr( $here ) );

	// The answers of the steps already seen, as they stand; the step on
	// screen draws its own.
	foreach ( $posted as $id => $answers ) {
		if ( $id !== $here ) {
			diluxone_users_assistant_hidden( 'diluxone_users_assistant[' . $id . ']', $answers + array( '_seen' => 1 ) );
		}
	}

	printf(
		'<p class="du-assistant__count">%s</p>',
		esc_html(
			sprintf(
				/* translators: 1: the step's number, 2: how many there are */
				__( 'Step %1$d of %2$d', 'diluxone-users' ),
				$position + 1,
				count( $order )
			)
		)
	);

	if ( 'review' === $here ) {
		$forward = array(
			'value' => 'save',
			'label' => diluxone_users_assistant_render_review( $steps, $values, $shown )
				? __( 'Accept and save', 'diluxone-users' )
				: __( 'Accept', 'diluxone-users' ),
		);
	} else {
		$step = $steps[ $here ];

		printf(
			'<section class="du-assistant__step" data-diluxone-users-step="%1$s"><h1>%2$s</h1>',
			esc_attr( $here ),
			esc_html( (string) $step['title'] )
		);

		if ( '' !== $error ) {
			printf( '<div class="notice notice-error inline" data-diluxone-users-complaint><p>%s</p></div>', esc_html( $error ) );
		}

		printf( '<input type="hidden" name="diluxone_users_assistant[%s][_seen]" value="1">', esc_attr( $here ) );

		call_user_func( $step['render'], $values );

		echo '</section>';
	}

	// The way forward comes first, so Enter in a field goes forward, never
	// back; the stylesheet puts Back on the left, where it is read first.
	printf(
		'<p class="du-assistant__nav"><button type="submit" class="button button-primary du-assistant__forward" name="diluxone_users_assistant_go" value="%1$s">%2$s</button>',
		esc_attr( $forward['value'] ),
		esc_html( $forward['label'] )
	);

	if ( $position > 0 ) {
		printf( ' <button type="submit" class="button du-assistant__back" name="diluxone_users_assistant_go" value="back" formnovalidate>%s</button>', esc_html__( 'Back', 'diluxone-users' ) );
	}

	echo '</p></form></div>';
}

/**
 * Opens a block the script shows only while an answer is one of some values.
 *
 * Without the script it is always on screen: what it holds is never required
 * while it would be hidden, and never changes what is saved then.
 *
 * @param string             $step The step id.
 * @param string             $key  The answer's key.
 * @param array<int, string> $is   The values it is shown with.
 * @param string             $tag  The element.
 */
function diluxone_users_assistant_when( string $step, string $key, array $is, string $tag = 'div' ): void {
	printf(
		'<%1$s class="du-assistant__when" data-diluxone-users-when="%2$s" data-diluxone-users-when-is="%3$s">',
		tag_escape( $tag ),
		esc_attr( 'diluxone_users_assistant[' . $step . '][' . $key . ']' ),
		esc_attr( implode( ' ', $is ) )
	);
}

/**
 * Answers as hidden fields, lists and all.
 *
 * @param string $name  The field's name so far.
 * @param mixed  $value The answer.
 */
function diluxone_users_assistant_hidden( string $name, $value ): void {
	if ( is_array( $value ) ) {
		if ( array() === $value ) {
			printf( '<input type="hidden" name="%s" value="">', esc_attr( $name ) );
		}

		foreach ( $value as $key => $one ) {
			diluxone_users_assistant_hidden( $name . '[' . ( is_int( $key ) ? '' : $key ) . ']', $one );
		}

		return;
	}

	printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $name ), esc_attr( (string) $value ) );
}

/**
 * The review: what changes, each with the value now and the new one, and the
 * pages that will be created. "Accept", drawn where Next is on every other
 * step, is the one button that writes.
 *
 * @param array<string, array<string, mixed>> $steps  The steps.
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @param array<int, string>                  $shown  The steps asked.
 * @return bool Whether anything changes.
 */
function diluxone_users_assistant_render_review( array $steps, array $values, array $shown ): bool {
	$lines = array();

	foreach ( $shown as $id ) {
		$lines = array_merge( $lines, diluxone_users_assistant_review_lines( $steps[ $id ], $values ) );
	}

	echo '<section class="du-assistant__step" data-diluxone-users-step="review">';
	printf( '<h1>%s</h1>', esc_html__( 'What changes', 'diluxone-users' ) );

	// The network's switch is not changed from the hub: the review never
	// says the buttons will be on (or off) when it is not this save's to do.
	if ( diluxone_users_assistant_sso_waits( $values ) ) {
		printf(
			'<div class="notice notice-info inline" data-diluxone-users-waits-network><p>%s</p></div>',
			empty( $values['ways']['sso'] )
				? esc_html__( 'Social buttons: they stay on, since they are switched for the whole network, in Network Admin. Where is listed when you are done.', 'diluxone-users' )
				: esc_html__( 'Social buttons: they wait for Network Admin, where they are switched on for the whole network. Until then they are not shown. Where is listed when you are done.', 'diluxone-users' )
		);
	}

	if ( array() === $lines ) {
		// Accepting still answers, and says the same: nothing is written.
		printf( '<p data-diluxone-users-nothing>%s</p></section>', esc_html__( 'Nothing to change: every answer is what the site already has.', 'diluxone-users' ) );
		wp_nonce_field( 'diluxone_users_assistant_save', 'diluxone_users_assistant_save_nonce' );

		return false;
	}

	printf(
		'<table class="widefat striped du-assistant__review"><thead><tr><th>%1$s</th><th>%2$s</th><th>%3$s</th></tr></thead><tbody>',
		esc_html__( 'Setting', 'diluxone-users' ),
		esc_html__( 'Now', 'diluxone-users' ),
		esc_html__( 'Becomes', 'diluxone-users' )
	);

	foreach ( $lines as $line ) {
		printf(
			'<tr data-diluxone-users-line="%1$s"><th scope="row">%2$s</th><td>%3$s</td><td>%4$s</td></tr>',
			esc_attr( $line['key'] ),
			esc_html( $line['label'] ),
			esc_html( $line['now'] ),
			esc_html( $line['new'] )
		);
	}

	echo '</tbody></table></section>';

	wp_nonce_field( 'diluxone_users_assistant_save', 'diluxone_users_assistant_save_nonce' );

	return true;
}

/**
 * The end: what was saved, and what is left to do, each with its link.
 *
 * @param array<string, array<string, mixed>> $steps  The steps.
 * @param array<string, mixed>                $result The save's result.
 */
function diluxone_users_assistant_render_done( array $steps, array $result ): void {
	$items = diluxone_users_assistant_pending( $steps, (array) $result['values'], (array) $result['shown'] );

	echo '<section class="du-assistant__step" data-diluxone-users-step="done">';
	printf( '<h1>%s</h1>', esc_html__( 'Done', 'diluxone-users' ) );
	printf(
		'<p data-diluxone-users-result="%1$s">%2$s</p>',
		esc_attr( (string) $result['state'] ),
		'nothing' === $result['state']
			? esc_html__( 'Nothing to change: nothing was written.', 'diluxone-users' )
			: esc_html__( 'Saved. Every screen of Users+ now shows these answers.', 'diluxone-users' )
	);

	if ( array() === $items ) {
		printf( '<p data-diluxone-users-nothing-left>%s</p>', esc_html__( 'Nothing is left to do.', 'diluxone-users' ) );
	} else {
		printf( '<h2>%s</h2><ul class="du-assistant__left">', esc_html__( 'What is left to do', 'diluxone-users' ) );

		foreach ( $items as $item ) {
			// A place this person cannot open is named, not linked.
			if ( '' === $item['url'] ) {
				printf( '<li data-diluxone-users-pending>%s</li>', esc_html( $item['label'] ) );
				continue;
			}

			printf(
				'<li data-diluxone-users-pending>%1$s <a href="%2$s">%3$s</a></li>',
				esc_html( $item['label'] ),
				esc_url( $item['url'] ),
				esc_html__( 'Do it →', 'diluxone-users' )
			);
		}

		echo '</ul>';
	}

	printf(
		'<p><a class="button button-primary" href="%1$s">%2$s</a></p></section>',
		esc_url( diluxone_users_assistant_leave_url() ),
		esc_html__( 'Back to Users+', 'diluxone-users' )
	);
}

/**
 * A group of cards for one answer.
 *
 * @param string                                   $step    Step id.
 * @param string                                   $key     The answer's key.
 * @param string|array<int, string>                $current The answer now: a value, or the values ticked.
 * @param array<int|string, array<string, string>> $choices Value => title and help.
 * @param string                                   $type    'radio' or 'checkbox'.
 */
function diluxone_users_assistant_cards( string $step, string $key, $current, array $choices, string $type = 'radio' ): void {
	printf( '<div class="du-choices" data-diluxone-users-answer="%s">', esc_attr( $key ) );

	foreach ( $choices as $value => $choice ) {
		diluxone_users_ui_choice(
			array(
				'type'    => $type,
				'name'    => 'diluxone_users_assistant[' . $step . '][' . $key . ']' . ( 'checkbox' === $type ? '[]' : '' ),
				'value'   => (string) $value,
				'title'   => (string) $choice['title'],
				'help'    => (string) ( $choice['help'] ?? '' ),
				'state'   => (string) ( $choice['state'] ?? '' ),
				'checked' => 'checkbox' === $type ? in_array( (string) $value, array_map( 'strval', (array) $current ), true ) : ( is_array( $current ) ? '' : $current ) === (string) $value,
			)
		);
	}

	echo '</div>';
}

/**
 * A drop-down of the site's pages, the ones not yet published included.
 *
 * @param string $name     Field name.
 * @param int    $selected The page chosen.
 */
function diluxone_users_assistant_pages_select( string $name, int $selected ): void {
	$pages = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 100,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);

	// The page chosen is always among them, however many pages come first.
	if ( $selected > 0 && ! in_array( $selected, array_map( static fn( WP_Post $p ): int => (int) $p->ID, $pages ), true ) ) {
		$chosen = get_post( $selected );

		if ( $chosen instanceof WP_Post && 'page' === $chosen->post_type ) {
			array_unshift( $pages, $chosen );
		}
	}

	printf( '<select name="%s" data-diluxone-users-page-select>', esc_attr( $name ) );
	printf( '<option value="0">%s</option>', esc_html__( '— Choose a page —', 'diluxone-users' ) );

	foreach ( $pages as $page ) {
		printf(
			'<option value="%1$d"%2$s>%3$s%4$s</option>',
			(int) $page->ID,
			selected( $selected, (int) $page->ID, false ),
			esc_html( get_the_title( $page ) ),
			'publish' === $page->post_status ? '' : esc_html( ' (' . $page->post_status . ')' )
		);
	}

	echo '</select>';
}

/**
 * A page answer, read back: a page of this site the person can edit, or 0.
 *
 * @param mixed $page What was posted.
 */
function diluxone_users_assistant_page_id( $page ): int {
	$page = absint( is_scalar( $page ) ? $page : 0 );

	return $page > 0 && 'page' === get_post_type( $page ) && current_user_can( 'edit_post', $page ) ? $page : 0;
}

/* ── start ──────────────────────────────────────────────────────────── */

/**
 * The presets, as cards.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_start( array $values ): void {
	echo '<p>' . esc_html__( 'A preset fills in the steps after this one. Every step can still be changed, and nothing is saved until you accept the review.', 'diluxone-users' ) . '</p>';

	$choices = array();

	foreach ( diluxone_users_assistant_presets() as $id => $preset ) {
		$choices[ $id ] = array(
			'title' => $preset['label'],
			'help'  => $preset['description'],
		);
	}

	diluxone_users_assistant_cards( 'start', 'preset', (string) ( $values['start']['preset'] ?? 'keep' ), $choices );
}

/**
 * The preset chosen, one of the presets.
 *
 * @param array<string, mixed> $posted What was posted.
 * @return array{preset: string}
 */
function diluxone_users_assistant_sanitize_start( array $posted ): array {
	$preset = sanitize_key( (string) ( $posted['preset'] ?? 'keep' ) );

	return array( 'preset' => isset( diluxone_users_assistant_presets()[ $preset ] ) ? $preset : 'keep' );
}

/* ── ways ───────────────────────────────────────────────────────────── */

/** @return array{method: string, sso: int} */
function diluxone_users_assistant_current_ways(): array {
	return array(
		'method' => diluxone_users_login_method(),
		'sso'    => (int) (bool) diluxone_users_option( 'diluxone_users_sso_login' ),
	);
}

/**
 * @param array<string, mixed> $posted What was posted.
 * @return array{method: string, sso: int}
 */
function diluxone_users_assistant_sanitize_ways( array $posted ): array {
	$method = sanitize_key( (string) ( $posted['method'] ?? '' ) );

	return array(
		'method' => in_array( $method, array( 'password', 'link', 'both' ), true ) ? $method : diluxone_users_login_method(),
		'sso'    => empty( $posted['sso'] ) ? 0 : 1,
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_ways( array $values ): void {
	$ways = $values['ways'];

	printf( '<h2>%s</h2>', esc_html__( 'With what do people who have an account sign in?', 'diluxone-users' ) );
	diluxone_users_assistant_cards(
		'ways',
		'method',
		(string) $ways['method'],
		array(
			'password' => array(
				'title' => __( 'A username and password', 'diluxone-users' ),
				'help'  => __( 'What WordPress does.', 'diluxone-users' ),
			),
			'link'     => array(
				'title' => __( 'A link by e-mail', 'diluxone-users' ),
				'help'  => __( 'No password: a single-use link to their address.', 'diluxone-users' ),
			),
			'both'     => array(
				'title' => __( 'Either', 'diluxone-users' ),
				'help'  => __( 'A password, or a link when they would rather not type one.', 'diluxone-users' ),
			),
		)
	);

	printf( '<h2>%s</h2>', esc_html__( 'Buttons to sign in with a Google or Microsoft account?', 'diluxone-users' ) );
	diluxone_users_assistant_cards(
		'ways',
		'sso',
		(string) $ways['sso'],
		array(
			'0' => array( 'title' => __( 'No', 'diluxone-users' ) ),
			'1' => array(
				'title' => __( 'Yes', 'diluxone-users' ),
				'help'  => __( 'Each provider is set up on Social login.', 'diluxone-users' ),
			),
		)
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, int|string>
 */
function diluxone_users_assistant_settings_ways( array $values ): array {
	$method = (string) $values['ways']['method'];
	$ways   = 'both' === $method ? array( 'password', 'link' ) : array( $method );

	return diluxone_users_login_ways_values( $ways, ! empty( $values['ways']['sso'] ) );
}

/**
 * On the hub, the social buttons answered otherwise than the network has
 * them: that switch is changed in Network Admin.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<int, array{label: string, url: string}>
 */
function diluxone_users_assistant_pending_ways( array $values ): array {
	if ( ! diluxone_users_assistant_sso_waits( $values ) ) {
		return array();
	}

	return array(
		array(
			'label' => empty( $values['ways']['sso'] )
				? __( 'Turn the social buttons off in Network Admin › Social login: they are the network’s, and stay on until then.', 'diluxone-users' )
				: __( 'Turn the social buttons on in Network Admin › Social login: they are the network’s, and are not shown until then.', 'diluxone-users' ),
			'url'   => diluxone_users_assistant_network_social_url(),
		),
	);
}

/* ── providers ──────────────────────────────────────────────────────── */

/**
 * Google and Microsoft: the two the presets name. Each with its state.
 *
 * @return array<string, string> Id => name.
 */
function diluxone_users_assistant_providers(): array {
	$names = array();

	foreach ( diluxone_users_sso_providers() as $id => $provider ) {
		if ( in_array( $id, array( 'google', 'microsoft' ), true ) ) {
			$names[ (string) $id ] = (string) $provider['name'];
		}
	}

	return $names;
}

/**
 * The social buttons' switch and the providers set up. The switch is the
 * network's: on a network it is asked here, in Network Admin, and only here
 * written; on a single site `ways` asks and writes it.
 *
 * @return array{sso: int, providers: array<int, string>}
 */
function diluxone_users_assistant_current_providers(): array {
	return array(
		'sso'       => (int) (bool) diluxone_users_option( 'diluxone_users_sso_login' ),
		'providers' => array_values( array_filter( array_keys( diluxone_users_assistant_providers() ), 'diluxone_users_sso_configured' ) ),
	);
}

/**
 * @param array<string, mixed> $posted What was posted.
 * @return array{sso: int, providers: array<int, string>}
 */
function diluxone_users_assistant_sanitize_providers( array $posted ): array {
	$known = array_keys( diluxone_users_assistant_providers() );

	return array(
		// Social login's own check: on or off, nothing else.
		'sso'       => array_key_exists( 'sso', $posted ) ? (int) ! empty( $posted['sso'] ) : (int) (bool) diluxone_users_option( 'diluxone_users_sso_login' ),
		'providers' => array_values( array_intersect( $known, array_map( 'strval', (array) ( $posted['providers'] ?? array() ) ) ) ),
	);
}

/**
 * Whether the answers have the social buttons on: Network Admin's switch
 * there, `ways`'s answer on a single site and on the hub.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_sso_answer( array $values ): bool {
	if ( 'network' === diluxone_users_admin_context() ) {
		return ! empty( $values['providers']['sso'] ?? diluxone_users_option( 'diluxone_users_sso_login' ) );
	}

	return ! empty( $values['ways']['sso'] ?? diluxone_users_option( 'diluxone_users_sso_login' ) );
}

/**
 * Whether the social buttons are answered on the hub, where the network's
 * switch is read and never written, and the answer differs from it.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_sso_waits( array $values ): bool {
	return 'hub' === diluxone_users_admin_context()
		&& isset( $values['ways']['sso'] )
		&& (bool) $values['ways']['sso'] !== (bool) diluxone_users_option( 'diluxone_users_sso_login' );
}

/**
 * Network Admin's Social login, for whoever can open it; '' for anybody else.
 */
function diluxone_users_assistant_network_social_url(): string {
	return is_multisite() && current_user_can( DILUXONE_USERS_NETWORK_CAP ) ? network_admin_url( 'admin.php?page=diluxone-users-social' ) : '';
}

/**
 * What the providers step writes: the switch, in Network Admin only.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, int>
 */
function diluxone_users_assistant_settings_providers( array $values ): array {
	if ( 'network' !== diluxone_users_admin_context() ) {
		return array();
	}

	return array( 'diluxone_users_sso_login' => empty( $values['providers']['sso'] ) ? 0 : 1 );
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_providers( array $values ): void {
	if ( 'network' === diluxone_users_admin_context() ) {
		printf( '<h2>%s</h2>', esc_html__( 'Buttons to sign in with a Google or Microsoft account, on every site of the network?', 'diluxone-users' ) );
		diluxone_users_assistant_cards(
			'providers',
			'sso',
			(string) (int) ! empty( $values['providers']['sso'] ),
			array(
				'0' => array( 'title' => __( 'No', 'diluxone-users' ) ),
				'1' => array( 'title' => __( 'Yes', 'diluxone-users' ) ),
			)
		);
		printf( '<h2>%s</h2>', esc_html__( 'Which providers', 'diluxone-users' ) );
	}

	echo '<p>' . esc_html__( 'Tick the ones the buttons should offer. Nothing is set up here: what a provider needs is entered on Social login, and the ones left to set up are listed at the end.', 'diluxone-users' ) . '</p>';

	$choices = array();

	foreach ( diluxone_users_assistant_providers() as $id => $name ) {
		$set            = diluxone_users_sso_configured( $id );
		$choices[ $id ] = array(
			'title' => $name,
			'state' => $set ? 'active' : 'pending',
			'help'  => $set ? __( 'Set up.', 'diluxone-users' ) : __( 'Not set up yet.', 'diluxone-users' ),
		);
	}

	diluxone_users_assistant_cards( 'providers', 'providers', (array) $values['providers']['providers'], $choices, 'checkbox' );
}

/**
 * Each ticked provider that is not set up.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<int, array{label: string, url: string}>
 */
function diluxone_users_assistant_pending_providers( array $values ): array {
	$items = array();
	$names = diluxone_users_assistant_providers();

	// With the buttons off, a provider ticked is shown nowhere.
	if ( ! diluxone_users_assistant_sso_answer( $values ) ) {
		return $items;
	}

	foreach ( (array) ( $values['providers']['providers'] ?? array() ) as $id ) {
		if ( isset( $names[ $id ] ) && ! diluxone_users_sso_configured( (string) $id ) ) {
			$items[] = array(
				/* translators: %s: provider name, e.g. Google */
				'label' => sprintf( __( 'Set up %s: its button appears once it is.', 'diluxone-users' ), $names[ $id ] ),
				'url'   => diluxone_users_admin_url( 'diluxone-users-social', array( 'provider' => (string) $id ) ),
			);
		}
	}

	return $items;
}

/* ── registration ───────────────────────────────────────────────────── */

/** @return array<string, int|string> */
function diluxone_users_assistant_current_registration(): array {
	$wp     = is_multisite() ? (int) diluxone_users_network_takes_accounts() : (int) (bool) get_option( 'users_can_register' );
	$form   = (int) (bool) diluxone_users_option( 'diluxone_users_register_form' );
	$link   = (int) (bool) diluxone_users_option( 'diluxone_users_login_register' );
	$social = (int) (bool) diluxone_users_option( 'diluxone_users_sso_register' );
	$page   = (int) diluxone_users_option( 'diluxone_users_register_page' );

	return array(
		'open'        => (int) ( $wp || $form || $link || $social ),
		'wp'          => $wp,
		'form'        => $form,
		'link'        => $link,
		'social'      => $social,
		'role'        => (string) diluxone_users_option( 'diluxone_users_login_role' ),
		'page_choice' => $page > 0 ? 'choose' : 'create',
		'page'        => $page,
	);
}

/**
 * @param array<string, mixed> $posted What was posted.
 * @return array<string, int|string>
 */
function diluxone_users_assistant_sanitize_registration( array $posted ): array {
	$now  = diluxone_users_assistant_current_registration();
	$bit  = static fn( string $key ): int => empty( $posted[ $key ] ) ? 0 : 1;
	$wp   = is_multisite() ? (int) $now['wp'] : $bit( 'wp' );
	$role = sanitize_key( (string) ( $posted['role'] ?? $now['role'] ) );
	$open = $posted['open'] ?? 0;

	$values = array(
		'wp'     => $wp,
		'form'   => $bit( 'form' ),
		'link'   => $bit( 'link' ),
		'social' => $bit( 'social' ),
		// Only a role the screen would offer; the save asks again.
		'role'   => isset( diluxone_users_register_roles()[ $role ] ) ? $role : (string) $now['role'],
	);

	// A preset's "open while any door is": closed when it shut them all.
	$values['open'] = 'auto' === $open ? (int) ( $values['wp'] || $values['form'] || $values['link'] || $values['social'] ) : ( empty( $open ) ? 0 : 1 );

	$choice = (string) ( $posted['page_choice'] ?? 'create' );
	$page   = diluxone_users_assistant_page_id( $posted['page'] ?? 0 );

	// A preset's "the one chosen, or create it".
	if ( 'page' === $choice ) {
		$page   = (int) $now['page'];
		$choice = $page > 0 ? 'choose' : 'create';
	}

	$values['page_choice'] = in_array( $choice, array( 'create', 'choose' ), true ) ? $choice : 'create';
	$values['page']        = $page;

	return $values;
}

/**
 * Which of the plugin's doors are offered, given how people sign in.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, bool>
 */
function diluxone_users_assistant_registration_offered( array $values ): array {
	$method = (string) ( $values['ways']['method'] ?? diluxone_users_login_method() );
	$sso    = ! empty( $values['ways']['sso'] ?? diluxone_users_option( 'diluxone_users_sso_login' ) );

	return array(
		'wp'     => ! is_multisite() && 'link' !== $method,
		'form'   => true,
		'link'   => 'password' !== $method,
		'social' => $sso,
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_registration( array $values ): void {
	$reg     = $values['registration'];
	$offered = diluxone_users_assistant_registration_offered( $values );

	diluxone_users_assistant_cards(
		'registration',
		'open',
		(string) $reg['open'],
		array(
			'0' => array(
				'title' => __( 'Nobody: accounts are made by an administrator', 'diluxone-users' ),
			),
			'1' => array(
				'title' => __( 'Anybody can create an account', 'diluxone-users' ),
				'help'  => __( 'With at least one of the ways below.', 'diluxone-users' ),
			),
		)
	);

	// What follows is asked only of a site open to registration.
	diluxone_users_assistant_when( 'registration', 'open', array( '1' ) );

	printf( '<h2>%s</h2>', esc_html__( 'How, when it is open', 'diluxone-users' ) );

	$doors = array(
		'form'   => array(
			'title' => __( 'The site’s own registration form', 'diluxone-users' ),
			'help'  => __( 'On a page of the site, with the fields you ask for.', 'diluxone-users' ),
		),
		'wp'     => array( 'title' => __( 'WordPress’s registration form', 'diluxone-users' ) ),
		'link'   => array( 'title' => __( 'The e-mail link makes the account of somebody new', 'diluxone-users' ) ),
		'social' => array( 'title' => __( 'A social button makes the account of somebody new', 'diluxone-users' ) ),
	);

	echo '<div class="du-choices">';

	foreach ( $doors as $key => $door ) {
		if ( empty( $offered[ $key ] ) ) {
			continue;
		}

		diluxone_users_ui_choice(
			array(
				'type'    => 'checkbox',
				'name'    => 'diluxone_users_assistant[registration][' . $key . ']',
				'value'   => '1',
				'title'   => $door['title'],
				'help'    => $door['help'] ?? '',
				'checked' => ! empty( $reg[ $key ] ),
			)
		);
	}

	echo '</div>';

	// A door the answers above do not offer keeps what it has.
	foreach ( $doors as $key => $door ) {
		if ( empty( $offered[ $key ] ) && ! empty( $reg[ $key ] ) && ( 'wp' !== $key || ! is_multisite() ) ) {
			printf( '<input type="hidden" name="diluxone_users_assistant[registration][%1$s]" value="%2$d">', esc_attr( $key ), (int) $reg[ $key ] );
		}
	}

	diluxone_users_assistant_when( 'registration', 'form', array( '1' ) );
	printf( '<h2>%s</h2>', esc_html__( 'The site’s registration form, on which page', 'diluxone-users' ) );
	diluxone_users_assistant_page_choice( 'registration', 'page_choice', (string) $reg['page_choice'], (int) $reg['page'], array() );
	echo '</div>';

	printf( '<h2><label for="du-assistant-role">%s</label></h2>', esc_html__( 'A new account gets the role', 'diluxone-users' ) );
	echo '<select id="du-assistant-role" name="diluxone_users_assistant[registration][role]">';

	foreach ( diluxone_users_register_roles() as $role => $name ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $role ), selected( (string) $reg['role'], $role, false ), esc_html( $name ) );
	}

	echo '</select></div>';
}

/**
 * The cards of a page answer: create one, or choose one of the site's.
 *
 * @param string                               $step     Step id.
 * @param string                               $key      The answer's key.
 * @param string                               $choice   The answer now.
 * @param int                                  $page     The page chosen.
 * @param array<string, array<string, string>> $before   Cards drawn before these.
 */
function diluxone_users_assistant_page_choice( string $step, string $key, string $choice, int $page, array $before ): void {
	echo '<div class="du-choices" data-diluxone-users-answer="' . esc_attr( $key ) . '">';

	$cards = $before + array(
		'create' => array(
			'title' => __( 'Create the page', 'diluxone-users' ),
			'help'  => __( 'A new page, published when you accept the review.', 'diluxone-users' ),
		),
		'choose' => array( 'title' => __( 'Use a page the site has', 'diluxone-users' ) ),
	);

	foreach ( $cards as $value => $card ) {
		diluxone_users_ui_choice(
			array(
				'name'    => 'diluxone_users_assistant[' . $step . '][' . $key . ']',
				'value'   => (string) $value,
				'title'   => $card['title'],
				'help'    => $card['help'] ?? '',
				'checked' => $choice === (string) $value,
			)
		);
	}

	// The list of pages, right under the card it belongs to.
	diluxone_users_assistant_when( $step, $key, array( 'choose' ), 'p' );
	diluxone_users_assistant_pages_select( 'diluxone_users_assistant[' . $step . '][page]', $page );
	echo '</p></div>';
}

/**
 * Open with no way to register is not an answer; nor is a page to use that
 * was not picked. The answer the site already has always is.
 *
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_complaint_registration( array $values ): string {
	$reg = $values['registration'];

	// The answer the site has is written nowhere, so it is not refused either:
	// a site open only through a door the other answers no longer offer keeps
	// it as it is, rather than being stopped here.
	if ( diluxone_users_assistant_same( diluxone_users_assistant_sanitize_registration( diluxone_users_assistant_current_registration() ), $reg ) ) {
		return '';
	}

	if ( ! empty( $reg['open'] ) && false === diluxone_users_assistant_settings_registration( $values ) ) {
		return diluxone_users_register_needs_one();
	}

	// On the hub, while the network's switch is off, the social buttons are no
	// way in: open only through them is open to nobody until Network Admin
	// turns them on.
	if ( ! empty( $reg['open'] ) && ! empty( $reg['social'] ) && 'hub' === diluxone_users_admin_context() && ! diluxone_users_option( 'diluxone_users_sso_login' ) ) {
		$offered = diluxone_users_assistant_registration_offered( $values );

		if ( empty( $reg['wp'] ) && empty( $reg['form'] ) && ( empty( $offered['link'] ) || empty( $reg['link'] ) ) ) {
			return __( 'The social buttons are off for the whole network until Network Admin turns them on, and until then nobody can create an account with them. Tick another way too, or close registration.', 'diluxone-users' );
		}
	}

	if ( ! empty( $reg['open'] ) && ! empty( $reg['form'] ) && 'choose' === $reg['page_choice'] && (int) $reg['page'] <= 0 ) {
		return __( 'Choose the page, or create one.', 'diluxone-users' );
	}

	return '';
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, int|string>|false
 */
function diluxone_users_assistant_settings_registration( array $values ) {
	$reg     = $values['registration'];
	$offered = diluxone_users_assistant_registration_offered( $values );
	$keys    = array(
		'form'   => 'diluxone_users_register_form',
		'link'   => 'diluxone_users_login_register',
		'social' => 'diluxone_users_sso_register',
	);
	$doors   = array();

	foreach ( $keys as $answer => $key ) {
		// Closed shuts every door; open touches the ones offered, and shuts
		// any door the answer shuts, offered or not.
		if ( empty( $reg['open'] ) || ! empty( $offered[ $answer ] ) || empty( $reg[ $answer ] ) ) {
			$doors[ $key ] = (int) $reg[ $answer ];
		}
	}

	$form = ! empty( $reg['open'] ) && ! empty( $reg['form'] );
	$page = $form && 'choose' === $reg['page_choice'] ? (int) $reg['page'] : null;

	$settings = diluxone_users_register_values( ! empty( $reg['open'] ), $doors, ! empty( $offered['wp'] ) || is_multisite() ? (int) $reg['wp'] : 0, $page, (string) $reg['role'] );

	if ( false !== $settings && $form && 'create' === $reg['page_choice'] ) {
		$settings['diluxone_users_register_page'] = -1;
	}

	// WordPress's form is left as it is where it is not offered.
	if ( false !== $settings && empty( $offered['wp'] ) && ! empty( $reg['open'] ) ) {
		unset( $settings['users_can_register'] );
	}

	return $settings;
}

/* ── signin-page ────────────────────────────────────────────────────── */

/** @return array{choice: string, page: int} */
function diluxone_users_assistant_current_signin_page(): array {
	$page = (int) diluxone_users_option( 'diluxone_users_login_page' );

	if ( $page > 0 ) {
		return array(
			'choice' => 'choose',
			'page'   => $page,
		);
	}

	return array(
		'choice' => diluxone_users_door_on() ? 'own' : 'wp',
		'page'   => 0,
	);
}

/**
 * @param array<string, mixed> $posted What was posted.
 * @return array{choice: string, page: int}
 */
function diluxone_users_assistant_sanitize_signin_page( array $posted ): array {
	$choice = sanitize_key( (string) ( $posted['choice'] ?? '' ) );
	$page   = diluxone_users_assistant_page_id( $posted['page'] ?? 0 );

	// A preset's "the one chosen, or create it": a page of its own is a page.
	if ( 'page' === $choice ) {
		$now = diluxone_users_assistant_current_signin_page();

		return 'wp' === $now['choice']
			? array(
				'choice' => 'create',
				'page'   => 0,
			)
			: $now;
	}

	if ( 'own' === $choice && ! diluxone_users_door_on() ) {
		$choice = '';
	}

	return array(
		'choice' => in_array( $choice, array( 'wp', 'own', 'create', 'choose' ), true ) ? $choice : '',
		'page'   => $page,
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_signin_page( array $values ): void {
	$answer   = $values['signin-page'];
	$password = 'link' !== (string) ( $values['ways']['method'] ?? diluxone_users_login_method() );
	$before   = array();

	if ( $password ) {
		$before['wp'] = array(
			'title' => __( 'Keep wp-login.php', 'diluxone-users' ),
			'help'  => __( 'WordPress’s own screen, as it is.', 'diluxone-users' ),
		);
	} else {
		echo '<p>' . esc_html__( 'With only the e-mail link, people sign in on a page of the site: wp-login.php has no form for it.', 'diluxone-users' ) . '</p>';
	}

	if ( diluxone_users_door_on() ) {
		$before['own'] = array(
			'title' => __( 'Keep the page of its own', 'diluxone-users' ),
			'help'  => sprintf(
				/* translators: %s: the address */
				__( 'As it is, at %s.', 'diluxone-users' ),
				diluxone_users_door_url()
			),
		);
	}

	echo '<div data-diluxone-users-needs-answer>';
	diluxone_users_assistant_page_choice( 'signin-page', 'choice', (string) $answer['choice'], (int) $answer['page'], $before );
	echo '</div>';
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_complaint_signin_page( array $values ): string {
	$answer = $values['signin-page'];
	$link   = 'link' === (string) ( $values['ways']['method'] ?? diluxone_users_login_method() );

	if ( '' === $answer['choice'] || ( 'wp' === $answer['choice'] && $link ) || ( 'choose' === $answer['choice'] && (int) $answer['page'] <= 0 ) ) {
		return __( 'Choose the page people sign in on, or create one.', 'diluxone-users' );
	}

	return '';
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, int>
 */
function diluxone_users_assistant_settings_signin_page( array $values ): array {
	$answer = $values['signin-page'];

	switch ( $answer['choice'] ) {
		case 'wp':
			return array( 'diluxone_users_login_page' => 0 );
		case 'create':
			return array( 'diluxone_users_login_page' => -1 );
		case 'choose':
			return array( 'diluxone_users_login_page' => (int) $answer['page'] );
		default:
			return array();
	}
}

/* ── account ────────────────────────────────────────────────────────── */

/** @return array{choice: string, page: int} */
function diluxone_users_assistant_current_account(): array {
	$page = (int) diluxone_users_option( 'diluxone_users_account_page' );

	return array(
		'choice' => $page > 0 ? 'choose' : 'none',
		'page'   => $page,
	);
}

/**
 * @param array<string, mixed> $posted What was posted.
 * @return array{choice: string, page: int}
 */
function diluxone_users_assistant_sanitize_account( array $posted ): array {
	$choice = sanitize_key( (string) ( $posted['choice'] ?? 'none' ) );

	if ( 'page' === $choice ) {
		$now = diluxone_users_assistant_current_account();

		return 'none' === $now['choice']
			? array(
				'choice' => 'create',
				'page'   => 0,
			)
			: $now;
	}

	return array(
		'choice' => in_array( $choice, array( 'none', 'create', 'choose' ), true ) ? $choice : 'none',
		'page'   => diluxone_users_assistant_page_id( $posted['page'] ?? 0 ),
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_account( array $values ): void {
	echo '<p>' . esc_html__( 'A page where people see and change their own details, their sessions and their second step.', 'diluxone-users' ) . '</p>';

	diluxone_users_assistant_page_choice(
		'account',
		'choice',
		(string) $values['account']['choice'],
		(int) $values['account']['page'],
		array(
			'none' => array(
				'title' => __( 'None', 'diluxone-users' ),
				'help'  => __( 'People keep WordPress’s profile screen.', 'diluxone-users' ),
			),
		)
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_complaint_account( array $values ): string {
	return 'choose' === $values['account']['choice'] && (int) $values['account']['page'] <= 0
		? __( 'Choose the page, or create one.', 'diluxone-users' )
		: '';
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, int>
 */
function diluxone_users_assistant_settings_account( array $values ): array {
	$answer = $values['account'];

	switch ( $answer['choice'] ) {
		case 'create':
			return array( 'diluxone_users_account_page' => -1 );
		case 'choose':
			return array( 'diluxone_users_account_page' => (int) $answer['page'] );
		default:
			return array( 'diluxone_users_account_page' => 0 );
	}
}

/* ── second-step ────────────────────────────────────────────────────── */

/** @return array<string, array{title: string, help: string}> */
function diluxone_users_assistant_2fa_modes(): array {
	return array(
		'off'      => array(
			'title' => __( 'Off', 'diluxone-users' ),
			'help'  => __( 'Signing in is one step, as WordPress does it.', 'diluxone-users' ),
		),
		'optional' => array(
			'title' => __( 'Optional', 'diluxone-users' ),
			'help'  => __( 'Each person can turn on a code by e-mail for their own account.', 'diluxone-users' ),
		),
		'required' => array(
			'title' => __( 'Required', 'diluxone-users' ),
			'help'  => __( 'Everybody it applies to is asked for a code after signing in.', 'diluxone-users' ),
		),
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_second_step( array $values ): void {
	diluxone_users_assistant_cards( 'second-step', 'mode', (string) $values['second-step']['mode'], diluxone_users_assistant_2fa_modes() );
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, mixed>
 */
function diluxone_users_assistant_settings_second_step( array $values ): array {
	$settings = diluxone_users_2fa_values( (string) $values['second-step']['mode'], array_map( 'strval', (array) diluxone_users_option( 'diluxone_users_2fa_methods' ) ) );

	return false === $settings ? array() : $settings;
}

/* ── look ───────────────────────────────────────────────────────────── */

/** @return array{look: string, accent: string} */
function diluxone_users_assistant_current_look(): array {
	$styles = (bool) diluxone_users_option( 'diluxone_users_styles' );
	$theme  = (bool) diluxone_users_option( 'diluxone_users_colors_theme' );

	return array(
		'look'   => ! $styles ? 'site' : ( $theme ? 'theme' : 'own' ),
		'accent' => strtolower( (string) diluxone_users_option( 'diluxone_users_style_accent' ) ),
	);
}

/**
 * @param array<string, mixed> $posted What was posted.
 * @return array{look: string, accent: string}
 */
function diluxone_users_assistant_sanitize_look( array $posted ): array {
	$look   = sanitize_key( (string) ( $posted['look'] ?? '' ) );
	$now    = diluxone_users_assistant_current_look();
	$accent = strtolower( (string) ( $posted['accent'] ?? $now['accent'] ) );
	$colors = array_map( static fn( array $c ): string => strtolower( $c['color'] ), diluxone_users_accent_palette() );

	return array(
		'look'   => in_array( $look, array( 'theme', 'own', 'site' ), true ) ? $look : $now['look'],
		'accent' => in_array( $accent, $colors, true ) || $accent === $now['accent'] ? $accent : $now['accent'],
	);
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 */
function diluxone_users_assistant_render_look( array $values ): void {
	diluxone_users_assistant_cards(
		'look',
		'look',
		(string) $values['look']['look'],
		array(
			'theme' => array(
				'title' => __( 'The theme’s colours', 'diluxone-users' ),
				'help'  => __( 'The forms are drawn by the plugin in the colours of the theme.', 'diluxone-users' ),
			),
			'own'   => array(
				'title' => __( 'The plugin’s palette', 'diluxone-users' ),
				'help'  => __( 'The forms are drawn by the plugin in an accent you pick below.', 'diluxone-users' ),
			),
			'site'  => array(
				'title' => __( 'No stylesheet', 'diluxone-users' ),
				'help'  => __( 'The site styles the forms itself.', 'diluxone-users' ),
			),
		)
	);

	diluxone_users_assistant_when( 'look', 'look', array( 'own' ) );
	printf( '<h2>%s</h2>', esc_html__( 'The accent, with the plugin’s palette', 'diluxone-users' ) );

	// Each one with its colour on it, as on the Design screen.
	echo '<div class="du-swatches" data-diluxone-users-answer="accent">';

	foreach ( diluxone_users_accent_palette() as $color ) {
		$hex = strtolower( (string) $color['color'] );

		diluxone_users_ui_swatch( 'diluxone_users_assistant[look][accent]', $hex, (string) $color['name'], $hex === (string) $values['look']['accent'] );
	}

	echo '</div></div>';
}

/**
 * @param array<string, array<string, mixed>> $values Every step's answers.
 * @return array<string, int|string>
 */
function diluxone_users_assistant_settings_look( array $values ): array {
	$look     = (string) $values['look']['look'];
	$settings = diluxone_users_look_values( $look, (string) $values['look']['accent'] );

	if ( 'own' !== $look || '' === (string) $settings['diluxone_users_style_accent'] ) {
		unset( $settings['diluxone_users_style_accent'] );
	}

	return $settings;
}

/* ── Summary's button and invitation ───────────────────────────────── */

/** Whether the plugin has no setting saved, here. */
function diluxone_users_assistant_nothing_saved(): bool {
	foreach ( array_keys( diluxone_users_option_defaults() ) as $key ) {
		if ( null !== diluxone_users_raw_get( (string) $key, null ) ) {
			return false;
		}
	}

	return true;
}

/** The "Set up Users+" button, and while nothing is saved the invitation. */
function diluxone_users_assistant_summary(): void {
	if ( ! diluxone_users_assistant_here() || ! current_user_can( diluxone_users_admin_cap() ) ) {
		return;
	}

	$button = sprintf(
		'<a class="button button-primary" data-diluxone-users-assistant href="%1$s">%2$s</a>',
		esc_url( diluxone_users_assistant_url() ),
		esc_html__( 'Set up Users+', 'diluxone-users' )
	);

	if ( diluxone_users_assistant_nothing_saved() && ! get_user_meta( get_current_user_id(), 'diluxone_users_assistant_dismissed', true ) ) {
		$dismiss = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'diluxone_users_assistant_dismiss',
					'where'  => 'network' === diluxone_users_admin_context() ? 'network' : 'site',
				),
				admin_url( 'admin-post.php' )
			),
			'diluxone_users_assistant_dismiss'
		);

		printf(
			'<div class="du-assistant-invitation" data-diluxone-users-invitation><p><strong>%1$s</strong> %2$s</p><p>%3$s <a href="%4$s" data-diluxone-users-dismiss>%5$s</a></p></div>',
			esc_html__( 'Nothing is set up yet.', 'diluxone-users' ),
			esc_html__( 'The assistant asks how people sign in, register and what they see, one question at a time, and saves nothing until you accept what changes.', 'diluxone-users' ),
			wp_kses( $button, diluxone_users_allowed_html() ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'diluxone-users' )
		);

		// The invitation's button is the one: the standing one comes back
		// once it is dismissed or something is saved.
		return;
	}

	printf( '<p class="du-assistant-button">%s</p>', wp_kses( $button, diluxone_users_allowed_html() ) );
}

/** "Dismiss": remembered for this person, and back to Summary. */
function diluxone_users_assistant_dismiss(): void {
	check_admin_referer( 'diluxone_users_assistant_dismiss' );

	$network = 'network' === sanitize_key( wp_unslash( $_GET['where'] ?? '' ) ) && is_multisite();

	// Not diluxone_users_admin_cap(): admin-post.php is never Network Admin as
	// WordPress sees it, so that helper would always answer manage_options
	// here. The link says where it came from, and the same rule is applied.
	if ( ! current_user_can( $network ? DILUXONE_USERS_NETWORK_CAP : 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'diluxone-users' ), '', array( 'response' => 403 ) );
	}

	update_user_meta( get_current_user_id(), 'diluxone_users_assistant_dismissed', 1 );

	wp_safe_redirect( $network ? network_admin_url( 'admin.php?page=' . DILUXONE_USERS_MENU ) : admin_url( 'admin.php?page=' . DILUXONE_USERS_MENU ) );
	exit;
}
add_action( 'admin_post_diluxone_users_assistant_dismiss', 'diluxone_users_assistant_dismiss' );
