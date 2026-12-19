import { test, expect } from '../support/fixtures';
import { assistantUrl, back, choose, expectStep, fingerprint, next, nextUntilReview, reviewLines } from '../support/assistant';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * Moving through the assistant writes nothing.
 *
 * Every step is a form posted back to the same screen, and its answers ride
 * in that form: no option, no user meta, no post and no table is touched
 * until the review is accepted. So a person who walks every step, changes
 * every answer, reads the review and leaves finds the site exactly as it was.
 */

test.use({ storageState: ADMIN_STATE });

test('C3: every step up to the review, then leaving, leaves the options, the user meta, the posts and the tables as they were', async ({
	page,
	request,
	options,
}) => {
	// A site where the members' preset changes a lot: a page to create among it.
	await options.set({ diluxone_users_account_page: 0, diluxone_users_2fa_mode: 'off', diluxone_users_register_form: 0 });

	const before = await fingerprint(request);

	await page.goto(assistantUrl());
	await expectStep(page, 'start');
	await choose(page, 'start', 'preset', 'members');
	await next(page);

	// One answer changed by hand on the way, and Back and Next both used.
	await expectStep(page, 'ways');
	await choose(page, 'ways', 'method', 'link');
	await next(page);
	await back(page);
	await expectStep(page, 'ways');
	await next(page);

	await nextUntilReview(page);

	// The review has something to accept: it is the accepting that writes.
	expect(Object.keys(await reviewLines(page)).length).toBeGreaterThan(0);
	expect(Object.keys(await reviewLines(page))).toContain('diluxone_users_account_page');

	await Promise.all([page.waitForURL(/page=diluxone-users(&|$)/), page.locator('a[data-diluxone-users-leave]').click()]);

	const after = await fingerprint(request);

	expect(after.tables).toEqual(before.tables);
	expect(after.posts).toEqual(before.posts);
	expect(after.meta).toEqual(before.meta);
	expect(after.options).toEqual(before.options);
});
