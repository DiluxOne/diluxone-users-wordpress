import { Page } from '@playwright/test';
import { test, expect } from '../support/fixtures';
import { resolvedColour, signInMember } from '../support/admin-content';
import { devWp } from '../support/admin-ops';
import { DARK_GROUND, DARK_SITE, groundBehind, readings, themeSwitch, unreadable } from '../support/dark-mode';
import { ASTRA, CARD_BOX, isDark, wearLook } from '../support/themes';

/**
 * The account area on a site with a dark mode, with Colours › the theme's.
 *
 * The site is the e2e mu-plugin's stand-in (`diluxone_e2e_dark`): a theme
 * with no palette, whose ground goes dark and text light when the system asks
 * for it and when its own switch puts `is-dark` on <html>. Readable is the
 * WCAG bar, 4.5:1, between every heading of the area and the ground actually
 * painted behind it.
 */

const AREA = '.diluxone-users-account';
const HEADINGS = `${AREA} :is(h1, h2, h3, h4, h5, h6)`;

async function headingsRead(page: Page): Promise<void> {
	const all = await readings(page, HEADINGS);

	expect(all.length, 'the area has headings to read').toBeGreaterThan(0);
	expect(unreadable(all), 'every heading at 4.5:1 or more').toEqual([]);
}

test.describe('The account area in dark mode › the ground “The theme’s”', () => {
	test.beforeEach(async ({ options }) => {
		await options.set({ ...DARK_SITE, diluxone_users_account_ground: '' });
	});

	test('opened in the system’s dark mode, the area sits on the page’s own ground and every heading reads', async ({ guest, site, pages }) => {
		await guest.emulateMedia({ colorScheme: 'dark' });
		await signInMember(guest, site, pages.login.url, 'dark-open');

		await guest.goto(pages.account.url);
		await expect.poll(() => groundBehind(guest, AREA), { message: 'the page’s own ground' }).toBe(DARK_GROUND);
		expect(await guest.locator(AREA).evaluate((element) => getComputedStyle(element).backgroundColor), 'no ground of its own').toBe('rgba(0, 0, 0, 0)');
		await expect.poll(async () => unreadable(await readings(guest, HEADINGS))).toEqual([]);
		await headingsRead(guest);
	});

	test('each scheme opens with what was measured in it, before anything measures again', async ({ guest, site, pages }) => {
		await signInMember(guest, site, pages.login.url, 'dark-kept');

		await guest.emulateMedia({ colorScheme: 'light' });
		await guest.goto(pages.account.url);
		await headingsRead(guest);

		await guest.emulateMedia({ colorScheme: 'dark' });
		await guest.goto(pages.account.url);
		await expect.poll(async () => unreadable(await readings(guest, HEADINGS))).toEqual([]);

		// From here on only what the browser kept paints the theme's colours.
		await guest.route('**/diluxone-users-theme-measure.js*', (route) => route.abort());

		await guest.emulateMedia({ colorScheme: 'light' });
		await guest.goto(pages.account.url);
		await headingsRead(guest);

		await guest.emulateMedia({ colorScheme: 'dark' });
		await guest.goto(pages.account.url);
		expect(await groundBehind(guest, AREA)).toBe(DARK_GROUND);
		await headingsRead(guest);
	});

	test('the system switching to dark mode on an open page is measured again', async ({ guest, site, pages }) => {
		await guest.emulateMedia({ colorScheme: 'light' });
		await signInMember(guest, site, pages.login.url, 'dark-switch');

		await guest.goto(pages.account.url);
		await headingsRead(guest);

		await guest.emulateMedia({ colorScheme: 'dark' });
		await expect.poll(() => groundBehind(guest, AREA)).toBe(DARK_GROUND);
		await expect.poll(async () => unreadable(await readings(guest, HEADINGS)), { message: 'every heading at 4.5:1 or more' }).toEqual([]);

		// What the light page measured is still the light page's.
		await guest.emulateMedia({ colorScheme: 'light' });
		await expect.poll(() => groundBehind(guest, AREA)).not.toBe(DARK_GROUND);
		await expect.poll(async () => unreadable(await readings(guest, HEADINGS))).toEqual([]);
	});

	test('the theme’s own switch (a class on <html>) is measured again too', async ({ guest, site, pages }) => {
		await guest.emulateMedia({ colorScheme: 'light' });
		await signInMember(guest, site, pages.login.url, 'dark-class');

		await guest.goto(pages.account.url);
		await headingsRead(guest);

		await themeSwitch(guest, true);
		await expect.poll(() => groundBehind(guest, AREA)).toBe(DARK_GROUND);
		await expect.poll(async () => unreadable(await readings(guest, HEADINGS)), { message: 'every heading at 4.5:1 or more' }).toEqual([]);

		await themeSwitch(guest, false);
		await expect.poll(() => groundBehind(guest, AREA)).not.toBe(DARK_GROUND);
		await expect.poll(async () => unreadable(await readings(guest, HEADINGS))).toEqual([]);
	});
});

/** The ground palette's shades, as stored. */
const SHADES = { mist: '#f5f6f8', sky: '#eef3fb', sage: '#eef6f1', paper: '#f7f5f0' };

/** The area's own ground, and its text read on it, as the reader sees them. */
async function areaReads(page: Page): Promise<void> {
	const [area] = await readings(page, AREA);

	expect(area.ground, 'a shade of its own, not the page’s').not.toBe(DARK_GROUND);
	expect(unreadable([area]), 'the area’s text at 4.5:1 or more on its ground').toEqual([]);
	await headingsRead(page);
}

test.describe('The account area in dark mode › a shade of the palette', () => {
	for (const [name, shade] of Object.entries(SHADES)) {
		test(`${name}: in the system’s dark mode and with the theme’s own switch, the shade turns and its text reads`, async ({ options, guest, site, pages }) => {
			await options.set({ ...DARK_SITE, diluxone_users_account_ground: shade });
			await guest.emulateMedia({ colorScheme: 'light' });
			await signInMember(guest, site, pages.login.url, `dark-${name}`);

			await guest.goto(pages.account.url);
			await areaReads(guest);
			const light = await groundBehind(guest, AREA);

			await guest.emulateMedia({ colorScheme: 'dark' });
			await expect.poll(() => groundBehind(guest, AREA), { message: 'the shade turns with the theme' }).not.toBe(light);
			await expect.poll(async () => unreadable(await readings(guest, `${AREA}, ${HEADINGS}`))).toEqual([]);
			await areaReads(guest);

			await guest.emulateMedia({ colorScheme: 'light' });
			await expect.poll(() => groundBehind(guest, AREA)).toBe(light);

			await themeSwitch(guest, true);
			await expect.poll(() => groundBehind(guest, AREA)).not.toBe(light);
			await expect.poll(async () => unreadable(await readings(guest, `${AREA}, ${HEADINGS}`))).toEqual([]);
			await areaReads(guest);
		});
	}
});

/**
 * #255 C2: the free plugin alone, with the theme's colours as a new install
 * has them (no e2e switch, nothing stored), on Astra with its dark palette,
 * which stands in for a theme whose dark scheme changes its palette. The
 * sign-in card and the account area are drawn on a dark surface, and their
 * text and labels read at 4.5:1 or more on it.
 */
test.describe('The theme’s dark palette, with the free plugin alone', () => {
	test.describe.configure({ mode: 'serial' });

	let undo = () => {};

	test.beforeAll(() => {
		undo = wearLook(devWp, { name: 'Astra, dark', theme: ASTRA, dark: true });
	});

	test.afterAll(() => {
		undo();
	});

	test.beforeEach(async ({ options, guest }) => {
		await options.set({
			diluxone_users_styles: 1,
			diluxone_users_colors_theme: null,
			diluxone_e2e_colors_from_theme: null,
			diluxone_users_login_template: 'card',
			diluxone_users_account_ground: '',
		});
		await guest.emulateMedia({ colorScheme: 'dark' });
	});

	test('the sign-in card is dark and its text and labels read', async ({ guest, pages }) => {
		await guest.goto(pages.login.url);
		await expect(guest.locator(CARD_BOX)).toBeVisible();

		await expect.poll(async () => isDark(await resolvedColour(guest, '--diluxone-users-surface')), { message: 'the surface is the theme’s dark one' }).toBe(true);
		await expect.poll(async () => isDark(await groundBehind(guest, `${CARD_BOX} label`)), { message: 'the card is dark' }).toBe(true);

		const all = await readings(guest, `${CARD_BOX} :is(h1, h2, h3, label, p)`);

		expect(all.length, 'the card has text to read').toBeGreaterThan(0);
		expect(unreadable(all), 'its text and labels at 4.5:1 or more').toEqual([]);
	});

	test('the account’s surface is dark and its text and labels read', async ({ guest, site, pages }) => {
		await signInMember(guest, site, pages.login.url, 'astra-dark');
		await guest.goto(pages.account.url);
		await expect(guest.locator(AREA)).toBeVisible();

		await expect.poll(async () => isDark(await resolvedColour(guest, '--diluxone-users-surface')), { message: 'the surface is the theme’s dark one' }).toBe(true);
		await expect.poll(async () => unreadable(await readings(guest, `${AREA} :is(h1, h2, h3, h4, h5, h6, label, p)`))).toEqual([]);

		const all = await readings(guest, `${AREA} :is(h1, h2, h3, h4, h5, h6, label, p)`);

		expect(all.length, 'the area has text to read').toBeGreaterThan(0);
		expect(unreadable(all), 'its text and labels at 4.5:1 or more').toEqual([]);
	});
});
