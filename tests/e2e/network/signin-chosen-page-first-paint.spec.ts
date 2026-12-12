import { test, expect } from './support';
import { DARK_GROUND, DARK_SITE, drawnIn, token } from '../support/dark-mode';

/**
 * The hub's sign-in page chosen with nothing typed in it (#266): the same
 * claim as the single site's suite, on the one site of the network that has
 * the page. Its head carries the stylesheet and the early colour script, so
 * with the measuring script blocked the card is still drawn in the dark
 * colours measured on an earlier visit.
 */

const FORM = '.diluxone-users-login';

test.describe('The hub’s chosen sign-in page with nothing typed in it', () => {
	test('C1, C2: its head carries the stylesheet and the early script, and the card’s first paint is the dark colours measured before', async ({ hub, guest }) => {
		await hub.set({ ...DARK_SITE });
		await guest.emulateMedia({ colorScheme: 'dark' });

		await guest.goto(hub.pages.login.url);
		await guest.waitForFunction(() => Object.keys(localStorage).some((k) => k.endsWith(':dark')));

		const chosen = await hub.site.page('chosen-signin-empty', '');

		try {
			await hub.set({ diluxone_users_login_page: chosen.id });
			await guest.route('**/diluxone-users-theme-measure.js*', (route) => route.abort());

			await guest.goto(chosen.url);
			await expect(guest.locator(FORM).first(), 'the page draws the form by itself').toBeVisible();
			await expect(guest.locator('head link#diluxone-users-css'), 'the plugin’s stylesheet, in the head').toHaveCount(1);
			await expect(guest.locator('head script#diluxone-users-theme-colors-early-js-after'), 'the early colour script, in the head').toHaveCount(1);
			expect(await token(guest, 'surface'), 'the ground measured before, dark').toBe(DARK_GROUND);
			expect(await drawnIn(guest, FORM)).toBe('dark');
		} finally {
			await hub.site.forgetPage('chosen-signin-empty');
		}
	});
});
