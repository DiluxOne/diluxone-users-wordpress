<?php
/**
 * Who gets an account, and how. A screen of its own, right above Access.
 *
 * It was a tab of the Access screen for a while, on the argument that the two
 * questions are asked at the same moment and share half their settings. They
 * do share them, and a person looking for either one still had to read both:
 * one summary for the door and the account, one list of messages for signing
 * in and for registering. So registration is a screen again, with its own
 * summary and its own sentences, and Access is left with signing in.
 *
 * The question is asked in two steps, because that is how it is thought
 * about. First: does this site let people in at all, or does an administrator
 * make every account? Then, and only then: through which doors — the e-mail
 * link can create the account, a social account can, the site's own form can,
 * WordPress's own form can, and none of them excludes another. Four tick
 * boxes on their own could not say the first thing: a site with all four shut
 * and a site that has decided nobody registers look identical, and the second
 * is a decision while the first is a state somebody arrived at.
 *
 * There is no switch behind that first answer. It is read off the doors —
 * open is "at least one of them is" — because a switch of its own would be a
 * second thing to say the same thing, and the day the two disagree the site
 * behaves like one of them and shows the other.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

/** The Registration screen. */
function diluxone_users_screen_registration(): void {
	diluxone_users_screen_panels( 'diluxone-users-register', diluxone_users_screens()['diluxone-users-register'] );
}

/** Its tabs: the state, who can register, and what registering says. */
function diluxone_users_register_panels(): void {
	diluxone_users_register_panel(
		'diluxone-users-register',
		'summary',
		array(
			'label'    => __( 'Summary', 'diluxone-users' ),
			'position' => 0,
			'render'   => 'diluxone_users_screen_register_summary',
			'form'     => false,
		)
	);

	diluxone_users_register_panel(
		'diluxone-users-register',
		'who',
		array(
			'label'    => __( 'Who can register', 'diluxone-users' ),
			'position' => 10,
			'render'   => 'diluxone_users_screen_register',
			'save'     => 'diluxone_users_screen_register_save',
		)
	);

	// The limit on new accounts is the network's, on a network: saved in
	// Network Admin (diluxone_users_panel_scopes()), and shown on the hub,
	// where the rest of registering is, without a way to change it.
	diluxone_users_register_panel(
		'diluxone-users-register',
		'limits',
		array(
			'label'    => __( 'Limits', 'diluxone-users' ),
			'position' => 20,
			'render'   => 'diluxone_users_screen_register_limits',
			'save'     => 'diluxone_users_register_limits_save',
		)
	);

	if ( diluxone_users_scoped_storage_active() ) {
		diluxone_users_register_panel(
			'diluxone-users-register',
			'limits-hub',
			array(
				'label'    => __( 'Limits', 'diluxone-users' ),
				'position' => 20,
				'render'   => 'diluxone_users_screen_register_limits',
				'form'     => false,
			)
		);
	}
}
add_action( 'diluxone_users_register_panels', 'diluxone_users_register_panels' );

/**
 * Saves the limit on new accounts an hour.
 *
 * Through diluxone_users_save_options(), which writes it only where it may be
 * written: on a network, in Network Admin, and never from the hub.
 */
function diluxone_users_register_limits_save(): void {
	check_admin_referer( 'diluxone_users_panel_diluxone-users-register', 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	if ( ! isset( $_POST['diluxone_users_register_hourly_cap'] ) || ! is_scalar( $_POST['diluxone_users_register_hourly_cap'] ) ) {
		return;
	}

	diluxone_users_save_options(
		array(
			'diluxone_users_register_hourly_cap' => absint( wp_unslash( $_POST['diluxone_users_register_hourly_cap'] ) ),
		)
	);
}

/**
 * The limit on new accounts an hour: a number to change, or, on the hub, the
 * network's number and the way to where it is changed.
 */
function diluxone_users_screen_register_limits(): void {
	$here = diluxone_users_option_editable_here( 'diluxone_users_register_hourly_cap' );

	diluxone_users_intro(
		__( 'However many addresses a script uses, it cannot create more accounts than this in an hour. Each address is also limited to a few new accounts an hour on its own. People who already have an account are never stopped by either.', 'diluxone-users' )
	);

	diluxone_users_ui_section( __( 'New accounts', 'diluxone-users' ) );

	diluxone_users_ui_number(
		array(
			'label'    => __( 'New accounts an hour, at most', 'diluxone-users' ),
			'name'     => 'diluxone_users_register_hourly_cap',
			'value'    => (string) diluxone_users_register_hourly_cap(),
			'min'      => 0,
			'disabled' => ! $here,
			'help'     => __( 'Through every way of creating one together: the registration form, the e-mail link and social sign-in. Past it, a new account waits until the hour is over, and the activity log says it happened. 0 is no limit.', 'diluxone-users' ),
		)
	);

	if ( ! $here ) {
		$url = diluxone_users_admin_url( 'diluxone-users-register', array( 'tab' => 'limits' ) );

		echo '<p class="description">';
		echo esc_html__( 'One limit for every site of the network, set in Network Admin.', 'diluxone-users' );

		if ( diluxone_users_admin_can_open( 'network' ) ) {
			printf( ' <a href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Change it there', 'diluxone-users' ) );
		}

		echo '</p>';
	}
}

/**
 * The old address of the tab this screen was, sent here.
 *
 * Registration was Access's tab, `page=diluxone-users-login&tab=register`,
 * and a bookmark or a link written down somewhere still says so. Without this
 * it would open Access's first tab, which says nothing about registering. The
 * address is only compared with two fixed strings and the target is built
 * from the screen's slug, so nothing from the request travels on; nothing is
 * written either, so there is no request to forge. Only for whoever could
 * open the screen it is sent to.
 */
function diluxone_users_register_old_address(): void {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

	if ( 'GET' !== $method || ! current_user_can( diluxone_users_admin_cap() ) ) {
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- an address compared with two fixed strings to send it to the screen it became; nothing from it is used and nothing is written.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	// phpcs:enable

	if ( 'diluxone-users-login' !== $page || 'register' !== $tab ) {
		return;
	}

	wp_safe_redirect( diluxone_users_admin_url( 'diluxone-users-register', array( 'tab' => 'who' ) ) );
	exit;
}
add_action( 'admin_init', 'diluxone_users_register_old_address' );
// Network Admin has no Access screen, so WordPress stops the old address
// before admin_init runs; the redirect is asked there too: as a page refused
// up to 7.1, and as a page that does not exist since 7.2.
add_action( 'admin_page_access_denied', 'diluxone_users_register_old_address' );
add_action( 'wp_admin_page_not_found', 'diluxone_users_register_old_address' );

/**
 * The doors into an account that are open right now, named.
 *
 * WordPress's own form is read through `get_option()` and not copied into an
 * option of the plugin's: it is WordPress's switch, and while the plugin has
 * it locked shut that read already answers 0. Empty means nobody creates an
 * account by themselves, which is the whole of the first question this
 * screen asks and the one fact its summary and Overview need.
 *
 * @return array<int, string>
 */
function diluxone_users_register_doors_open(): array {
	$open = array();

	if ( diluxone_users_link_registers() ) {
		$open[] = __( 'the e-mail link', 'diluxone-users' );
	}

	// The same test the network runs before taking somebody in by this door:
	// the switch, and a provider working on the sign-in screen to press.
	if ( diluxone_users_option( 'diluxone_users_sso_register' ) && array() !== diluxone_users_sso_for_login() ) {
		$open[] = __( 'a social account', 'diluxone-users' );
	}

	if ( diluxone_users_option( 'diluxone_users_register_form' ) ) {
		$open[] = __( 'the site’s own form', 'diluxone-users' );
	}

	if ( get_option( 'users_can_register' ) ) {
		$open[] = __( 'WordPress’s own form', 'diluxone-users' );
	}

	return $open;
}

/**
 * Whether anybody can register, said in one row.
 *
 * The Registration screen's rail and Overview's row read the same thing, so
 * it is written once: open through the doors that are, waiting while the
 * only door is a form with no page, shut otherwise. WordPress's own door is
 * WordPress's own switch, and it is always decided: the row is about the
 * plugin's three, and reads as decided once any of them is.
 *
 * @return array<string, string>
 */
function diluxone_users_register_state(): array {
	$made    = diluxone_users_register_doors_open();
	$waiting = 'form' === diluxone_users_register_mode() && '' === diluxone_users_register_url();

	return array(
		'label'  => __( 'Registration', 'diluxone-users' ),
		'state'  => array() !== $made ? ( $waiting ? 'pending' : 'active' ) : 'off',
		'why'    => $waiting ? __( 'the form has no page yet', 'diluxone-users' ) : '',
		'detail' => array() !== $made
			? esc_html(
				sprintf(
					/* translators: %s: the ways an account gets created, comma separated */
					__( 'Open: accounts are created by %s.', 'diluxone-users' ),
					implode( ', ', $made )
				)
			)
			: esc_html__( 'Nobody registers themselves: accounts are made under Users.', 'diluxone-users' ),
		'url'    => diluxone_users_admin_url( 'diluxone-users-register' ),
	);
}

/**
 * Every door into an account and the state each one is in, and the role an
 * account gets through any of them.
 *
 * The same reading the Who can register tab does — there is no second source
 * of truth — split by door, and every row links to that tab.
 *
 * @return array<int, array<string, string>>
 */
function diluxone_users_register_summary_rows(): array {
	$who    = diluxone_users_admin_url( 'diluxone-users-register', array( 'tab' => 'who' ) );
	$social = diluxone_users_sso_working_names();
	$rows   = array();

	$link   = (bool) diluxone_users_option( 'diluxone_users_login_register' );
	$rows[] = array(
		'label'  => __( 'The e-mail link', 'diluxone-users' ),
		'state'  => ! $link ? 'off' : ( diluxone_users_login_has_link() ? 'active' : 'pending' ),
		'why'    => $link && ! diluxone_users_login_has_link() ? __( 'the e-mail link is not one of the ways in, so nobody gets one', 'diluxone-users' ) : '',
		'detail' => $link
			? esc_html__( 'An address the site has never seen gets a link, and the account exists by the time they are in.', 'diluxone-users' )
			: esc_html__( 'A link lets in only somebody who already has an account.', 'diluxone-users' ),
		'url'    => $who,
	);

	$sso     = (bool) diluxone_users_option( 'diluxone_users_sso_register' );
	$sso_why = array() === $social
		? __( 'no provider is working yet', 'diluxone-users' )
		: ( diluxone_users_option( 'diluxone_users_sso_login' ) ? '' : __( 'social sign-in is not one of the ways in', 'diluxone-users' ) );
	$rows[]  = array(
		'label'  => __( 'A social account', 'diluxone-users' ),
		'state'  => ! $sso ? 'off' : ( '' === $sso_why ? 'active' : 'pending' ),
		'why'    => $sso ? $sso_why : '',
		'detail' => $sso && array() !== $social
			? esc_html(
				sprintf(
					/* translators: %s: the social providers working, comma separated */
					__( 'Signing in with %s for the first time creates the account.', 'diluxone-users' ),
					implode( ', ', $social )
				)
			)
			: esc_html__( 'A social account lets in only somebody who already has one here.', 'diluxone-users' ),
		'url'    => $who,
	);

	$form   = (bool) diluxone_users_option( 'diluxone_users_register_form' );
	$url    = diluxone_users_register_url();
	$rows[] = array(
		'label'  => __( 'The site’s own form', 'diluxone-users' ),
		'state'  => ! $form ? 'off' : ( '' !== $url ? 'active' : 'pending' ),
		'why'    => $form && '' === $url ? __( 'the form has no page yet', 'diluxone-users' ) : '',
		'detail' => ! $form
			? esc_html__( 'No form of the site’s own.', 'diluxone-users' )
			: ( '' !== $url
				? sprintf( '<a href="%1$s">%1$s</a>', esc_url( $url ) )
				: esc_html__( 'No page holds it yet, so nobody can reach it.', 'diluxone-users' ) ),
		'url'    => $who,
	);

	// WordPress's own switch, always decided: by Settings › General on a site,
	// by Network Admin on a network.
	$wp     = (bool) get_option( 'users_can_register' );
	$rows[] = array(
		'label'  => __( 'WordPress’s own form', 'diluxone-users' ),
		'state'  => $wp ? 'active' : 'off',
		'detail' => is_multisite()
			? ( $wp
				? esc_html__( 'Open for the whole network: Network Admin › Settings decides it.', 'diluxone-users' )
				: esc_html__( 'Closed for the whole network: Network Admin › Settings decides it.', 'diluxone-users' ) )
			: ( $wp
				? esc_html__( 'Open: wp-login.php takes new accounts, as Settings › General has it.', 'diluxone-users' )
				: ( diluxone_users_wp_registration_locked()
					? esc_html__( 'Locked shut: the e-mail link is the only way in, and that form hands out passwords.', 'diluxone-users' )
					: esc_html__( 'Closed, as Settings › General has it.', 'diluxone-users' ) ) ),
		'url'    => is_multisite() ? network_admin_url( 'settings.php' ) : $who,
	);

	$role   = diluxone_users_register_role();
	$names  = wp_roles()->get_names();
	$rows[] = array(
		'label'  => __( 'The role given', 'diluxone-users' ),
		'state'  => 'active',
		'detail' => esc_html(
			sprintf(
				/* translators: %s: a role's name */
				__( '%s, whichever door they came through.', 'diluxone-users' ),
				translate_user_role( (string) ( $names[ $role ] ?? $role ) )
			)
		),
		'url'    => $who,
	);

	return $rows;
}

/** The state of every door into an account. Nothing is edited here. */
function diluxone_users_screen_register_summary(): void {
	diluxone_users_ui_aside_open();

	diluxone_users_intro( __( 'Every way an account gets made on this site and the state each one is in, read from the settings the Who can register tab writes. Nothing is edited here.', 'diluxone-users' ) );

	diluxone_users_summary_table( diluxone_users_register_summary_rows() );

	$now = diluxone_users_register_state();

	// The rail says one thing: whether anybody can register right now, and
	// through which doors. Signing in is Access's to report.
	diluxone_users_ui_aside_close(
		static function () use ( $now ): void {
			diluxone_users_ui_aside_state( (string) $now['detail'], (string) $now['state'], (string) ( $now['why'] ?? '' ) );
		}
	);
}

/**
 * What an open registration with every door shut is told.
 *
 * One sentence in one place, said twice: beside the group while the form is
 * being filled in, and by the save if the form is sent anyway.
 */
function diluxone_users_register_needs_one(): string {
	return __( 'With registration open, at least one of these has to be ticked: a door nobody can walk through is a closed door. Tick one, or say that nobody registers themselves.', 'diluxone-users' );
}

/**
 * The roles a self-made account may be given.
 *
 * WordPress calls a role editable when the person looking at the screen is
 * allowed to hand it out, and `wp_dropdown_roles()` draws all of them — which
 * for an administrator means every role there is, Administrator included. On
 * a screen about people who create their own accounts that is the wrong list:
 * whatever is chosen here is what a stranger becomes by filling in a form, so
 * a role that can edit the site is a role that hands the site away.
 *
 * So the ones that can edit anything are left out. What is already saved stays
 * on the list even if it is one of them — a site that set it before this, or
 * through the filter below, sees its own setting rather than a drop-down that
 * quietly says something else — as long as it is a role an account would
 * actually be given: one that reaches other people's accounts or content
 * never is, so it is never on the list either.
 *
 * @return array<string, string> Role slug to its translated name.
 */
function diluxone_users_register_roles(): array {
	$roles = array();
	$now   = (string) diluxone_users_option( 'diluxone_users_login_role' );

	foreach ( get_editable_roles() as $role => $details ) {
		$caps = (array) ( $details['capabilities'] ?? array() );

		/*
		 * `edit_posts` is the line. Everything above it — publishing, pages,
		 * other people's posts, plugins, users — is held by a role that has
		 * it, and the roles that do are exactly the ones a site would regret
		 * giving away: contributor upwards. A role a plugin invented is read
		 * by the same rule rather than by its name.
		 */
		$edits = ! empty( $caps['edit_posts'] ) || ! empty( $caps['manage_options'] ) || ! empty( $caps['edit_users'] );

		if ( $edits && $role !== $now ) {
			continue;
		}

		$roles[ $role ] = translate_user_role( (string) $details['name'] );
	}

	/**
	 * Filters the roles offered for accounts people create themselves.
	 *
	 * A site that means it — an intranet where everybody writes — says so
	 * here. It is deliberately not a setting: the screen is where the safe
	 * answer lives, and the unsafe one is worth a line of code.
	 *
	 * A role that reaches other people's accounts or content is still not
	 * offered: no account would ever be given it (diluxone_users_register_role()),
	 * and a screen that saved it would be saying one thing while every new
	 * account got another. Loosening that is `diluxone_users_role_forbidden_caps`.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $roles Role slug to its translated name.
	 */
	$roles = (array) apply_filters( 'diluxone_users_register_roles', $roles );

	return array_filter( $roles, 'diluxone_users_role_self_serve', ARRAY_FILTER_USE_KEY );
}

/**
 * The settings an answer to "who can create an account" comes to.
 *
 * Shared by the Registration screen and the setup assistant, so the rules are
 * written once:
 *
 * - Open with no door is not an answer: false, and nothing is to be written.
 * - Nobody registering themselves is every door shut, and it is written as
 *   such: a door left open under an answer that says it is not is how the
 *   site and the screen come to disagree.
 * - A role that diluxone_users_register_roles() does not offer is not a role
 *   this setting takes. It falls back to what is saved, and to subscriber if
 *   that is gone too, rather than to whatever arrived: what is posted decides
 *   what a stranger becomes.
 * - WordPress's own form is WordPress's own switch — the same one as Settings
 *   → General → "Anyone can register" — so it comes back as
 *   `users_can_register`, for the caller to write there and not among the
 *   plugin's settings. Closing registration closes it too, lock or no lock;
 *   while it is locked (only the e-mail link) an open answer leaves it alone.
 *   On a network the switch is the network's (Network Admin → Settings →
 *   Allow new registrations), and it never comes back at all.
 *
 * @param bool               $open  Whether people may register themselves.
 * @param array<string, int> $doors The plugin's three doors: setting => 0|1.
 * @param int                $wp    WordPress's own form, 0 or 1.
 * @param int|null           $page  The registration page; null leaves it alone.
 * @param string             $role  The role asked for.
 * @return array<string, int|string>|false Setting => value, or false when refused.
 */
function diluxone_users_register_values( bool $open, array $doors, int $wp, ?int $page, string $role ) {
	$doors = array_map(
		'intval',
		array_intersect_key(
			$doors,
			array_flip( array( 'diluxone_users_login_register', 'diluxone_users_sso_register', 'diluxone_users_register_form' ) )
		)
	);

	if ( $open && 0 === array_sum( array_map( static fn( int $one ): int => $one ? 1 : 0, $doors ) ) + ( $wp ? 1 : 0 ) ) {
		return false;
	}

	$offered = diluxone_users_register_roles();
	$saved   = (string) diluxone_users_option( 'diluxone_users_login_role' );
	$role    = isset( $offered[ $role ] ) ? $role : $saved;
	$role    = isset( $offered[ $role ] ) ? $role : 'subscriber';

	$values = array_merge(
		$open ? $doors : array_fill_keys( array_keys( $doors ), 0 ),
		array( 'diluxone_users_login_role' => $role )
	);

	if ( null !== $page ) {
		$values['diluxone_users_register_page'] = max( 0, $page );
	}

	if ( ! is_multisite() ) {
		if ( ! $open ) {
			$values['users_can_register'] = 0;
		} elseif ( ! diluxone_users_wp_registration_locked() ) {
			$values['users_can_register'] = $wp ? 1 : 0;
		}
	}

	return $values;
}

/**
 * Saves the answer, the doors, the page and the role.
 *
 * @return bool False when registration is open with no door ticked, in which
 *              case nothing was written.
 */
function diluxone_users_screen_register_save(): bool {
	check_admin_referer( 'diluxone_users_panel_diluxone-users-register', 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	$open  = 'open' === sanitize_key( wp_unslash( $_POST['diluxone_users_register_open'] ?? '' ) );
	$doors = array(
		'diluxone_users_login_register' => isset( $_POST['diluxone_users_login_register'] ) ? 1 : 0,
		'diluxone_users_sso_register'   => isset( $_POST['diluxone_users_sso_register'] ) ? 1 : 0,
		'diluxone_users_register_form'  => isset( $_POST['diluxone_users_register_form'] ) ? 1 : 0,
	);
	// On a network that box is the network's answer, shown and not sent.
	$wp = is_multisite() ? (int) diluxone_users_network_takes_accounts() : ( isset( $_POST['diluxone_users_wp_register'] ) ? 1 : 0 );

	/*
	 * Open with nothing ticked is refused before anything is written. After
	 * would be worse than useless: the screen would come back showing what
	 * was rejected as though it had been kept.
	 */
	if ( $open && ! diluxone_users_ui_needs_one( array_merge( array_values( $doors ), array( $wp ) ), diluxone_users_register_needs_one() ) ) {
		return false;
	}

	$values = diluxone_users_register_values(
		$open,
		$doors,
		$wp,
		( isset( $_POST['diluxone_users_register_page'] ) && is_scalar( $_POST['diluxone_users_register_page'] ) ? absint( wp_unslash( $_POST['diluxone_users_register_page'] ) ) : 0 ),
		sanitize_key( wp_unslash( $_POST['diluxone_users_login_role'] ?? '' ) )
	);

	if ( false === $values ) {
		return false;
	}

	// WordPress's own form is only this plugin's to add to on a single site;
	// on a network it is wp-signup.php, which it leaves alone.
	if ( ! is_multisite() ) {
		$values['diluxone_users_wp_register_fields'] = isset( $_POST['diluxone_users_wp_register_fields'] ) ? 1 : 0;
	}

	$users_can_register = $values['users_can_register'] ?? null;
	unset( $values['users_can_register'] );

	diluxone_users_save_options( $values );

	if ( null !== $users_can_register ) {
		update_option( 'users_can_register', (int) $users_can_register );
	}

	// The page changed, and with it the /register/ rules.
	diluxone_users_delete_option( 'diluxone_users_rewrite_version' );

	/*
	 * "Nobody" was saved, and every door of this plugin is shut. WordPress's
	 * own sign-up form is the network's, though, and while the network takes
	 * accounts the screen comes back saying registration is open — true, and
	 * read as the answer having been ignored. So it says both: what was kept,
	 * and where the other half is decided.
	 */
	if ( ! $open && is_multisite() && diluxone_users_network_takes_accounts() ) {
		printf(
			'<div class="notice notice-warning is-dismissible" data-diluxone-users-network-registration><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Saved: every door of this plugin is shut. The network still lets people sign up through WordPress’s own form, so registration stays open until that changes in Network Admin.', 'diluxone-users' ),
			esc_url( network_admin_url( 'settings.php' ) ),
			esc_html__( 'Network Admin › Settings →', 'diluxone-users' )
		);
	}

	return true;
}

/**
 * The four doors, as cards.
 *
 * @param array<int, string> $social The social providers working right now.
 * @return array<int, array<string, mixed>>
 */
function diluxone_users_register_doors( array $social ): array {
	$form   = (bool) diluxone_users_option( 'diluxone_users_register_form' );
	$page   = (int) diluxone_users_option( 'diluxone_users_register_page' );
	$locked = diluxone_users_wp_registration_locked();
	// The page of its own holds the form at /<slug>/register/: no page needed.
	$own = diluxone_users_door_on();

	return array(
		array(
			'type'    => 'checkbox',
			'name'    => 'diluxone_users_login_register',
			'value'   => '1',
			'checked' => (bool) diluxone_users_option( 'diluxone_users_login_register' ),
			'title'   => __( 'Signing in with the e-mail link creates the account', 'diluxone-users' ),
			'help'    => __( 'Somebody types an address the site has never seen, gets a link, and the account exists by the time they are in. Nothing to fill in.', 'diluxone-users' ),
			'state'   => diluxone_users_login_has_link() ? '' : 'pending',
			'note'    => diluxone_users_login_has_link() ? '' : __( 'the e-mail link is not one of the ways in, so nobody gets one', 'diluxone-users' ),
		),
		array(
			'type'    => 'checkbox',
			'name'    => 'diluxone_users_sso_register',
			'value'   => '1',
			'checked' => (bool) diluxone_users_option( 'diluxone_users_sso_register' ),
			'title'   => __( 'Signing in with a social account creates the account', 'diluxone-users' ),
			'help'    => __( 'The same thing through Google or Microsoft. Off, a social account only lets in somebody who already has one here.', 'diluxone-users' ),
			'state'   => array() === $social || ! diluxone_users_option( 'diluxone_users_sso_login' ) ? 'pending' : '',
			'note'    => array() === $social
				? __( 'no provider is working yet', 'diluxone-users' )
				: ( diluxone_users_option( 'diluxone_users_sso_login' ) ? '' : __( 'social sign-in is not one of the ways in', 'diluxone-users' ) ),
		),
		array(
			'type'     => 'checkbox',
			'name'     => 'diluxone_users_register_form',
			'value'    => '1',
			'checked'  => $form,
			'title'    => __( 'A registration form of the site’s own', 'diluxone-users' ),
			'help'     => __( 'For a site that asks for more than an address before letting anybody in. It asks for the required fields, then sends the same link.', 'diluxone-users' ),
			'state'    => $form && $page <= 0 && ! $own ? 'pending' : '',
			'note'     => $form && $page <= 0 && ! $own ? __( 'it has no page yet', 'diluxone-users' ) : '',
			// The page it needs lives inside the box that turns it on, and
			// appears with it.
			'children' => static function () use ( $page, $own ): void {
				diluxone_users_ui_field_open( __( 'The page holding it', 'diluxone-users' ), 'diluxone_users_register_page' );

				if ( $own ) {
					diluxone_users_not_now(
						sprintf(
							/* translators: %s: the address of the registration form on the sign-in page of its own */
							__( 'Not used while the shape of the sign-in page is “A page of its own”: the form is at %s, and a page chosen here sends people there.', 'diluxone-users' ),
							diluxone_users_door_url( 'register' )
						)
					);
				}

				/** @var array<string, mixed> $diluxone_users_dropdown */
				$diluxone_users_dropdown = array(
					'name'              => 'diluxone_users_register_page',
					'id'                => 'diluxone_users_register_page',
					'selected'          => $page,
					'show_option_none'  => __( '— Choose one —', 'diluxone-users' ),
					'option_none_value' => 0,
				);

				diluxone_users_ui_page_dropdown( $diluxone_users_dropdown );
				diluxone_users_create_page_link( 'diluxone_users_register_page' );

				if ( $page <= 0 && ! $own ) {
					diluxone_users_not_now( __( 'Without a page nobody can reach the form, so this door is not open yet.', 'diluxone-users' ) );
				}

				diluxone_users_ui_field_close( __( 'The form appears on this page, below whatever the page already says. What the form says is on Design → Registration.', 'diluxone-users' ) );
			},
		),
		is_multisite()
			// On a network WordPress's own form is the network's to open, and
			// what it says is read through: shown as it stands, not offered.
			? array(
				'type'     => 'checkbox',
				'name'     => 'diluxone_users_wp_register',
				'value'    => '1',
				'checked'  => (bool) get_option( 'users_can_register' ),
				'disabled' => true,
				'title'    => __( 'WordPress’s own form (wp-signup.php)', 'diluxone-users' ),
				'help'     => __( 'On a network it is the network’s: Network Admin → Settings → “Allow new registrations” opens and closes it for every site.', 'diluxone-users' ),
				'state'    => '',
				'note'     => __( 'set for the whole network', 'diluxone-users' ),
			)
			: array(
				'type'     => 'checkbox',
				'name'     => 'diluxone_users_wp_register',
				'value'    => '1',
				'checked'  => (bool) get_option( 'users_can_register' ),
				'disabled' => $locked,
				'title'    => __( 'WordPress’s own form (wp-login.php?action=register)', 'diluxone-users' ),
				'help'     => __( 'The same switch as Settings → General → “Anyone can register”: changing it here or there changes both.', 'diluxone-users' ),
				'state'    => $locked ? 'off' : '',
				'note'     => $locked ? __( 'locked: the e-mail link is the only way in, and that form hands out passwords', 'diluxone-users' ) : '',
			),
	);
}

/** Who gets an account, and what that account is. */
function diluxone_users_screen_register(): void {
	diluxone_users_ui_aside_open();

	$social = diluxone_users_sso_working_names();
	$open   = array() !== diluxone_users_register_doors_open();

	diluxone_users_intro( __( 'Who can create an account on this site, and what that account is once it exists. First whether anybody can at all; then, if they can, through which doors — they are independent, and a site can open as many as it likes.', 'diluxone-users' ) );

	diluxone_users_ui_choices(
		array(
			array(
				'name'    => 'diluxone_users_register_open',
				'value'   => 'closed',
				'checked' => ! $open,
				'title'   => __( 'Nobody can register on their own', 'diluxone-users' ),
				'help'    => __( 'Accounts are made by whoever administers the site, under Users. Every door below is shut, WordPress’s own form on Settings → General included.', 'diluxone-users' ),
			),
			array(
				'name'     => 'diluxone_users_register_open',
				'value'    => 'open',
				'checked'  => $open,
				'title'    => __( 'Registration is open', 'diluxone-users' ),
				'help'     => __( 'Through the doors ticked below and no others, and what they get is the role underneath them.', 'diluxone-users' ),
				'children' => static function () use ( $social ): void {
					/*
					 * Armed only while open is the answer on screen, which is
					 * said to the browser rather than decided here: on a site
					 * where nobody registers every door is unticked because
					 * that is what that means, and a rule read from the saved
					 * answer would refuse a form in which nothing was wrong.
					 * The save says the same sentence on the other side.
					 */
					diluxone_users_ui_choices(
						diluxone_users_register_doors( $social ),
						diluxone_users_register_needs_one(),
						array(
							'name' => 'diluxone_users_register_open',
							'is'   => array( 'open' ),
						)
					);

					// What WordPress's own form asks for, apart from the doors:
					// it is not one more way in, and on a network that form is
					// wp-signup.php, which the plugin leaves alone.
					if ( ! is_multisite() ) {
						diluxone_users_ui_choices(
							array(
								array(
									'type'    => 'checkbox',
									'name'    => 'diluxone_users_wp_register_fields',
									'value'   => '1',
									'checked' => (bool) diluxone_users_option( 'diluxone_users_wp_register_fields' ),
									'title'   => __( 'WordPress’s own form asks for the user fields too', 'diluxone-users' ),
									'help'    => __( 'The active fields, under the username and the e-mail, with the required ones required. Unticked, the form is exactly WordPress’s.', 'diluxone-users' ),
								),
							)
						);
					}

					$diluxone_users_roles = diluxone_users_register_roles();

					diluxone_users_ui_select(
						array(
							'label'   => __( 'Role of new accounts', 'diluxone-users' ),
							'name'    => 'diluxone_users_login_role',
							'value'   => (string) diluxone_users_option( 'diluxone_users_login_role' ),
							'options' => $diluxone_users_roles,
							'help'    => __( 'The same one whichever door they came through: a role per door is a quiet way of handing out privileges. Roles that can edit the site are not offered: this is what anybody who registers themselves becomes, and that is not a decision to make from a drop-down.', 'diluxone-users' ),
						)
					);
				},
			),
		)
	);

	$diluxone_users_asked = diluxone_users_register_fields();

	/*
	 * What the form ends up asking for is a consequence of this tab and not a
	 * question it puts: the fields are decided two screens away. Under the
	 * cards it was a box somebody had to read past to reach the save button;
	 * beside them it is the answer to “and what do they have to fill in,
	 * then”, which is the next thing anybody wonders here.
	 */
	diluxone_users_ui_aside_close(
		static function () use ( $diluxone_users_asked ): void {
			// Said from the registration side: there the doors are the subject
			// and the fields are what follows from them. The sentence itself
			// lives with the fields screen, so the two cannot drift apart.
			diluxone_users_nobody_registers_notice( 'register' );

			diluxone_users_ui_aside_state(
				array() === $diluxone_users_asked
					? __( 'The form asks for the e-mail address and nothing else: no field is marked as required.', 'diluxone-users' )
					: sprintf(
						/* translators: %s: the required fields, separated by dots */
						__( 'The form asks for the e-mail address, plus: %s', 'diluxone-users' ),
						esc_html( implode( ' · ', wp_list_pluck( $diluxone_users_asked, 'label' ) ) )
					),
				'active',
				'',
				_x( 'Asked', 'what the registration form asks for', 'diluxone-users' )
			);
		}
	);
}

/** The form as the site serves it. */
function diluxone_users_register_preview(): void {
	// The same frame the sign-in page wears: it is the same page with other
	// fields in it, and previewing it bare would preview something else.
	diluxone_users_login_frame_open();

	diluxone_users_template_part(
		'register.php',
		array(
			'state'     => '',
			'email'     => '',
			'fields'    => diluxone_users_register_fields(),
			'open'      => diluxone_users_register_form_open(),
			'by_link'   => 'login' === diluxone_users_register_mode(),
			'providers' => diluxone_users_sso_for_login(),
		)
	);

	diluxone_users_login_frame_close();
}
