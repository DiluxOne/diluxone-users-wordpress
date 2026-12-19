import { test, expect } from '../support/fixtures';
import { adminUrl } from '../support/ui';
import type { APIRequestContext, Page } from '@playwright/test';
import { accept, assistantUrl, choose, expectStep, fingerprint, next, nextUntilReview, settingKeys } from '../support/assistant';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * The presets of the assistant's first step, accepted on a single site.
 *
 * A preset only fills in the steps; what it names takes the value the issue
 * gives it, and every other setting keeps the one it had.
 */

test.use({ storageState: ADMIN_STATE });

/** What registration is made of, to see it is as it was. */
const REGISTRATION = [
	'users_can_register',
	'diluxone_users_register_form',
	'diluxone_users_login_register',
	'diluxone_users_sso_register',
	'diluxone_users_login_role',
	'diluxone_users_register_page',
];

test('C2: "Passwordless with Google and Microsoft" turns on the link and the buttons, makes a sign-in page, and leaves registration alone', async ({
	page,
	guest,
	site,
	options,
}) => {
	await options.set({
		diluxone_users_login_method: 'both',
		diluxone_users_sso_login: 0,
		diluxone_users_login_page: 0,
		diluxone_users_login_template: 'plain',
		diluxone_users_sso: {},
	});
	await options.keep([...REGISTRATION, 'diluxone_users_rewrite_version']);

	const before = await site.getOptions(REGISTRATION);
	let made = 0;

	try {
		await page.goto(assistantUrl());
		await expectStep(page, 'start');
		await choose(page, 'start', 'preset', 'passwordless-social');
		await next(page);

		// The preset filled the steps in.
		await expectStep(page, 'ways');
		await expect(page.locator('input[name="diluxone_users_assistant[ways][method]"][value="link"]')).toBeChecked();
		await expect(page.locator('input[name="diluxone_users_assistant[ways][sso]"][value="1"]')).toBeChecked();
		await next(page);

		await expectStep(page, 'providers');
		await expect(page.locator('input[name="diluxone_users_assistant[providers][providers][]"][value="google"]')).toBeChecked();
		await expect(page.locator('input[name="diluxone_users_assistant[providers][providers][]"][value="microsoft"]')).toBeChecked();

		await nextUntilReview(page);
		await expect(page.locator('[data-diluxone-users-line="diluxone_users_login_page"]')).toContainText('Sign in');
		await accept(page);

		const after = await site.getOptions(['diluxone_users_login_method', 'diluxone_users_sso_login', 'diluxone_users_login_page', ...REGISTRATION]);

		made = Number(after.diluxone_users_login_page);

		expect(after.diluxone_users_login_method).toBe('link');
		expect(Number(after.diluxone_users_sso_login)).toBe(1);
		expect(made).toBeGreaterThan(0);

		for (const key of REGISTRATION) {
			// Compared as words: WordPress's switch reads as the number 0 rather
			// than the stored "0" while only the link is a way in
			// (diluxone_users_block_registration()), which is a read, not a write.
			expect(JSON.stringify(after[key] ?? null).replace(/"/g, ''), `${key} is as it was`).toBe(JSON.stringify(before[key] ?? null).replace(/"/g, ''));
		}

		// Access shows those choices.
		await page.goto(adminUrl('diluxone-users-login', 'ways'));
		await expect(page.locator('input[name="diluxone_users_login_method[]"][value="link"]')).toBeChecked();
		await expect(page.locator('input[name="diluxone_users_login_method[]"][value="password"]')).not.toBeChecked();
		await expect(page.locator('input[name="diluxone_users_sso_login"]')).toBeChecked();
		await page.goto(adminUrl('diluxone-users-login', 'page'));
		await expect(page.locator(`select[name="diluxone_users_login_page"] option[value="${made}"]`)).toHaveAttribute('selected', /.*/);

		// The page is published, and draws the sign-in form; Google's button
		// appears there once Google is set up.
		await guest.goto(`/?page_id=${made}`);
		await expect(guest.locator('a.diluxone-users-social--google')).toHaveCount(0);

		await options.set({ diluxone_users_sso: { google: { active: 1, id: 'e2e-client-id', secret: 'e2e-client-secret', tested: 1 } } });
		await guest.goto(`/?page_id=${made}`);
		await expect(guest.locator('a.diluxone-users-social--google')).toBeVisible();
	} finally {
		if (made > 0) {
			await site.forgetPageId(made);
		}
	}
});

/**
 * Every setting the plugin knows, and WordPress's registration switch, as
 * stored: the raw rows, so that a read filter cannot hide a write.
 */
async function stored(request: APIRequestContext, keys: string[]): Promise<Record<string, string | null>> {
	const rows = (await fingerprint(request)).options as { option_name: string; option_value: string }[];
	const byName = new Map(rows.map((row) => [row.option_name, row.option_value]));

	return Object.fromEntries([...keys, 'users_can_register'].map((key) => [key, byName.get(key) ?? null]));
}

/** Chooses a preset and accepts the review it leads to. */
async function runPreset(page: Page, preset: string): Promise<void> {
	await page.goto(assistantUrl());
	await choose(page, 'start', 'preset', preset);
	await next(page);
	await nextUntilReview(page);
	await accept(page);
}

/** Pages, by ID, as the posts table has them. */
async function pageIds(request: APIRequestContext): Promise<number[]> {
	const posts = (await fingerprint(request)).posts as { ID: string; post_type: string; post_status: string }[];

	return posts.filter((post) => 'page' === post.post_type && 'trash' !== post.post_status).map((post) => Number(post.ID));
}

test.describe('The five presets on a single site', () => {
	/**
	 * Where each preset starts: every value it names is set to something
	 * else where it can be, and the pages are chosen.
	 */
	const START = (pages: { login: number; register: number; account: number }) => ({
		diluxone_users_login_method: 'both',
		diluxone_users_sso_login: 1,
		diluxone_users_wp_screens: 'auto',
		diluxone_users_login_page: pages.login,
		diluxone_users_register_page: pages.register,
		diluxone_users_account_page: pages.account,
		diluxone_users_login_template: 'plain',
		diluxone_users_login_register: 1,
		diluxone_users_sso_register: 1,
		diluxone_users_register_form: 0,
		diluxone_users_login_role: 'subscriber',
		diluxone_users_2fa_mode: 'required',
		diluxone_users_2fa_methods: ['email'],
		diluxone_users_styles: 1,
		diluxone_users_colors_theme: 0,
		diluxone_users_style_accent: '#15803d',
		users_can_register: 1,
	});

	/** What each preset names, as stored. Everything else keeps its value. */
	const NAMED = (pages: { login: number; register: number; account: number }): Record<string, Record<string, string>> => ({
		keep: {},
		wordpress: {
			diluxone_users_login_method: 'password',
			diluxone_users_sso_login: '0',
			diluxone_users_login_register: '0',
			diluxone_users_sso_register: '0',
			diluxone_users_register_form: '0',
			diluxone_users_login_page: '0',
			diluxone_users_account_page: '0',
			diluxone_users_2fa_mode: 'off',
		},
		passwordless: {
			diluxone_users_login_method: 'link',
			diluxone_users_sso_login: '0',
			diluxone_users_login_page: String(pages.login),
		},
		'passwordless-social': {
			diluxone_users_login_method: 'link',
			diluxone_users_sso_login: '1',
			diluxone_users_login_page: String(pages.login),
		},
		members: {
			diluxone_users_login_method: 'both',
			diluxone_users_sso_login: '0',
			diluxone_users_register_form: '1',
			diluxone_users_login_role: 'subscriber',
			diluxone_users_register_page: String(pages.register),
			diluxone_users_login_page: String(pages.login),
			diluxone_users_account_page: String(pages.account),
			diluxone_users_2fa_mode: 'optional',
			diluxone_users_styles: '1',
			diluxone_users_colors_theme: '1',
		},
	});

	for (const preset of ['keep', 'wordpress', 'passwordless', 'passwordless-social', 'members']) {
		test(`C8: "${preset}" sets what it names and keeps every other setting`, async ({ page, request, pages, options }) => {
			const keys = (await settingKeys(request)).filter((key) => 'diluxone_users_rewrite_version' !== key);

			await options.keep(['diluxone_users_rewrite_version']);
			const ids = { login: pages.login.id, register: pages.register.id, account: pages.account.id };

			await options.set(START(ids));

			const before = await stored(request, keys);
			const pagesBefore = await pageIds(request);

			await runPreset(page, preset);

			const after = await stored(request, keys);
			const named = NAMED(ids)[preset];

			for (const [key, value] of Object.entries(named)) {
				expect(after[key], `${preset}: ${key}`).toBe(value);
			}

			for (const key of Object.keys(before)) {
				if (!(key in named)) {
					expect(after[key], `${preset} keeps ${key}`).toBe(before[key]);
				}
			}

			// Every page it needs was already chosen: none is made.
			expect(await pageIds(request)).toEqual(pagesBefore);
		});
	}
});

for (const preset of ['passwordless', 'passwordless-social', 'members']) {
	test(`C11: "${preset}" keeps the sign-in page already chosen and creates no second one`, async ({ page, request, site, pages, options }) => {
		await options.keep(['diluxone_users_rewrite_version']);
		await options.set({
			diluxone_users_login_method: 'password',
			diluxone_users_sso_login: 0,
			diluxone_users_login_page: pages.login.id,
			diluxone_users_login_template: 'plain',
			diluxone_users_register_page: pages.register.id,
			diluxone_users_account_page: pages.account.id,
		});

		const before = await pageIds(request);

		await page.goto(assistantUrl());
		await choose(page, 'start', 'preset', preset);
		await next(page);
		await nextUntilReview(page);

		// The review does not offer a new sign-in page either.
		await expect(page.locator('[data-diluxone-users-line="diluxone_users_login_page"]')).toHaveCount(0);

		await accept(page);

		expect(Number((await site.getOptions(['diluxone_users_login_page'])).diluxone_users_login_page)).toBe(pages.login.id);
		expect(await pageIds(request)).toEqual(before);
	});
}
