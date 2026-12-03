# Contributing

Thanks for helping out. This guide covers setting up a dev environment, the
checks every change has to pass, and the few things in this repo that look
wrong but are deliberate. For how the plugin itself works, see
[docs/architecture.md](docs/architecture.md).

## Setting up

The dev environment is a self-contained compose stack — WordPress, WooCommerce
and MariaDB — that runs on the host's Docker or rootless podman. You work
*inside* the `wordpress` container, which has PHP 8.4, Node 24, Composer,
wp-cli and Playwright's Chromium libraries.

- **In an editor:** open the repo in a dev container (VS Code "Reopen in
  Container", Zed "Open in Container"). WordPress and WooCommerce are
  provisioned and dependencies installed automatically.
- **From the CLI:** `npm install` (also runs `composer install`), then
  `npm run dev:up` to bring the stack up and provision it.

The site is at <http://localhost:8888> (admin: `admin` / `password`). The
plugin is bind-mounted, so PHP edits are live; `npm run start` watches the JS
and SCSS. See [.devcontainer/README.md](.devcontainer/README.md) for podman,
SELinux and editor specifics, and for facts about the container itself.

Without the container you need PHP 8.1+, Composer 2, Node 24 and npm; the
integration and E2E suites additionally need a WordPress install, a MariaDB
server and wp-cli (see how CI provisions them in `.github/workflows/ci.yml`).

> **Storefront shows a placeholder?** WooCommerce enables "Coming soon" mode on
> new stores. `provision.sh` turns it off; to do it again:
> `npm run cli -- option update woocommerce_coming_soon no`.

## Checks

Everything below runs in CI on every pull request. Run the relevant ones before
pushing.

| Command | What it does |
| --- | --- |
| `composer lint` | PHPCS: WordPress, WordPress-Extra and PHPCompatibilityWP (8.1+). `composer lint:fix` autofixes. |
| `composer phpstan` | PHPStan level 9 with strict and deprecation rules. |
| `composer test` | Unit tests (Brain Monkey — no WordPress needed). |
| `composer test:integration` | Integration tests against real WordPress + WooCommerce. See below. |
| `npm run lint:js` | ESLint. Fails on any warning, including unresolved imports. |
| `npm run lint:css` | Stylelint. |
| `npm run test:js` | Jest + jsdom. |
| `npm run test:e2e` | Playwright, against both theme families. See below. |
| `npm run check` | PHPStan, PHPCS, unit, integration, ESLint and Stylelint in one go. |

`npm run format` applies Prettier to JS.

When fixing a bug, add a test that fails on the code before the fix.

`ext-intl` is optional on WordPress hosts, and `Support\Text` sorts and
searches names differently without it (ICU collation with it, a folded natural
order without). CI therefore names the extension instead of trusting the runner
image: the unit job runs on every PHP version with `intl` and once more on PHP
8.3 with it switched off, and a step fails the leg if the extension is not in
the state its name claims. The unit tests that need ICU (the collation tests, and
the ones that compare the matcher's fallback with `Normalizer`) skip themselves
on a PHP without `intl`, so `composer test` there reports them as skipped. To run
the fallback locally, point `PHP_INI_SCAN_DIR` at a copy of your `conf.d`
directory without the `intl` ini file.

### The name matcher

`Matching\NameMatcher` is an exact port of the Shopify plugin's matcher, so a
product gets the same suggestion in both. Its specification is data, not prose:
`tests/fixtures/matching/shopify-vectors.json` is what the Shopify code gave
(name similarities, best and ranked matches, viewer id decoding, links) and
`extra-vectors.json` is what a transcription of its `match.ts` gave for random
names in many scripts. A change to `includes/Matching/` has to keep every value,
on both ways of removing accents (`Decomposition`: `Normalizer`, and the table
that stands in for it without `ext-intl`). Never regenerate a vector from the PHP.

`includes/Matching/nfd-table.php` is generated: run
`php bin/generate-nfd-table.php > includes/Matching/nfd-table.php` with
`ext-intl` when ARkid wants a newer Unicode. Unicode never changes a canonical
decomposition, so an older table stays right and only misses newer characters; a
unit test checks it against `Normalizer` on every character of Unicode 15.

`includes/Support/lowercase-table.php` is generated too, from JavaScript, because
the matcher has to lower-case as JavaScript does: run
`node bin/generate-lowercase-table.js > includes/Support/lowercase-table.php`
when ARkid wants a newer Unicode. It is what `Support\Text::lower()` uses on a
host without `mbstring`. PHPUnit needs `mbstring` itself, so no CI leg can run
without it. The table is held to `mb_strtolower()` on every character of Unicode
(`TextTest`), the matcher's vectors run once more with both tables forced
(`NameMatcherTest`, through `Text::force_lower_table()` and
`Decomposition::force_table()`), and `BareHostTest` scores them in a `php -n`
process of its own, which has neither `mbstring` nor `intl` (it skips itself on a
PHP that has them built in, as the official Docker images do). The table may
lower-case a character that `mb_strtolower()` leaves alone only when the
character is newer than the PHP's Unicode.

### Integration tests

```bash
npm run test:php:setup      # once per machine: creates the test database
composer test:integration
```

They run against the container's WordPress at `/var/www/html` but a
**separate** `wordpress_test` database, because the WordPress test bootstrap
drops every table in the database it is pointed at. Three guards keep it away
from the dev store: `bin/install-wp-tests.sh` and
`tests/integration/bootstrap.php` both refuse a database named `wordpress`, and
— the one that actually matters — the `wptest` user is granted on
`wordpress_test` alone.

CI runs the suite across a WordPress/WooCommerce/PHP matrix (including the
declared WordPress and PHP minimums, and a multisite leg); bump its 7.x legs
whenever `Tested up to` in `readme.txt` moves.

### The ARkid API contract

Two halves:

| Test | Runs | Guards |
| --- | --- | --- |
| `EmbedSchemaTest` | always, offline | that *our parser* still reads a real payload |
| `LiveApiContractTest` | opt-in | that *ARkid still sends* one |

`tests/fixtures/api/embed-*.json` are verbatim recorded responses, so the offline
half runs in CI and under QIT's network isolation with no key. `product-list.json`,
`environment-list.json` and `stats.json` are **not** recordings: a live account's
catalogue and traffic are not ours to commit, so they are modelled on the demo
data of ARkid's test key (`EcomProduct::fixtureList()`, `EcomStats::fixture()` in
the backend) and have the shape `View\EcomEmbed` answers. The opt-in live half
checks the real answers still parse. The live half carries
`@group live-api`, which `phpunit-integration.xml.dist` excludes by default, and
skips itself unless `ARKID_API_KEY` is set:

```bash
npm run test:contract       # dotenvx supplies ARKID_API_KEY from .env
```

It fails loudly on drift in either direction — a field changing type, or the API
growing one the fixtures don't know ("The API grew field(s): …. Re-record the
fixtures.").

### The disclosure gate

The **External services** section of `readme.txt` is the plugin's public
statement of what it sends to ARkid, and WordPress.org and the WooCommerce
Marketplace both publish it. Two tests keep it true, and both run in the unit
and integration jobs (the first also has a step of its own, "Disclosure gate", in
the static analysis job), so a pull request that changes what is sent cannot go
green until the readme says so:

| Test | Compares the readme with |
| --- | --- |
| `tests/phpunit/ExternalServicesTest.php` | what `Api\Client` sends: it runs every public method against a recording stub, and checks the endpoints, the query parameters, the fields of a write, the user name, every `*.arkid.app` host in the code, and that nothing else makes an outbound request (PHP or script). It also holds the readme to the word limits of WordPress.org. |
| `tests/integration/ExternalServicesRequestsTest.php` | when it sends it: a table of moments (opening a screen, saving a product, the daily sweep, ...) with the requests each one makes. A screen that starts asking for more fails here. |

To add an endpoint, a field or a moment: put the request in `Api\Client`, say it in
the section (the endpoints are the backticked `` `GET embed/{id}` `` bullets the test reads),
and add the moment to the table in the integration test. If the text grows,
shorten it elsewhere: the Description, External services and Source code share
2,500 words. The same facts are in the suggested privacy text
(`Admin\PrivacyPolicy`, under Settings, Privacy, Policy Guide), which is in English
only until ARkid's data protection contact has approved a translation.

### End-to-end tests

```bash
npm run e2e:install         # once: downloads Chromium
npm run test:e2e
```

- **Projects are theme families, not browsers.** Classic and block themes build
  the product page through entirely different machinery, so `block-theme`
  (Twenty Twenty-Five) runs everything and `classic-theme` (Twenty Twenty-One)
  reruns the storefront spec. Only Chromium runs: the container lacks the
  system libraries Firefox and WebKit need.
- **The suite cleans up after itself.** Global setup seeds two products, a test
  API key and an mu-plugin that stubs the ARkid API; teardown removes all three
  and restores the settings. If a run is killed mid-way, check
  `wp-content/mu-plugins/` for a leftover stub before trusting "live" API calls.
- **The block editor canvas is its own iframe.** Reach inserted blocks through
  `page.frameLocator('[name="editor-canvas"]')`.
- **A new *page* opens behind a "Choose a pattern" modal** that covers the
  inserter. A new *post* does not.
- To exercise the block-based product gallery, install the template in
  [`tests/e2e/fixtures/`](tests/e2e/fixtures/README.md).
- **The API stub answers by method and path** (`arkid-e2e-api-stub.php`), as ARkid
  does: `GET` and `POST` `embed`, `GET`/`PUT` `embed/{id}`, `GET` `product`,
  `environment` and `stats`, and a 405 with an `Allow` header for anything else.
  `POST` is kept as well (`arkid_e2e_created`, `arkid_e2e_posts`), and the
  catalogue it lists is the single product the other specs know unless a spec sets
  `arkid_e2e_catalogue` to `rich`. The header of the file lists every option.
- **The API stub keeps what a `PUT` sets** (`arkid-e2e-api-stub.php`): the next
  read of a viewer has the colours, background colours and environment that were
  sent, and the bodies it got are in the option `arkid_e2e_puts`. A spec that
  writes resets `arkid_e2e_looks`, `arkid_e2e_puts`, `arkid_e2e_put` (a status to
  refuse every write with) and `arkid_e2e_look` (what every viewer allows) when it
  is done, as `color-dots.spec.js` and `edit-look.spec.js` do.
- **A modal hides the page from the accessibility tree.** Behind WordPress's
  `Modal`, `getByRole` does not find the page's own buttons (the dots of a row,
  say): find them by their markup. And the words of a notice can be in other
  places too (`getByText('Saved.')` also matches "as it is saved."): use `exact`
  or the notice's class.

### Testing React code

`@wordpress/components`, `@wordpress/i18n`, `@wordpress/api-fetch` and
`@wordpress/a11y` are not in `node_modules`: the build marks them external and
WordPress supplies them as `wp.*` globals, so Jest cannot load them. The Edit look
dialog (`src/admin/look/`) is tested two ways:

- **Everything that is a rule is plain JavaScript** with no `@wordpress/*`
  import (`look-state.js`, `../color-saver.js`, `../rest.js`), so it is tested as
  it is.
- **The components are rendered with stand-ins** for those packages
  (`src/admin/look/test/helpers/wp-mocks.js`, installed with
  `jest.mock( ..., { virtual: true } )`), on the real `@wordpress/element`. They
  prove what the dialog does with its controls; that WordPress's real controls look
  and behave as expected is what `tests/e2e/specs/edit-look.spec.js` is for. Do not
  add the packages as devDependencies for this: it would pin a second copy of what
  WordPress ships.

In CI, WordPress runs on the runner itself (`bin/install-e2e-site.sh`), because
the suite drives it through wp-cli and the filesystem as well as over HTTP.

## Secrets: dotenvx

`.env` is committed **public-key encrypted** with
[dotenvx](https://dotenvx.com/encryption). `.env.keys`, which decrypts it, is
gitignored and shared out of band — never commit it. Without it nothing breaks;
you just can't run the live contract check.

- Only `ARKID_API_KEY` (a test-account key) is encrypted. `WP_BASE_URL`,
  `WP_PATH`, `E2E_WP_USER` and `E2E_WP_PASS` are plaintext local dev config.
- `npm run env:set FOO bar` adds an encrypted value; add `--plain` for one that
  isn't secret. `npm run env:decrypt FOO` reads one back.
- `npm run test:e2e` and `npm run test:contract` go through `dotenvx run`.
- Without `.env.keys`, dotenvx does not fail — it passes the ciphertext through
  verbatim, so `ARKID_API_KEY` starts with `encrypted:`. `LiveApiContractTest`
  detects that and skips with an explanation rather than failing with a 403.
- To run the contract check in CI, add the contents of `.env.keys` as a
  `DOTENV_PRIVATE_KEY` secret.

## Plugin Check

The weekly **Store gates** workflow runs WordPress.org's
[Plugin Check](https://wordpress.org/plugins/plugin-check/) across every
category against the staged release payload. To run it locally, check the
**artifact**, not the repo — the repo contains dev files the zip never ships —
and pass `--slug`, because Plugin Check derives the expected text domain from
the directory name:

```bash
npm run plugin-zip
wp --path=/var/www/html plugin install plugin-check --activate
unzip -q arkid-catalogue-link.zip -d /tmp/ac && \
  cp -r /tmp/ac/arkid-catalogue-link /var/www/html/wp-content/plugins/ac-check
wp --path=/var/www/html plugin check ac-check --slug=arkid-catalogue-link
rm -rf /var/www/html/wp-content/plugins/ac-check /tmp/ac
```

One warning is expected: `load_plugin_textdomain` (see below).

A second one means that the Description tab of `readme.txt` has grown too long
("The Description section is too long and was truncated"). WordPress.org's parser
counts **words**, at most 2,500, and folds every section it does not know into the
Description: **External services** and **Source code** count with it (about 2,490
today, which leaves little room). Put new explanations in the FAQ, whose limit is
5,000 words, and keep the External services text to what is sent and when.

## WordPress.org listing assets

The screenshots, icon and banner on the plugin page are generated, not
committed — run the **Store assets** workflow, or `npm run assets` against a
throwaway site. See [tests/store-assets/README.md](tests/store-assets/README.md).
If you change a screen they show (the meta box, the settings, the viewer list,
the Overview, the Products list, the look and create dialogs, the modal),
regenerate them.

The pipeline has an API stub of its own (`tests/store-assets/mu-plugins/`) that
answers every endpoint the screens use, including the statistics. A screen that
starts using another endpoint needs it there, or the shot shows an error. The
captions under `== Screenshots ==` in `readme.txt`, the shots of
`screenshots.spec.js` and the table in the pipeline's README must name the same
numbers; `StoreAssetsTest` fails when they do not.

## Deliberate pins — check here before "fixing" them

- **PHPUnit is pinned to 9.6.** WordPress core's test suite supports PHPUnit 9
  only, and Brain Monkey and the polyfills cap there. Upgrading breaks the
  integration suite. Dependabot ignores its major updates.
- **`@wordpress/scripts` stays on the 31.x line** (the `wp-7.0` dist-tag
  neighbourhood), matching `Requires at least: 7.0`. Its build config decides
  which imports the bundles make, and the dependency-extraction plugin turns
  those into the `wp-*` script handles each `*.asset.php` declares; a newer
  major can produce manifests naming handles older WordPress doesn't register —
  a green build and a blank block editor on the merchant's site. Don't run
  `npm run packages-update`, which jumps to `latest`. Dependabot ignores its
  major updates; move it deliberately, together with `Requires at least`.
- **The dependency-extraction plugin underneath WooCommerce's is pinned too.**
  `webpack.config.js` swaps `@wordpress/scripts`' extraction plugin for
  `@woocommerce/dependency-extraction-webpack-plugin`, which extends
  `@wordpress/dependency-extraction-webpack-plugin` — but depends on it through
  the `next` dist-tag, a nightly prerelease. `overrides` in `package.json` pins
  it to the release of the `wp-7.0` dist-tag instead; move it with
  `@wordpress/scripts`.
- **`@woocommerce/eslint-plugin` stays below 4.x** for as long as
  `@wordpress/scripts` ships ESLint 8 (31.x does): 4.x is a flat config that
  needs ESLint 9+. Dependabot ignores 4.x and later; it moves when
  `@wordpress/scripts` reaches the line with ESLint 10 (32.x, past the `wp-7.0`
  dist-tag).
- **`composer.json` pins `config.platform.php` to 8.1**, the declared minimum.
  Without it the lock resolves packages that need a newer PHP, and the 8.1 CI
  leg can't install.
- **`load_plugin_textdomain()` is kept** even though Plugin Check warns about
  it. WordPress.org loads translations itself; the WooCommerce Marketplace
  build needs the call.
- **Playwright's system libraries live in `.devcontainer/Dockerfile`.** Bump
  that list together with `@playwright/test`.

## Translations

`languages/*.pot` and `*.po` are the committed sources. Regenerate the template
with `npm run makepot`; the `.mo` and `.json` files are compiled at release time
by `bin/build-plugin-zip.sh` and are gitignored. Strings only the JS uses ship
in the `.json` files and are left out of the `.mo`, since PHP never looks them
up. The script compiles from a scratch copy of the `.po` files so that it gives
the same result on every wp-cli version (`wp i18n` changed how it splits them
in i18n-command 2.7); don't add version-specific flags such as `--no-purge`.

**React bundles and their translations.** The `.pot` is made from the PHP files
and from the *built* scripts, so run `npm run build` before `npm run makepot`. A
script that WordPress loads gets its strings from
`<domain>-<locale>-<md5 of its path in the plugin>.json`, and `wp i18n make-json`
names the file after the path a string is cited at in the `.po` file. The Edit look
dialog is `build/admin-look.js` (the webpack entry `admin-look`), registered with
`wp_set_script_translations()` against `languages/`; renaming or moving the entry
makes every translation silently disappear, which is why `AssetsTest` checks the
path.

## Releasing

1. Bump the version everywhere it is written: the `Version:` header and
   `ARKID_CATALOGUE_LINK_VERSION` in `arkid-catalogue-link.php`,
   `package.json`, the `block.json` of every block under `src/blocks/` (there
   are two: `embed` and `product-viewer`), and `Stable tag:` in `readme.txt`.
   CI fails if they disagree, and so does `PluginVersionTest`, which finds the
   blocks by looking, so a block that is added later is held to it as well.
2. Add a changelog entry (and an upgrade notice if it matters) to `readme.txt`.
   Read **External services** and the privacy text again against what the release
   sends (see "The disclosure gate"), and look at the screenshots if a screen
   changed. Before the first release, ARkid's data protection contact approves the
   wording of the privacy text (`Admin\PrivacyPolicy`, English only), and a
   translation of it before one is added.
   If the release changes what the plugin stores (post meta, an option, a
   schedule), add a step to `Migrations\Migrator::STEPS` and a case in
   `run_step()`. A site runs the steps whose version is higher than the one it
   has stored, once, on the first request after the code changed, and a step must
   be safe to run twice. A step that only needs every product looked at again can
   queue the sweep with `Cron\RefreshEmbeds::schedule_full_resync()`: the `1.1.0`
   step does that to give the products linked before it a link status. It is in the
   list already, so it runs on the release that bumps the version, whichever number
   that gets. Renaming `= Unreleased =` is where that number is chosen. The `1.1.0`
   step is for a site that stored `1.0.0` from a build of this tree before the release.
   If the first release is `1.0.0` itself, no site has such data, and the `1.0.0` step
   already queues the same sweep for a site with older data: delete the `1.1.0` step
   (its entry in `STEPS`, its case in `run_step()`, `backfill_link_status()`, its tests
   and its row in `docs/architecture.md`), or leave it, which is harmless.
3. Tag `vX.Y.Z` on `main` and push the tag. The **Release** workflow reruns
   the gates, checks the tag matches the plugin version, builds the zip with
   `bin/build-plugin-zip.sh` and publishes it with a checksum to GitHub
   Releases.

The zip contains only what runs on a merchant's site — the main plugin file,
`uninstall.php`, `includes/`, `build/`, production `vendor/`, `composer.json`,
`languages/`, `assets/`, `readme.txt` and `license.txt`. Build it locally with
`npm run plugin-zip` (needs Node, PHP, Composer and wp-cli, so run it inside the
container).
