import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { expect } from '@playwright/test';
import { E2E_HEADER, E2E_NS, sitePrefix } from './api';
import { adminUrl } from './ui';

/**
 * The setup assistant: where it is, and the moves a person makes in it.
 *
 * One step at a time, each a form posted back to the same screen: the answers
 * travel in the form, and nothing is written until the review is accepted.
 */

export const ASSISTANT = 'diluxone-users-assistant';

/** The assistant's address on the site the request context points at. */
export function assistantUrl(): string {
	return adminUrl(ASSISTANT);
}

async function call(request: APIRequestContext, method: 'get' | 'post', path: string, baseURL = ''): Promise<any> {
	const prefix = baseURL ? sitePrefix(baseURL) : '';
	const answer = await request[method](`${prefix}${E2E_NS}${path}`, { headers: E2E_HEADER });

	expect(answer.ok(), `${path} answered ${answer.status()}`).toBeTruthy();

	return answer.json();
}

/** Every setting the plugin knows. */
export async function settingKeys(request: APIRequestContext, baseURL = ''): Promise<string[]> {
	return (await call(request, 'get', '/assistant/settings', baseURL)) as string[];
}

/** Every setting the plugin knows, as "not saved", for options.set(). */
export async function nothingSaved(request: APIRequestContext, baseURL = ''): Promise<Record<string, null>> {
	return Object.fromEntries((await settingKeys(request, baseURL)).map((key) => [key, null]));
}

/** The invitation's "Dismiss", forgotten for everybody. */
export async function undismiss(request: APIRequestContext, baseURL = ''): Promise<void> {
	await call(request, 'post', '/assistant/undismiss', baseURL);
}

/** What the site holds: options, user meta, posts and tables. */
export async function fingerprint(request: APIRequestContext, baseURL = ''): Promise<Record<string, unknown>> {
	return (await call(request, 'get', '/assistant/fingerprint', baseURL)) as Record<string, unknown>;
}

/** The step on screen. */
export function step(page: Page): Locator {
	return page.locator('[data-diluxone-users-step]');
}

/** Expects the step on screen to be this one. */
export async function expectStep(page: Page, id: string): Promise<void> {
	await expect(step(page)).toHaveAttribute('data-diluxone-users-step', id);
}

/** One answer of a step: the radio or the box with that value. */
export function answer(page: Page, stepId: string, key: string, value: string): Locator {
	return page.locator(`input[name^="diluxone_users_assistant[${stepId}][${key}]"][value="${value}"]`);
}

/** Picks an answer by clicking its card. */
export async function choose(page: Page, stepId: string, key: string, value: string): Promise<void> {
	const input = answer(page, stepId, key, value);

	await input.check();
	await expect(input).toBeChecked();
}

/** Next, and waits for the next step to be drawn. */
export async function next(page: Page): Promise<void> {
	await Promise.all([page.waitForLoadState('load'), page.waitForURL(/page=diluxone-users-assistant/), page.locator('button[value="next"]').click()]);
}

/** Back. */
export async function back(page: Page): Promise<void> {
	await Promise.all([page.waitForURL(/page=diluxone-users-assistant/), page.locator('button[value="back"]').click()]);
}

/** Next until the review, answering nothing more. */
export async function nextUntilReview(page: Page): Promise<string[]> {
	const seen: string[] = [];

	for (let at = 0; at < 12; at += 1) {
		const id = (await step(page).getAttribute('data-diluxone-users-step')) ?? '';

		seen.push(id);

		if ('review' === id) {
			return seen;
		}

		await next(page);
	}

	throw new Error(`no review after ${seen.join(', ')}`);
}

/** The review's lines, as label → [now, new]. */
export async function reviewLines(page: Page): Promise<Record<string, [string, string]>> {
	const lines: Record<string, [string, string]> = {};
	const rows = page.locator('[data-diluxone-users-line]');

	for (let at = 0; at < (await rows.count()); at += 1) {
		const row = rows.nth(at);

		lines[(await row.getAttribute('data-diluxone-users-line')) ?? ''] = [
			((await row.locator('td').nth(0).textContent()) ?? '').trim(),
			((await row.locator('td').nth(1).textContent()) ?? '').trim(),
		];
	}

	return lines;
}

/** Accepts the review and waits for `done`. */
export async function accept(page: Page): Promise<void> {
	await Promise.all([page.waitForURL(/page=diluxone-users-assistant/), page.locator('button[value="save"]').click()]);
	await expectStep(page, 'done');
}

/**
 * Opens the assistant and walks it to one step, the way a person does.
 *
 * The preset is "Passwordless with Google and Microsoft", which asks every
 * step, social buttons included. Only Next is pressed, never "Accept": the
 * assistant writes nothing before its review is accepted, so a walk leaves
 * the site as it was.
 */
export async function walkAssistant(page: Page, stepId: string, url = assistantUrl()): Promise<void> {
	await page.goto(url);
	await choose(page, 'start', 'preset', 'passwordless-social');

	const seen: string[] = [];

	for (let at = 0; at < 12; at += 1) {
		const id = (await step(page).getAttribute('data-diluxone-users-step')) ?? '';

		seen.push(id);

		if (id === stepId) {
			return;
		}

		if ('review' === id) {
			break;
		}

		await next(page);
	}

	throw new Error(`no step ${stepId} after ${seen.join(', ')}`);
}
