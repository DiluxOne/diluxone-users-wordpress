import { test, expect } from '../support/fixtures';
import { freshEmail, waitForMail } from '../support/api';
import {
	adminError,
	adminSaved,
	askForLink,
	emailField,
	linkForm,
	loginWay,
	needsOne,
	openWay,
	passwordForm,
	saveButton,
	savePanel,
	sentScreen,
	ssoButtons,
	submitPanelWithoutScript,
} from '../support/ui';
import type { Page } from '@playwright/test';
import { accessTab, control, storedNumbers } from '../support/admin-access';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * Access › Ways in, every control driven through the tab.
 *
 * The link and the password are the two the form draws itself, and none of
 * them is not an answer; the other boxes ride on top. Each test ticks or
 * unticks what a person would, presses Save, and then reads the stored value
 * and the page a stranger signs in on.
 */

test.use({ storageState: ADMIN_STATE });

const PASSWORD = 'e2e-Ways-1!';

test.describe('Access › Ways in', () => {
	test.beforeEach(async ({ options }) => {
		await options.keep([
			'diluxone_users_login_method',
			'diluxone_users_login_expiry',
			'diluxone_users_login_throttle',
			'diluxone_users_sso_login',
			'diluxone_users_pro_previews',
			'diluxone_users_wp_screens',
		]);
	});

	test('neither the link nor the password is refused, in the browser and by the save, and nothing is written', async ({ page, guest, site, pages, options }) => {
		await options.set({ diluxone_users_login_method: 'both' });

		await page.goto(accessTab('ways'));
		await loginWay(page, 'link').uncheck();
		await loginWay(page, 'password').uncheck();

		const group = needsOne(page, 'diluxone_users_login_method[]');

		await saveButton(page).click();
		await expect(group).toHaveClass(/is-short/);
		await expect(group.locator('[data-diluxone-users-atleast-one-said]')).toBeVisible();
		await expect(page).toHaveURL(/tab=ways/);

		await submitPanelWithoutScript(page);
		await expect(adminError(page)).toBeVisible();
		await expect(adminSaved(page)).toHaveCount(0);

		expect((await site.getOptions(['diluxone_users_login_method'])).diluxone_users_login_method).toBe('both');

		// The screen shows what is stored, not what was refused.
		await expect(loginWay(page, 'link')).toBeChecked();
		await expect(loginWay(page, 'password')).toBeChecked();

		await guest.goto(pages.login.url);
		await expect(linkForm(guest)).toBeVisible();
		await openWay(guest, 'password');
		await expect(passwordForm(guest)).toBeVisible();
	});

	test('the wait between two requests is the wait the form keeps', async ({ page, guest, site, pages }) => {
		await page.goto(accessTab('ways'));
		await control(page, 'diluxone_users_login_throttle').fill('90');
		await savePanel(page);

		expect((await storedNumbers(site, ['diluxone_users_login_throttle'])).diluxone_users_login_throttle).toBe(90);
		await page.reload();
		await expect(control(page, 'diluxone_users_login_throttle')).toHaveValue('90');

		const email = freshEmail('throttle-ui');

		await site.makeUser({ email });
		await askForLink(guest, pages.login.url, email);
		await waitForMail(site, email);
		await askForLink(guest, pages.login.url, email);

		// The same screen both times, and one message: the second ask fell
		// inside the ninety seconds the tab saved.
		expect(await site.mail(email)).toHaveLength(1);
	});

	test('the box takes an address only, public names on or off: a name typed is not an address and mails nobody (#228)', async ({ page, guest, site, pages, options }) => {
		await options.set({ diluxone_users_handle_enabled: 1 });

		const email = freshEmail('handle-ui');

		await site.makeUser({ email, meta: { diluxone_users_handle: 'x' } });

		const handle = String((await site.user(email)).nicename);

		expect(handle).not.toContain('@');

		await page.goto(accessTab('ways'));
		await expect(control(page, 'diluxone_users_handle_login'), 'no setting to sign in with a public name').toHaveCount(0);

		await guest.goto(pages.login.url);
		await expect(emailField(guest)).toHaveAttribute('type', 'email');

		// Sent anyway, with the browser's own check stepped over: a name is
		// not an address, and nothing goes out.
		await emailField(guest).evaluate((input: HTMLInputElement) => {
			input.type = 'text';
		});
		await emailField(guest).fill(handle);
		await Promise.all([guest.waitForURL(/diluxone-users=/), linkForm(guest).locator('button[type="submit"]').click()]);
		expect(new URL(guest.url()).searchParams.get('diluxone-users')).toBe('email');
		expect(await site.mail(email)).toEqual([]);
	});

	/*
	 * Passkeys are Users+ Pro's. Without it they are not a box that cannot be
	 * ticked among the ones that can: one card after the real ways in says
	 * what it would add, with nothing in it that is a control, and the
	 * setting that turns the previews off takes it away.
	 */
	test('after the real ways in, the passkey box Users+ Pro brings: disabled, nameless, with the badge and the link, and gone with the previews', async ({ page, options }) => {
		await options.set({ diluxone_users_pro_previews: 1 });

		await page.goto(accessTab('ways'));

		const pro = page.locator('[data-diluxone-users-pro="login/ways/more"]');

		await expect(pro).toHaveCount(1);
		await expect(pro).toContainText('Sign in with a passkey');
		await expect(pro.locator('.diluxone-users-state--pro'), 'the badge').toHaveCount(1);
		await expect(pro.locator('a')).toHaveAttribute('href', /diluxone\.com\/wordpress-plugins\/users\/.*utm_medium=login/);
		await expect(pro.locator('input[type="checkbox"]'), 'the box it would be').toBeDisabled();
		await expect(pro.locator('[name]'), 'nothing in it posts').toHaveCount(0);
		await expect(control(page, 'diluxone_users_passkey_enabled'), 'no passkey box among the real ones').toHaveCount(0);

		const after = await control(page, 'diluxone_users_sso_login').evaluate(
			(box, card) => Boolean(box.compareDocumentPosition(card as Node) & Node.DOCUMENT_POSITION_FOLLOWING),
			await pro.elementHandle()
		);

		expect(after, 'the box comes after the real ways in').toBe(true);

		await options.set({ diluxone_users_pro_previews: 0 });
		await page.reload();
		await expect(page.locator('[data-diluxone-users-pro]')).toHaveCount(0);
		await expect(control(page, 'diluxone_users_sso_login')).toHaveCount(1);
	});

	/*
	 * wp-login.php's form takes a password and nothing else, so with the
	 * password gone it stops being a second door — and the save writes that,
	 * rather than leaving "a second screen" stored under a site it cannot
	 * apply to.
	 */
	test('unticking the password also takes wp-login.php off as a second screen', async ({ page, guest, site, pages, options }) => {
		await options.set({ diluxone_users_login_method: 'both', diluxone_users_wp_screens: 'wp' });

		await guest.goto('/wp-login.php');
		await expect(guest.locator('#loginform'), 'the second screen, before the save').toBeVisible();

		await page.goto(accessTab('ways'));
		await loginWay(page, 'password').uncheck();
		await savePanel(page);

		expect(await site.getOptions(['diluxone_users_login_method', 'diluxone_users_wp_screens'])).toEqual({
			diluxone_users_login_method: 'link',
			diluxone_users_wp_screens: 'auto',
		});

		await guest.goto('/wp-login.php');
		expect(new URL(guest.url()).pathname).toBe(new URL(pages.login.url).pathname);
	});

	/*
	 * A setting a site pins from code wins over the screen. The tab says so,
	 * names the function that does it, and a save of a different answer
	 * leaves the pinned one in force on the page.
	 */
	test('a way in pinned from code: the tab names who pins it, and the page keeps the pinned answer whatever is saved', async ({ page, guest, site, pages, options }) => {
		await options.set({ diluxone_users_login_method: 'both', diluxone_e2e_admin_access_force: { diluxone_users_login_method: 'link' } });

		await page.goto(accessTab('ways'));

		const forced = page.locator('.diluxone-users-forced');

		await expect(forced).toHaveCount(1);
		await expect(forced.locator('code')).toContainText('diluxone_e2e_admin_access_forced()');

		// The boxes show what is in force.
		await expect(loginWay(page, 'password')).not.toBeChecked();

		await loginWay(page, 'password').check();
		await savePanel(page);
		expect((await site.getOptions(['diluxone_users_login_method'])).diluxone_users_login_method).toBe('both');

		await guest.goto(pages.login.url);
		await expect(linkForm(guest)).toBeVisible();
		await expect(passwordForm(guest), 'the pinned answer is not what the page drew').toHaveCount(0);

		// Taken out of the code, the notice goes and the stored answer is back.
		await options.set({ diluxone_e2e_admin_access_force: {} });
		await page.reload();
		await expect(forced).toHaveCount(0);
		await expect(loginWay(page, 'password')).toBeChecked();
	});
});

/** Google set up, tested and turned on: everything but the box on Ways in. */
const GOOGLE_SET_UP = {
	diluxone_users_sso: { google: { active: 1, id: 'e2e-google-id', secret: 'e2e-google-secret', tested: 1 } },
};

/** What a page offers somebody signing in: the link, the password and which buttons. */
async function waysOffered(guest: Page, url: string): Promise<{ link: boolean; password: boolean; social: string[] }> {
	await guest.goto(url);

	return {
		link: (await linkForm(guest).count()) > 0,
		password: (await passwordForm(guest).count()) > 0,
		social: (await ssoButtons(guest).evaluateAll((links) => links.map((a) => a.className))).sort(),
	};
}

test.describe('Access › Ways in shows what the sign-in form does', () => {
	test.beforeEach(async ({ options }) => {
		await options.keep(['diluxone_users_login_method', 'diluxone_users_sso_login', 'diluxone_users_sso', 'diluxone_users_wp_screens']);
	});

	test('Google set up and Ways in never saved: no social button anywhere, and the social box is unticked', async ({ page, guest, pages, options }) => {
		await options.set({ ...GOOGLE_SET_UP, diluxone_users_login_method: null, diluxone_users_sso_login: null });

		await guest.goto('/wp-login.php');
		await expect(passwordForm(guest)).toBeVisible();
		await expect(ssoButtons(guest)).toHaveCount(0);

		await guest.goto(pages.login.url);
		await expect(passwordForm(guest)).toBeAttached();
		await expect(ssoButtons(guest)).toHaveCount(0);

		await page.goto(accessTab('ways'));
		await expect(page.locator('input[name="diluxone_users_sso_login"]')).not.toBeChecked();
		await expect(loginWay(page, 'password')).toBeChecked();
		await expect(loginWay(page, 'link')).not.toBeChecked();
		await expect(page.getByText('No way in is chosen yet')).toHaveCount(0);
	});

	const sites: Array<{ name: string; values: Record<string, unknown> }> = [
		{ name: 'a fresh site', values: { diluxone_users_login_method: null, diluxone_users_sso_login: null, diluxone_users_sso: null } },
		{ name: 'a site with Google and the link on', values: { ...GOOGLE_SET_UP, diluxone_users_login_method: 'both', diluxone_users_sso_login: 1 } },
	];

	for (const { name, values } of sites) {
		test(`saving Ways in untouched offers the same ways in, on ${name}`, async ({ page, guest, pages, options }) => {
			await options.set(values);

			const before = await waysOffered(guest, pages.login.url);
			const wpLoginBefore = await waysOffered(guest, '/wp-login.php');

			await page.goto(accessTab('ways'));
			await saveButton(page).click();
			await expect(adminSaved(page), 'the tab is saved as it was drawn').toBeVisible();
			await expect(adminError(page)).toHaveCount(0);

			expect(await waysOffered(guest, pages.login.url)).toEqual(before);
			expect(await waysOffered(guest, '/wp-login.php')).toEqual(wpLoginBefore);
		});
	}
});
