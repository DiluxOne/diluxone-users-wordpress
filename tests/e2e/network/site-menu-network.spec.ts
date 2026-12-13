import { test, expect } from './support';
import { buttonPaint, dropDownBox, FLEX_MENU, HEADER_BAR, menuBoxes, THEME_DROPDOWN } from '../support/menu';
import { freshEmail } from '../support/api';
import { signedInContext } from '../support/refusals';
import { NETWORK_URL } from '../../../playwright.network.config';

/**
 * The plugin's items in the menu of a site of the network that is not the hub.
 *
 * The look of "Sign in" is each site's own (`site` scope): /alpha/ draws it as
 * its setting says, with /alpha/'s theme's button, and the way in still leads
 * to the hub's sign-in, wherever the network sends it.
 */

test.describe('“Sign in” as a button on a site of the network', () => {
	for (const style of ['filled', 'outlined'] as const) {
		test(`${style}: /alpha/ draws the theme’s button, and it leads to the sign-in page`, async ({ guest, alpha, beta }) => {
			const menu = await alpha.site.menu();
			const other = await beta.site.menu();

			await alpha.set({ diluxone_users_menu_location: menu.location, diluxone_users_menu_signin_style: style });
			await beta.set({ diluxone_users_menu_location: other.location, diluxone_users_menu_signin_style: 'link' });

			await guest.goto(menu.url);

			const li = guest.locator('nav.diluxone-e2e-menu li.diluxone-users-menu--sign-in');
			const link = li.locator('> a');

			await expect(li).toHaveClass(new RegExp(`diluxone-users-menu--${style}`));
			await expect(link).toHaveClass(/(^|\s)wp-element-button(\s|$)/);

			const paint = await buttonPaint(link);

			if ('filled' === style) {
				expect(paint.link.background, 'the theme’s button ground').toBe(paint.theme.background);
				expect(paint.link.color, 'the theme’s button text').toBe(paint.theme.color);
			} else {
				expect(paint.link.background, 'no ground').toBe('rgba(0, 0, 0, 0)');
				expect(paint.link.border, 'a border in the text’s colour').toBe(paint.link.color);
			}

			const href = (await link.getAttribute('href'))!;
			const answer = await guest.request.get(href);

			expect(answer.ok(), 'the way in opens').toBe(true);
			expect(await answer.text(), 'on a sign-in form').toContain('diluxone_users_email');

			// /beta/ keeps its own: a link.
			await guest.goto(other.url);
			await expect(guest.locator('nav.diluxone-e2e-menu li.diluxone-users-menu--sign-in')).not.toHaveClass(/diluxone-users-menu--button/);
			await expect(guest.locator('nav.diluxone-e2e-menu a.wp-element-button')).toHaveCount(0);
		});
	}
});

test.describe('The room between two of the plugin’s items on a site of the network', () => {
	test('“Join” and the person, side by side on /alpha/, are the room chosen apart', async ({ browser, hub, alpha }) => {
		const menu = await alpha.site.menu();
		const email = freshEmail('net-menu-join');
		const password = 'e2e-Menu-Join-1!';

		// By invitation, and an add-on (the e2e mu-plugin) offering a way in:
		// somebody who is not a member of /alpha/ gets its "Join" in the menu.
		await hub.set({ diluxone_users_membership: 'invite', diluxone_users_membership_confirmed: 1 });
		await alpha.set({ diluxone_users_menu_location: menu.location, diluxone_users_menu_inner_gap: '18px', diluxone_e2e_join: 1 });
		await hub.site.makeUser({ email, password });

		const context = await signedInContext(browser, NETWORK_URL, email, password);

		try {
			const page = await context.newPage();

			await page.setViewportSize({ width: 1280, height: 800 });
			await page.goto(menu.url);
			await page.addStyleTag({ content: FLEX_MENU });

			const { items } = await menuBoxes(page);
			const join = items.findIndex((one) => /diluxone-users-menu--join/.test(one.classes));
			const person = items.findIndex((one) => /diluxone-users-menu--person/.test(one.classes));

			expect(join, '“Join” shows').toBeGreaterThan(-1);
			expect(person, 'beside the person').toBe(join + 1);
			expect(items[person].classes).toMatch(/diluxone-users-menu--next/);
			expect(items[person].li.left - items[join].li.right, 'the room chosen').toBeCloseTo(18, 0);
		} finally {
			await context.close();
			await hub.site.deleteUser(email);
		}
	});
});

test.describe('The person’s drop-down on a site of the network opens inside the window', () => {
	for (const size of [
		{ width: 1440, height: 900, dir: 'ltr' },
		{ width: 1024, height: 768, dir: 'ltr' },
		{ width: 1440, height: 900, dir: 'rtl' },
	]) {
		const where = 'rtl' === size.dir ? 'on RTL, at the window’s left edge' : 'at the window’s right edge';

		test(`last in /alpha/’s header, ${where}, at ${size.width}px, it opens inside the window on hover and on keyboard focus`, async ({ browser, hub, alpha }) => {
			const menu = await alpha.site.menu();
			const email = freshEmail('net-menu-drop');
			const password = 'e2e-Menu-Drop-1!';

			// Photo only: the item is narrower than the drop-down, as it usually is.
			await alpha.set({ diluxone_users_menu_location: menu.location, diluxone_users_menu_position: 'end', diluxone_users_menu_style: 'avatar' });
			await hub.site.makeUser({ email, password });

			const context = await signedInContext(browser, NETWORK_URL, email, password);

			try {
				const page = await context.newPage();

				await page.setViewportSize({ width: size.width, height: size.height });
				await page.goto(menu.url);

				// The direction and the stand-in theme, put on the page, and put
				// back if the page was replaced under the test (a network site's
				// first visit can still be settling once `goto` returns): a run
				// once measured the bar in neither, the person at 913px on RTL.
				const dress = () =>
					page.evaluate(
						({ rtl, css }) => {
							if (rtl) {
								document.documentElement.setAttribute('dir', 'rtl');
							}
							if (!document.getElementById('diluxone-e2e-drop-down')) {
								const style = document.createElement('style');
								style.id = 'diluxone-e2e-drop-down';
								style.textContent = css;
								document.head.appendChild(style);
							}
						},
						{ rtl: 'rtl' === size.dir, css: FLEX_MENU + THEME_DROPDOWN + HEADER_BAR }
					);

				const person = page.locator('nav.diluxone-e2e-menu li.diluxone-users-menu--person');

				await expect
					.poll(
						async () => {
							await dress();
							const { items } = await menuBoxes(page);
							const last = items[items.length - 1];

							return { personLast: /diluxone-users-menu--person/.test(last.classes), edge: Math.round('rtl' === size.dir ? last.li.left : last.li.right) };
						},
						{ message: 'rtl' === size.dir ? 'the person last, at the window’s left edge' : 'the person last, at the window’s right edge' }
					)
					.toEqual({ personLast: true, edge: 'rtl' === size.dir ? 0 : size.width });

				for (const how of ['on hover', 'on keyboard focus']) {
					if ('on hover' === how) {
						await person.locator('> a').hover();
					} else {
						await page.mouse.move(size.width / 2, size.height - 1);
						await person.locator('> a').focus();
					}

					// Every edge inside the window, read until the drop-down has
					// settled where the open state puts it.
					await expect
						.poll(
							async () => {
								const box = await dropDownBox(person);

								return {
									left: box.dropDown.left >= 0 ? 'inside' : box.dropDown.left,
									top: box.dropDown.top >= 0 ? 'inside' : box.dropDown.top,
									right: box.dropDown.right <= box.window.width ? 'inside' : box.dropDown.right,
									bottom: box.dropDown.bottom <= box.window.height ? 'inside' : box.dropDown.bottom,
								};
							},
							{ message: `${how}: every edge of the drop-down inside the window` }
						)
						.toEqual({ left: 'inside', top: 'inside', right: 'inside', bottom: 'inside' });
				}
			} finally {
				await context.close();
				await hub.site.deleteUser(email);
			}
		});
	}
});
