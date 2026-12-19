import { Page } from '@playwright/test';
import { test, expect, whoOn, signInFrom, SiteHandle } from './support';
import { Site, freshEmail } from '../support/api';
import { absentScreenStatus, wp } from '../support/cli';
import { navigated, savePanel } from '../support/ui';
import { NETWORK_ADMIN_STATE, NETWORK_URL } from '../../../playwright.network.config';

/**
 * Which sites an account is a member of: the network's membership policy.
 *
 * Set on Network Admin › Membership: every live site (the default) is the
 * plugin's; "whoever asks" and "by invitation" are Users+ Pro's, and its own
 * repository drives them. Here, one of them stored without Pro is the hub
 * only, says the site is by invitation and stays on the screen as an inactive
 * Pro choice. Each test walks it the way people meet it: an administrator
 * making an account or a site in Network Admin, taking somebody off /beta/ in
 * its Users screen; a person signing in from /beta/ and finding a sentence,
 * or nothing to do. And the activity log of /beta/, which has the sign-ins on
 * the hub that were for it.
 */

const PASSWORD = 'e2e-Membership-1!';
const SCREEN = `${NETWORK_URL}/wp-admin/network/admin.php?page=diluxone-users-membership`;

function policy(page: Page, value: string) {
	return page.locator(`input[name="diluxone_users_membership"][value="${value}"]`);
}

/** How many jobs the queue holds, asked of the network. */
function queued(): number {
	return Number(wp(['eval', 'echo count( diluxone_users_membership_queue() );'])) || 0;
}

/**
 * Lets WP-Cron work the queue to the end, as it would on its own.
 *
 * The container cannot reach its own address, so WordPress cannot spawn its
 * cron from a page load; WP-CLI runs what is due, which is what that spawn
 * does.
 */
function drain(): void {
	for (let run = 0; run < 60 && queued() > 0; run++) {
		wp(['cron', 'event', 'run', '--due-now']);
	}

	expect(queued(), 'the queue is worked to the end').toBe(0);
}

/** The signed-in person's box on a page of a site: 'invite', 'joined', or null. */
async function joinBox(page: Page): Promise<string | null> {
	const box = page.locator('[data-diluxone-users-join]').first();

	return (await box.count()) > 0 ? box.getAttribute('data-diluxone-users-join') : null;
}

/** A page of a site with the shortcode on it; deleted by the caller. */
function joinPage(one: SiteHandle): { id: string; url: string } {
	const id = wp(['post', 'create', '--post_type=page', '--post_status=publish', '--post_title=Join', '--post_content=[diluxone_users_join]', '--porcelain'], one.url);

	return { id, url: wp(['post', 'url', id], one.url) };
}

test.describe('Network Admin › Membership', () => {
	test.use({ storageState: NETWORK_ADMIN_STATE });

	test('saves every site; a Pro answer stored stays chosen, inactive and kept; the Pro card follows the answers', async ({ page, hub, alpha }) => {
		await hub.keep(['diluxone_users_membership']);
		await hub.set({ diluxone_users_membership: 'click', diluxone_users_membership_confirmed: 1 });

		await page.goto(SCREEN);
		await expect(policy(page, 'click'), 'the stored Pro answer, chosen').toBeChecked();
		await expect(page.locator('.diluxone-users-choice, label', { hasText: 'Your Pro choice (inactive)' }).first()).toBeVisible();
		await expect(policy(page, 'invite'), 'no answer of Pro’s offered').toHaveCount(0);
		await expect(page.locator('[data-diluxone-users-pro="network/membership/rules"]'), 'the two answers Pro brings, after the real ones').toHaveCount(2);
		await expect(page.locator('[data-diluxone-users-pro="network/membership/rules"] input[type="radio"]:disabled'), 'disabled').toHaveCount(2);
		await expect(page.locator('[data-diluxone-users-pro="network/membership/rules"] [name]'), 'nameless').toHaveCount(0);
		await expect(page.locator('[data-diluxone-users-sync]'), 'no sync but under every site').toHaveCount(0);

		await savePanel(page);
		expect((await alpha.site.getOptions(['diluxone_users_membership'])).diluxone_users_membership, 'kept by the save').toBe('click');

		await page.goto(SCREEN);
		await policy(page, 'all').check();
		await savePanel(page);

		await page.goto(SCREEN);
		await expect(policy(page, 'all')).toBeChecked();
		await expect(policy(page, 'click'), 'gone once another answer is picked').toHaveCount(0);
		expect((await alpha.site.getOptions(['diluxone_users_membership'])).diluxone_users_membership, '/alpha/ reads all').toBe('all');

		// "Sync everyone now" is there under every site.
		await expect(page.locator('[data-diluxone-users-sync]')).toBeVisible();
	});

	test('the rail reports the policy, and under it “Whoever asks” and “By invitation” as Users+ Pro rows (#241)', async ({ page, hub }) => {
		await hub.keep(['diluxone_users_pro_previews', 'diluxone_users_membership']);
		await hub.set({ diluxone_users_pro_previews: 1, diluxone_users_membership: 'all', diluxone_users_membership_confirmed: 1 });

		await page.goto(SCREEN);

		const rail = page.locator('.diluxone-users-studio__aside');
		const rows = rail.locator('table.diluxone-users-summary tr.du-pro--row');

		await expect(rail.locator('.diluxone-users-state').first(), 'the state the screen reports').toBeVisible();
		expect(await rows.evaluateAll((all) => all.map((row) => row.getAttribute('data-diluxone-users-pro') ?? ''))).toEqual([
			'network/summary/whoever-asks',
			'network/summary/invitation',
		]);

		for (const key of ['network/summary/whoever-asks', 'network/summary/invitation']) {
			const row = rail.locator(`tr[data-diluxone-users-pro="${key}"]`);

			await expect(row.locator('.diluxone-users-state--pro'), `${key}: the badge`).toBeVisible();
			await expect(row.locator('a[href*="diluxone.com/wordpress-plugins/users/"][href*="utm_medium=network-membership"][target="_blank"]'), `${key}: the link`).toHaveCount(1);
		}

		await hub.set({ diluxone_users_pro_previews: 0 });
		await page.goto(SCREEN);
		await expect(rail.locator('tr.du-pro--row'), 'previews off: none').toHaveCount(0);
	});

	test('a site’s menu has no Membership: it is the network’s', async ({ page, alpha }) => {
		await page.goto(alpha.admin('admin.php?page=diluxone-users'));
		await expect(page.locator('#adminmenu a[href*="page=diluxone-users-membership"]')).toHaveCount(0);

		const refused = await page.goto(alpha.admin('admin.php?page=diluxone-users-membership'));
		expect(refused?.status(), 'refused by address on a site, by WordPress, and not by a fatal error').toBe(absentScreenStatus());
	});
});

test.describe('Every site (the default)', () => {
	test.use({ storageState: NETWORK_ADMIN_STATE });

	test('an account made in Network Admin is a member of /alpha/ and /beta/, with each site’s role', async ({ page, hub, alpha, beta }) => {
		await hub.set({ diluxone_users_membership: 'all', diluxone_users_login_role: 'subscriber' });

		const before = wp(['option', 'get', 'default_role'], alpha.url);

		wp(['option', 'update', 'default_role', 'author'], alpha.url);

		try {
			const email = freshEmail('net-member-new');

			await page.goto(`${NETWORK_URL}/wp-admin/network/user-new.php`);
			await page.locator('input[name="user[username]"]').fill(email.split('@')[0].replace(/[^a-z0-9]/g, ''));
			await page.locator('input[name="user[email]"]').fill(email);
			await navigated(page, () => page.locator('#add-user').click());

			const onAlpha = await alpha.site.user(email);
			const onBeta = await beta.site.user(email);

			expect(onAlpha.member, 'a member of /alpha/').toBe(true);
			expect(onAlpha.roles, 'with /alpha/’s default role').toEqual(['author']);
			expect(onBeta.member, 'and of /beta/').toBe(true);
			expect(onBeta.roles).toEqual(['subscriber']);
			expect((await hub.site.user(email)).roles, 'on the hub, the role new accounts get').toEqual(['subscriber']);
		} finally {
			wp(['option', 'update', 'default_role', before], alpha.url);
		}
	});

	test('a site made in Network Admin gets the network’s people', async ({ page, hub }) => {
		await hub.set({ diluxone_users_membership: 'all' });

		const email = freshEmail('net-member-site');

		await hub.site.makeUser({ email, password: PASSWORD });

		const slug = `e2e-born-${Date.now().toString(36)}`;

		await page.goto(`${NETWORK_URL}/wp-admin/network/site-new.php`);
		await page.locator('input[name="blog[domain]"]').fill(slug);
		await page.locator('input[name="blog[title]"]').fill('Born with members');
		await page.locator('input[name="blog[email]"]').fill(email);
		await navigated(page, () => page.locator('#add-site').click());

		try {
			// A network with many people queues the new site; the screen says
			// how far it has got, and cron takes it to the end.
			if (queued() > 0) {
				await page.goto(SCREEN);
				await expect(page.locator('[data-diluxone-users-membership-queue] [data-diluxone-users-job="site"]'), 'the job, with its progress').toBeVisible();
				drain();
			}

			const born = await Site.open(`${NETWORK_URL}/${slug}/`);

			expect((await born.user(email)).member, 'a member of the new site').toBe(true);
		} finally {
			wp(['site', 'delete', `--slug=${slug}`, '--yes']);
		}
	});

	test('taken off /beta/ in its Users screen, signing in again for /beta/ does not bring them back', async ({ page, guest, hub, beta }) => {
		await hub.set({ diluxone_users_membership: 'all' });

		const email = freshEmail('net-removed');
		const made = await hub.site.makeUser({ email, password: PASSWORD });

		expect((await beta.site.user(email)).member, 'every site: a member of /beta/').toBe(true);

		// /beta/'s administrator removes them, the way WordPress offers it.
		await page.goto(beta.admin(`users.php?s=${encodeURIComponent(email)}`));
		await page.locator(`#user-${made.id}`).hover();
		await navigated(page, () => page.locator(`#user-${made.id} .row-actions .remove a`).click());
		await navigated(page, () => page.locator('#submit').click());
		expect((await beta.site.user(email)).member, 'removed').toBe(false);

		await signInFrom(guest, beta, hub, email, PASSWORD);
		await guest.waitForURL((url) => url.href.startsWith(beta.url), { waitUntil: 'domcontentloaded' });

		expect((await beta.site.user(email)).member, 'signing in did not bring them back').toBe(false);
		expect(await whoOn(guest, beta.url), 'signed in, and not one of /beta/’s members').toBe('');
		expect(await joinBox(guest), 'the page says the site is by invitation, for them').toBe('invite');
	});

	test('`wp diluxone-users network membership sync` adds whoever is missing, and refuses under another answer', async ({ hub, alpha, beta }) => {
		await hub.set({ diluxone_users_membership: 'invite' });

		const email = freshEmail('net-cli-sync');

		await hub.site.makeUser({ email, password: PASSWORD });
		expect((await beta.site.user(email)).member, 'by invitation: the hub only').toBe(false);

		expect(() => wp(['diluxone-users', 'network', 'membership', 'sync']), 'refused by invitation').toThrow();

		await hub.set({ diluxone_users_membership: 'all' });

		const said = wp(['diluxone-users', 'network', 'membership', 'sync']);

		expect(said).toContain('Success');
		expect((await alpha.site.user(email)).member).toBe(true);
		expect((await beta.site.user(email)).member).toBe(true);
	});
});

for (const stored of ['click', 'invite']) {
	test.describe(`A Pro answer stored without Users+ Pro (${stored})`, () => {
		test('/beta/ says it is by invitation — at the top, on its page and in the menu — and nothing makes them a member', async ({ page, hub, beta }) => {
			await hub.set({ diluxone_users_membership: stored });

			const email = freshEmail(`net-${stored}`);

			await hub.site.makeUser({ email, password: PASSWORD });

			const menu = await beta.site.menu();
			const join = joinPage(beta);

			await beta.set({ diluxone_users_menu_location: menu.location });

			try {
				await signInFrom(page, beta, hub, email, PASSWORD);
				await page.waitForURL((url) => url.href.startsWith(beta.url), { waitUntil: 'domcontentloaded' });

				expect(new URL(page.url()).searchParams.get('diluxone-users'), 'the way back says there is a site they are not a member of').toBe('join');
				expect(await joinBox(page), 'at the top of the page').toBe('invite');

				await page.goto(join.url);
				expect(await joinBox(page), 'on the page with the shortcode').toBe('invite');
				await expect(page.locator('[data-diluxone-users-join] button, [data-diluxone-users-join] form'), 'nothing to press').toHaveCount(0);

				await page.goto(menu.url);
				await expect(page.locator('.diluxone-users-menu--invite'), 'in the menu').toHaveCount(1);
				await expect(page.locator('.diluxone-users-menu--join')).toHaveCount(0);

				expect((await beta.site.user(email)).member, 'the hub only').toBe(false);
			} finally {
				await beta.site.forgetMenu();
				wp(['post', 'delete', join.id, '--force'], beta.url);
			}
		});
	});
}

test.describe('The activity log', () => {
	test.use({ storageState: NETWORK_ADMIN_STATE });

	test('a sign-in on the hub from /beta/ is on /beta/’s report, and Network Admin’s says where it came from', async ({
		page,
		guest,
		hub,
		alpha,
		beta,
	}) => {
		await hub.set({ diluxone_users_log_levels: ['access'] });

		const email = freshEmail('net-log-from');

		await hub.site.makeUser({ email, password: PASSWORD });
		await signInFrom(guest, beta, hub, email, PASSWORD);
		await guest.waitForURL((url) => url.href.startsWith(beta.url), { waitUntil: 'domcontentloaded' });

		const hubId = wp(['eval', 'echo get_main_site_id();']);
		const betaId = wp(['eval', 'echo get_current_blog_id();'], beta.url);
		const report = (one: SiteHandle) => one.admin(`admin.php?page=diluxone-users-reports&tab=activity&event=signed_in&s=${encodeURIComponent(email)}`);

		await page.goto(report(beta));
		const row = page.locator('[data-diluxone-users-log] tbody tr[data-diluxone-users-event="signed_in"]');

		await expect(row, 'on /beta/’s report').toHaveCount(1);
		await expect(row, 'a row of the hub’s, where the session opened').toHaveAttribute('data-diluxone-users-site', hubId);

		await page.goto(report(alpha));
		await expect(page.locator('[data-diluxone-users-log] tbody tr[data-diluxone-users-event="signed_in"]'), 'not on /alpha/’s').toHaveCount(0);

		await page.goto(`${NETWORK_URL}/wp-admin/network/admin.php?page=diluxone-users-reports&tab=network-activity&event=signed_in&s=${encodeURIComponent(email)}`);
		await expect(page.locator('[data-diluxone-users-log] tbody tr [data-diluxone-users-from]'), 'the From column names /beta/').toHaveAttribute('data-diluxone-users-from', betaId);
	});
});
