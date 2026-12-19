import { test, expect } from '../support/fixtures';
import { adminUrl } from '../support/ui';
import { accept, assistantUrl, choose, expectStep, next, nextUntilReview } from '../support/assistant';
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
