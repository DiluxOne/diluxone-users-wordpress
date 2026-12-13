<?php
/**
 * Overridable templates.
 *
 * The plugin ships its own markup so it lands anywhere and works, but a site
 * with a design of its own has to be able to replace it without touching the
 * plugin. The lookup order is:
 *
 *   1. The `diluxone_users_template` filter, which always wins.
 *   2. wp-content/themes/<child-theme>/diluxone-users/<file>
 *   3. wp-content/themes/<theme>/diluxone-users/<file>
 *   4. The plugin's template.
 *
 * It is the same mechanism bbPress and LifterLMS use, for two reasons: it is
 * the one people who install plugins already know, and it forces nobody to
 * copy files inside the plugin, where they are lost on the next update.
 *
 * @package DiluxOneUsers
 */

defined( 'ABSPATH' ) || exit;

/** Path of the template file to use. */
function diluxone_users_template( string $file ): string {
	// It is accepted with or without the extension: whoever asks for a template
	// thinks of "account/home", not of a file. And the comparison is with
	// is_file() and not file_exists(), which is also true for a directory — and
	// "account" is a directory of templates.
	$file = '.php' === substr( $file, -4 ) ? $file : $file . '.php';

	$candidates = array(
		get_stylesheet_directory() . '/diluxone-users/' . $file,
		get_template_directory() . '/diluxone-users/' . $file,
		DILUXONE_USERS_DIR . 'templates/' . $file,
	);

	$path = '';

	foreach ( $candidates as $candidate ) {
		if ( is_file( $candidate ) ) {
			$path = $candidate;
			break;
		}
	}

	/**
	 * Filters which file is used to draw something of the plugin.
	 *
	 * @param string $path Path found.
	 * @param string $file Name asked for, with its extension: "account/home.php".
	 */
	return (string) apply_filters( 'diluxone_users_template', $path, $file );
}

/**
 * Draws a template where it is called.
 *
 * What the template is given arrives as `$args`, the way WordPress's own
 * get_template_part() hands it over: one array, each key named in the
 * template's docblock, and nothing else turned into a variable behind the
 * template's back.
 *
 * This is how a template inside the page is drawn. Each template escapes what
 * it prints, line by line, so the page never echoes a string somebody else
 * built: a reviewer reading the line that prints can see that it is safe
 * without following it anywhere.
 *
 * @param array<string, mixed> $data
 */
function diluxone_users_template_part( string $file, array $data = array() ): void {
	$path = diluxone_users_template( $file );

	if ( '' !== $path ) {
		diluxone_users_template_include( $path, $data );
	}
}

/**
 * Draws a template and returns what it printed.
 *
 * For a shortcode, which has to return its markup rather than print it.
 * Anything that prints goes through diluxone_users_template_part().
 *
 * @param array<string, mixed> $data
 */
function diluxone_users_render( string $file, array $data = array() ): string {
	ob_start();
	diluxone_users_template_part( $file, $data );

	return (string) ob_get_clean();
}

/**
 * The markup the plugin prints, and nothing else.
 *
 * Every piece of HTML the plugin built as a string — a state pill, an icon, a
 * tab of settings drawn into a buffer — is printed through `wp_kses()` with
 * this list, at the line that prints it. It is what the post editor allows,
 * plus the form controls, the inline drawings and the disclosure elements the
 * plugin's screens are made of. No `<script>`, no `<style>`, no `<iframe>`
 * and no event attributes: those are never part of a string the plugin
 * builds, so nothing that reached one of those strings by mistake can run.
 *
 * @return array<string, array<string, bool>>
 */
function diluxone_users_allowed_html(): array {
	static $allowed = null;

	if ( null !== $allowed ) {
		return $allowed;
	}

	$global = array(
		'id'               => true,
		'class'            => true,
		'style'            => true,
		'title'            => true,
		'role'             => true,
		'hidden'           => true,
		'tabindex'         => true,
		'lang'             => true,
		'dir'              => true,
		'data-*'           => true,
		'aria-controls'    => true,
		'aria-current'     => true,
		'aria-describedby' => true,
		'aria-expanded'    => true,
		'aria-hidden'      => true,
		'aria-label'       => true,
		'aria-labelledby'  => true,
		'aria-live'        => true,
		'aria-selected'    => true,
		'aria-pressed'     => true,
		'aria-invalid'     => true,
		'aria-required'    => true,
		'aria-modal'       => true,
		'aria-haspopup'    => true,
		'aria-disabled'    => true,
		'aria-busy'        => true,
	);

	$control = array(
		'name'           => true,
		'value'          => true,
		'type'           => true,
		'checked'        => true,
		'selected'       => true,
		'disabled'       => true,
		'readonly'       => true,
		'required'       => true,
		'multiple'       => true,
		'min'            => true,
		'max'            => true,
		'step'           => true,
		'rows'           => true,
		'cols'           => true,
		'size'           => true,
		'maxlength'      => true,
		'minlength'      => true,
		'pattern'        => true,
		'placeholder'    => true,
		'autocomplete'   => true,
		'autocapitalize' => true,
		'autofocus'      => true,
		'spellcheck'     => true,
		'inputmode'      => true,
		'list'           => true,
		'accept'         => true,
		'capture'        => true,
		'for'            => true,
		'form'           => true,
		'formaction'     => true,
		'formmethod'     => true,
		'formtarget'     => true,
		'formnovalidate' => true,
		'label'          => true,
		'open'           => true,
		'code'           => true,
	);

	$drawing = array(
		'xmlns'               => true,
		'viewbox'             => true,
		'width'               => true,
		'height'              => true,
		'fill'                => true,
		'fill-rule'           => true,
		'clip-rule'           => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'focusable'           => true,
		'd'                   => true,
		'cx'                  => true,
		'cy'                  => true,
		'r'                   => true,
		'rx'                  => true,
		'ry'                  => true,
		'x'                   => true,
		'y'                   => true,
		'x1'                  => true,
		'y1'                  => true,
		'x2'                  => true,
		'y2'                  => true,
		'points'              => true,
		'transform'           => true,
		'opacity'             => true,
		'shape-rendering'     => true,
		'preserveaspectratio' => true,
		'font-family'         => true,
		'font-size'           => true,
		'font-weight'         => true,
		'text-anchor'         => true,
		'dominant-baseline'   => true,
	);

	$allowed = array();

	foreach ( wp_kses_allowed_html( 'post' ) as $tag => $attributes ) {
		$allowed[ $tag ] = array_merge( (array) $attributes, $global );
	}

	foreach ( array( 'form', 'input', 'select', 'option', 'optgroup', 'textarea', 'button', 'label', 'fieldset', 'legend', 'datalist', 'output', 'progress', 'meter', 'details', 'summary', 'dialog' ) as $tag ) {
		$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $global, $control );
	}

	$allowed['form'] = array_merge( $allowed['form'], array_fill_keys( array( 'action', 'method', 'enctype', 'target', 'novalidate' ), true ) );
	$allowed['a']    = array_merge( $allowed['a'], array_fill_keys( array( 'href', 'target', 'rel', 'download' ), true ) );
	$allowed['img']  = array_merge( $allowed['img'], array_fill_keys( array( 'srcset', 'sizes', 'loading', 'decoding', 'fetchpriority' ), true ) );

	foreach ( array( 'svg', 'g', 'path', 'circle', 'rect', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan' ) as $tag ) {
		$allowed[ $tag ] = array_merge( $global, $drawing );
	}

	foreach ( array( 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td' ) as $tag ) {
		$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), array_fill_keys( array( 'scope', 'colspan', 'rowspan', 'headers' ), true ) );
	}

	/**
	 * Filters the markup the plugin prints from a string it built.
	 *
	 * An add-on that draws a tab of settings with an element the plugin never
	 * uses adds it here, the way it would for `wp_kses_post()`.
	 *
	 * @param array<string, array<string, bool>> $allowed Tags and their attributes, as `wp_kses()` takes them.
	 */
	$allowed = (array) apply_filters( 'diluxone_users_allowed_html', $allowed );

	return $allowed;
}

/**
 * Includes a template with `$args` in its scope and nothing of the caller's.
 *
 * @param array<string, mixed> $args What the template is given.
 */
function diluxone_users_template_include( string $path, array $args ): void {
	include $path;
}

/**
 * The version a plugin file is requested with.
 *
 * The file date, not the plugin version: while work is going on the version
 * does not change and the browser keeps the old stylesheet. That cost an
 * afternoon arguing about a change that was made and could not be seen.
 *
 * @param string $file Relative path inside the plugin, e.g. "assets/diluxone-users.css".
 */
function diluxone_users_asset_version( string $file ): string {
	$path = DILUXONE_USERS_DIR . $file;
	$time = is_file( $path ) ? (int) filemtime( $path ) : 0;

	return $time > 0 ? DILUXONE_USERS_VERSION . '.' . $time : DILUXONE_USERS_VERSION;
}

/**
 * The accent colour in use, as a hex.
 *
 * One of the short palette's, or the default with nothing stored. A colour
 * stored that is none of them — chosen while any colour was an answer — is
 * drawn as the palette's nearest, until any colour is an answer again.
 */
function diluxone_users_style_accent(): string {
	$stored = (string) diluxone_users_option( 'diluxone_users_style_accent' );

	if ( diluxone_users_any_color() && '' !== diluxone_users_hex( $stored ) ) {
		return diluxone_users_hex( $stored );
	}

	return diluxone_users_palette_color( $stored, diluxone_users_accent_palette(), diluxone_users_accent_default(), true );
}

/**
 * The shade the account area sits on, as a hex, or '' for the page's own.
 *
 * A shade of the ground palette, or any colour while any colour is an answer;
 * one stored that is neither is drawn as the palette's nearest.
 */
function diluxone_users_account_ground(): string {
	$stored = diluxone_users_hex( (string) diluxone_users_option( 'diluxone_users_account_ground' ) );

	if ( '' === $stored || diluxone_users_any_color() ) {
		return $stored;
	}

	return diluxone_users_palette_color( $stored, diluxone_users_ground_palette(), '', false );
}

/**
 * Everything the admin decided, as custom properties.
 *
 * One function and not two. The front end and the live preview both need this
 * string and they had a copy each: the preview set `--accent-bg` and the front
 * end did not, which is the kind of difference only ever found by somebody
 * wondering why the preview and the site disagree.
 *
 * Properties and not rules, because the sheet is already written against
 * them. A button that is an outline is not a class that has to reach every
 * template with a button in it: it is three values, and the button rule was
 * already reading all three.
 */
function diluxone_users_style_tokens(): string {
	$tokens = '';

	/*
	 * The accent picked on this screen, unless the colours are coming from the
	 * theme — in which case it is the answer to a question that is no longer
	 * being asked, and printing it would quietly beat the palette.
	 */
	if (
		! diluxone_users_colors_from_theme()
		&& '' !== trim( (string) diluxone_users_option( 'diluxone_users_style_accent' ) )
	) {
		$accent  = diluxone_users_style_accent();
		$tokens .= '--diluxone-users-accent:' . $accent . ';';
		$tokens .= '--diluxone-users-accent-bg:' . $accent . ';';
	}

	$radius = (string) diluxone_users_option( 'diluxone_users_style_radius' );

	if ( '' !== trim( $radius ) ) {
		$tokens .= '--diluxone-users-radius:' . (int) $radius . 'px;';
		$tokens .= '--diluxone-users-radius-sm:' . max( 0, (int) $radius - 4 ) . 'px;';
	}

	$border = (string) diluxone_users_option( 'diluxone_users_style_border' );

	if ( '' !== trim( $border ) ) {
		// A half pixel is a real answer here: 1.5px is what a site with a
		// heavier hand actually uses, and rounding it to 2 is another design.
		$tokens .= '--diluxone-users-border-w:' . (float) $border . 'px;';
	}

	$control = (string) diluxone_users_option( 'diluxone_users_style_control' );

	if ( '' !== trim( $control ) ) {
		$tokens .= '--diluxone-users-control-h:' . (int) $control . 'px;';
	}

	$tokens .= diluxone_users_button_tokens();

	return $tokens;
}

/**
 * The whole of what the admin decided, as CSS.
 *
 * Almost all of it is properties on `:root`, which is the point of the token
 * system. The notice is the exception and it has to be: the soft shape wants
 * the background to be the notice's own colour washed down, and which colour
 * that is — green, red, the accent — is decided by a class on the notice
 * itself. A `:root` that says `--notice-bg: var(--notice-tint)` is asking
 * `:root` for a value that only exists further down, and a custom property
 * that cannot be resolved where it is declared resolves to nothing at all.
 * That is not a case for giving up on tokens; it is a case for declaring this
 * one where its ingredients are.
 */
function diluxone_users_style_css(): string {
	$tokens = diluxone_users_style_tokens();
	$css    = '' === $tokens ? '' : ':root{' . $tokens . '}';

	// The theme's palette goes first, so the plugin's own answers — an accent
	// picked on this screen, a button shape — still land on top of it.
	$css = diluxone_users_theme_colors_css() . $css . diluxone_users_notice_css() . diluxone_users_account_css();

	/**
	 * Filters the CSS the admin's answers become.
	 *
	 * Printed after the plugin's stylesheet, on the front end and in every
	 * preview. An add-on whose shapes read an answer of the plugin's — the
	 * width of the rows, say — adds its rule here, printed only when there is
	 * an answer, the way the plugin's own are.
	 *
	 * @since 1.0.0
	 *
	 * @param string $css
	 */
	return (string) apply_filters( 'diluxone_users_style_css', $css );
}

/**
 * Where the account area's rows line up, if the site said.
 *
 * Printed only when there is an answer, and that is the whole point. There
 * was a rule in the stylesheet for a day that read these as properties with
 * neutral defaults — `padding-inline: var(--pad, 0px)` — and it took the
 * alignment away from a site that had been doing it itself. The plugin's
 * sheet loads after the site's, so `0` won; a value that means "nothing"
 * still beats a value that means something. The only declaration that cannot
 * overrule anybody is the one that is not printed.
 */
function diluxone_users_account_css(): string {
	$width = (string) diluxone_users_option( 'diluxone_users_account_row_w' );
	$pad   = (string) diluxone_users_option( 'diluxone_users_account_row_pad' );
	$body  = (string) diluxone_users_option( 'diluxone_users_account_body_pad' );
	$rows  = '';

	/*
	 * The number typed on the screen goes in as the FALLBACK of a property,
	 * not as the value. The rule still only exists because somebody answered
	 * — which is the part that matters — and the answer stays a value a site
	 * can move: a gutter that is 24px on a wide screen and 20px on a phone is
	 * one line of `@media` on `:root` rather than a rule about our classes,
	 * which is the thing this whole page exists to avoid.
	 */
	if ( '' !== trim( $width ) ) {
		$rows .= 'max-width:var(--diluxone-users-row-w,' . (int) $width . 'px);margin-inline:auto;';
	}

	if ( '' !== trim( $pad ) ) {
		$rows .= 'padding-inline:var(--diluxone-users-row-pad,' . (int) $pad . 'px);';
	}

	// Under the area itself, as strong as the stylesheet's own rule for a
	// contained area and printed after it, so a number typed is the number
	// drawn: as a bare class it lost to `--contained` and changed nothing.
	$css = '' === $rows ? '' : '.diluxone-users-account .diluxone-users-account__header-inner,'
		. '.diluxone-users-account .diluxone-users-account__nav--row,'
		. '.diluxone-users-account .diluxone-users-account__body{' . $rows . '}';

	/*
	 * The colour the area sits on, and the same reasoning as the rows: white
	 * boxes on a white page are not boxes, and a site that needs a shade
	 * behind the area was writing a rule for it. Printed only when answered,
	 * and through a property so the site can point it at its own token — a
	 * hex here would be one more colour that does not turn round with the
	 * rest of the site when the page goes dark.
	 */
	$ground = diluxone_users_account_ground();

	// With the theme's colours the text may turn light, so the shade is mixed
	// from the theme's own surface and text and turns with them.
	if ( '' !== $ground && diluxone_users_colors_from_theme() ) {
		$ground = diluxone_users_ground_tint( $ground );
	}

	// With no ground the area's text is the page's (the sheet sets none); on
	// a ground of the plugin's it is the plugin's text, which reads on it.
	if ( '' !== $ground ) {
		$css .= '.diluxone-users-account{background:var(--diluxone-users-ground,' . $ground . ');color:var(--diluxone-users-text);}';
	}

	// The strip's own measurements ride as properties, because the sheet
	// already reads them with the plugin's numbers as the fallback: unset,
	// nothing is printed and nothing is overruled.
	$bar = '';

	$diluxone_users_bars = array(
		'nav_top'    => 'nav-top',
		'nav_bottom' => 'nav-bottom',
		'bar_gap'    => 'bar-gap',
	);

	foreach ( $diluxone_users_bars as $diluxone_users_key => $diluxone_users_token ) {
		$diluxone_users_value = (string) diluxone_users_option( 'diluxone_users_account_' . $diluxone_users_key );

		if ( '' !== trim( $diluxone_users_value ) ) {
			$bar .= '--diluxone-users-' . $diluxone_users_token . ':' . (int) $diluxone_users_value . 'px;';
		}
	}

	if ( '' !== $bar ) {
		$css .= ':root{' . $bar . '}';
	}

	// Left and right are a rule and not a property, printed only when typed:
	// the menu is centred by an `auto` margin the plugin must not touch, so
	// they go on as padding — which moves the menu and leaves the strip's
	// background running the whole width, as the screen says.
	$left  = (string) diluxone_users_option( 'diluxone_users_account_nav_left' );
	$right = (string) diluxone_users_option( 'diluxone_users_account_nav_right' );

	if ( '' !== trim( $left ) || '' !== trim( $right ) ) {
		$css .= '.diluxone-users-account__bar .diluxone-users-account__nav{padding-inline:'
			. ( '' !== trim( $left ) ? (int) $left : 0 ) . 'px '
			. ( '' !== trim( $right ) ? (int) $right : 0 ) . 'px;}';
	}

	if ( '' !== trim( $body ) ) {
		/*
		 * Through the property the sheet already reads. Declared on `:root` it
		 * would be a token shadowing itself: this block is printed after the
		 * site's stylesheet, so a site that had set that property would get
		 * the number from this screen instead — the one place a documented
		 * property could not be set. As a fallback it is the other way round,
		 * which is the way round the rest of them work.
		 *
		 * On the area and not on its body: "above and below" is the room above
		 * its first row (the header, or the menu without one) and under the
		 * taller of the side menu and the content. On the body it left the
		 * header flush against the theme's and nothing at all under a side
		 * menu longer than the section. The door a stranger is shown wears
		 * the area's class too, with padding of its own, so it is left alone.
		 */
		$css .= '.diluxone-users-account:not(.diluxone-users-account--guest){padding-block:var(--diluxone-users-body-top,' . (int) $body . 'px) var(--diluxone-users-body-bottom,' . (int) $body . 'px);}';
	}

	return $css;
}

/** A notice with a bar down its left, or a soft filled box. */
function diluxone_users_notice_css(): string {
	if ( 'soft' !== (string) diluxone_users_option( 'diluxone_users_notice_style' ) ) {
		return '';
	}

	return '.diluxone-users-notice{'
		. '--diluxone-users-notice-edge:0;'
		. '--diluxone-users-notice-pad:14px 18px;'
		. '--diluxone-users-notice-radius:var(--diluxone-users-radius-sm);'
		. '--diluxone-users-notice-bg:var(--diluxone-users-notice-tint);'
		. '}';
}

/**
 * The three looks a button comes in.
 *
 * The filled one is the sheet's own, so it says nothing: a site that never
 * touched this gets exactly what it had.
 */
function diluxone_users_button_tokens(): string {
	$style = (string) diluxone_users_option( 'diluxone_users_button_style' );

	if ( 'outline' === $style ) {
		return '--diluxone-users-btn-bg:transparent;'
			. '--diluxone-users-btn-ink:var(--diluxone-users-accent);'
			. '--diluxone-users-btn-edge:var(--diluxone-users-accent);';
	}

	if ( 'soft' === $style ) {
		return '--diluxone-users-btn-bg:var(--diluxone-users-accent-soft);'
			. '--diluxone-users-btn-ink:var(--diluxone-users-accent);'
			. '--diluxone-users-btn-edge:transparent;';
	}

	return '';
}

/**
 * The plugin stylesheet, only if the site wants it.
 *
 * It is registered and not enqueued: each shortcode enqueues it as it draws,
 * so a page showing nothing of the plugin loads none of its CSS.
 *
 * A site with a design of its own has two roads, and the first usually
 * suffices: redefine the `--diluxone-users-*` properties so the components
 * take their colours from them, or turn the whole sheet off and style the
 * `diluxone-users-*` classes on its own.
 */
function diluxone_users_styles(): void {
	if ( ! diluxone_users_option( 'diluxone_users_styles' ) ) {
		return;
	}

	wp_register_style( 'diluxone-users', DILUXONE_USERS_URL . 'assets/diluxone-users.css', array(), diluxone_users_asset_version( 'assets/diluxone-users.css' ) );

	// The values chosen from the admin travel as properties, not as rules:
	// there is no file to generate or to invalidate, and what is touched is
	// exactly what the rest of the sheet was already reading.
	$css = diluxone_users_style_css();

	if ( '' !== $css ) {
		wp_add_inline_style( 'diluxone-users', $css );
	}

	// And if the page being requested is one the plugin draws, it is enqueued
	// here. Enqueueing it only when the shortcode draws arrives too late in
	// block themes, which assemble the template at another moment: in Twenty
	// Twenty-Five the sheet did not come out and everything looked raw. And
	// in the head, the early colour script (priority 7) finds it there.
	if ( diluxone_users_screen_drawn() ) {
		diluxone_users_enqueue_styles();
	}
}
add_action( 'wp_enqueue_scripts', 'diluxone_users_styles', 5 );

/**
 * Is the request one of the screens the plugin draws, known before the head?
 *
 * The one answer the head asks: a page carrying the plugin (a shortcode in
 * its content, a page chosen for one of its roles, a template that says so),
 * the page of its own, or the "Join this site" box at the top of the page.
 * Each gets the stylesheet and the colours kept from an earlier page before
 * the first paint; a screen missing here starts in the plugin's own colours
 * and turns to the theme's only once the footer's measurer runs.
 */
function diluxone_users_screen_drawn(): bool {
	return diluxone_users_page_has_shortcode() || diluxone_users_door_drawn() || diluxone_users_join_arriving();
}

/**
 * Does what is about to be drawn carry any of the plugin's shortcodes?
 *
 * A page chosen for one of the plugin's roles does, typed in it or not: it
 * draws its part by itself (diluxone_users_page_draws_itself()), which is
 * only once its content is drawn, after the head.
 */
function diluxone_users_page_has_shortcode(): bool {
	$post = get_post();

	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	if ( is_singular( 'page' ) && $post->ID === (int) get_queried_object_id() ) {
		foreach ( array_keys( diluxone_users_page_roles() ) as $option ) {
			if ( $post->ID === diluxone_users_page_here( $option ) ) {
				return true;
			}
		}
	}

	foreach ( array( 'diluxone_users_account', 'diluxone_users_account_nav', 'diluxone_users_login', 'diluxone_users_register', 'diluxone_users_fields', 'diluxone_users_accounts', 'diluxone_users_sessions', 'diluxone_users_handle', 'diluxone_users_avatar', 'diluxone_users_notifications', 'diluxone_users_join' ) as $shortcode ) {
		if ( has_shortcode( $post->post_content, $shortcode ) ) {
			return true;
		}
	}

	/**
	 * Filters whether this page needs the plugin stylesheet.
	 *
	 * A site drawing the shortcodes from a template — and not from the content
	 * — turns it on through here.
	 *
	 * @param bool    $needs
	 * @param WP_Post $post
	 */
	return (bool) apply_filters( 'diluxone_users_needs_styles', false, $post );
}

/** Enqueues the sheet, if it is registered. The shortcodes call it as they draw. */
function diluxone_users_enqueue_styles(): void {
	if ( ! wp_style_is( 'diluxone-users', 'registered' ) ) {
		return;
	}

	wp_enqueue_style( 'diluxone-users' );

	/**
	 * Fires when the plugin's stylesheet is enqueued on the front end.
	 *
	 * The moment for an add-on to enqueue a stylesheet of its own that builds
	 * on it (with `diluxone-users` as a dependency): only where the plugin's
	 * is, and never where the site turned the plugin's off.
	 *
	 * @since 1.0.0
	 */
	do_action( 'diluxone_users_enqueue_styles' );
}

/**
 * A box that opens and closes.
 *
 * It is a `<details>` and not a div with JavaScript: the browser already
 * knows how to open it, close it, focus it with the keyboard, search inside
 * it with Ctrl+F even when closed, and open it when printing. All of that
 * would have to be rewritten — badly — to arrive at the same place.
 *
 * @param string $title   The box heading.
 * @param bool   $open    Whether it starts open.
 * @param string $classes Extra classes.
 */
function diluxone_users_panel_open( string $title, bool $open = false, string $classes = '' ): void {
	printf(
		'<details class="diluxone-users-panel %1$s"%2$s>'
			. '<summary class="diluxone-users-panel__head">'
			. '<span class="diluxone-users-panel__title">%3$s</span>'
			// The arrow is an element and not a pseudo: that way it can be drawn
			// with two borders, the only thing that comes out crisp on any
			// screen, and turned as it opens.
			. '<span class="diluxone-users-panel__arrow" aria-hidden="true"></span>'
			. '</summary><div class="diluxone-users-panel__body">',
		esc_attr( $classes ),
		$open ? ' open' : '',
		esc_html( $title )
	);
}

/**
 * Closes the box opened with diluxone_users_panel_open().
 *
 * With `$save`, the box ends with a button of its own. Since every box on a
 * screen lives inside the same form, any of those buttons submits the whole
 * page: there is no need to remember which one to press or to go back up to
 * find it.
 */
function diluxone_users_panel_close( string $save = '' ): void {
	if ( '' !== $save ) {
		printf(
			'<p class="diluxone-users-panel__save"><button type="submit" class="diluxone-users-button">%s</button></p>',
			esc_html( $save )
		);
	}

	echo '</div></details>';
}
