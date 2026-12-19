import { test, expect } from '../support/fixtures';
import { accept, assistantUrl, choose, expectStep, next, nextUntilReview, reviewLines } from '../support/assistant';
import { ADMIN_STATE } from '../../../playwright.config';

/**
 * An add-on's step, brought through `diluxone_users_assistant_steps`.
 *
 * The e2e mu-plugin adds one at position 35, between the plugin's
 * `providers` (30) and `registration` (40), while `diluxone_e2e_assistant_step`
 * is 1. Its `save` writes the word it was given to
 * `diluxone_e2e_assistant_saved`, which says whether, and when, it ran.
 */

test.use({ storageState: ADMIN_STATE });

test('C6: an add-on step is drawn at its position, its lines are in the review, and its save runs only on accepting', async ({
	page,
	site,
	options,
}) => {
	await options.set({
		diluxone_e2e_assistant_step: 1,
		diluxone_e2e_assistant_word: 'before',
		diluxone_e2e_assistant_saved: null,
		diluxone_users_sso_login: 1,
	});

	await page.goto(assistantUrl());
	await next(page);
	await expectStep(page, 'ways');
	await next(page);
	await expectStep(page, 'providers');
	await next(page);

	// Its position: after providers (30), before registration (40).
	await expectStep(page, 'e2e-addon');
	await expect(page.locator('[data-diluxone-users-step="e2e-addon"] h1')).toHaveText('An add-on’s question');
	await choose(page, 'e2e-addon', 'word', 'after');
	await next(page);
	await expectStep(page, 'registration');

	await nextUntilReview(page);

	const lines = await reviewLines(page);

	expect(lines['The add-on’s word']).toEqual(['before', 'after']);

	// Read, not accepted: its save has not run.
	expect((await site.getOptions(['diluxone_e2e_assistant_saved'])).diluxone_e2e_assistant_saved ?? null).toBeNull();

	await accept(page);

	const after = await site.getOptions(['diluxone_e2e_assistant_saved', 'diluxone_e2e_assistant_word']);

	expect(after.diluxone_e2e_assistant_saved).toBe('after');
	expect(after.diluxone_e2e_assistant_word).toBe('after');
});
