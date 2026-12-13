import { test, expect } from '../support/fixtures';
import { isOwnAddress } from '../support/offline';

/**
 * The suite runs offline on every machine (support/offline.ts).
 *
 * Test first's browser cannot reach the internet and a laptop's can, so
 * without this a preview that asks Gravatar for an avatar fails in one and
 * passes in the other. These hold the guard itself: an outside request is
 * refused by the browser, in the page the fixture hands over and in a context
 * a spec opens itself, while the site keeps loading.
 */

test.describe('The suite is offline', () => {
	test('knows the site from the outside', () => {
		expect(isOwnAddress('http://localhost:8892/wp-admin/')).toBe(true);
		expect(isOwnAddress('http://127.0.0.1:8893/alpha/')).toBe(true);
		expect(isOwnAddress('http://e2e-mapped.test:8893/e2e-mapped-door/')).toBe(true);
		expect(isOwnAddress('data:image/png;base64,AAAA')).toBe(true);
		expect(isOwnAddress('https://secure.gravatar.com/avatar/x')).toBe(false);
		expect(isOwnAddress('https://s.w.org/images/core/emoji/x.svg')).toBe(false);
	});

	test('refuses an outside request and loads the site, in the page it hands over', async ({ page }) => {
		const response = await page.goto('/');

		expect(response?.status()).toBe(200);

		const refused = page.waitForEvent('requestfailed', (request) => !isOwnAddress(request.url()));
		const answer = await page.evaluate(() =>
			fetch('https://secure.gravatar.com/avatar/00000000000000000000000000000000', { mode: 'no-cors' }).then(
				() => 'answered',
				() => 'refused',
			),
		);

		expect(answer).toBe('refused');
		expect((await refused).failure()?.errorText).toContain('ERR_BLOCKED_BY_CLIENT');
	});

	test('refuses an outside request in a context a spec opens itself', async ({ browser, baseURL }) => {
		const context = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
		const page = await context.newPage();

		expect((await page.goto('/'))?.status()).toBe(200);

		const answer = await page.evaluate(() =>
			fetch('https://s.w.org/', { mode: 'no-cors' }).then(
				() => 'answered',
				() => 'refused',
			),
		);

		expect(answer).toBe('refused');
		await context.close();
	});
});
