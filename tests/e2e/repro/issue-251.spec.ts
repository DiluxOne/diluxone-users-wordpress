import { test, expect } from '../support/fixtures';
import { readings, themeSwitch, unreadable } from '../support/dark-mode';

/**
 * Issue #251: with the plugin's own colours, the sign-in card paints its own
 * light surface but does not set the colour of the text on it, so a theme in
 * its dark scheme that colours labels directly leaves "Email or username",
 * "Password" and "Remember me" light on the card's light surface.
 *
 * The reporter expects the card to do what the account's panels do: the labels
 * on the card read at 4.5:1 or more against what is behind them.
 *
 * The stand-in theme is a stylesheet added to the page's head as it is served:
 * under `html.is-dark` its ground goes dark and its text light, and it colours
 * labels directly, as Astra with a dark palette does.
 */

const STAND_IN_THEME = `<style id="stand-in-theme">
html.is-dark,html.is-dark body{background:#15171c;color:#e6e8ec}
html.is-dark label{color:#e6e8ec}
</style>`;

const LABELS = '.diluxone-users-login-frame--card :is(.login-username, .login-password, .login-remember) label';

test.describe('Issue 251: the sign-in card’s labels on a theme in its dark scheme', () => {
	test('the labels on the card read at 4.5:1 against what is behind them', async ({ guest, pages, options }) => {
		await options.set({
			diluxone_users_login_template: 'card',
			diluxone_users_login_method: 'password',
			diluxone_users_login_layout: 'stack',
			diluxone_users_styles: 1,
			diluxone_e2e_colors_from_theme: 0,
			diluxone_e2e_dark: 0,
			diluxone_users_sso_login: 0,
			diluxone_e2e_sso: 0,
		});

		const path = new URL(pages.login.url, 'http://x').pathname;

		await guest.route(
			(url) => url.pathname === path,
			async (route) => {
				const response = await route.fetch();

				await route.fulfill({ response, body: (await response.text()).replace('</head>', `${STAND_IN_THEME}</head>`) });
			}
		);
		await guest.goto(pages.login.url);
		await expect(guest.locator('.diluxone-users-login-frame--card .diluxone-users-login')).toBeVisible();

		await themeSwitch(guest, true);

		const labels = await readings(guest, LABELS);

		expect(labels.length, 'the card has its three labels to read').toBe(3);
		expect(unreadable(labels), 'every label on the card at 4.5:1 or more').toEqual([]);
	});
});
