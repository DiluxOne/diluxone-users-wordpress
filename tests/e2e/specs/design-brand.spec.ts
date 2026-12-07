import type { Locator, Page } from '@playwright/test';
import { test, expect } from '../support/fixtures';
import { adminUrl, savePanel } from '../support/ui';
import { resolvedColour, rgb } from '../support/admin-content';
import { devWp } from '../support/admin-ops';
import { ASTRA, activateTheme } from '../support/themes';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * Your brand: one question, three answers, and what
 * hangs off each of them.
 *
 * The screen used to be six blocks in a column and it was read as six
 * questions, which is what it was. Now it is one — where the plugin's look
 * comes from — and everything else is a child of the answer that needs it.
 * That shape is only true if the browser actually shows and hides the right
 * things, and if the thing shown is in a state somebody can act on: a row of
 * colour squares with nothing in them is a screen that answers 200 and still
 * cannot be used.
 *
 * Nothing in here is found by its words. The site this runs against is in
 * Spanish and the plugin ships eight locales, so every hold is a name, an id
 * or a class: the radio posts `diluxone_users_look`, the accent's swatches
 * carry `data-diluxone-users-swatches`, the picture of Users+ Pro's map of the
 * theme's colours `data-diluxone-users-pro`, and its squares are
 * `.diluxone-users-palette__chip`.
 */

test.use({ storageState: ADMIN_STATE });

const BRAND = adminUrl('diluxone-users-design', 'brand');

/** The three answers, by the value each one posts. */
type Look = 'theme' | 'own' | 'site';

function look(page: Page, answer: Look): Locator {
	return page.locator(`input[name="diluxone_users_look"][value="${answer}"]`);
}

/** The card of one answer and everything indented under it. */
function branch(page: Page, answer: Look): Locator {
	return page.locator('.du-choice-group').filter({ has: look(page, answer) });
}

/** What belongs to "I choose it here": the accent's swatches. */
function accent(page: Page): Locator {
	return page.locator('[data-diluxone-users-swatches="diluxone_users_style_accent"]');
}

/** "From your theme" as Users+ Pro's preview, which it no longer is (#255). */
function fromTheme(page: Page): Locator {
	return page.locator('[data-diluxone-users-pro="design/brand/theme"]');
}

/** After it, the rows of which colour does what, Users+ Pro's too. */
function fineTuning(page: Page): Locator {
	return page.locator('[data-diluxone-users-pro="design/brand/color-map"]');
}

/** What belongs to "the site writes it": the properties, to copy. */
function properties(page: Page): Locator {
	return branch(page, 'site').locator('.du-note');
}

test.describe('Your brand › one question, and what hangs off the answer', () => {
	test('each answer shows its own and hides the others, and “from your theme” is a real answer', async ({ page, options }) => {
		// From a known answer rather than from whatever the last run left: the
		// assertion is about what changes when the answer changes. The key of
		// before #188 is not read: the stored answer is the plugin's own.
		await options.set({ diluxone_users_styles: 1, diluxone_users_colors: 'theme', diluxone_users_colors_theme: 0, diluxone_e2e_colors_from_theme: null, diluxone_users_pro_previews: 1 });

		await page.goto(BRAND);

		await expect(look(page, 'own')).toBeChecked();
		await expect(accent(page)).toBeVisible();
		await expect(properties(page)).toBeHidden();

		await expect(look(page, 'theme'), 'an answer to post').toBeEnabled();
		await expect(fromTheme(page), 'no Users+ Pro preview of it').toHaveCount(0);

		await look(page, 'site').check();

		await expect(properties(page)).toBeVisible();
		await expect(accent(page)).toBeHidden();

		await look(page, 'theme').check();

		await expect(properties(page)).toBeHidden();
		await expect(accent(page)).toBeHidden();
	});

	/**
	 * The squares beside the seven parts, which is where the screen was worst.
	 *
	 * A part nobody mapped was painted `transparent`: a bordered square with
	 * nothing in it, seven of them in a column, indistinguishable from a
	 * checkbox nobody has ticked. The claim is not that a particular colour is
	 * in there — that is the theme's business — but that there is one.
	 */
	test('no colour square is left empty', async ({ page, options }) => {
		await options.set({
			diluxone_users_styles: 1,
			diluxone_users_pro_previews: 1,
		});

		await page.goto(BRAND);

		const chips = fineTuning(page).locator('.diluxone-users-palette__chip');

		await expect(chips.first()).toBeVisible();

		const painted = await chips.evaluateAll((squares: Element[]) =>
			squares.map((square) => window.getComputedStyle(square).backgroundColor)
		);

		expect(painted.length).toBe(7);

		for (const colour of painted) {
			expect(colour).not.toBe('rgba(0, 0, 0, 0)');
			expect(colour).not.toBe('transparent');
		}
	});
});

test.describe('Your brand › what the one question is kept as', () => {
	const KEYS = ['diluxone_users_styles', 'diluxone_users_colors_theme', 'diluxone_users_colors'];

	/**
	 * One question on the screen, two settings underneath it: whether the
	 * stylesheet is loaded, and whether its colours are the theme's. "The
	 * site writes it" leaves the colour answer as it was, and nothing is
	 * written under the key of before #188.
	 */
	test('each answer writes the settings that are actually read', async ({ page, site, options }) => {
		await options.keep(KEYS);
		await options.set({ diluxone_users_colors: null, diluxone_e2e_colors_from_theme: null });

		const expected: Array<[Look, string, string]> = [
			['own', '1', '0'],
			['site', '0', '0'],
			['theme', '1', '1'],
			['site', '0', '1'],
		];

		for (const [answer, styles, colours] of expected) {
			await page.goto(BRAND);
			await look(page, answer).check();
			await savePanel(page);

			const got = await site.getOptions(KEYS);

			expect(String(got.diluxone_users_styles), answer).toBe(styles);
			expect(String(got.diluxone_users_colors_theme), answer).toBe(colours);
			expect(got.diluxone_users_colors ?? null, answer).toBeNull();
		}
	});

	/**
	 * Trying the theme's palette for an afternoon does not cost you your colour.
	 *
	 * With an add-on's theme colours (Users+ Pro's), the picker is folded
	 * away and a folded control may not be posted at all — so the save must
	 * not read an absence as "no colour" and write the accent away.
	 */
	test('the accent, a colour kept from Users+ Pro included, survives a save made while an add-on’s theme palette is in use', async ({
		page,
		site,
		options,
	}) => {
		await options.set({
			diluxone_users_styles: 1,
			diluxone_e2e_colors_from_theme: 1,
			diluxone_users_style_accent: '#123456',
		});

		await page.goto(BRAND);

		await expect(accent(page)).toBeHidden();

		await savePanel(page);

		const got = await site.getOptions(['diluxone_users_style_accent']);

		expect(String(got.diluxone_users_style_accent)).toBe('#123456');
	});
});

test.describe('Your brand › the plugin’s own colours on the front end', () => {
	/**
	 * With "The plugin's own colours" chosen, the plugin paints with its
	 * palette and the accent chosen here, light and dark, even on a site that
	 * still holds the key of before #188; the theme is not measured.
	 */
	for (const scheme of ['light', 'dark'] as const) {
		test(`the sign-in page is drawn with the palette accent, ${scheme}`, async ({ guest, pages, options }) => {
			await options.set({
				diluxone_users_styles: 1,
				diluxone_users_colors: 'theme',
				diluxone_users_colors_theme: 0,
				diluxone_e2e_colors_from_theme: null,
				diluxone_users_style_accent: '#6d28d9',
			});

			await guest.emulateMedia({ colorScheme: scheme });
			await guest.goto(pages.login.url);

			expect(await resolvedColour(guest, '--diluxone-users-accent')).toBe(rgb('#6d28d9'));
			expect(await guest.locator('.diluxone-users-login form button[type="submit"]').first().evaluate((button) => getComputedStyle(button).backgroundColor)).toBe(rgb('#6d28d9'));
			await expect(guest.locator('script#diluxone-users-theme-colors-js'), 'the theme is not measured').toHaveCount(0);
		});
	}
});

test.describe('Your brand › the theme’s colours, as a new install has them', () => {
	test.describe.configure({ mode: 'serial' });

	let undo = () => {};

	test.beforeAll(() => {
		undo = activateTheme(devWp, ASTRA);
	});

	test.afterAll(() => {
		undo();
	});

	/** Astra's palette, as the page resolves its own `--ast-global-color-*`. */
	async function astraPalette(page: Page): Promise<string[]> {
		const colours: string[] = [];

		for (let i = 0; i < 9; i++) {
			colours.push(await resolvedColour(page, `--ast-global-color-${i}`));
		}

		return colours;
	}

	/**
	 * #255 C1: with only the free plugin on Astra and nothing written, the
	 * sign-in card is painted with the theme's palette, and Your brand says
	 * so, with no Users+ Pro badge on the answer.
	 */
	test('a fresh install takes the theme’s palette and Your brand shows “From your theme”', async ({ page, guest, pages, options }) => {
		await options.set({
			diluxone_users_styles: 1,
			diluxone_users_colors_theme: null,
			diluxone_e2e_colors_from_theme: null,
			diluxone_users_login_template: 'card',
			diluxone_users_pro_previews: 1,
		});

		await guest.emulateMedia({ colorScheme: 'light' });
		await guest.goto(pages.login.url);
		await expect(guest.locator('.diluxone-users-login')).toBeVisible();

		const palette = await astraPalette(guest);

		for (const token of ['--diluxone-users-surface', '--diluxone-users-text', '--diluxone-users-accent']) {
			await expect.poll(() => resolvedColour(guest, token), { message: `${token} is one of Astra's colours (${palette.join(' ')})` }).toMatch(new RegExp(`^(${palette.map((c) => c.replace(/[()]/g, '\\$&')).join('|')})$`));
		}

		await page.goto(BRAND);

		await expect(page.locator('input[name="diluxone_users_look"][value="theme"]')).toBeChecked();
		await expect(fromTheme(page), 'no Users+ Pro preview of it').toHaveCount(0);
		await expect(page.locator('.du-choice-group').filter({ has: page.locator('input[name="diluxone_users_look"][value="theme"]') }).locator('.diluxone-users-state--pro'), 'no badge').toHaveCount(0);
	});
});
