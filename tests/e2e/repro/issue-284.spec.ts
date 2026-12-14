import { test, expect } from '../support/fixtures';
import { savePanel } from '../support/ui';
import { MOCK_SSO, accessTab, control, rail, summaryRow } from '../support/admin-access';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * Issue #284: with the social buttons' setting never saved and a network
 * working, the sign-in page showed its button while Access › Summary's row "A
 * social account" said not set up and the "Ways in" box was unticked. The
 * reporter expects the screens and the site to say the same thing.
 *
 * Locators by name, class and link, never a sentence: this suite runs in
 * Spanish. The network that works is the environment's Mock, whose name is not
 * translated.
 */

test.use({ storageState: ADMIN_STATE });

/** The row "A social account": the one that links to the Social screen. */
const SOCIAL_ROW = 'page=diluxone-users-social';

/** The buttons on the sign-in page. */
const BUTTONS = '.diluxone-users-socials .diluxone-users-social';

test.describe('Issue 284: the social buttons, the Summary row and the Ways in box agree', () => {
	test.beforeEach(async ({ options }) => {
		await options.keep(['diluxone_users_login_method', 'diluxone_users_sso_login', 'diluxone_users_sso', 'diluxone_e2e_sso']);
	});

	test('C1: never saved, the buttons show if and only if the row says Active and the box is ticked', async ({ page, guest, pages, options }) => {
		await options.set({ ...MOCK_SSO, diluxone_users_login_method: 'password', diluxone_users_sso_login: null });

		await guest.goto(pages.login.url);
		const shows = (await guest.locator(BUTTONS).count()) > 0;

		await page.goto(accessTab('summary'));
		const active = (await summaryRow(page, SOCIAL_ROW).locator('.diluxone-users-state--active').count()) > 0;

		await page.goto(accessTab('ways'));
		const ticked = await control(page, 'diluxone_users_sso_login').isChecked();

		expect(shows, 'the buttons show if and only if the row says Active').toBe(active);
		expect(ticked, 'the box is ticked if and only if the buttons show').toBe(shows);
		expect(shows, 'nobody ticked the buttons: none shows').toBe(false);
	});

	test('C2: never saved, the row and the rail agree on whether the network is a way in', async ({ page, options }) => {
		await options.set({ ...MOCK_SSO, diluxone_users_login_method: 'password', diluxone_users_sso_login: null });

		await page.goto(accessTab('summary'));

		const active = (await summaryRow(page, SOCIAL_ROW).locator('.diluxone-users-state--active').count()) > 0;
		const named = ((await rail(page).locator('.du-state__line').textContent()) ?? '').includes('Mock');

		expect(named, 'the rail names the network if and only if the row says Active').toBe(active);
		expect(active, 'nobody ticked the buttons').toBe(false);
	});

	test('C3: unticked on Ways in and saved, no button shows and the row says Off', async ({ page, guest, pages, options }) => {
		await options.set({ ...MOCK_SSO, diluxone_users_login_method: 'password', diluxone_users_sso_login: 1 });

		await guest.goto(pages.login.url);
		await expect(guest.locator(BUTTONS), 'ticked, the button shows').not.toHaveCount(0);

		await page.goto(accessTab('ways'));
		await control(page, 'diluxone_users_sso_login').uncheck();
		await savePanel(page);

		await guest.goto(pages.login.url);
		await expect(guest.locator(BUTTONS), 'no social button').toHaveCount(0);

		await page.goto(accessTab('summary'));
		await expect(summaryRow(page, SOCIAL_ROW).locator('.diluxone-users-state--off'), 'the row says Off').toHaveCount(1);
	});
});
