<?php
/**
 * A registration form of its own.
 *
 * On most sites the plugin builds, signing in and signing up are the same
 * step: somebody types their address, gets a link, and the account appears if
 * it was not there. That is the best answer when it fits, and it is still the
 * default.
 *
 * It does not always fit. A site that asks for more than an address before
 * letting somebody in — a name, a country, whatever the fields say is
 * required — needs a form that asks for those things, and a page to put it
 * on. A site where somebody is approved before they get in needs a moment
 * between "I want an account" and "here is your link". Both of those need a
 * registration that is a step of its own, which is what this is.
 *
 * The address is still the identity: what arrives after this form is the
 * same sign-in link as always, or, on a site that signs in with a password
 * only, the link to choose one.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

/**
 * The page holding the registration form, or '' when there is none.
 *
 * With the shape "A page of its own", that page's `register/` (see
 * login-door.php), whatever page is chosen. The hub's, on a network; from any
 * other site it carries where the person is, to be sent back there once they
 * are in (see network-hub.php).
 */
function diluxone_users_register_url(): string {
	$url = diluxone_users_door_open() ? diluxone_users_door_url( 'register' ) : diluxone_users_page_url( 'diluxone_users_register_page' );

	return '' !== $url && diluxone_users_sends_to_hub() ? diluxone_users_with_return( $url ) : $url;
}

/**
 * Is the registration form the way in on this site?
 *
 * Both halves have to be true: the site has to have chosen the form, and the
 * form has to be somewhere. A mode with no page is a door with no doorway,
 * and the admin says so rather than pretending.
 */
function diluxone_users_register_form_open(): bool {
	return (bool) diluxone_users_option( 'diluxone_users_register_form' ) && '' !== diluxone_users_register_url() && diluxone_users_network_takes_accounts();
}

/**
 * The fields the form asks for, beyond the address.
 *
 * Only the required ones, and only the ones a person can fill in: a
 * registration form that asks for everything is a registration form nobody
 * finishes. The rest is waiting for them in their account afterwards.
 *
 * @return array<int, array<string, mixed>>
 */
function diluxone_users_register_fields(): array {
	$fields = array_filter(
		diluxone_users_fields( '', false ),
		static function ( array $field ): bool {
			return (bool) $field['active'] && (bool) $field['required'] && 'never' !== $field['edit'];
		}
	);

	/**
	 * Filters the fields the registration form asks for.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $fields
	 */
	return array_values( (array) apply_filters( 'diluxone_users_register_fields', $fields ) );
}

/**
 * Which of the answers the form asks for did not arrive.
 *
 * Every field on that form is required — that is the whole of what puts it
 * there — and the browser does enforce it, right up until it does not:
 * `novalidate` is one attribute away in the inspector, and a form posted by a
 * script never had a browser to enforce anything. So the answer that counts
 * is this one.
 *
 * It is asked before the account is created and not after it is saved, even
 * though `diluxone_users_save()` does report what it could not save. By then
 * the person exists: refusing would mean deleting an account seconds after
 * making it, and not refusing leaves one that can never satisfy the very
 * fields the site said it could not do without.
 *
 * @param array<string, mixed> $input The form, unslashed.
 * @return array<int, string> The labels of what is missing.
 */
function diluxone_users_register_missing( array $input ): array {
	$missing = array();

	foreach ( diluxone_users_register_fields() as $field ) {
		$raw = isset( $input[ $field['key'] ] ) && is_scalar( $input[ $field['key'] ] )
			? (string) $input[ $field['key'] ]
			: '';

		if ( '' === diluxone_users_sanitize( $field, $raw ) ) {
			$missing[] = (string) $field['label'];
		}
	}

	return $missing;
}

/** The whole registration form. Shortcode: [diluxone_users_register] */
function diluxone_users_shortcode_register(): string {
	if ( is_user_logged_in() ) {
		return '';
	}

	diluxone_users_enqueue_styles();

	ob_start();
	diluxone_users_login_frame_open();
	$frame = (string) ob_get_clean();

	ob_start();
	diluxone_users_login_frame_close();
	$close = (string) ob_get_clean();

	return $frame . diluxone_users_render(
		'register.php',
		array(
			'state'     => diluxone_users_state(),
			'email'     => '',
			'fields'    => diluxone_users_register_fields(),
			'open'      => diluxone_users_register_form_open(),
			'by_link'   => 'login' === diluxone_users_register_mode(),
			'link'      => diluxone_users_login_has_link(),
			'providers' => diluxone_users_sso_for_login(),
		)
	) . $close;
}
add_shortcode( 'diluxone_users_register', 'diluxone_users_shortcode_register' );

/**
 * Out of what a registration form sent, the answers to what it asked.
 *
 * The form draws the fields of diluxone_users_register_fields() and no
 * others, so only those — and a phone's dialling code — are kept: an optional
 * field it never showed, one the person may not edit, one switched off, is
 * not an answer to this form, whatever was posted beside it.
 *
 * @param array<string, string> $sent What diluxone_users_posted_fields() read.
 * @return array<string, string>
 */
function diluxone_users_register_answers( array $sent ): array {
	$asked = array_flip( array_map( 'strval', wp_list_pluck( diluxone_users_register_fields(), 'key' ) ) );

	return array_filter(
		$sent,
		static fn( string $name ): bool => isset( $asked[ $name ] ) || ( '_dial' === substr( $name, -5 ) && isset( $asked[ substr( $name, 0, -5 ) ] ) ),
		ARRAY_FILTER_USE_KEY
	);
}

/**
 * How many accounts one machine may create in an hour.
 *
 * Not one: a household, an office or a school share an address, and two
 * people signing up minutes apart is ordinary. Six is high enough that a real
 * group never meets it and low enough that a script filling the users table
 * overnight does, on the first minute.
 */
function diluxone_users_register_burst(): int {
	/**
	 * Filters how many accounts one address may create per hour.
	 *
	 * @since 1.0.0
	 *
	 * @param int $burst
	 */
	return max( 1, (int) apply_filters( 'diluxone_users_register_burst', 6 ) );
}

/**
 * Is this machine allowed to create another account right now?
 *
 * Counted per IP and not per e-mail address, which was the first attempt and
 * stopped nothing at all: a script uses a different address every time, so a
 * key built from the address is a new key every time. The address it types is
 * the one thing it can change freely; where it is typing from is not.
 *
 * Counting is the side effect of asking, so there is one place that can
 * forget to count.
 */
function diluxone_users_register_allowed(): bool {
	return diluxone_users_ip_burst( 'register', diluxone_users_register_burst() );
}

/**
 * How many new accounts the whole site, or the whole network, may get in an
 * hour, through every door together. 0 is no limit.
 *
 * The count per machine stops one machine. A script that rotates its
 * addresses is a new machine on every request, and only a ceiling that does
 * not depend on where a request comes from stops that.
 */
function diluxone_users_register_hourly_cap(): int {
	return max( 0, (int) diluxone_users_option( 'diluxone_users_register_hourly_cap' ) );
}

/** The network transient holding this hour's count of new accounts. */
const DILUXONE_USERS_NEW_ACCOUNTS_KEY = 'diluxone_users_new_accounts';

/**
 * This hour's count of new accounts, or a fresh one when the hour is over.
 *
 * @return array{n: int, until: int}
 */
function diluxone_users_new_accounts_count(): array {
	$now  = time();
	$seen = get_site_transient( DILUXONE_USERS_NEW_ACCOUNTS_KEY );

	if ( is_array( $seen ) && (int) ( $seen['until'] ?? 0 ) > $now ) {
		return array(
			'n'     => max( 0, (int) ( $seen['n'] ?? 0 ) ),
			'until' => (int) $seen['until'],
		);
	}

	return array(
		'n'     => 0,
		'until' => $now + HOUR_IN_SECONDS,
	);
}

/**
 * May one more account be created right now, through this door?
 *
 * Asked by the three doors that create an account — the form, the e-mail
 * link when it is opened, and social sign-in — before it is created. The
 * site's hourly limit is asked first and is not charged here: an account is
 * counted once it exists (diluxone_users_new_accounts_charge()). Only then,
 * when `$check_address` is true, the count per machine, which is charged by
 * asking, as it always was; checking the hourly limit first means a refusal
 * by it does not use up the machine's allowance.
 *
 * @param string $door          'form', 'link' or 'social'.
 * @param bool   $check_address Whether this machine's count is asked too.
 *                              False where that door already counted it.
 * @return true|WP_Error `capped_hourly` or `capped_address` when refused.
 */
function diluxone_users_new_accounts_allowed( string $door, bool $check_address = true ) {
	$cap = diluxone_users_register_hourly_cap();

	if ( $cap > 0 && diluxone_users_new_accounts_count()['n'] >= $cap ) {
		diluxone_users_register_capped_log( 'register_capped', $door, 'hourly' );

		return new WP_Error( 'capped_hourly', __( 'Too many new accounts right now. Try again later.', 'diluxone-users' ) );
	}

	if ( $check_address && ! diluxone_users_register_allowed() ) {
		diluxone_users_register_capped_log( 'register_capped', $door, 'address' );

		return new WP_Error( 'capped_address', __( 'Too many new accounts right now. Try again later.', 'diluxone-users' ) );
	}

	return true;
}

/**
 * Counts one new account against the hour.
 *
 * Called by diluxone_users_create_account() once WordPress has created it,
 * the one function every door creates an account through, so there is one
 * place that can forget to count. The hour is fixed from the first account,
 * as the count per machine is: renewing it on every account would let a
 * steady flow keep it open for ever. Two requests in the same moment can
 * both read the same number, so the ceiling is approximate by an account or
 * two, which is right for a ceiling on flooding.
 */
function diluxone_users_new_accounts_charge(): void {
	$seen      = diluxone_users_new_accounts_count();
	$seen['n'] = $seen['n'] + 1;

	set_site_transient( DILUXONE_USERS_NEW_ACCOUNTS_KEY, $seen, max( 1, $seen['until'] - time() ) );
}

/**
 * Writes that a limit stopped a new account, once an hour per door and limit.
 *
 * A flood is thousands of refusals, and one row says what an administrator
 * needs to know: that it happened, where and which limit. A row per refusal
 * would be the flood again, in the log table. The guard is a network
 * transient, like the counts.
 *
 * @param string $event `register_capped` or `register_trapped`.
 * @param string $door  'form', 'link' or 'social'.
 * @param string $limit 'hourly' or 'address', or '' when no limit is meant.
 * @return bool Whether a row was written.
 */
function diluxone_users_register_capped_log( string $event, string $door, string $limit = '' ): bool {
	$guard = 'diluxone_users_capped_' . md5( $event . '|' . $door . '|' . $limit );

	if ( false !== get_site_transient( $guard ) ) {
		return false;
	}

	set_site_transient( $guard, 1, HOUR_IN_SECONDS );

	return diluxone_users_log_record(
		$event,
		0,
		array(
			'door'  => $door,
			'limit' => $limit,
		)
	);
}

/**
 * Asks add-ons whether this new account may be created.
 *
 * Asked by the three doors that create an account — the form, the e-mail
 * link when it is opened, and social sign-in — after each door's own checks
 * and the limits, right before the account is created, and only then:
 * somebody who already has an account never reaches it.
 *
 * @param string $door     'form', 'link' or 'social'.
 * @param string $email    The address the account would have.
 * @param string $provider The network's slug, for 'social'; '' otherwise.
 * @return null|WP_Error|string `null` to go on; a `WP_Error` to refuse, its
 *                              message shown to the person; a same-site URL
 *                              to hold the account there (held.php).
 */
function diluxone_users_new_account_ask( string $door, string $email, string $provider = '' ) {
	/**
	 * Filters whether a new account may be created.
	 *
	 * Return `null` to let it be created, or a `WP_Error` to refuse it: its
	 * message is shown on the registration form or the sign-in page, as
	 * plain text. A same-site URL holds it: the person is sent there with a
	 * handle (`diluxone_users_signup`), and the add-on finishes it with
	 * diluxone_users_held_resume() or diluxone_users_held_refuse(). Any
	 * other answer refuses with the generic message.
	 *
	 * @since 1.2.0
	 *
	 * @param null|WP_Error|string $answer  `null`.
	 * @param array<string, string> $context {
	 *     @type string $door     'form', 'link' or 'social'.
	 *     @type string $email    The address the account would have.
	 *     @type string $provider The network's slug for 'social', '' otherwise.
	 * }
	 */
	$answer = apply_filters(
		'diluxone_users_new_account',
		null,
		array(
			'door'     => $door,
			'email'    => $email,
			'provider' => $provider,
		)
	);

	if ( null === $answer || $answer instanceof WP_Error ) {
		return $answer;
	}

	if ( is_string( $answer ) && '' !== $answer && '' !== wp_validate_redirect( $answer, '' ) ) {
		return $answer;
	}

	return new WP_Error( 'refused', __( 'Your account could not be created.', 'diluxone-users' ) );
}

/**
 * Keeps a refusal's message for the page the person is sent to; returns the
 * key that page is given (`diluxone_users_note`).
 *
 * The message stays on the server and the address carries only a random key:
 * a message in the address would let anybody put any sentence on the site's
 * sign-in page. Ten minutes, and read once (diluxone_users_new_account_note_take()).
 */
function diluxone_users_new_account_note( WP_Error $error ): string {
	$key = strtolower( wp_generate_password( 20, false ) );

	set_site_transient( 'diluxone_users_note_' . $key, wp_strip_all_tags( $error->get_error_message() ), 10 * MINUTE_IN_SECONDS );

	return $key;
}

/**
 * The message a refusal kept for this page, once; '' when there is none (the
 * key expired, was read already or was never one).
 */
function diluxone_users_new_account_note_take(): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a key to a message, read once; it changes nothing.
	$key = isset( $_GET['diluxone_users_note'] ) && is_string( $_GET['diluxone_users_note'] ) ? sanitize_key( wp_unslash( $_GET['diluxone_users_note'] ) ) : '';

	if ( '' === $key ) {
		return '';
	}

	$note = get_site_transient( 'diluxone_users_note_' . $key );

	if ( false === $note ) {
		return '';
	}

	delete_site_transient( 'diluxone_users_note_' . $key );

	return is_string( $note ) ? $note : '';
}

/**
 * Asks add-ons about a new account and, when one refuses, keeps its message.
 *
 * @return string '' to go on, a same-site URL included (the door holds it
 *                there, diluxone_users_new_account_answer()); the note's key
 *                when refused, with the generic message when the answer is
 *                not a `WP_Error`.
 */
function diluxone_users_new_account_refused( string $door, string $email, string $provider = '' ): string {
	$answer = diluxone_users_new_account_ask( $door, $email, $provider );

	if ( null === $answer || is_string( $answer ) ) {
		return '';
	}

	return diluxone_users_new_account_note( $answer );
}

/**
 * Asks add-ons about a new account: go on, refuse, or hold it.
 *
 * What the three doors ask, right before the account would be created. A
 * same-site URL holds it (held.php): one row keeps what the door needs to
 * finish it, and the answer is that URL with the handle the add-on resumes or
 * refuses it with (`diluxone_users_signup`). A hold that cannot be kept is
 * refused with the generic message, never created.
 *
 * @param string               $door     'form', 'link' or 'social'.
 * @param string               $email    The address the account would have.
 * @param string               $provider The network's slug, for 'social'; '' otherwise.
 * @param array<string, mixed> $data     What the door needs to finish a held account.
 * @return string '' to go on; a note's key when refused; the hold URL when
 *                held (diluxone_users_new_account_held() tells them apart).
 */
function diluxone_users_new_account_answer( string $door, string $email, string $provider = '', array $data = array() ): string {
	$answer = diluxone_users_new_account_ask( $door, $email, $provider );

	if ( null === $answer ) {
		return '';
	}

	if ( is_string( $answer ) ) {
		return diluxone_users_new_account_hold( $answer, $door, $email, $provider, $data );
	}

	return diluxone_users_new_account_note( $answer );
}

/**
 * Holds a new account at the URL an add-on answered.
 *
 * @param string               $url      The same-site URL diluxone_users_new_account_ask() returned.
 * @param string               $door     'form', 'link' or 'social'.
 * @param string               $email    The address the account would have.
 * @param string               $provider The network's slug, for 'social'; '' otherwise.
 * @param array<string, mixed> $data     What the door needs to finish it.
 * @return string The hold URL, with its handle; a note's key, with the
 *                generic message, when the hold could not be kept.
 */
function diluxone_users_new_account_hold( string $url, string $door, string $email, string $provider = '', array $data = array() ): string {
	$handle = diluxone_users_held_create( $door, $email, $provider, $data, diluxone_users_hub_on() ? diluxone_users_return_held() : '' );

	if ( '' !== $handle ) {
		return add_query_arg( 'diluxone_users_signup', $handle, $url );
	}

	return diluxone_users_new_account_note( new WP_Error( 'refused', __( 'Your account could not be created.', 'diluxone-users' ) ) );
}

/**
 * Is this answer of diluxone_users_new_account_answer() a hold URL, rather
 * than a note's key or ''?
 */
function diluxone_users_new_account_held( string $answer ): bool {
	return '' !== $answer && 1 !== preg_match( '/^[a-z0-9]{20}$/', $answer );
}

/**
 * Where a refused new account is sent: this page, with the notice and the key
 * of its message.
 */
function diluxone_users_new_account_refused_url( string $back, string $note ): string {
	return add_query_arg(
		array(
			'diluxone-users'      => 'refused',
			'diluxone_users_note' => $note,
		),
		$back
	);
}

/**
 * Handles the registration form.
 *
 * Unlike the sign-in form, this one does NOT answer the same thing whatever
 * happened: somebody filling in a registration form has to be told that the
 * address is already taken, or they will fill it in again. The sign-in form
 * stays silent because there the silence is what stops an address being
 * tested for existence; here the form is the place where an account is
 * created, so it has to say what happened.
 */
function diluxone_users_register_request(): void {
	$back = diluxone_users_register_url();
	$back = '' === $back ? home_url( '/' ) : $back;

	if ( ! isset( $_POST['diluxone_users_register_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['diluxone_users_register_nonce'] ) ), 'diluxone_users_register' ) ) {
		wp_safe_redirect( add_query_arg( 'diluxone-users', 'error', $back ) );
		exit;
	}

	if ( ! diluxone_users_register_form_open() ) {
		wp_safe_redirect( add_query_arg( 'diluxone-users', 'closed', $back ) );
		exit;
	}

	// The hidden field (templates/register.php): only a script fills it in.
	// It gets the answer of a registration that worked, so it learns nothing,
	// and nothing behind it: no account, no mail, no count charged, one row
	// in the log an hour. A theme's copy of the form without it has no trap.
	$trap = isset( $_POST['diluxone_users_homepage'] ) && is_string( $_POST['diluxone_users_homepage'] ) ? sanitize_text_field( wp_unslash( $_POST['diluxone_users_homepage'] ) ) : '';

	if ( '' !== $trap ) {
		diluxone_users_register_capped_log( 'register_trapped', 'form' );

		wp_safe_redirect( add_query_arg( 'diluxone-users', 'registered', $back ) );
		exit;
	}

	$email = isset( $_POST['diluxone_users_email'] ) && is_string( $_POST['diluxone_users_email'] ) ? sanitize_email( wp_unslash( $_POST['diluxone_users_email'] ) ) : '';

	if ( '' === $email || ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'diluxone-users', 'email', $back ) );
		exit;
	}

	if ( array() !== diluxone_users_register_missing( diluxone_users_posted_fields( 'diluxone_users_register', 'diluxone_users_register_nonce' ) ) ) {
		wp_safe_redirect( add_query_arg( 'diluxone-users', 'missing', $back ) );
		exit;
	}

	// A phone the wrong length for its country: no account yet, and the form
	// says which field and why.
	$wrong = diluxone_users_phone_codes( diluxone_users_register_answers( diluxone_users_posted_fields( 'diluxone_users_register', 'diluxone_users_register_nonce' ) ), diluxone_users_register_fields() );

	if ( array() !== $wrong ) {
		wp_safe_redirect( diluxone_users_phone_back( $back, $wrong ) );
		exit;
	}

	// The site's hourly limit first, then this machine's count. A machine
	// past its own count keeps its gentle "slow"; a site past its limit says
	// it is busy, which is true for everybody.
	$allowed = diluxone_users_new_accounts_allowed( 'form' );

	if ( true !== $allowed ) {
		wp_safe_redirect( add_query_arg( 'diluxone-users', 'capped_hourly' === $allowed->get_error_code() ? 'busy' : 'slow', $back ) );
		exit;
	}

	if ( email_exists( $email ) ) {
		// "Taken" says an address has an account here, so it is counted on
		// its own, per machine, whatever the checks above happen to count:
		// probing the form for addresses stops at the same number a machine
		// may register, and past it the answer is "slow", which says nothing
		// about the address.
		if ( ! diluxone_users_ip_burst( 'register_taken', diluxone_users_register_burst() ) ) {
			wp_safe_redirect( add_query_arg( 'diluxone-users', 'slow', $back ) );
			exit;
		}

		// Not an error to hide: whoever is here wanted an account and already
		// has one, so the useful thing is the way in, not a shrug.
		wp_safe_redirect( add_query_arg( 'diluxone-users', 'taken', $back ) );
		exit;
	}

	// The last word before the account exists is an add-on's: go on, refuse,
	// or hold it with the answers, saved once it is resumed (held.php).
	$answer = diluxone_users_new_account_answer( 'form', $email, '', diluxone_users_register_answers( diluxone_users_posted_fields( 'diluxone_users_register', 'diluxone_users_register_nonce' ) ) );

	if ( '' !== $answer ) {
		wp_safe_redirect( diluxone_users_new_account_held( $answer ) ? $answer : diluxone_users_new_account_refused_url( $back, $answer ) );
		exit;
	}

	$user_id = diluxone_users_create_account( $email );

	if ( 0 === $user_id ) {
		wp_safe_redirect( add_query_arg( 'diluxone-users', 'error', $back ) );
		exit;
	}

	// The answers arrive with the form and are saved before the first sign-in:
	// asking again on the other side would be asking twice. What it reports as
	// missing was already refused above, before there was an account to save
	// it to.
	diluxone_users_save( $user_id, diluxone_users_register_answers( diluxone_users_posted_fields( 'diluxone_users_register', 'diluxone_users_register_nonce' ) ) );

	/**
	 * Fires once an account has been created from the registration form.
	 *
	 * This is where an add-on holds it for approval, sends a welcome, or
	 * counts it against a quota.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id
	 * @param string $email
	 */
	do_action( 'diluxone_users_registered', $user_id, $email );

	// The way in has to be one the site accepts: a site that signs in with a
	// password only refuses every link, so there the person is mailed
	// WordPress's own single-use key to choose a password, which arrives on
	// the site's reset screen when it has one (see passwordless.php).
	if ( diluxone_users_login_has_link() ) {
		diluxone_users_login_send( $user_id, $email, diluxone_users_token_create( $user_id ) );
	} else {
		wp_new_user_notification( $user_id, null, 'user' );
	}

	wp_safe_redirect( add_query_arg( 'diluxone-users', 'registered', $back ) );
	exit;
}
add_action( 'admin_post_nopriv_diluxone_users_signup', 'diluxone_users_register_request' );
add_action( 'admin_post_diluxone_users_signup', 'diluxone_users_register_request' );
