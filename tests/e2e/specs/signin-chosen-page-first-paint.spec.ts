import { test, expect } from '../support/fixtures';
import { DARK_GROUND, DARK_SITE, drawnIn, token } from '../support/dark-mode';

/**
 * A page chosen as the sign-in page with nothing typed in it (#266).
 *
 * It draws the form by itself, once its content is drawn: after the head.
 * Its stylesheet and the early colour script still have to be in the head,
 * or the card is drawn in the plugin's own white until the footer's measurer
 * runs. The site is the e2e mu-plugin's dark stand-in (`diluxone_e2e_dark`)
 * with the device dark; the measuring script is blocked on the chosen page,
 * so only what the head brought can paint it.
 */

const FORM = '.diluxone-users-login';
const SHEET = 'head link#diluxone-users-css';
const EARLY = 'head script#diluxone-users-theme-colors-early-js-after';

test.describe('A chosen sign-in page with nothing typed in it', () => {
	test('C1, C2: its head carries the stylesheet and the early script, and the card’s first paint is the dark colours measured before', async ({ options, guest, site, pages }) => {
		await options.set({ ...DARK_SITE });
		await guest.emulateMedia({ colorScheme: 'dark' });

		// An earlier visit measures the theme in its dark scheme.
		await guest.goto(pages.login.url);
		await guest.waitForFunction(() => Object.keys(localStorage).some((k) => k.endsWith(':dark')));

		const chosen = await site.page('chosen-signin-empty', '');

		try {
			await options.set({ diluxone_users_login_page: chosen.id });
			await guest.route('**/diluxone-users-theme-measure.js*', (route) => route.abort());

			await guest.goto(chosen.url);
			await expect(guest.locator(FORM).first(), 'the page draws the form by itself').toBeVisible();
			await expect(guest.locator(SHEET), 'the plugin’s stylesheet, in the head').toHaveCount(1);
			await expect(guest.locator(EARLY), 'the early colour script, in the head').toHaveCount(1);
			expect(await token(guest, 'surface'), 'the ground measured before, dark').toBe(DARK_GROUND);
			expect(await drawnIn(guest, FORM), 'light letters on a dark ground, with no measuring on this page').toBe('dark');
		} finally {
			await site.forgetPage('chosen-signin-empty');
		}
	});

	test('C3: a page that is not chosen and has no shortcode gets neither the stylesheet nor the early script', async ({ options, guest, site, pages }) => {
		await options.set({ ...DARK_SITE });
		await guest.emulateMedia({ colorScheme: 'dark' });
		await guest.goto(pages.login.url);
		await guest.waitForFunction(() => Object.keys(localStorage).some((k) => k.endsWith(':dark')));

		const plain = await site.page('not-chosen-plain', '<p>Nothing of the plugin here.</p>');

		try {
			await guest.goto(plain.url);
			await expect(guest.getByText('Nothing of the plugin here.')).toBeVisible();
			await expect(guest.locator(SHEET)).toHaveCount(0);
			await expect(guest.locator(EARLY)).toHaveCount(0);
		} finally {
			await site.forgetPage('not-chosen-plain');
		}
	});
});
