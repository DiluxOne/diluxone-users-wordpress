<?php
/**
 * Everything the plugin draws, in one place, with what it draws beside it.
 *
 * The look used to live wherever the setting it belonged to lived: the shape
 * of the sign-in page on the sign-in screen, the account template on the
 * account screen, the buttons on the social screen, the colours on whichever
 * of them you opened first. Seven places for one question, and no way to see
 * the result as a whole — which is how a site ends up with a blue sign-in
 * page and a green account area.
 *
 * Its tabs are registered, not listed, so a tab exists because something
 * registered it. That is what lets a feature live in its own file and take
 * its tab with it when it goes.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

const DILUXONE_USERS_DESIGN = 'diluxone-users-design';

/** The design screen. */
function diluxone_users_screen_design(): void {
	diluxone_users_screen_panels( DILUXONE_USERS_DESIGN, diluxone_users_screens()[ DILUXONE_USERS_DESIGN ] );
}

/* ── Your brand ────────────────────────────────────────────────────── */


/** Saves it. */
function diluxone_users_design_brand_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	/*
	 * One question on the screen, two settings underneath it: whether the
	 * stylesheet is loaded, and where its colours come from. `theme` and
	 * `own` both load it, with the theme's colours or the plugin's own;
	 * `site` leaves it off and the colour answer as it was, so a site that
	 * tries "the site writes it" and comes back finds its colours kept.
	 */
	$look   = sanitize_key( wp_unslash( $_POST['diluxone_users_look'] ?? '' ) );
	$accent = isset( $_POST['diluxone_users_style_accent'] ) && is_string( $_POST['diluxone_users_style_accent'] ) ? sanitize_text_field( wp_unslash( $_POST['diluxone_users_style_accent'] ) ) : '';
	$colors = array();

	if ( 'theme' === $look || 'own' === $look ) {
		$colors['diluxone_users_colors_theme'] = 'theme' === $look ? 1 : 0;
	}

	diluxone_users_save_options(
		diluxone_users_panel_drawn(
			DILUXONE_USERS_DESIGN,
			$colors + array(
				'diluxone_users_styles'        => 'site' === $look ? 0 : 1,
				// One of the palette's, the colour already stored coming back as
				// it went out, or any colour while any colour is an answer.
				'diluxone_users_style_accent'  => diluxone_users_color_answer( $accent, (string) diluxone_users_option( 'diluxone_users_style_accent' ), diluxone_users_accent_palette(), diluxone_users_any_color() ),
				'diluxone_users_style_radius'  => sanitize_text_field( wp_unslash( $_POST['diluxone_users_style_radius'] ?? '' ) ),
				'diluxone_users_style_control' => sanitize_text_field( wp_unslash( $_POST['diluxone_users_style_control'] ?? '' ) ),
				'diluxone_users_style_border'  => sanitize_text_field( wp_unslash( $_POST['diluxone_users_style_border'] ?? '' ) ),
				'diluxone_users_button_style'  => sanitize_key( wp_unslash( $_POST['diluxone_users_button_style'] ?? 'solid' ) ),
				'diluxone_users_button_icons'  => isset( $_POST['diluxone_users_button_icons'] ) ? 1 : 0,
				'diluxone_users_notice_style'  => 'soft' === sanitize_key( wp_unslash( $_POST['diluxone_users_notice_style'] ?? '' ) ) ? 'soft' : 'bar',
				// The mark shown above the sign-in form, picked on this tab.
				'diluxone_users_login_logo'    => ( isset( $_POST['diluxone_users_login_logo'] ) && is_scalar( $_POST['diluxone_users_login_logo'] ) ? absint( wp_unslash( $_POST['diluxone_users_login_logo'] ) ) : 0 ),
			),
			array(
				'diluxone_users_styles'       => 'diluxone_users_look',
				'diluxone_users_colors_theme' => 'diluxone_users_look',
			)
		)
	);

	diluxone_users_design_brand_dark_save();
}

/**
 * Saves how dark mode is told: the answer, and the two signals.
 *
 * A signal that is not a class or an attribute is refused with a notice and
 * the one stored stays, and so does the answer while the dark signal it
 * needs is refused: a switch the plugin cannot read is no switch. The light
 * one may be empty; the dark one may not, while the site's switch is chosen.
 * What was typed is read only through a short list of characters, so a value
 * with a bracket in it is refused rather than quietly cleaned into another.
 */
function diluxone_users_design_brand_dark_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	if ( ! isset( $_POST['diluxone_users_dark_follows'] ) || ! is_string( $_POST['diluxone_users_dark_follows'] ) ) {
		return;
	}

	$follows = 'site' === sanitize_key( wp_unslash( $_POST['diluxone_users_dark_follows'] ) ) ? 'site' : 'device';
	$values  = array();
	$dark_ok = true;
	$fields  = array(
		'diluxone_users_dark_signal'  => __( 'The site is dark when the page has', 'diluxone-users' ),
		'diluxone_users_light_signal' => __( 'The site is light when the page has', 'diluxone-users' ),
	);

	foreach ( $fields as $key => $label ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			continue;
		}

		$dark  = 'diluxone_users_dark_signal' === $key;
		$typed = filter_var( wp_unslash( $_POST[ $key ] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[A-Za-z0-9_.:=\'" -]*$/' ) ) );
		$on    = isset( $_POST[ $key . '_on' ] ) && is_string( $_POST[ $key . '_on' ] ) && 'body' === sanitize_key( wp_unslash( $_POST[ $key . '_on' ] ) ) ? 'body' : 'html';

		if ( is_string( $typed ) && '' === trim( $typed ) ) {
			if ( $dark && 'site' === $follows ) {
				$dark_ok = false;
				diluxone_users_notice( __( 'The site’s own switch needs what the page has when the site is dark: a class, as .is-dark, or an attribute, as data-theme="dark". Nothing was changed in how dark mode is told.', 'diluxone-users' ), 'error' );
				continue;
			}

			$values[ $key ] = '';
			continue;
		}

		$signal = is_string( $typed ) ? diluxone_users_dark_signal_parse( $on, $typed ) : null;

		if ( null === $signal ) {
			$dark_ok = $dark_ok && ! $dark;
			diluxone_users_notice(
				sprintf(
					/* translators: %s: the field, as "The site is dark when the page has" */
					__( '“%s” has to be a class, as .is-dark, or an attribute, as data-theme="dark" or data-mode, with no spaces, brackets or event handlers. The one saved before stays.', 'diluxone-users' ),
					$label
				),
				'error'
			);
			continue;
		}

		$values[ $key ] = $on . ' ' . diluxone_users_dark_signal_text( $signal );
	}

	if ( $dark_ok || 'device' === $follows ) {
		$values['diluxone_users_dark_follows'] = $follows;
	}

	diluxone_users_save_options( $values );
}

/* ── Sign in ───────────────────────────────────────────────────────── */


/** The shape of the sign-in page and the words on it. */
function diluxone_users_design_login(): void {
	diluxone_users_screen_login_shape();
	diluxone_users_screen_login_words();
}

/**
 * Saves it. Not the address the page of its own is drawn at: that is
 * Access › The sign-in page's.
 */
function diluxone_users_design_login_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	// One of the shapes there are, an add-on's included, and the plain one for
	// anything else: a word nobody offered was stored as it came and the page
	// quietly fell back to plain while the setting said otherwise.
	$template = sanitize_key( wp_unslash( $_POST['diluxone_users_login_template'] ?? 'plain' ) );
	$template = diluxone_users_choice_kept( 'diluxone_users_login_template', $template, array_keys( diluxone_users_login_templates() ), 'plain' );

	$values = array(
		'diluxone_users_login_template' => $template,
		'diluxone_users_login_title'    => sanitize_text_field( wp_unslash( $_POST['diluxone_users_login_title'] ?? '' ) ),
		'diluxone_users_login_intro'    => sanitize_text_field( wp_unslash( $_POST['diluxone_users_login_intro'] ?? '' ) ),
		// Links allowed, and only links: the terms and the privacy policy
		// are pages, and a legal line that cannot point at them is not one.
		'diluxone_users_login_legal'    => ( isset( $_POST['diluxone_users_login_legal'] ) && is_string( $_POST['diluxone_users_login_legal'] ) ? wp_kses_post( wp_unslash( $_POST['diluxone_users_login_legal'] ) ) : '' ),
		'diluxone_users_sent_title'     => sanitize_text_field( wp_unslash( $_POST['diluxone_users_sent_title'] ?? '' ) ),
		'diluxone_users_sent_note'      => sanitize_text_field( wp_unslash( $_POST['diluxone_users_sent_note'] ?? '' ) ),
		// Beside the two lines it belongs with, because the screen that
		// draws it is this one. It was read by the brand tab's save, which
		// is a tab that never draws it — so every save of Your brand posted
		// no answer, the save read the absence as “plain”, and a site that
		// had chosen the circle lost it to a screen about colours.
		'diluxone_users_sent_icon'      => 'circle' === sanitize_key( wp_unslash( $_POST['diluxone_users_sent_icon'] ?? '' ) ) ? 'circle' : 'plain',
	);

	// Only while there is a logo. Without one the box is drawn switched off
	// and sends no tick, and reading that as "off" would hide the logo the day
	// one is set.
	if ( (int) diluxone_users_option( 'diluxone_users_login_logo' ) > 0 ) {
		$values['diluxone_users_login_logo_show'] = isset( $_POST['diluxone_users_login_logo_show'] ) ? 1 : 0;
	}

	diluxone_users_save_options( diluxone_users_panel_drawn( DILUXONE_USERS_DESIGN, $values ) );
}

/* ── The account area ──────────────────────────────────────────────── */


/** Saves it. */
function diluxone_users_design_account_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	// One of the shapes there are — an add-on's included, which is what the
	// `diluxone_users_account_templates` filter is for — and the simple one
	// for anything else.
	$template = sanitize_key( wp_unslash( $_POST['diluxone_users_account_template'] ?? '' ) );
	$template = diluxone_users_choice_kept( 'diluxone_users_account_template', $template, array_keys( diluxone_users_account_templates() ), 'plain' );
	$layout   = sanitize_key( wp_unslash( $_POST['diluxone_users_account_layout'] ?? 'tabs' ) );
	// The menu's look and where it sits: each one of the answers the screen
	// offers, the first one for anything else.
	$style  = sanitize_key( wp_unslash( $_POST['diluxone_users_account_nav_style'] ?? 'pills' ) );
	$align  = sanitize_key( wp_unslash( $_POST['diluxone_users_account_nav_align'] ?? 'start' ) );
	$ground = isset( $_POST['diluxone_users_account_ground'] ) && is_string( $_POST['diluxone_users_account_ground'] ) ? sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_ground'] ) ) : '';

	diluxone_users_save_options(
		diluxone_users_panel_drawn(
			DILUXONE_USERS_DESIGN,
			array(
				'diluxone_users_account_template'   => $template,
				'diluxone_users_account_layout'     => isset( diluxone_users_account_layouts()[ $layout ] ) ? $layout : 'tabs',
				'diluxone_users_account_nav_style'  => isset( diluxone_users_account_nav_styles()[ $style ] ) ? $style : 'pills',
				'diluxone_users_account_nav_align'  => in_array( $align, array( 'start', 'center', 'end' ), true ) ? $align : 'start',
				'diluxone_users_account_width'      => 'full' === sanitize_key( wp_unslash( $_POST['diluxone_users_account_width'] ?? '' ) ) ? 'full' : 'contained',
				'diluxone_users_account_header'     => isset( $_POST['diluxone_users_account_header'] ) ? 1 : 0,
				'diluxone_users_account_avatar'     => isset( $_POST['diluxone_users_account_avatar'] ) ? 1 : 0,
				'diluxone_users_account_since'      => isset( $_POST['diluxone_users_account_since'] ) ? 1 : 0,
				'diluxone_users_account_action'     => isset( $_POST['diluxone_users_account_action'] ) ? 1 : 0,
				// A shade of the ground palette, '' for the page's own.
				'diluxone_users_account_ground'     => diluxone_users_color_answer( $ground, (string) diluxone_users_option( 'diluxone_users_account_ground' ), diluxone_users_ground_palette(), diluxone_users_any_color() ),
				'diluxone_users_account_nav_small'  => 'wrap' === sanitize_key( wp_unslash( $_POST['diluxone_users_account_nav_small'] ?? '' ) ) ? 'wrap' : 'scroll',
				'diluxone_users_account_row_w'      => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_row_w'] ?? '' ) ),
				'diluxone_users_account_row_pad'    => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_row_pad'] ?? '' ) ),
				'diluxone_users_account_body_pad'   => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_body_pad'] ?? '' ) ),
				'diluxone_users_account_nav_top'    => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_nav_top'] ?? '' ) ),
				'diluxone_users_account_nav_bottom' => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_nav_bottom'] ?? '' ) ),
				'diluxone_users_account_nav_left'   => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_nav_left'] ?? '' ) ),
				'diluxone_users_account_nav_right'  => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_nav_right'] ?? '' ) ),
				'diluxone_users_account_bar_gap'    => sanitize_text_field( wp_unslash( $_POST['diluxone_users_account_bar_gap'] ?? '' ) ),
			)
		)
	);
}

/* ── Social buttons ────────────────────────────────────────────────── */


/** Saves them. */
function diluxone_users_design_social_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	diluxone_users_save_options( diluxone_users_sso_buttons_posted() );
}

/* ── Profile photo ─────────────────────────────────────────────────── */


/** Saves it. */
function diluxone_users_design_photo_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	diluxone_users_save_options(
		array(
			'diluxone_users_avatar_upload'   => isset( $_POST['diluxone_users_avatar_upload'] ) ? 1 : 0,
			'diluxone_users_avatar_gravatar' => isset( $_POST['diluxone_users_avatar_gravatar'] ) ? 1 : 0,
			'diluxone_users_avatar_initials' => isset( $_POST['diluxone_users_avatar_initials'] ) ? 1 : 0,
			'diluxone_users_avatar_max_kb'   => ( isset( $_POST['diluxone_users_avatar_max_kb'] ) && is_scalar( $_POST['diluxone_users_avatar_max_kb'] ) ? absint( wp_unslash( $_POST['diluxone_users_avatar_max_kb'] ) ) : 2048 ),
		)
	);
}

/* ── WordPress's own screen ────────────────────────────────────────── */


/** Saves it. */
function diluxone_users_design_wp_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	$bg = isset( $_POST['diluxone_users_wp_login_bg'] ) && is_string( $_POST['diluxone_users_wp_login_bg'] ) ? sanitize_text_field( wp_unslash( $_POST['diluxone_users_wp_login_bg'] ) ) : '';

	diluxone_users_save_options(
		array(
			'diluxone_users_wp_login_brand' => isset( $_POST['diluxone_users_wp_login_brand'] ) ? 1 : 0,
			'diluxone_users_wp_login_logo'  => ( isset( $_POST['diluxone_users_wp_login_logo'] ) && is_scalar( $_POST['diluxone_users_wp_login_logo'] ) ? absint( wp_unslash( $_POST['diluxone_users_wp_login_logo'] ) ) : 0 ),
			// '' follows the accent; otherwise one of the accent palette's.
			'diluxone_users_wp_login_bg'    => diluxone_users_color_answer( $bg, (string) diluxone_users_option( 'diluxone_users_wp_login_bg' ), diluxone_users_accent_palette(), diluxone_users_any_color() ),
		)
	);
}

/**
 * Its tabs, registered when the menu is being built.
 *
 * All of them in one place and on the hook, so an add-on adding a seventh is
 * doing exactly what the plugin does for its own six.
 */
function diluxone_users_design_panels(): void {
	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'summary',
		array(
			'label'    => __( 'Summary', 'diluxone-users' ),
			'position' => 0,
			'render'   => 'diluxone_users_screen_design_summary',
			'form'     => false,
		)
	);
	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'brand',
		array(
			'label'    => __( 'Your brand', 'diluxone-users' ),
			'position' => 10,
			'render'   => 'diluxone_users_screen_design_brand',
			'preview'  => 'diluxone_users_style_preview',
			'note'     => __( 'Your account area, as the site serves it. It is the real thing and not a drawing, so a template your theme has replaced shows up here as it does on the site.', 'diluxone-users' ),
			'save'     => 'diluxone_users_design_brand_save',
		)
	);
	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'login',
		array(
			// The tabs are named after the screens whose look they hold, so
			// "the sign-in design" and "the sign-in settings" are obviously
			// the same thing seen twice.
			'label'    => __( 'The sign-in page', 'diluxone-users' ),
			'position' => 20,
			'render'   => 'diluxone_users_design_login',
			'preview'  => 'diluxone_users_login_preview',
			'note'     => __( 'The sign-in page, at the width shown. The theme’s own fonts are not in here: what this shows is the plugin’s part of the page.', 'diluxone-users' ),
			'save'     => 'diluxone_users_design_login_save',
		)
	);
	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'register',
		array(
			'label'    => __( 'Registration', 'diluxone-users' ),
			'position' => 25,
			'render'   => 'diluxone_users_design_register',
			'preview'  => 'diluxone_users_register_preview',
			'note'     => __( 'The registration form, in the frame the sign-in tab chose for both.', 'diluxone-users' ),
			'save'     => 'diluxone_users_design_register_save',
		)
	);

	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'account',
		array(
			'label'    => __( 'Account area', 'diluxone-users' ),
			'position' => 30,
			'render'   => 'diluxone_users_screen_appearance_template',
			'preview'  => 'diluxone_users_style_preview',
			'note'     => __( 'The account area as you would meet it, with your own name and picture and the sections your account can see.', 'diluxone-users' ),
			'save'     => 'diluxone_users_design_account_save',
		)
	);
	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'social',
		array(
			'label'    => __( 'Social login', 'diluxone-users' ),
			'position' => 40,
			'render'   => 'diluxone_users_screen_social_buttons',
			'preview'  => 'diluxone_users_social_buttons_preview',
			'note'     => __( 'The buttons as the sign-in page draws them, on the site’s own surface. Four networks are enough to see a finish; the sign-in page shows the ones that are switched on.', 'diluxone-users' ),
			'save'     => 'diluxone_users_design_social_save',
		)
	);
	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'photo',
		array(
			'label'    => __( 'Profile photo', 'diluxone-users' ),
			'position' => 50,
			'render'   => 'diluxone_users_screen_appearance_photo',
			'save'     => 'diluxone_users_design_photo_save',
		)
	);
	diluxone_users_register_panel(
		DILUXONE_USERS_DESIGN,
		'wp',
		array(
			'label'       => 'wp-login.php',
			'position'    => 60,
			'render'      => 'diluxone_users_screen_login_wp',
			// The page itself and not a rendering of it. It is fetched by the
			// browser, so what is in the frame is what is saved — and the stage
			// puts a button under it that asks for the same page drawn with
			// what is on this screen instead.
			'preview_src' => wp_login_url() . '?diluxone-users-admin=1',
			'note'        => __( 'wp-login.php itself, as it is saved right now — not a drawing of it. Press the button above to see it with the choices on this screen.', 'diluxone-users' ),
			'save'        => 'diluxone_users_design_wp_save',
		)
	);
}
add_action( 'diluxone_users_register_panels', 'diluxone_users_design_panels' );

/**
 * What everything the plugin draws looks like, one row a tab. Nothing is
 * edited here, and nothing is drawn beside it: the tabs it points at carry
 * their previews.
 */
function diluxone_users_screen_design_summary(): void {
	$tab = static fn( string $id ): string => diluxone_users_admin_url( DILUXONE_USERS_DESIGN, array( 'tab' => $id ) );

	// The colour by its name in the palette; one kept from a time any colour
	// was an answer, by itself.
	$accent = diluxone_users_hex( (string) diluxone_users_option( 'diluxone_users_style_accent' ) );
	$accent = '' !== $accent ? $accent : diluxone_users_accent_default();
	$name   = $accent;

	foreach ( diluxone_users_accent_palette() as $swatch ) {
		if ( diluxone_users_hex( (string) $swatch['color'] ) === $accent ) {
			$name = (string) $swatch['name'];
		}
	}

	$styles   = (bool) diluxone_users_option( 'diluxone_users_styles' );
	$login    = (string) diluxone_users_option( 'diluxone_users_login_template' );
	$account  = (string) diluxone_users_option( 'diluxone_users_account_template' );
	$skin     = (string) diluxone_users_option( 'diluxone_users_sso_button_skin' );
	$skins    = diluxone_users_sso_button_skins();
	$sources  = array_filter(
		array(
			diluxone_users_option( 'diluxone_users_avatar_upload' ) ? __( 'a photo they upload', 'diluxone-users' ) : '',
			diluxone_users_option( 'diluxone_users_avatar_gravatar' ) ? __( 'Gravatar', 'diluxone-users' ) : '',
			diluxone_users_option( 'diluxone_users_avatar_initials' ) ? __( 'their initials', 'diluxone-users' ) : '',
		)
	);
	$wp_brand = (bool) diluxone_users_option( 'diluxone_users_wp_login_brand' );

	diluxone_users_intro( __( 'How everything the plugin draws looks, read from the settings the other tabs write. Nothing is edited here.', 'diluxone-users' ) );

	diluxone_users_summary_table(
		array_merge(
			array(
				diluxone_users_summary_row(
					array( 'diluxone_users_styles', 'diluxone_users_style_accent' ),
					array(
						'label'  => __( 'Your brand', 'diluxone-users' ),
						'state'  => $styles ? 'active' : 'off',
						'word'   => $styles ? $name : __( 'The site’s own', 'diluxone-users' ),
						'detail' => $styles
							? esc_html__( 'The plugin’s stylesheet, in your colour.', 'diluxone-users' )
							: esc_html__( 'No stylesheet of the plugin’s: the theme draws everything.', 'diluxone-users' ),
						'url'    => $tab( 'brand' ),
					),
					esc_html__( 'The plugin’s stylesheet, in its own blue.', 'diluxone-users' )
				),
				diluxone_users_summary_row(
					'diluxone_users_login_template',
					array(
						'label'  => __( 'The sign-in page', 'diluxone-users' ),
						'state'  => 'active',
						'word'   => (string) ( diluxone_users_login_templates()[ $login ]['label'] ?? $login ),
						'detail' => esc_html( (string) ( diluxone_users_login_templates()[ $login ]['help'] ?? '' ) ),
						'url'    => $tab( 'login' ),
					),
					esc_html__( 'The form where the theme put it, with nothing around it.', 'diluxone-users' )
				),
				diluxone_users_summary_row(
					array( 'diluxone_users_account_template', 'diluxone_users_account_layout' ),
					array(
						'label'  => __( 'Account area', 'diluxone-users' ),
						'state'  => 'active',
						'word'   => (string) ( diluxone_users_account_templates()[ $account ]['label'] ?? $account ),
						'detail' => esc_html( (string) ( diluxone_users_account_layouts()[ diluxone_users_account_layout() ] ?? '' ) ),
						'url'    => $tab( 'account' ),
					),
					esc_html__( 'A panel in the page, with tabs across the top.', 'diluxone-users' )
				),
				diluxone_users_summary_row(
					'diluxone_users_sso_button_skin',
					array(
						'label'  => __( 'Social login', 'diluxone-users' ),
						'state'  => 'active',
						'word'   => (string) ( $skins[ $skin ] ?? $skins['brand'] ),
						'detail' => esc_html__( 'The finish of the buttons on the sign-in page.', 'diluxone-users' ),
						'url'    => $tab( 'social' ),
					),
					esc_html__( 'Each brand’s colour.', 'diluxone-users' )
				),
				diluxone_users_summary_row(
					array( 'diluxone_users_avatar_upload', 'diluxone_users_avatar_gravatar', 'diluxone_users_avatar_initials' ),
					array(
						'label'  => __( 'Profile photo', 'diluxone-users' ),
						'state'  => array() !== $sources ? 'active' : 'off',
						'detail' => array() !== $sources
							? esc_html(
								sprintf(
									/* translators: %s: where the photo comes from, comma separated */
									__( 'From %s.', 'diluxone-users' ),
									implode( ', ', $sources )
								)
							)
							: esc_html__( 'WordPress’s own picture, as it has it.', 'diluxone-users' ),
						'url'    => $tab( 'photo' ),
					),
					esc_html__( 'Gravatar, and their initials when there is none, as WordPress does.', 'diluxone-users' )
				),
				diluxone_users_summary_row(
					'diluxone_users_wp_login_brand',
					array(
						'label'  => 'wp-login.php',
						'state'  => $wp_brand ? 'active' : 'off',
						'word'   => $wp_brand ? __( 'Your brand', 'diluxone-users' ) : __( 'As WordPress ships it', 'diluxone-users' ),
						'detail' => $wp_brand
							? esc_html__( 'WordPress’s own sign-in screen carries your mark and your colour.', 'diluxone-users' )
							: esc_html__( 'WordPress’s own sign-in screen keeps its look.', 'diluxone-users' ),
						'url'    => $tab( 'wp' ),
					),
					esc_html__( 'WordPress’s own sign-in screen keeps its look.', 'diluxone-users' )
				),
			),
			diluxone_users_summary_pro_rows(
				array(
					array(
						'where'  => 'design/summary/account-cover',
						'screen' => 'design',
						'title'  => __( 'The account area with a cover', 'diluxone-users' ),
						'text'   => __( 'Users+ Pro adds the account area with a cover: the person on a band the full width of the window, in a colour or a picture, with the menu in a strip of its own underneath.', 'diluxone-users' ),
					),
					array(
						'where'  => 'design/summary/any-color',
						'screen' => 'design',
						'title'  => __( 'Any colour', 'diluxone-users' ),
						'text'   => __( 'Users+ Pro adds a picker for any colour at all, here and wherever the plugin asks for one.', 'diluxone-users' ),
					),
					array(
						'where'  => 'design/summary/theme',
						'screen' => 'design',
						'title'  => __( 'The colours from your theme', 'diluxone-users' ),
						'text'   => __( 'Users+ Pro paints the plugin with the palette your theme publishes, or with the colours it paints on the site, and follows the theme into its own dark mode.', 'diluxone-users' ),
					),
					array(
						'where'  => 'design/summary/color-map',
						'screen' => 'design',
						'title'  => __( 'Which theme colour plays each part', 'diluxone-users' ),
						'text'   => __( 'Users+ Pro lets you choose which colour of your theme’s palette plays each part, for a theme that numbers its colours instead of naming them.', 'diluxone-users' ),
					),
				)
			)
		)
	);
}

/**
 * What the registration form says.
 *
 * Its shape is not here: the sign-in form and this one are the same page with
 * different fields, and choosing the frame twice would be choosing it twice
 * — the tab before this one sets it for both. What is its own is what it
 * says.
 */
function diluxone_users_design_register(): void {
	diluxone_users_intro( __( 'The words on the registration form. Its shape — the frame and your mark — comes from the Sign in tab: the two forms are the same page, so the frame is chosen once.', 'diluxone-users' ) );

	/*
	 * Before the boxes and not after them: what is written here is kept and
	 * waits, and that is worth knowing while writing it rather than once it
	 * has been written.
	 */
	if ( ! diluxone_users_option( 'diluxone_users_register_form' ) ) {
		diluxone_users_ui_notice(
			__( 'This site does not use this form: accounts are made another way. What is written here waits for the day that changes.', 'diluxone-users' ),
			'warning'
		);
	}

	diluxone_users_ui_words(
		'diluxone_users_register_title',
		__( 'The heading', 'diluxone-users' ),
		__( 'Create your account', 'diluxone-users' )
	);

	diluxone_users_ui_words(
		'diluxone_users_register_intro',
		__( 'The line under it', 'diluxone-users' ),
		'',
		__( 'Nothing by default. Somewhere to say what an account is for on this site.', 'diluxone-users' )
	);

	diluxone_users_ui_words(
		'diluxone_users_register_done',
		__( 'Once it is done', 'diluxone-users' ),
		__( 'Your account is ready', 'diluxone-users' )
	);
}

/** Saves them. */
function diluxone_users_design_register_save(): void {
	check_admin_referer( 'diluxone_users_panel_' . DILUXONE_USERS_DESIGN, 'diluxone_users_panel_nonce' );
	diluxone_users_panel_allowed();

	diluxone_users_save_options(
		array(
			'diluxone_users_register_title' => sanitize_text_field( wp_unslash( $_POST['diluxone_users_register_title'] ?? '' ) ),
			'diluxone_users_register_intro' => sanitize_text_field( wp_unslash( $_POST['diluxone_users_register_intro'] ?? '' ) ),
			'diluxone_users_register_done'  => sanitize_text_field( wp_unslash( $_POST['diluxone_users_register_done'] ?? '' ) ),
		)
	);
}
