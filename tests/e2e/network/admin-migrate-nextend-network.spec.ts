import type { Page } from '@playwright/test';
import { test, expect, signInFrom } from './support';
import { freshEmail } from '../support/api';
import { wp } from '../support/cli';
import { nextendDrop, nextendTable, userMeta, type Wp } from '../support/nextend';
import { NETWORK_ADMIN_STATE } from '../../../playwright.network.config';

/**
 * "Move from Nextend Social Login" on a network: the table is each site's
 * own, so the box is on the site that has it and on no other; the links
 * belong to the network's accounts; and the credentials and the two settings
 * are the network's, so a site's own administrator moves the links and is not
 * offered the rest.
 */

test.use({ storageState: NETWORK_ADMIN_STATE });

const PASSWORD = 'e2e-Net-Nextend-1!';

function box(page: Page) {
	return page.locator('#diluxone-users-nextend');
}

test.describe('Move from Nextend Social Login on a network', () => {
	const ada = freshEmail('net-nextend-ada');
	const grace = freshEmail('net-nextend-grace');
	let onAlpha: Wp;

	test.beforeEach(({ alpha }) => {
		onAlpha = (args) => wp(args, alpha.url);
		nextendTable(onAlpha, [
			{ email: ada, type: 'google', identifier: 'g-ada-net' },
			{ email: grace, type: 'google', identifier: 'g-grace-net' },
			{ email: grace, type: 'microsoft', identifier: 'ms-grace-net' },
		]);
	});

	test.afterEach(() => {
		nextendDrop(onAlpha, [ada, grace]);
	});

	test('the site with the table has the notice and the box; the site next door has neither', async ({ page, alpha, beta }) => {
		await page.goto(alpha.admin('admin.php?page=diluxone-users'));
		await expect(page.locator('[data-diluxone-users-nextend-notice]')).toBeVisible();

		await page.goto(alpha.admin('admin.php?page=diluxone-users-status&tab=tools'));
		await expect(box(page)).toBeVisible();
		await expect(box(page).locator('tr[data-provider="google"]')).toContainText('2');
		await expect(box(page).locator('tr[data-provider="microsoft"]')).toContainText('Work from the first sign-in');
		await expect(box(page).getByLabel('Bring the client IDs and secrets'), 'the super admin may bring the network’s credentials').toBeVisible();

		await page.goto(beta.admin('admin.php?page=diluxone-users'));
		await expect(page.locator('[data-diluxone-users-nextend-notice]')).toHaveCount(0);
		await page.goto(beta.admin('admin.php?page=diluxone-users-status&tab=tools'));
		await expect(box(page)).toHaveCount(0);
	});

	test('a site’s own administrator moves the links, and is not offered the network’s credentials or settings', async ({ guest, alpha, hub }) => {
		const email = freshEmail('net-nextend-admin');

		await alpha.site.makeUser({ email, password: PASSWORD, role: 'administrator' });
		await signInFrom(guest, alpha, hub, email, PASSWORD);
		await guest.goto(alpha.admin('admin.php?page=diluxone-users-status&tab=tools'));

		await expect(box(guest)).toBeVisible();
		await expect(box(guest).locator('input[name="credentials"]')).toHaveCount(0);
		await expect(box(guest).locator('input[name="settings"]')).toHaveCount(0);

		await box(guest).getByRole('button', { name: 'Move', exact: true }).click();
		await expect(box(guest).locator('.du-nextend__result')).toBeVisible();

		const adaId = Number(onAlpha(['user', 'get', ada, '--field=ID']).split('\n').pop());
		expect(userMeta(onAlpha, adaId, 'diluxone_users_sso_google')).toBe('g-ada-net');
	});
});
