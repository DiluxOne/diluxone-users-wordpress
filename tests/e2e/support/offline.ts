import { test as base } from '@playwright/test';
import type { Browser, BrowserContext, ConsoleMessage, TestInfo } from '@playwright/test';
import { MAPPED_HOST } from '../../../playwright.network.config';

/**
 * The suites run offline, everywhere.
 *
 * Test first runs the browser with no way out to the internet on purpose: its
 * firewall refuses every host but localhost and the Docker network, so a
 * request to Gravatar or s.w.org there is `net::ERR_CONNECTION_REFUSED`, while
 * on a laptop or in the merge queue the same request is answered. A test that
 * passes in one and fails in the other says nothing about the plugin. So every
 * browser the suites open refuses, itself, any request that leaves the site:
 * the same answer on every machine.
 *
 * What a failed load from OUTSIDE means is then known in advance, and the
 * browser-error collectors let it through ({@link outsideLoadFailure}) while
 * writing its address to the test's output. A failed load from the site
 * itself, a JS error and every other console error still fail.
 */

/**
 * The hosts that are the site: wp-env's, on any of its ports, and the network
 * suite's domain of its own, which its browser resolves to 127.0.0.1.
 */
const OWN_HOSTS = new Set(['localhost', '127.0.0.1', '[::1]', '::1', MAPPED_HOST]);

for (const url of [process.env.WP_BASE_URL, process.env.WP_NETWORK_URL]) {
	if (url) {
		try {
			OWN_HOSTS.add(new URL(url).hostname);
		} catch {
			// Not an address: playwright.config.ts will say so louder.
		}
	}
}

/**
 * Whether a request to this address stays on the site.
 *
 * Only http(s) can leave: `data:`, `blob:`, `about:` and the like are the
 * browser's own, and an address that does not parse is not ours to judge.
 */
export function isOwnAddress(url: string): boolean {
	let parsed: URL;

	try {
		parsed = new URL(url);
	} catch {
		return true;
	}

	if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
		return true;
	}

	return OWN_HOSTS.has(parsed.hostname) || parsed.hostname.endsWith('.localhost');
}

const offline = new WeakSet<BrowserContext>();

/** Makes this browser context refuse every request that leaves the site. */
export async function keepOffline(context: BrowserContext): Promise<void> {
	if (offline.has(context)) {
		return;
	}

	offline.add(context);

	// `fallback()` and not `continue()`: a route a spec adds on top of this one
	// (the social mock, an admin-ajax stub) still sees the request.
	await context.route('**/*', (route) =>
		isOwnAddress(route.request().url()) ? route.fallback() : route.abort('blockedbyclient'),
	);
}

const patched = new WeakSet<Browser>();

/**
 * Makes every context this browser opens from now on offline.
 *
 * Specs open their own contexts (the guest, a stranger, a second device) with
 * `browser.newContext()`, so guarding only the `context` fixture would leave
 * those online.
 */
export function keepBrowserOffline(browser: Browser): void {
	if (patched.has(browser)) {
		return;
	}

	patched.add(browser);

	const open = browser.newContext.bind(browser);

	browser.newContext = async (...args: Parameters<Browser['newContext']>) => {
		const context = await open(...args);

		await keepOffline(context);

		return context;
	};
}

/**
 * The outside address a console error is about, when it is only a refused load
 * from outside the site; null for anything else, which must still fail.
 *
 * Chromium reports a refused load as `Failed to load resource: net::…`, with
 * the resource itself as the message's location.
 */
export function outsideLoadFailure(message: ConsoleMessage): string | null {
	if (message.type() !== 'error' || !message.text().startsWith('Failed to load resource')) {
		return null;
	}

	const url = message.location().url;

	return url && !isOwnAddress(url) ? url : null;
}

/** Writes a refused outside load to the test's output, so it stays visible. */
export function noteOutsideLoad(testInfo: TestInfo, url: string): void {
	testInfo.annotations.push({ type: 'outside load refused (offline suite)', description: url });
	console.log(`[offline] refused a load from outside the site: ${url}`);
}

/**
 * Playwright's `test`, with every page offline: the `context` the `page`
 * fixture lives in, and every context a spec opens itself. The single-site and
 * the network fixtures both build on this one.
 */
export const offlineTest = base.extend<{}, {}>({
	browser: [
		async ({ browser }, use) => {
			keepBrowserOffline(browser);
			await use(browser);
		},
		{ scope: 'worker' },
	],

	context: async ({ context }, use) => {
		await keepOffline(context);
		await use(context);
	},
});
