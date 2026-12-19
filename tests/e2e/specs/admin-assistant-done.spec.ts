import { test, expect } from '../support/fixtures';
import { accept, answer, assistantUrl, choose, expectStep, next, nextUntilReview } from '../support/assistant';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * `done`: what is left to do once the assistant has saved, each with a link to
 * where it is done. Computed from the site and the answers, never stored.
 */

test.use({ storageState: ADMIN_STATE });

test('C5: a provider ticked and not set up, a chosen page still a draft and e-mail never tested are listed, each with its link', async ({
	page,
	site,
	options,
}) => {
	await options.set({
		diluxone_users_login_method: 'both',
		diluxone_users_sso_login: 1,
		diluxone_users_sso: {},
		diluxone_users_mail_last: null,
	});
	await options.keep(['diluxone_users_account_page', 'diluxone_users_rewrite_version']);

	const draft = await site.page('assistant-draft', '', 'draft');

	try {
		await page.goto(assistantUrl());
		await next(page);

		// Only the link: e-mail is now how everybody gets in.
		await expectStep(page, 'ways');
		await choose(page, 'ways', 'method', 'link');
		await next(page);

		await expectStep(page, 'providers');
		await choose(page, 'providers', 'providers', 'google');
		await next(page);

		await expectStep(page, 'registration');
		await next(page);
		await expectStep(page, 'signin-page');
		await next(page);

		await expectStep(page, 'account');
		await choose(page, 'account', 'choice', 'choose');
		await page.locator('select[name="diluxone_users_assistant[account][page]"]').selectOption(String(draft.id));
		await expect(answer(page, 'account', 'choice', 'choose')).toBeChecked();

		await nextUntilReview(page);
		await accept(page);

		const left = page.locator('li[data-diluxone-users-pending]');

		await expect(left).toHaveCount(3);
		await expect(left.filter({ hasText: 'Google' }).locator('a')).toHaveAttribute('href', /page=diluxone-users-social.*provider=google/);
		await expect(left.filter({ hasText: 'e2e-assistant-draft' }).locator('a')).toHaveAttribute('href', new RegExp(`post\\.php\\?post=${draft.id}&action=edit`));
		await expect(left.filter({ hasText: /e-mail/ }).locator('a')).toHaveAttribute('href', /page=diluxone-users-status.*tab=tools/);
		await expect(page.locator('[data-diluxone-users-nothing-left]')).toHaveCount(0);
	} finally {
		await site.forgetPage('assistant-draft');
	}
});

test('C5: with nothing left, done says so', async ({ page, options }) => {
	await options.set({
		diluxone_users_login_method: 'password',
		diluxone_users_sso_login: 0,
		diluxone_users_2fa_mode: 'off',
	});
	await options.keep(['diluxone_users_2fa_mode']);

	await page.goto(assistantUrl());
	await next(page);
	await nextUntilReview(page);
	await accept(page);

	await expect(page.locator('li[data-diluxone-users-pending]')).toHaveCount(0);
	await expect(page.locator('[data-diluxone-users-nothing-left]')).toBeVisible();
});
