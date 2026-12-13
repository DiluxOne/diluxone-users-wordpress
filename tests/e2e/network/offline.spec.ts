import { test, expect } from './support';
import { isOwnAddress } from '../support/offline';

/**
 * The network suite runs offline on every machine too (support/offline.ts):
 * an outside request is refused on the hub and on a site of the network, and
 * the sites keep loading.
 */

test.describe('The network suite is offline', () => {
	test('refuses an outside request on the hub and on /alpha/', async ({ page, alpha }) => {
		for (const address of ['/', alpha.url]) {
			expect((await page.goto(address))?.status(), address).toBe(200);
			expect(isOwnAddress(page.url()), address).toBe(true);

			const answer = await page.evaluate(() =>
				fetch('https://secure.gravatar.com/avatar/00000000000000000000000000000000', { mode: 'no-cors' }).then(
					() => 'answered',
					() => 'refused',
				),
			);

			expect(answer, address).toBe('refused');
		}
	});
});
