import { Page, expect } from '@playwright/test';
import { DARK_SITE } from './dark-mode';

/**
 * The Google and Microsoft buttons, style "Each brand's colour", on a light
 * and a dark page: the settings, what each variant is painted with, and how
 * to read it (`signin-social-dark`, single site and the hub).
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
export async function paintOf(page: Page, id: 'google' | 'microsoft'): Promise<{ background: string; border: string; color: string }> {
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
