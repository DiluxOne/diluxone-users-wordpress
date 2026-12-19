import { test, expect } from './support';
import { themeSwitch } from '../support/dark-mode';
import { BRAND_BUTTONS, BUTTON, FOLLOWS_DEVICE, FOLLOWS_SITE, chooseScheme, expectVariant, logoOf } from '../support/social-dark';

/**
 * The Google and Microsoft buttons on the hub's sign-in page, in a dark and a
 * light scheme: the same claims as the single site's suite
 * (`specs/signin-social-dark`), on the one site of the network that has the
 * page, where the dark-mode settings are the hub's and the networks the
 * network's.
 */

test.describe('The hub’s Google and Microsoft buttons on a dark page', () => {
	test('C1: the hub’s signal marks the page dark: each brand’s own dark button, the logos unchanged', async ({ hub, guest }) => {
		await hub.set({ ...FOLLOWS_SITE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'light' });

		await chooseScheme(guest, hub.pages.login.url, 'light');
		await expect(guest.locator(BUTTON('google'))).toBeVisible();
		const logos = { google: await logoOf(guest, 'google'), microsoft: await logoOf(guest, 'microsoft') };

		await chooseScheme(guest, hub.pages.login.url, 'dark');
		await expectVariant(guest, 'dark');

		for (const id of ['google', 'microsoft'] as const) {
			expect(await logoOf(guest, id), `${id}: the logo in its own colours`).toEqual(logos[id]);
		}
	});

	test('C2: Dark mode follows the device, and the visitor’s system is dark: the same dark buttons', async ({ hub, guest }) => {
		await hub.set({ ...FOLLOWS_DEVICE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'dark' });
		await guest.goto(hub.pages.login.url);
		await expect(guest.locator(BUTTON('google'))).toBeVisible();
		await expectVariant(guest, 'dark');
	});

	test('C3: a light page keeps today’s white buttons', async ({ hub, guest }) => {
		await hub.set({ ...FOLLOWS_SITE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'dark' });
		await chooseScheme(guest, hub.pages.login.url, 'light');
		await expect(guest.locator('html')).toHaveAttribute('data-diluxone-users-scheme', 'light');
		await expectVariant(guest, 'light');
	});

	test('C4: the hub’s switch flipped on the open page: the buttons change variant both ways, without a reload', async ({ hub, guest }) => {
		await hub.set({ ...FOLLOWS_SITE, ...BRAND_BUTTONS });
		await guest.emulateMedia({ colorScheme: 'light' });
		await chooseScheme(guest, hub.pages.login.url, 'light');
		await expectVariant(guest, 'light');
		await guest.evaluate(() => ((window as unknown as { e2eSamePage: boolean }).e2eSamePage = true));

		for (const dark of [true, false]) {
			await themeSwitch(guest, dark);
			await expectVariant(guest, dark ? 'dark' : 'light');
		}

		expect(await guest.evaluate(() => (window as unknown as { e2eSamePage?: boolean }).e2eSamePage), 'the same page, not a reload').toBe(true);
	});
});
