import { test, expect } from '../support/fixtures';
import { adminUrl } from '../support/ui';
import { accept, answer, assistantUrl, expectStep, fingerprint, next, nothingSaved, undismiss } from '../support/assistant';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * The setup assistant, on a single site: how it is reached, what it starts
 * from, and the steps that will not let a person past without an answer.
 *
 * It never opens by itself. Summary carries its button always, and while the
 * plugin has no setting saved an invitation too, which a person can dismiss
 * for themselves.
 */

test.use({ storageState: ADMIN_STATE });

test.describe('Reaching it', () => {
	test.afterEach(async ({ request }) => {
		await undismiss(request);
	});

	test('C1: with no setting saved, Summary invites, and the button opens the preset step on "Keep what the site has"', async ({
		page,
		request,
		options,
	}) => {
		await undismiss(request);
		await options.set(await nothingSaved(request));

		await page.goto(adminUrl('diluxone-users'));

		const invitation = page.locator('[data-diluxone-users-invitation]');

		await expect(invitation).toBeVisible();
		await expect(invitation.locator('a[data-diluxone-users-assistant]')).toHaveText(/Set up Users\+/);
		await expect(invitation.locator('a[data-diluxone-users-dismiss]')).toBeVisible();
		// And the button that is always there, outside the invitation.
		await expect(page.locator('a[data-diluxone-users-assistant]').filter({ hasNotText: /^$/ })).toHaveCount(2);

		await Promise.all([
			page.waitForURL(/page=diluxone-users-assistant/),
			invitation.locator('a[data-diluxone-users-assistant]').click(),
		]);

		await expectStep(page, 'start');
		await expect(answer(page, 'start', 'preset', 'keep')).toBeChecked();
		// The screen fills the window: WordPress's menu and toolbar are gone,
		// and a way out is there.
		await expect(page.locator('#adminmenumain')).toBeHidden();
		await expect(page.locator('#wpadminbar')).toBeHidden();
		await expect(page.locator('a[data-diluxone-users-leave]')).toBeVisible();
		await expect(page.locator('a[data-diluxone-users-leave]')).toHaveAttribute('href', /page=diluxone-users(&|$)/);
	});

	test('C1: dismissing the invitation is remembered for that person, and the button stays', async ({ page, request, options }) => {
		await undismiss(request);
		await options.set(await nothingSaved(request));

		await page.goto(adminUrl('diluxone-users'));
		await Promise.all([
			page.waitForURL(/page=diluxone-users(&|$)/),
			page.locator('[data-diluxone-users-invitation] a[data-diluxone-users-dismiss]').click(),
		]);

		await page.goto(adminUrl('diluxone-users'));
		await expect(page.locator('[data-diluxone-users-invitation]')).toHaveCount(0);
		await expect(page.locator('a[data-diluxone-users-assistant]')).toHaveCount(1);
	});

	test('C1: once a setting is saved there is no invitation, and the button is still there', async ({ page, request, options }) => {
		await undismiss(request);
		await options.set({ ...(await nothingSaved(request)), diluxone_users_login_method: 'both' });

		await page.goto(adminUrl('diluxone-users'));

		await expect(page.locator('[data-diluxone-users-invitation]')).toHaveCount(0);
		await expect(page.locator('a[data-diluxone-users-assistant]')).toHaveCount(1);
	});

	test('C1: a dismiss link without its nonce writes nothing', async ({ page }) => {
		const answer403 = await page.goto('/wp-admin/admin-post.php?action=diluxone_users_assistant_dismiss');

		expect(answer403?.status()).toBe(403);
	});
});

test.describe('Running it again', () => {
	test('C4: every step starts from what the site has, and accepting it unchanged writes nothing', async ({ page, request, site, options }) => {
		await options.set({
			diluxone_users_login_method: 'both',
			diluxone_users_sso_login: 1,
			diluxone_users_2fa_mode: 'optional',
			diluxone_users_styles: 1,
			diluxone_users_colors_theme: 0,
			diluxone_users_style_accent: '#15803d',
			diluxone_users_register_form: 1,
			diluxone_users_login_register: 0,
			diluxone_users_sso_register: 1,
			diluxone_users_login_role: 'subscriber',
		});

		const now = await site.getOptions(['diluxone_users_login_page', 'diluxone_users_account_page', 'diluxone_users_register_page']);
		const checked = (stepId: string, key: string, value: string) => expect(answer(page, stepId, key, value), `${stepId} › ${key} = ${value}`).toBeChecked();

		await page.goto(assistantUrl());
		await checked('start', 'preset', 'keep');
		await next(page);

		await expectStep(page, 'ways');
		await checked('ways', 'method', 'both');
		await checked('ways', 'sso', '1');
		await next(page);

		await expectStep(page, 'providers');
		await next(page);

		await expectStep(page, 'registration');
		await checked('registration', 'open', '1');
		await checked('registration', 'form', '1');
		await checked('registration', 'social', '1');
		await expect(answer(page, 'registration', 'link', '1')).not.toBeChecked();
		await expect(page.locator('select[name="diluxone_users_assistant[registration][role]"]')).toHaveValue('subscriber');
		await checked('registration', 'page_choice', 'choose');
		await expect(page.locator('select[name="diluxone_users_assistant[registration][page]"]')).toHaveValue(String(now.diluxone_users_register_page));
		await next(page);

		await expectStep(page, 'signin-page');
		await checked('signin-page', 'choice', 'choose');
		await expect(page.locator('select[name="diluxone_users_assistant[signin-page][page]"]')).toHaveValue(String(now.diluxone_users_login_page));
		await next(page);

		await expectStep(page, 'account');
		await checked('account', 'choice', 'choose');
		await expect(page.locator('select[name="diluxone_users_assistant[account][page]"]')).toHaveValue(String(now.diluxone_users_account_page));
		await next(page);

		await expectStep(page, 'second-step');
		await checked('second-step', 'mode', 'optional');
		await next(page);

		await expectStep(page, 'look');
		await checked('look', 'look', 'own');
		await checked('look', 'accent', '#15803d');
		await next(page);

		await expectStep(page, 'review');
		await expect(page.locator('[data-diluxone-users-nothing]')).toBeVisible();
		await expect(page.locator('[data-diluxone-users-line]')).toHaveCount(0);

		const before = await fingerprint(request);

		await accept(page);
		await expect(page.locator('[data-diluxone-users-result="nothing"]')).toBeVisible();

		const after = await fingerprint(request);

		expect(after.options).toEqual(before.options);
		expect(after.posts).toEqual(before.posts);
	});
});
