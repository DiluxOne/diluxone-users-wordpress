import { Page } from '@playwright/test';
import { test, expect } from '../support/fixtures';
import { DARK_SITE, themeSwitch } from '../support/dark-mode';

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

/** The two networks set up and on the sign-in form, drawn in each brand's colour. */
export const BRAND_BUTTONS = {
	diluxone_users_sso_login: 1,
	diluxone_users_sso: {
		google: { active: 1, id: 'e2e-google-id', secret: 'e2e-google-secret', tested: 1 },
		microsoft: { active: 1, id: 'e2e-microsoft-id', secret: 'e2e-microsoft-secret', tested: 1 },
	},
	diluxone_users_sso_button_skin: 'brand',
	diluxone_users_sso_button_show: 'icon-text',
};

/** Dark mode follows › the site's own switch, `is-dark` on <html>. */
export const FOLLOWS_SITE = {
	...DARK_SITE,
	diluxone_e2e_switch: 'class',
	diluxone_users_dark_follows: 'site',
	diluxone_users_dark_signal: 'html .is-dark',
	diluxone_users_light_signal: '',
};

/** Dark mode follows › the visitor's device. */
export const FOLLOWS_DEVICE = { ...DARK_SITE, diluxone_e2e_switch: '', diluxone_users_dark_follows: 'device' };

/** What each button is painted with, by the browser, as `rgb()`. */
export const PAINT = {
	light: {
		google: { background: 'rgb(255, 255, 255)', border: 'rgb(218, 220, 224)', color: 'rgb(60, 64, 67)' },
		microsoft: { background: 'rgb(255, 255, 255)', border: 'rgb(218, 220, 224)', color: 'rgb(60, 64, 67)' },
	},
	dark: {
		google: { background: 'rgb(19, 19, 20)', border: 'rgb(142, 145, 143)', color: 'rgb(227, 227, 227)' },
		microsoft: { background: 'rgb(47, 47, 47)', border: 'rgba(0, 0, 0, 0)', color: 'rgb(255, 255, 255)' },
	},
};

export const BUTTON = (id: 'google' | 'microsoft') => `a.diluxone-users-social--${id}`;

/** A button's fill, edge and text, as the browser has them (the border its top edge). */
export async function paintOf(page: Page, id: 'google' | 'microsoft'): Promise<{ background: string; border: string; color: string; width?: string }> {
	return page.locator(BUTTON(id)).first().evaluate((a) => {
		const s = getComputedStyle(a);

		return { background: s.backgroundColor, border: s.borderTopColor, color: s.color };
	});
}

/** The border's width, as the browser has it. */
export function borderWidth(page: Page, id: 'google' | 'microsoft'): Promise<string> {
	return page.locator(BUTTON(id)).first().evaluate((a) => getComputedStyle(a).borderTopWidth);
}

/** Every painted part of a button's logo: each shape's fill, in order. */
export function logoOf(page: Page, id: 'google' | 'microsoft'): Promise<string[]> {
	return page.locator(`${BUTTON(id)} svg`).first().evaluate((svg) =>
		Array.from(svg.querySelectorAll('path, rect, circle, polygon')).map((shape) => getComputedStyle(shape).fill)
	);
}

/** Both buttons as they are painted for the scheme, waiting out the colour transition. */
export async function expectVariant(page: Page, scheme: 'dark' | 'light'): Promise<void> {
	for (const id of ['google', 'microsoft'] as const) {
		await expect.poll(() => paintOf(page, id), { message: `${id}: the ${scheme} variant` }).toEqual(PAINT[scheme][id]);
	}
}

/** The visitor's choice on the stand-in's switch, kept in the browser and put on <html> as the page opens. */
export async function chooseScheme(page: Page, url: string, scheme: 'dark' | 'light'): Promise<void> {
	await page.goto(url);
	await page.evaluate((v) => localStorage.setItem('e2e-scheme', v), scheme);
	await page.reload();
}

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
		await options.set({ ...BRAND_BUTTONS, diluxone_users_dark_follows: 'device' });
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
