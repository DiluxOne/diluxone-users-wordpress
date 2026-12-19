import { test, expect } from '../support/fixtures';
import { adminUrl } from '../support/ui';
import { accept, answer, assistantUrl, choose, expectStep, fingerprint, next, nothingSaved, undismiss } from '../support/assistant';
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

test.describe('A step that needs an answer', () => {
	test('C9: with only the e-mail link, wp-login.php is not offered and the sign-in page step cannot be passed without a page', async ({
		page,
		options,
	}) => {
		await options.set({
			diluxone_users_login_method: 'both',
			diluxone_users_sso_login: 0,
			diluxone_users_login_page: 0,
			diluxone_users_login_template: 'plain',
		});

		await page.goto(assistantUrl());
		await next(page);
		await expectStep(page, 'ways');
		await choose(page, 'ways', 'method', 'link');
		await next(page);
		await expectStep(page, 'registration');
		await next(page);

		await expectStep(page, 'signin-page');
		await expect(answer(page, 'signin-page', 'choice', 'wp')).toHaveCount(0);
		await expect(answer(page, 'signin-page', 'choice', 'create')).not.toBeChecked();
		await expect(answer(page, 'signin-page', 'choice', 'choose')).not.toBeChecked();

		const nextButton = page.locator('button[value="next"]');

		// In the browser, Next waits for an answer.
		await expect(nextButton).toBeDisabled();

		// And the server refuses the step all the same when the form is sent
		// without one, as it is with the script off.
		await nextButton.evaluate((button: HTMLButtonElement) => {
			button.disabled = false;
		});
		await Promise.all([page.waitForURL(/page=diluxone-users-assistant/), nextButton.click()]);
		await expectStep(page, 'signin-page');
		await expect(page.locator('[data-diluxone-users-complaint]')).toBeVisible();

		// "Use a page the site has" with none picked is no answer either.
		await choose(page, 'signin-page', 'choice', 'choose');
		await expect(nextButton).toBeDisabled();

		await choose(page, 'signin-page', 'choice', 'create');
		await expect(nextButton).toBeEnabled();
		await next(page);
		await expectStep(page, 'account');
	});

	test('C9: with a password still a way in, keeping wp-login.php is offered', async ({ page, options }) => {
		await options.set({ diluxone_users_login_method: 'both', diluxone_users_sso_login: 0, diluxone_users_login_page: 0, diluxone_users_login_template: 'plain' });

		await page.goto(assistantUrl());
		await next(page);
		await next(page);
		await next(page);
		await expectStep(page, 'signin-page');
		await expect(answer(page, 'signin-page', 'choice', 'wp')).toBeChecked();
		await expect(page.locator('button[value="next"]')).toBeEnabled();
	});
});

test.describe('Moving through it', () => {
	test('Enter goes on: Next is the form\'s first button, and Back is still drawn on its left', async ({ page, options }) => {
		await options.set({ diluxone_users_login_method: 'both', diluxone_users_sso_login: 0 });

		await page.goto(assistantUrl());
		await next(page);
		await expectStep(page, 'ways');

		// Enter submits a form with its first submit button in the document's
		// order; on a step with both, that has to be Next.
		await expect(page.locator('form button[type="submit"]').first()).toHaveAttribute('value', 'next');

		const back = await page.locator('button[value="back"]').boundingBox();
		const forward = await page.locator('button[value="next"]').boundingBox();

		expect(back).not.toBeNull();
		expect(forward).not.toBeNull();
		expect(back!.x).toBeLessThan(forward!.x);
	});
});
