import { test, expect } from '../support/fixtures';
import { MOCK_SSO, accessTab, control, pill, summaryRow } from '../support/admin-access';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * Issue #284: Access › Summary and the "Ways in" box said the social buttons
 * were not set up while the sign-in page showed them. The buttons, the row
 * "A social account", the box and the "Right now" rail read one state: on a
 * site where nobody saved the box, a working provider is no button on the
 * form, and every screen says so.
 *
 * The fake network (`mock`) stands in for Google: configured and tested, so it
 * works. Located by class, name and link, never by a sentence: the single-site
 * suite runs in Spanish.
 */

/** The row "A social account" of Access › Summary: the one that links to Social. */
const SOCIAL_ROW = 'page=diluxone-users-social';

const ACTIVE = /diluxone-users-state--active\b/;

test.use({ storageState: ADMIN_STATE });

test.describe('Issue 284: the social buttons, the Summary and the Ways in box agree', () => {
	test('C1: never saved, no button, the row is not Active and the box is not ticked; saved on, all three are', async ({ page, guest, pages, options }) => {
		await options.set({ ...MOCK_SSO, diluxone_users_sso_login: null });

		await guest.goto(pages.login.url);
		await expect(guest.locator('.diluxone-users-login')).toBeVisible();
		await expect(guest.locator('.diluxone-users-social--mock'), 'nobody ticked the buttons: none on the form').toHaveCount(0);

		await page.goto(accessTab('summary'));
		await expect(summaryRow(page, SOCIAL_ROW)).toHaveCount(1);
		await expect(pill(summaryRow(page, SOCIAL_ROW)), 'the row does not say Active').not.toHaveClass(ACTIVE);

		await page.goto(accessTab('ways'));
		await expect(control(page, 'diluxone_users_sso_login'), 'the box is not ticked').not.toBeChecked();

		await options.set({ diluxone_users_sso_login: 1 });

		await guest.goto(pages.login.url);
		await expect(guest.locator('.diluxone-users-social--mock'), 'ticked and saved: the button shows').toBeVisible();

		await page.goto(accessTab('summary'));
		await expect(pill(summaryRow(page, SOCIAL_ROW)), 'the row says Active').toHaveClass(ACTIVE);

		await page.goto(accessTab('ways'));
		await expect(control(page, 'diluxone_users_sso_login'), 'the box is ticked').toBeChecked();
	});
});
