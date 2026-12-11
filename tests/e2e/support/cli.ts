import { execFileSync } from 'node:child_process';
import { basename } from 'node:path';

/**
 * WP-CLI inside the wp-env TESTS container — the network suite's other hand.
 *
 * A browser can do everything a person does, and the REST side door in the
 * mu-plugin everything a test needs on one site. What neither can do is act on
 * the network itself: make a site, read a network option, look at
 * wp-content/debug.log. That is what this is for, and nothing else: anything a
 * person could do is done in the browser.
 *
 * It shells out to `npx wp-env run`, so it has to run from the repository
 * root — which is where Playwright runs from.
 */

/**
 * The plugin's folder inside the container. wp-env mounts the checkout under
 * its own directory name — the repository's, or a worktree's — which is the
 * directory Playwright runs from.
 */
export const PLUGIN_DIR = basename(process.cwd());

/** wp-env prints its own progress lines on stdout; they are not the answer. */
const NOISE = /^[ℹ✔✖⚠]|^- |^Starting |^Ran `/;

function run(args: string[]): string {
	const out = execFileSync('npx', ['wp-env', 'run', 'tests-cli', ...args], {
		encoding: 'utf8',
		stdio: ['ignore', 'pipe', 'pipe'],
		maxBuffer: 64 * 1024 * 1024,
		env: { ...process.env, WP_ENV_DEBUG: '' },
	});

	return out
		.split('\n')
		.filter((line) => !NOISE.test(line))
		.join('\n')
		.trim();
}

/** A WP-CLI command; `url` picks the site of the network it runs against. */
export function wp(args: string[], url?: string): string {
	return run(['wp', ...args, ...(url ? [`--url=${url}`] : [])]);
}

let coreVersion: [number, number] | undefined;

/**
 * What WordPress answers for an admin screen the site does not have:
 * `admin.php?page=<slug>` where nothing registered that slug, because the
 * screen is another site's or the network's. Until 7.1 it was "Sorry, you
 * are not allowed to access this page." with a 403; since 7.2 core asks
 * wp_admin_page_exists() first and says "The requested page does not exist."
 * with a 404. Either way the screen is not drawn and nothing is written; the
 * status is the one the running core gives, and no other.
 */
export function absentScreenStatus(): 403 | 404 {
	if (!coreVersion) {
		// The last line: a PHP notice printed before it is not the version.
		const said = wp(['core', 'version']).split('\n').pop() ?? '';
		const found = /^(\d+)\.(\d+)/.exec(said.trim());

		if (!found) {
			throw new Error(`wp core version answered "${said}", not a version`);
		}

		coreVersion = [Number(found[1]), Number(found[2])];
	}

	const [major, minor] = coreVersion;

	return major > 7 || (major === 7 && minor >= 2) ? 404 : 403;
}

/** A shell command inside the tests CLI container. */
export function shell(command: string): string {
	return run(['bash', '-c', command]);
}

/** Where WP_DEBUG_LOG writes, inside the container. */
export const DEBUG_LOG = '/var/www/html/wp-content/debug.log';

/**
 * How many lines the debug log has right now.
 *
 * The log is shared by every site of the network and by everything else the
 * container ever did, so a test never asks "is it empty" — it counts before,
 * does its thing, and asks for whatever was added after that count.
 */
export function debugLogLines(): number {
	return Number(shell(`[ -f ${DEBUG_LOG} ] && wc -l < ${DEBUG_LOG} || echo 0`)) || 0;
}

/** The lines added to the debug log since `from`. */
export function debugLogSince(from: number): string[] {
	const out = shell(`[ -f ${DEBUG_LOG} ] && tail -n +${from + 1} ${DEBUG_LOG} || true`);

	return out ? out.split('\n').filter((line) => line.trim() !== '') : [];
}
