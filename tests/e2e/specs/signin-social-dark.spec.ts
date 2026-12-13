import { test, expect } from '../support/fixtures';
import { themeSwitch } from '../support/dark-mode';
import { BRAND_BUTTONS, BUTTON, FOLLOWS_DEVICE, FOLLOWS_SITE, borderWidth, chooseScheme, expectVariant, logoOf } from '../support/social-dark';

/**
 * The Google and Microsoft buttons, style "Each brand's colour", on a dark
 * page: each brand's own dark variant, by the rule the plugin's other
 * surfaces follow (Dark mode follows › the site's own switch, or the
 * device's).
 *
 * The site is the e2e mu-plugin's dark stand-in with the colours from the
 * theme (`diluxone_e2e_dark`), with its switch of its own as a class
 * (`diluxone_e2e_switch: 'class'`): `is-dark` on <html>, put there from what
 * the visitor chose, kept in their browser.
 */

test.describe('The Google and Microsoft buttons on a dark page', () => {
	test('C1: the site’s signal marks the page dark: each brand’s own dark button, the logos unchanged', async ({ options, guest, pages }) => {
		await options.set({ ...FOLLOWS_SITE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'light' });

		await chooseScheme(guest, pages.login.url, 'light');
		await expect(guest.locator(BUTTON('google'))).toBeVisible();
		await expect(guest.locator(BUTTON('microsoft'))).toBeVisible();
		const logos = { google: await logoOf(guest, 'google'), microsoft: await logoOf(guest, 'microsoft') };

		await chooseScheme(guest, pages.login.url, 'dark');
		await expect(guest.locator('html'), 'the site’s signal on the page').toHaveClass(/\bis-dark\b/);
		await expectVariant(guest, 'dark');
		expect(await borderWidth(guest, 'google'), 'Google’s 1px stroke').toBe('1px');

		for (const id of ['google', 'microsoft'] as const) {
			expect(await logoOf(guest, id), `${id}: the logo in its own colours`).toEqual(logos[id]);
			expect(logos[id].length, `${id}: a logo to compare`).toBeGreaterThan(0);
		}
	});

	test('C2: Dark mode follows the device, and the visitor’s system is dark: the same dark buttons', async ({ options, guest, pages }) => {
		await options.set({ ...FOLLOWS_DEVICE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'dark' });

		await guest.goto(pages.login.url);
		await expect(guest.locator(BUTTON('google'))).toBeVisible();
		await expect(guest.locator('html'), 'no switch of the site’s on the page').not.toHaveClass(/\bis-dark\b/);
		await expectVariant(guest, 'dark');
		expect(await borderWidth(guest, 'google'), 'Google’s 1px stroke').toBe('1px');

		// The system turning light on the open page: the light buttons again.
		await guest.emulateMedia({ colorScheme: 'light' });
		await expectVariant(guest, 'light');
	});

	test('C3: a light page keeps today’s white buttons, whichever rule decides', async ({ options, guest, pages }) => {
		// The site's switch light, the device dark: the site's switch decides.
		await options.set({ ...FOLLOWS_SITE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'dark' });
		await chooseScheme(guest, pages.login.url, 'light');
		await expect(guest.locator(BUTTON('google'))).toBeVisible();
		await expect(guest.locator('html')).toHaveAttribute('data-diluxone-users-scheme', 'light');
		await expectVariant(guest, 'light');

		// The device's, light.
		await options.set({ ...FOLLOWS_DEVICE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'light' });
		await guest.goto(pages.login.url);
		await expect(guest.locator('html')).toHaveAttribute('data-diluxone-users-scheme', 'light');
		await expectVariant(guest, 'light');
	});

	test('C3: with the plugin’s own colours there is one light palette: the buttons stay white on a dark device', async ({ options, guest, pages }) => {
		// Design › Your brand › "The plugin's own colours": the theme's are the default.
		await options.set({ ...BRAND_BUTTONS, diluxone_users_colors_theme: 0, diluxone_users_dark_follows: 'device' });
		await guest.emulateMedia({ colorScheme: 'dark' });
		await guest.goto(pages.login.url);
		await expect(guest.locator(BUTTON('google'))).toBeVisible();
		await expect(guest.locator('html')).not.toHaveAttribute('data-diluxone-users-scheme', /./);
		await expectVariant(guest, 'light');
	});

	test('C4: the site’s switch flipped on the open page: the buttons change variant both ways, without a reload', async ({ options, guest, pages }) => {
		await options.set({ ...FOLLOWS_SITE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'light' });
		await chooseScheme(guest, pages.login.url, 'light');
		await expect(guest.locator(BUTTON('google'))).toBeVisible();
		await expectVariant(guest, 'light');

		// A mark the page keeps only while it is not loaded again.
		await guest.evaluate(() => ((window as unknown as { e2eSamePage: boolean }).e2eSamePage = true));

		for (const dark of [true, false]) {
			await themeSwitch(guest, dark);
			await expect(guest.locator('html')).toHaveAttribute('data-diluxone-users-scheme', dark ? 'dark' : 'light');
			await expectVariant(guest, dark ? 'dark' : 'light');
		}

		expect(await guest.evaluate(() => (window as unknown as { e2eSamePage?: boolean }).e2eSamePage), 'the same page, not a reload').toBe(true);
	});
});
