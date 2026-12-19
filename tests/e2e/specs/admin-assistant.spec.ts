import { test, expect } from '../support/fixtures';
import { adminUrl } from '../support/ui';
import { answer, expectStep, nothingSaved, undismiss } from '../support/assistant';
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
