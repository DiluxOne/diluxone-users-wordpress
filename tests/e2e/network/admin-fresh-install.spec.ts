import { test, expect } from './support';
import { control, expectPill, notNow, waitingBlocks, waits } from '../support/admin-access';
import { stateIn, summaryRow, summaryRowAt } from '../support/admin-ops';
import { NETWORK_ADMIN_STATE, NETWORK_URL } from '../../../playwright.network.config';

/**
 * A fresh network shows what the site does.
 *
 * The same reading as the single-site suite's, where the network keeps the
 * screens: Access and the account area on the hub, Security in Network
 * Admin. A setting of the network's taken away reads its default, which is
 * what WordPress does, on the network's screen, and no row is Not
 * configured; a block that waits for another answer waits there too, with
 * its current value selected.
 */

test.use({ storageState: NETWORK_ADMIN_STATE });

const SECURITY = 'diluxone-users-security';
const onHub = (rest: string) => `${NETWORK_URL}/wp-admin/${rest.replace(/^\//, '')}`;
const network = (rest: string) => `${NETWORK_URL}/wp-admin/network/${rest.replace(/^\//, '')}`;

const NOTHING_SAVED: Record<string, null> = Object.fromEntries(
	[
		'diluxone_users_login_page',
		'diluxone_users_login_method',
		'diluxone_users_sso_login',
		'diluxone_users_login_register',
		'diluxone_users_sso_register',
		'diluxone_users_register_form',
		'diluxone_users_wp_screens',
		'diluxone_users_lost_password',
		'diluxone_users_2fa_mode',
		'diluxone_users_2fa_methods',
		'diluxone_users_session_long_days',
		'diluxone_users_session_short_days',
		'diluxone_users_sessions_show',
		'diluxone_users_account_page',
		'diluxone_users_account_sections',
		'diluxone_users_handle_enabled',
		'diluxone_users_wp_profile',
		'diluxone_users_wp_profile_scope',
		'diluxone_users_wp_profile_roles',
		'diluxone_users_admin_bar',
		'diluxone_users_privacy_export',
		'diluxone_users_privacy_delete',
	].map((key) => [key, null])
);

test.describe('A fresh network shows what the site does', () => {
	test.beforeEach(async ({ hub }) => {
		await hub.set(NOTHING_SAVED);
	});

	test('the hub’s Access › Summary and the account area read what WordPress does, and no row is Not configured', async ({ page }) => {
		await page.goto(onHub('admin.php?page=diluxone-users-login&tab=summary'));

		await expect(page.locator('.diluxone-users-state--unset')).toHaveCount(0);
		await expectPill(summaryRowAt(page, 0), 'pending');
		await expectPill(summaryRowAt(page, 1), 'off');
		await expectPill(summaryRowAt(page, 2), 'active');
		await expectPill(summaryRowAt(page, 3), 'off');

		await page.goto(onHub('admin.php?page=diluxone-users-account&tab=summary'));

		await expect(page.locator('.diluxone-users-state--unset')).toHaveCount(0);
		await expectPill(summaryRowAt(page, 0), 'pending');
		await expectPill(summaryRowAt(page, 3), 'active');
	});

	test('the hub’s sign-in page tab waits for a page, with the site’s answers selected and no pending pill', async ({ page }) => {
		await page.goto(onHub('admin.php?page=diluxone-users-login&tab=page'));

		await expect(waits(page)).toHaveCount(2);
		await expect(waitingBlocks(page)).toHaveCount(2);
		await expect(notNow(page)).toHaveCount(0);
		await expect(control(page, 'diluxone_users_wp_screens', 'auto')).toBeChecked();
		await expect(control(page, 'diluxone_users_wp_screens', 'auto')).toBeDisabled();
		await expect(control(page, 'diluxone_users_lost_password', 'wp')).toBeChecked();
	});

	test('Security in Network Admin reads the network’s second step and sessions as off, and the two-step tab waits with Off selected', async ({ page }) => {
		await page.goto(network(`admin.php?page=${SECURITY}&tab=summary`));

		await expect(page.locator('.diluxone-users-state--unset')).toHaveCount(0);
		expect(await stateIn(summaryRow(page, SECURITY, '2fa', 0)), 'two-step verification').toBe('off');
		expect(await stateIn(summaryRow(page, SECURITY, 'sessions', 0)), 'WordPress decides').toBe('off');
		await expect(summaryRow(page, SECURITY, '2fa', 0).locator('a')).toHaveAttribute('href', /\/wp-admin\/network\//);

		await page.goto(network(`admin.php?page=${SECURITY}&tab=2fa`));

		await expect(control(page, 'diluxone_users_2fa_mode', 'off')).toBeChecked();
		await expect(waits(page)).toHaveCount(2);
		await expect(control(page, 'diluxone_users_2fa_methods[]', 'email')).toBeDisabled();
		await expect(control(page, 'diluxone_users_2fa_methods[]', 'email')).toBeChecked();

		await control(page, 'diluxone_users_2fa_mode', 'optional').check();
		await expect(waits(page)).toHaveCount(0);
		await expect(control(page, 'diluxone_users_2fa_methods[]', 'email')).toBeEnabled();
	});

	test('Google set up and the social box never saved: no button on the hub’s sign-in page or its wp-login.php, and the network’s box is unticked', async ({ page, hub, guest }) => {
		await hub.set({ diluxone_users_sso: { google: { active: 1, id: 'e2e-google-id', secret: 'e2e-google-secret', tested: 1 } } });

		await guest.goto(hub.pages.login.url);
		await expect(guest.locator('form#loginform')).toBeAttached();
		await expect(guest.locator('a.diluxone-users-social')).toHaveCount(0);

		await guest.goto(hub.path('wp-login.php'));
		await expect(guest.locator('a.diluxone-users-social')).toHaveCount(0);

		await page.goto(network('admin.php?page=diluxone-users-social&tab=general'));
		await expect(control(page, 'diluxone_users_sso_login')).not.toBeChecked();
	});
});
