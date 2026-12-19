import { test, expect } from './support';
import { ASSISTANT, accept, answer, choose, expectStep, next, nextUntilReview, reviewLines } from '../support/assistant';
import { networkScreen, siteScreen } from '../support/admin-ops';
import { NETWORK_ADMIN_STATE, NETWORK_URL } from '../../../playwright.network.config';

/**
 * The setup assistant on a network: Network Admin asks what is the network's
 * (the social buttons and their providers, the second step) and links to the
 * hub's; the hub asks what is its own; any other site has no assistant at all.
 *
 * The social buttons are a network setting asked on the hub too: there the
 * answer is never written, the review says it waits for Network Admin, and
 * `done` says where to change it.
 */

test.use({ storageState: NETWORK_ADMIN_STATE });

const SUMMARY = 'diluxone-users';

test.describe('C7: the assistant on a network', () => {
	test('Network Admin offers only the providers, with the social buttons’ switch, and the second step, with a link to the hub’s', async ({ page, hub }) => {
		await hub.set({ diluxone_users_sso_login: 0, diluxone_users_sso: {}, diluxone_users_2fa_mode: 'off' });

		await page.goto(networkScreen(NETWORK_URL, SUMMARY));
		await expect(page.locator('a[data-diluxone-users-assistant]').first()).toHaveAttribute('href', new RegExp(`/wp-admin/network/admin\\.php\\?page=${ASSISTANT}`));

		await page.goto(networkScreen(NETWORK_URL, ASSISTANT));
		await expect(page.locator('[data-diluxone-users-hub-assistant] a')).toHaveAttribute('href', `${NETWORK_URL}/wp-admin/admin.php?page=${ASSISTANT}`);

		// No presets here, and the providers are asked even while the buttons are off.
		await expectStep(page, 'providers');
		await expect(answer(page, 'start', 'preset', 'keep')).toHaveCount(0);
		await expect(answer(page, 'providers', 'sso', '0')).toBeChecked();
		await choose(page, 'providers', 'sso', '1');
		await choose(page, 'providers', 'providers', 'google');

		const seen = await nextUntilReview(page);

		expect(seen).toEqual(['providers', 'second-step', 'review']);
		expect(Object.keys(await reviewLines(page))).toEqual(['diluxone_users_sso_login']);

		await accept(page);

		expect(Number((await hub.site.getOptions(['diluxone_users_sso_login'])).diluxone_users_sso_login), 'the network’s switch is on').toBe(1);
		expect(Object.keys((await hub.site.getOptions(['diluxone_users_sso'])).diluxone_users_sso ?? {}), 'no provider is set up here').toHaveLength(0);
		await expect(page.locator('li[data-diluxone-users-pending]').filter({ hasText: 'Google' }).locator('a')).toHaveAttribute('href', /network\/admin\.php\?page=diluxone-users-social.*provider=google/);
	});

	test('the hub offers only its own steps; the social buttons wait for Network Admin and never count as a way in', async ({ page, hub, network }) => {
		await network.set('registration', 'none');
		await hub.set({
			diluxone_users_sso_login: 0,
			diluxone_users_login_method: 'password',
			diluxone_users_register_form: 1,
			diluxone_users_login_register: 0,
			diluxone_users_sso_register: 0,
		});

		await page.goto(siteScreen(`${NETWORK_URL}/`, SUMMARY));
		await expect(page.locator('a[data-diluxone-users-assistant]').first()).toHaveAttribute('href', `${NETWORK_URL}/wp-admin/admin.php?page=${ASSISTANT}`);

		await page.goto(siteScreen(`${NETWORK_URL}/`, ASSISTANT));
		await expectStep(page, 'start');
		await expect(answer(page, 'start', 'preset', 'keep')).toBeChecked();
		await expect(page.locator('[data-diluxone-users-hub-assistant]')).toHaveCount(0);
		await next(page);

		await expectStep(page, 'ways');
		await choose(page, 'ways', 'sso', '1');
		await next(page);

		// The social buttons ticked, and the network's switch still off: a
		// registration open only to them leaves nobody a way to register.
		await expectStep(page, 'registration');
		await page.locator('input[name="diluxone_users_assistant[registration][form]"]').uncheck();
		await page.locator('input[name="diluxone_users_assistant[registration][social]"]').check();
		await next(page);
		await expectStep(page, 'registration');
		await expect(page.locator('[data-diluxone-users-complaint]')).toBeVisible();

		await page.locator('input[name="diluxone_users_assistant[registration][form]"]').check();
		await next(page);

		const seen = await nextUntilReview(page);

		expect(seen).toEqual(['signin-page', 'account', 'look', 'review']);

		const lines = await reviewLines(page);

		expect(Object.keys(lines)).not.toContain('diluxone_users_sso_login');
		await expect(page.locator('[data-diluxone-users-waits-network]')).toBeVisible();

		await accept(page);

		expect(Number((await hub.site.getOptions(['diluxone_users_sso_login'])).diluxone_users_sso_login), 'the hub never writes the network’s switch').toBe(0);
		await expect(page.locator('li[data-diluxone-users-pending]').filter({ hasText: 'Network Admin' }).locator('a')).toHaveAttribute('href', /\/wp-admin\/network\/admin\.php\?page=diluxone-users-social/);
	});

	test('another site has no button and no assistant: its address answers 403', async ({ page, alpha }) => {
		await page.goto(alpha.admin(`admin.php?page=${SUMMARY}`));
		await expect(page.locator('a[data-diluxone-users-assistant]')).toHaveCount(0);

		const answered = await page.goto(alpha.admin(`admin.php?page=${ASSISTANT}`));

		expect(answered?.status()).toBe(403);
	});
});
