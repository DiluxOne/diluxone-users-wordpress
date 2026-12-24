import type { Page } from '@playwright/test';
import { test, expect } from '../support/fixtures';
import { freshEmail } from '../support/api';
import { adminUrl } from '../support/ui';
import { devWp } from '../support/admin-ops';
import { nextendDrop, nextendRows, nextendTable, userMeta } from '../support/nextend';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * Maintenance › Tools › "Move from Nextend Social Login" on a single site,
 * with a made-up Nextend table: the notice on Overview that points to it, the
 * box with each provider's links and people, and neither of the two once the
 * table is gone.
 */

test.use({ storageState: ADMIN_STATE });

const TOOLS = adminUrl('diluxone-users-status', 'tools');
const OVERVIEW = adminUrl('diluxone-users');

/** One provider's row in the box, as text. */
async function row(page: Page, provider: string): Promise<string> {
	return (await page.locator(`.du-nextend__summary tr[data-provider="${provider}"]`).innerText()).replace(/\s+/g, ' ').trim();
}

test.describe('Move from Nextend Social Login', () => {
	const ada = freshEmail('nextend-ada');
	const grace = freshEmail('nextend-grace');

	let ids: Record<string, number> = {};

	test.beforeEach(() => {
		ids = nextendTable(devWp, [
			{ email: ada, type: 'google', identifier: 'g-ada-e2e' },
			{ email: grace, type: 'google', identifier: 'g-grace-e2e' },
			{ email: ada, type: 'linkedin', identifier: 'li-ada-e2e' },
			{ email: grace, type: 'microsoft', identifier: 'ms-grace-e2e' },
		]);
	});

	test.afterEach(() => {
		nextendDrop(devWp, [ada, grace]);
	});

	test('Overview points to the box, which counts each provider’s links and people', async ({ page }) => {
		await page.goto(OVERVIEW);

		const notice = page.locator('[data-diluxone-users-nextend-notice]');
		await expect(notice).toBeVisible();
		await notice.getByRole('link', { name: 'Move from Nextend Social Login' }).click();

		await expect(page).toHaveURL(/page=diluxone-users-status&tab=tools/);
		await expect(page.locator('#diluxone-users-nextend')).toBeVisible();
		expect(await row(page, 'google')).toBe('Google 2 2 Work now');
		expect(await row(page, 'linkedin')).toBe('LinkedIn 1 1 Work with Users+ Pro');
		expect(await row(page, 'microsoft')).toBe('Microsoft 1 1 Work from the first sign-in');
		await expect(page.getByRole('button', { name: 'Try it without changing anything' })).toBeVisible();
		await expect(page.getByLabel('Bring the client IDs and secrets')).toBeChecked();
	});

	test('“Move” writes each Google and LinkedIn link as a link, each Microsoft one as a legacy one, and leaves Nextend’s table as it was', async ({ page }) => {
		const rows = nextendRows(devWp);

		await page.goto(TOOLS);
		const box = page.locator('#diluxone-users-nextend');
		await box.getByLabel('Bring the client IDs and secrets').uncheck();
		await box.getByLabel(/Link accounts by email/).uncheck();
		await box.getByRole('button', { name: 'Move', exact: true }).click();

		const result = box.locator('.du-nextend__result');
		await expect(result).toBeVisible();
		await expect(result.locator('tr[data-provider="google"] td[data-reason="moved"]')).toHaveText('2');

		expect(userMeta(devWp, ids[ada], 'diluxone_users_sso_google')).toBe('g-ada-e2e');
		expect(userMeta(devWp, ids[grace], 'diluxone_users_sso_google')).toBe('g-grace-e2e');
		expect(userMeta(devWp, ids[ada], 'diluxone_users_sso_linkedin')).toBe('li-ada-e2e');
		expect(userMeta(devWp, ids[grace], 'diluxone_users_sso_legacy_microsoft')).toBe('ms-grace-e2e');
		expect(userMeta(devWp, ids[grace], 'diluxone_users_sso_microsoft')).toBe('');
		expect(nextendRows(devWp), 'Nextend’s table as it was').toBe(rows);
	});

	test('with the table gone, neither the notice nor the box is drawn', async ({ page }) => {
		nextendDrop(devWp, []);

		await page.goto(OVERVIEW);
		await expect(page.locator('[data-diluxone-users-nextend-notice]')).toHaveCount(0);

		await page.goto(TOOLS);
		await expect(page.locator('#diluxone-users-nextend')).toHaveCount(0);
	});
});
