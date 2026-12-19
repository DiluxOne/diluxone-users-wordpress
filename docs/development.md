# Development

How to run the plugin from source, what tools you need, and the day-to-day commands you'll use.

For contribution rules (branch naming, commit conventions, PR workflow), see [`CONTRIBUTING.md`](../CONTRIBUTING.md). For the test-and-quality stack, see [`testing-and-quality.md`](testing-and-quality.md). For versions, the first submission and releases, see [`release.md`](release.md).

## What you need

| Tool | Why |
| --- | --- |
| **Docker** (Docker Desktop on macOS/Windows or Docker Engine on Linux) | Runs `wp-env` (the local WordPress stack) and the PHP toolchain (PHPCS, PHPStan, Psalm, PHPUnit, WP-CLI) without installing matching PHP extensions on the host. |
| **Node.js 22.13+** and **npm** | `wp-env` and Playwright (`npm install`, then `npx playwright install chromium` once for the end-to-end suites). |
| **`make`** | Wraps every common task behind a short target. `make help` lists them. |
| **gettext** (`msgcat`, `msgmerge`, `msgfmt`) | For `make i18n` and `make i18n-check`, which pass the template through the organisation's `plugin-i18n.sh form`. |
| **`gh`** (GitHub CLI) | Optional, for issues, pull requests and CI logs. |

You do **not** need PHP installed on the host. Every PHP-based command runs inside an official Docker image, mounted as your host UID so `vendor/` doesn't end up root-owned. With a full PHP CLI locally (`dom`, `mbstring`, `xml`, `xmlwriter`, `libxml`, `openssl`, `json`, `fileinfo`, `tokenizer`), `make DOCKER=0 …` skips the images.

## First run

```bash
git clone https://github.com/DiluxOne/diluxone-users-wordpress.git
cd diluxone-users-wordpress
make install     # composer install: dev tooling into vendor/
npm install      # wp-env and Playwright
make env         # wp-env: the dev site at http://localhost:8892, the tests site at 8893
```

When `make env` finishes, open <http://localhost:8892> and log in with `admin` / `password`. The checkout is mounted as `wp-content/plugins/diluxone-users-wordpress/`; activate it from **Plugins**. (`make dist` builds the folder wordpress.org receives, named after the slug.) The end-to-end mu-plugin in [`tests/e2e/mu-plugin/`](../tests/e2e/mu-plugin/) is mapped in too; it does nothing unless the environment type is `local` and a request carries its header ([`tests/e2e/README.md`](../tests/e2e/README.md#the-mu-plugin)).

## Day-to-day commands

| Command | What it does |
| --- | --- |
| `make help` | Every target with a one-line description (the default). |
| `make install` / `make update` | `composer install` / `composer update`: the dev tooling in `vendor/`. |
| `make env` / `make env-up` | Start `wp-env`: the dev site (8892) and the tests site (8893). |
| `make env-multisite` | Turn the tests site (8893) into a subdirectory network and network-activate the plugin. Idempotent; run it after every `make env`, since the network integration run and the network end-to-end suite need it. |
| `make env-down` | Stop `wp-env` (keeps the database). |
| `make env-clean` | Destroy `wp-env` and its volumes, when the dev install is in a bad state. |
| `make lint` / `make lint-fix` | PHPCS with the WordPress Coding Standards / PHPCBF for what it can repair. |
| `make stan` | PHPStan level 8, no baseline. |
| `make psalm` | Psalm taint analysis (XSS / SQLi / RCE). |
| `make test` / `make test-unit` | The unit suite, on the composer image's PHP (the newest). |
| `make test-unit-min` | The unit suite on PHP 8.3, the oldest the plugin supports, as CI runs it: without the analysis tools, in a vendor of its own under `build/unit-min/`. |
| `make check` | The fast gates: lint + stan + psalm + unit tests. |
| `make pre-pr` | Everything the pull request and the merge queue run, one after the other, stopping at the first failure, in two parts. This Makefile's (`pre-pr-own`) first: the unit suite on PHP 8.3, the shipped translations against today's code, the design system's stylelint on the CSS this branch changes, strict Plugin Check, and both end-to-end suites in `make env`'s sites. Then the organisation's (`dx.mk`, kept in step by DiluxOne/.github, never edited here): the security gate, PHPCS, PHPStan, Psalm, the unit suite, the translations' form, integration on a single site and on a network in a wp-env of its own, the review rules and the string extraction with the organisation's WP-CLI. It needs nothing started before it. Run it last, before the pull request. |
| `make test-integration` | The integration suite on a network, in the tests site's container. Run `make env-multisite` first. |
| `make test-integration-single` | The same suite on a single site, in a throwaway `wp-env` under `build/integration-single/` (ports 8886/8887) that it starts itself. `make test-integration-single-down` stops it, `make test-integration-single-clean` destroys it. |
| `make test-integration-all` | Both: `make env-multisite`, the network run, then the single-site run. What CI runs, and what to run before pushing. |
| `make test-e2e` / `make test-e2e-ui` | Playwright on the dev site (8892), single site, including the layout measurements; `-ui` opens Playwright's own window. |
| `make test-e2e-network` | `make env-multisite`, then Playwright on the tests site as a network, with `/alpha/` and `/beta/`. |
| `make test-layout` | Only the layout measurements. |
| `make test-visual` / `make test-visual-update` | Compare every screen with its committed picture / retake and accept them. Local only ([`testing-and-quality.md`](testing-and-quality.md#visual-regression-the-pictures)). |
| `make test-visual-network` / `make test-visual-network-update` | The same for Network Admin's screens and the network's differences on a site, on the tests site as a network. |
| `make screenshots` | Retake the listing screenshots in `.wordpress-org/`. |
| `make test-all` | Unit, integration (network and single site) and single-site end-to-end in one go. |
| `make i18n` | `wp i18n make-pot`, then `plugin-i18n.sh form` from DiluxOne/.github (cloned into `build/dx-central` when absent): refresh `languages/diluxone-users.pot` in the form that merges, so a run with no new string changes nothing. |
| `make i18n-update` | Merge the refreshed `.pot` into every `.po`, keeping the translations. |
| `make i18n-mo` | Compile every `languages/*.po` into its `.mo`. |
| `make i18n-check` | Fail if any `.po` is malformed, has untranslated strings or fuzzy ones, against a template made from today's code under `build/i18n/`; it writes nothing under `languages/`. |
| `make dist` | Build `build/diluxone-users/`: the tree wordpress.org receives, under the slug, with `.distignore` applied. |
| `make zip` | Package `build/diluxone-users.zip`, the file uploaded to wordpress.org for the first review. It refuses a dist with a file git does not track. |
| `make plugin-check` / `make plugin-check-all` | wordpress.org's Plugin Check on the built dist, in a throwaway `wp-env` on ports 8894/8895 (errors only / with warnings). `make plugin-check-down` stops it. |
| `make deploy-test` | Copy what ships (`.distignore` decides) into a real site's `wp-content/plugins/diluxone-users/`, plus the `.mo` files, compiled first from the `.po` (a checkout has none), into `wp-content/languages/plugins/`. The site defaults to `~/repos/cst-website`; override with `SITE=/path/to/wordpress`. |
| `make release` | `make check` plus the version-alignment dry-run. |
| `make clean` | Wipe caches and build artefacts. |

## Configuration

The `wp-env` setup is in [`.wp-env.json`](../.wp-env.json):

- **WordPress core**: latest stable.
- **PHP**: 8.5.
- **Ports**: the dev site on 8892 and the tests site on 8893, so this stack can run beside another plugin's on the default 8888/8889. Plugin Check uses 8894/8895, and the single-site integration environment 8886/8887.
- **Plugin**: this repository, plus the end-to-end mu-plugin mapped into `wp-content/mu-plugins/`.
- **Debug mode**: `WP_DEBUG`, `WP_DEBUG_LOG` and `SCRIPT_DEBUG` on, `WP_DEBUG_DISPLAY` off, so errors go to `wp-content/debug.log` instead of the page.

To override any of these locally without committing, create `.wp-env.override.json` (git-ignored). See the [`@wordpress/env` docs](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/).

## The repository name is not the plugin slug

The repository is **`diluxone-users-wordpress`**. The plugin slug and text
domain are **`diluxone-users`**. Several tools guess one from the other, and
they guess differently, so every place that needs to know is told explicitly.
Before changing any of these, check which of the two names the tool actually
wants.

Where the **slug** has to be stated, because the tool would otherwise derive it
from the repository name:

| Where | What |
|---|---|
| `Makefile` (`dist`, `zip`, `plugin-check`) | Builds `build/diluxone-users/`: WordPress and Plugin Check compare the text domain with the folder name. |
| `Makefile` (`i18n-pot`) | `--slug=diluxone-users --domain=diluxone-users`. |
| `Makefile` (`deploy-test`) | Copies into `wp-content/plugins/diluxone-users/`, and the `.mo` files into `wp-content/languages/plugins/`. |
| `.github/workflows/release.yml` | `slug: diluxone-users`, or the release targets an SVN path that does not exist. |
| `.github/workflows/plugin-checks.yml` | `slug: diluxone-users` for the plugin checks, which build the shipped tree under that name before Plugin Check and i18n read it. |

Where the **repository name** is correct and must be left alone, because
`wp-env` mounts the plugin under the checkout's directory name:

| Where | What |
|---|---|
| `Makefile` (`test-integration`, `test-integration-single`, `env-multisite`) | `REPO_DIR`, the checkout's name, in the phpunit path and in `wp plugin activate`. The single-site environment mounts the checkout (`../..` from `build/integration-single/`), so the folder is the repository name there too. |
| The shared `plugin-tests-wp` workflow | Activates the plugin and runs phpunit under the checkout's name, the way wp-env mounts it. |

A clone into a folder with another name works for everything except those
paths; keep the repository name.

### Why the bundled `.mo` files need copying

The plugin does not call `load_plugin_textdomain()` (Plugin Check has
discouraged it since WordPress 4.6), and without that call WordPress reads
plugin translations only from `wp-content/languages/plugins/`. So
`languages/*.mo` inside the plugin folder is inert: the site renders in
English with eight complete locales on disk. `make deploy-test` puts them
where wordpress.org will install the language packs once the plugin is
published. The `.po` and `.mo` files do not ship (`.distignore`); they are
the source for translate.wordpress.org.

## Manual install (alternative)

To use your own WordPress instead of `wp-env`, put the checkout in `wp-content/plugins/diluxone-users/` of that install. The plugin has no build step; it runs straight from source. `make lint`, `make stan`, `make psalm` and `make test` work the same, because they do not need a running WordPress. For a copy of only what ships, use `make deploy-test SITE=/path/to/wordpress`.

## Docker image overrides

| Variable | Default | Where it's used |
| --- | --- | --- |
| `COMPOSER_IMAGE` | `composer:2` | `make install`, `make lint`, `make stan`, `make test*` |
| `WP_CLI_VERSION` | the organisation's, from DiluxOne/.github's `tools/versions.yml` | `make i18n*` (image `wordpress:cli-<version>`) |
| `PHP_IMAGE` | `php:8.5-cli` | `make psalm` (the vendor is resolved on the newest PHP, so Psalm runs there) |
| `DOCKER_NET` | `--network host` | `make i18n*` |

Pin any of them for byte-for-byte reproducibility, e.g. `make stan COMPOSER_IMAGE=composer:2.7.7`. The images' defaults float because pinning a digest in the repository would force a Makefile change every time the upstream image moves. WP-CLI is the exception: its version is the organisation's, the same one the pull request's check runs, because a new WP-CLI changes what `make-pot` extracts.

`--network host` is **not** supported on Docker Desktop for macOS or Windows. There, set `DOCKER_NET=` (empty).
