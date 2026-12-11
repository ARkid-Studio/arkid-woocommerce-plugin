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

Without the container you need PHP 8.3+, Composer 2, Node 24.15 or later and npm; the
integration and E2E suites additionally need a WordPress install, a MariaDB
server and wp-cli (see how CI provisions them in `.github/workflows/ci.yml`).

> **Storefront shows a placeholder?** WooCommerce enables "Coming soon" mode on
> new stores. `provision.sh` turns it off; to do it again:
> `npm run cli -- option update woocommerce_coming_soon no`.

## Checks

Everything below runs in CI on every pull request, except the end-to-end suite,
which is slow: see [What runs when](#what-runs-when). Run the relevant ones
before pushing.

| Command | What it does |
| --- | --- |
| `composer lint` | PHPCS: WordPress, WordPress-Extra and PHPCompatibilityWP (8.3+). `composer lint:fix` autofixes. |
| `composer phpstan` | PHPStan level 9 with strict and deprecation rules. |
| `composer test` | Unit tests (Brain Monkey — no WordPress needed). |
| `composer test:integration` | Integration tests against real WordPress + WooCommerce. See below. |
| `npm run lint:js` | ESLint. Fails on any warning, including unresolved imports. |
| `npm run lint:css` | Stylelint. |
| `npm run test:js` | Jest + jsdom. |
| `npm run i18n:check` | Every language has every string of the `.pot`, translated. See [Translations](#translations). |
| `npm run test:e2e` | Playwright, against both theme families. See below. CI runs it on `main`, not on a pull request. |
| `npm run check` | PHPStan, PHPCS, unit, integration, ESLint, Stylelint and the translations check in one go. |

`npm run format` applies Prettier to JS.

When fixing a bug, add a test that fails on the code before the fix.

`ext-intl` is optional on WordPress hosts, and `Support\Text` sorts and
searches names differently without it (ICU collation with it, a folded natural
order without). CI therefore names the extension instead of trusting the runner
image: the unit job runs on every PHP version of its matrix with `intl` and once
more on PHP 8.3, the minimum, with it switched off, so that the minimum is tested
the way a minimum install may be set up. A step fails the leg if the extension
is not in the state its name claims. The unit tests that need ICU (the collation tests, and
the ones that compare the matcher's fallback with `Normalizer`) skip themselves
on a PHP without `intl`, so `composer test` there reports them as skipped. To run
the fallback locally, point `PHP_INI_SCAN_DIR` at a copy of your `conf.d`
directory without the `intl` ini file.

### What runs when

A pull request runs the cheap checks. The heavy ones never run on a pull request.
End-to-end and Store assets run on a push to `main`, QIT runs weekly, and all
three run on demand. The end-to-end and QIT jobs are skipped by a condition on
the job, which counts as passed for a required check. Store assets does not start
on a pull request at all, so it cannot be a required check.

QIT also needs the `QIT_PARTNER_USER` and `QIT_PARTNER_PASSWORD` secrets. While
`QIT_PARTNER_USER` is not set, the job starts, prints a notice ("QIT is skipped
because the QIT_PARTNER_USER secret is not set") and skips every other step, the
checkout and the build of the zip included, so it takes seconds. It ends
**green, not skipped**: a condition on the job cannot read a secret, so the steps
make the skip, and a job whose steps are skipped has passed. Setting the secrets
turns QIT on with no change to the workflow. The user name is in the env of the
job, for those conditions. The password is in the env of the one step that signs
in to QIT, so that the steps that build the zip, which run the scripts of the
repository and of its dependencies, never see it.

| Job | Pull request | Push to `main` | Run workflow | Weekly |
| --- | --- | --- | --- | --- |
| CI: static analysis, unit, integration, JavaScript, translations | yes | yes | yes | no |
| CI: end-to-end | no | yes | yes | no |
| Store assets: screenshots, icon and banner | no | yes, if `tests/store-assets/`, `playwright.assets.config.js` or the workflow changed | yes | no |
| Store gates: Plugin Check | yes | no | yes | yes |
| Store gates: release zip (`npm run plugin-zip`) | yes | no | yes | yes |
| Store gates: QIT, only with its secrets set | no | no | yes | yes |

To run a heavy job on a branch, open Actions, pick the workflow (CI, Store assets
or Store gates), choose **Run workflow** and pick the branch. CI and Store gates
run all their jobs then, and QIT can take up to two hours once its secrets are set.

### Which PHP CI runs on

The plugin needs PHP 8.3 or later, and the minimum runs on every pull request:

| Job | PHP | Name of the check on GitHub |
| --- | --- | --- |
| Unit | 8.3 | `Unit (PHP 8.3, with intl)` and `Unit (PHP 8.3, without intl)` |
| Unit | 8.4, 8.5, 8.6 | `Unit (PHP 8.4, with intl)`, `Unit (PHP 8.5, with intl)`, `Unit (PHP 8.6, with intl)` |
| Integration | 8.3 | `Integration (WP 7.0 / WC 10.9)`, the oldest WordPress and the oldest WooCommerce the plugin declares |
| Integration | 8.4 | `Integration (WP 7.2 / WC 11.3)` |
| Integration | 8.5 | `Integration (WP 7.2 / WC 10.9)` and `Integration (WP 7.0 / WC 11.3)` |
| Integration | 8.6 | `Integration (WP nightly / WC latest)` |

The oldest integration leg is the minimum of all three at once: PHP 8.3,
WordPress 7.0 and WooCommerce 10.9, and a failure there is a break on the minimum.
The static analysis job installs with `composer.json` pinned to 8.3
(`config.platform`), so the lock resolves for the minimum, and the release job
runs the whole unit suite on 8.3.

A leg is named by what it runs, and a check that a branch protection rule
requires is found by that name. A leg that is renamed, added or dropped changes
the checks a rule can require, so `tests/phpunit/CiWorkflowTest.php` pins the
list of PHP versions, the entries of `include`, the name of every leg and that
no two legs share a name, and holds the table above to the workflow: each leg is
in it under its name and its PHP, and no row names a leg that does not exist.

To add a PHP version, add it to `php:` in the `unit` matrix and, where an
integration leg should run on it, to the `include` list of the `integration`
job in `.github/workflows/ci.yml`, then change `CiWorkflowTest.php`, which pins
both lists. When the plugin raises its `Requires PHP`, the test fails until the
unit legs with and without `intl` and the oldest integration leg run on the new
minimum, because it follows the header of the plugin and not a number of its own.

PHP 8.6 is a release, so its unit leg is a leg like the others and may not fail.
The workflow pins setup-php 2.40.0, which installs a release of 8.6: its first
run printed "Installed PHP 8.6.0". The README of 2.40.0 still lists 8.6 as
"Nightly", from before that release; only 8.7 is a nightly. The pin fixes
setup-php, not the PHP build, so a later 8.6 release can replace 8.6.0 without a
change here. The unit job names its ini, `ini-file: production`, which does not
show deprecations: under `error_reporting=-1` PHP 8.6 prints "Returning a value
from a constructor is deprecated" during 23 tests (when this was written), and
the output makes them risky, which `failOnRisky` fails. The one leg that may
fail is the integration leg on 8.6 (`experimental` in the matrix, with
`continue-on-error`): it runs only WordPress nightly with the
latest WooCommerce, because WordPress 7.0 calls `spl_object_hash()` and
WooCommerce up to 11.0 calls `is_a()` with a string, both deprecated in 8.6, and
the suite fails on output. Replace it with a stable pair, and drop the flag,
once one passes on 8.6.

### The picture hosts

A picture from ARkid (a viewer's thumbnail, a brand logo, a catalogue product's
picture) is shown or kept only when `Support\Url::thumbnail()` accepts it: https
and, exactly, one of `Url::THUMBNAIL_HOSTS`. That constant is the one list. The
privacy text builds its sentence from it, the readme's External services section
has to name the same hosts (`PrivacyPolicyTest` and `ExternalServicesTest` fail
until it does), and the admin script is handed it as `thumbnailHosts`. The
addresses that must and must not pass are data:
`tests/fixtures/urls/thumbnail-vectors.json`, read by `UrlTest` and by
`src/shared/test/viewer-url.js`, so the PHP rule and `isThumbnailUrl()` cannot
drift apart. Add an address there, in `\u` escapes when it holds a look-alike
letter, rather than to one test. A new host is a decision of ARkid's, and a
release.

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
character is newer than the PHP's Unicode, and `mb_strtolower()` may lower-case
one that the table leaves alone only when the table's Unicode has not assigned it.
Both happen: `mbstring` is Unicode 15.0 or older on PHP 8.3, 16.0 on 8.4, 17.0
on 8.5 and 18.0 on 8.6, and the table is 17.0 (Node 22). The second kind is
decided by `tests/fixtures/unicode/unassigned.json`, the code points that the
table's Unicode has not assigned, so a PHP with a newer Unicode needs no change in
the test. Make it with the table and the same Node:
`node bin/generate-lowercase-table.js --unassigned > tests/fixtures/unicode/unassigned.json`
(`TextTest` fails if it is of another Unicode than the table). It also fails on a
table older than Unicode 17.0, so that only the newest PHP of the matrix can know
more than the table: look at `node -p process.versions.unicode` before you
generate.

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
declared minimums, WordPress 7.0, WooCommerce 10.9 and PHP 8.3, as one leg; see
[Which PHP CI runs on](#which-php-ci-runs-on)). The leg with the newest
WordPress and the newest WooCommerce runs the suite a second time as a multisite.
Bump the 7.x legs whenever `Tested up to` in `readme.txt` moves, the 11.x legs
whenever `WC tested up to` does, and the condition of the multisite step with
them: `tests/phpunit/CiWorkflowTest.php` fails when that step runs on any other
pair, or on none.

The tests of how the admin scripts are enqueued, how the block is registered and
which script handles the bundles need (`BuiltScriptsTest`) read what
`npm run build` makes. Where there is no build they skip, so the suite
runs on a checkout that has not built. CI builds in every leg and sets
`ARKID_REQUIRE_BUILD=1`, which makes a missing file fail the test instead; set it
to run the suite the way CI does. A test of yours that needs the build calls
`require_build()` of `tests/integration/TestCase.php`, not `markTestSkipped()`.

The plugin keeps its API key in the setting of its connector (see
[the API key](docs/architecture.md#the-api-key)), and a test sets it with
`$this->set_api_key( 'KEY' )` of `tests/integration/TestCase.php`, not with
`update_option()` of the plugin's settings, which the key left. The helper writes
the setting without the hooks that queue a re-sync, so a test of something else is
not disturbed by one. A test that is about those hooks calls `update_option(
ApiKey::SETTING, … )` itself. To test where a key comes from, build
`new ApiKey( 'A_CONSTANT_OF_THE_TEST' )`: a constant cannot be undefined, so the
class takes the name of the one it looks at. The Connectors screen itself is
checked in `tests/e2e/specs/connectors.spec.js`, with `setApiKey()` and
`getApiKey()` of `tests/e2e/helpers.js` to read and set the key from the outside.

### The ARkid API contract

Four layers:

| Test | Runs | Guards |
| --- | --- | --- |
| `EmbedSchemaTest` | always, offline | that *our parser* still reads a real payload |
| `LiveApiContractTest` | opt-in, any key | that *ARkid still sends* one (reads only) |
| `LiveApiWritesTest`, `LiveRestWritesTest` | opt-in, the public test key only | that what the plugin *writes* is what ARkid accepts, and what ARkid answers is what the plugin reads |
| `npm run test:e2e:live` | opt-in, the public test key only | the same through the admin screens in a browser, with no API stub |

`tests/fixtures/api/embed-*.json` are verbatim recorded responses, so the offline
half runs in CI and under QIT's network isolation with no key. `product-list.json`,
`environment-list.json` and `stats.json` are **not** recordings: a live account's
catalogue and traffic are not ours to commit, so they are modelled on the sample
data that ARkid answers the public test key with, in the shape of the real
answers. The opt-in live half checks the real answers still parse. The live half
carries `@group live-api`, which `phpunit-integration.xml.dist` excludes by
default, and skips itself unless `ARKID_API_KEY` is set:

```bash
npm run test:contract       # dotenvx supplies ARKID_API_KEY from .env
```

It fails loudly on drift in either direction — a field changing type, or the API
growing one the fixtures don't know ("The API grew field(s): …. Re-record the
fixtures.").

#### Writes against the live API

A write changes the account the key belongs to, so the write checks send one
only with ARkid's **public test key** (it is public and not a secret). ARkid
answers a request that carries it with sample data and stores nothing. The tests
do not contain the key, only its SHA-256: with any other key they skip, and
`tests/e2e/live/global-setup.js` refuses to start. Neither runs in CI.

```bash
ARKID_API_KEY=<the public test key> composer test:contract     # the reads and the write checks
ARKID_API_KEY=<the public test key> npm run test:e2e:live      # the same through the admin screens
```

The second needs what `npm run test:e2e` needs (the built assets, the e2e
WordPress site) and installs no API stub: the plugin's own requests go out. A
recorder (`tests/e2e/live/mu-plugins/arkid-live-recorder.php`) writes down each
request and the answer without changing either, and the specs assert on that
record. It also switches off Action Scheduler's background runner, which would
otherwise take a queued page address job a second after the save and race the
spec that looks at the queue; the specs run the queue themselves. The test site is
`localhost:8888`, whose address the plugin never sends as a page address, so under
wp-cli the recorder also puts the shop at `https://shop.example`, and
`LiveRestWritesTest` does the same: the address of a product that a job sends is
then a real one. They were last run on 2026-12-03, in a sandbox whose proxy signs
every request to ARkid with the public test key. That was before the plugin
refused addresses on `localhost` or with a port, and the two changes made for that
have not been run against ARkid.

What they check:

- `LiveApiWritesTest` (the plugin's `Client`): a look is written and the answer
  parses (colours in lower case, which colours the viewer shows, `can_edit`);
  a page address is trimmed, and one the viewer already has is kept; `{}` is a
  no-op; a viewer is created from a catalogue product (`201`, with the id). ARkid's
  404 and 422 come back as the plugin's exceptions, with the field ARkid names,
  and a 415 (a body that is not JSON) is a transport failure, not a refusal.
  Then 108 values are sent to ARkid and checked with the plugin's own
  `EmbedInput`: 92 field values (colours, environments, page addresses, names),
  10 lists of colours and 6 products of a create. The test fails when the two
  disagree, in either direction. ARkid takes `#rrggbb` only, a page address of at
  most 510 characters that starts with `http://` or `https://` and has no
  space, a name of at most 255 characters, an environment of the list it offers,
  and a list of colours of the product, at least one, without repeats. The plugin
  cannot know an environment or a colour that does not exist, so for those only
  ARkid refuses, and the routes close the gap before they ask (next item).
  None of the 108 is one that the plugin refuses and ARkid takes.
- `LiveRestWritesTest` (the routes the screens call, through `rest_do_request`):
  create a viewer, change its look, one colour dot, link and replace a viewer,
  the background job that sends the page address, and the daily refresh. Each
  test says what went out and what came back, that ARkid is not asked when a
  route refuses first, and that a refusal of ARkid reaches the dialog per field.
- `tests/e2e/live/live-writes.spec.js` (a browser): the colour dots, Edit look,
  the dialog that creates a viewer (from the viewers list and from the Products
  list), link and replace (Products list and meta box) with the page address sent
  when Action Scheduler runs the job, and three refusals as the browser meets
  them (a viewer that ARkid does not have, an environment ARkid does not offer, a
  colour of three digits).
- `LiveApiContractTest` also asks for the environments in the language of the
  eight locales the plugin is translated into, and fails when ARkid answers in
  English. It asks for the two Norwegians of WordPress (`nb_NO`, `nn_NO`) apart:
  the plugin sends `nb` and `nn` as they are and relies on ARkid to read both as
  its one Norwegian, `no`.
  The test asserts that `no` is not answered in English and that `nb` and `nn`
  answer exactly like `no`, so a Norwegian admin sees the environments in
  Norwegian.

What they cannot show, and so are not claimed:

- **That a write is stored.** For this key ARkid stores nothing, so the answer to
  a write is all there is to compare, and a later read shows the viewer as it was
  (`test_a_write_is_answered_but_never_readable_afterwards`). A viewer that is
  created has an id that ARkid does not know a moment later, so linking it ends
  in the "missing" state, which the e2e spec asserts so that nobody expects
  otherwise.
- **The answers 403 (a viewer the key may not change), 402 (the plan has no room)
  and 429 (too many requests).** Every viewer the key sees may be changed and the
  key may create, so ARkid does not say them. A colour or an environment that a skin
  fixes ("Set by the product's skin.") is not provoked either. The plugin's
  reading of these answers is tested with stubs only.
- **A key that ARkid rejects.** The proxy of the sandbox signs every request, so
  a bad key is answered as the public test key. Behind such a proxy
  `test_a_bad_key_is_still_rejected_as_auth_not_transport` fails (the list of
  viewers comes back with 200), and it fails nowhere else.
- **A `415`** (a body that is not JSON) cannot come from the plugin's code, which
  always sends JSON. The test changes the request on its way out. ARkid has no
  `DELETE` (405) and the plugin sends none.
- **How fast ARkid is.** Calls took between 1 and 21 seconds in the sandbox, and
  the client's limits are 5 seconds to read and 10 to write. The tests that use
  the `Client` have its limits, so one can fail with a timeout when ARkid is
  slow, and they say nothing about whether the limits are enough.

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
  API key (in the setting of the connector, which teardown puts back as it was) and an mu-plugin that stubs the ARkid API; teardown removes all three
  and restores the settings. If a run is killed mid-way, check
  `wp-content/mu-plugins/` for a leftover stub before trusting "live" API calls.
- **The block editor canvas is its own iframe.** Reach inserted blocks through
  `page.frameLocator('[name="editor-canvas"]')`.
- **A new *page* opens behind a "Choose a pattern" modal** that covers the
  inserter. A new *post* does not.
- To exercise the block-based product gallery, install the template in
  [`tests/e2e/fixtures/`](tests/e2e/fixtures/README.md).
- **These specs stub ARkid, so they cannot say that ARkid takes what the plugin
  sends.** `tests/e2e/live/` does (see "Writes against the live API"); it has a
  config of its own, `playwright.live.config.js`, and the main config never runs it.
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
- **WordPress rewrites the address of an admin screen as it loads.** A script
  in the page head (`wp_admin_canonical_url()`) replaces the address with its own
  spelling: a space in the query becomes `+`, and an argument such as `message`
  is dropped. A test that waits for the address after a click races that script,
  so it checks what the plugin wrote (an `href`) and what the screen shows
  instead, and waits for the notice of a save, not for `message=1`
  (`saveProduct()` in `tests/e2e/helpers.js`).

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
  `jest.mock( ..., { virtual: true } )`), on the real `@wordpress/element` and the React 18 that WordPress ships. They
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

- **The plugin does not read `ARKID_API_KEY` from the environment.** It is a
  variable of these tools: the live tests put it into the plugin's own setting
  (`set_api_key()`, `setApiKey()`), and the catalogue recorder sends it itself. The plugin's connector names no `env_var_name` for that
  reason, and `ConnectorTest` fails if one is added, since WordPress would then
  take the variable before the constant and a site could pick up a key it never
  set. The *constant* `ARKID_API_KEY` in `wp-config.php` is the plugin's.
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

The **Store gates** workflow runs WordPress.org's
[Plugin Check](https://wordpress.org/plugins/plugin-check/) across every
category against the staged release payload, on every pull request and weekly.
A second job, **Release zip**, builds the zip with `npm run plugin-zip` on the same
events and uploads nothing: it is the check on a pull request that the release
script still works (it fails when a script has lost its translations, for one),
since QIT, which builds the zip as well, does not run on one. The third job, QIT
(the WooCommerce Marketplace's managed tests, which need partner credentials), is
slow and rate-limited, and runs weekly and on demand only. See
[What runs when](#what-runs-when) for what it does while its secrets are not set.

To run Plugin Check locally, check the **artifact**, not the repo — the repo
contains dev files the zip never ships — and pass `--slug`, because Plugin Check
derives the expected text domain from the directory name:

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
committed — run the **Store assets** workflow (Actions → Store assets → Run
workflow, on a branch or on `main`), or `npm run assets` against a throwaway
site. It also runs on a push to `main` that changes the pipeline, and not on a
pull request. See [tests/store-assets/README.md](tests/store-assets/README.md).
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
- **The extraction plugin underneath WooCommerce's is pinned.** The build turns
  the `@wordpress/*` imports into the `wp-*` script handles each `*.asset.php`
  declares, and a handle that the merchant's WordPress does not register is a
  green build and a blank block editor. `webpack.config.js` swaps
  `@wordpress/scripts`' extraction plugin for
  `@woocommerce/dependency-extraction-webpack-plugin`, which extends
  `@wordpress/dependency-extraction-webpack-plugin` — but depends on it through
  the `next` dist-tag, a nightly prerelease. `overrides` in `package.json` pins
  it to the release of the `wp-7.0` dist-tag instead; move it together with
  `Requires at least`. `@wordpress/scripts` itself is not pinned:
  `BuiltScriptsTest` fails on each WordPress of the integration matrix when a
  built `*.asset.php` names a handle that WordPress does not register. A failure
  means that the extraction plugin moved past the `wp-7.0` release, or that the
  source imports a `@wordpress/*` package which that WordPress does not ship.
- **The JavaScript tests stay on Jest, on the React that WordPress ships.**
  Since `@wordpress/scripts` 36, `wp-scripts test-unit-js` runs Vitest and the
  package no longer ships Jest, so `npm run test:js` calls
  `wp-scripts test-unit-jest`, and the project installs `jest`,
  `jest-environment-jsdom`, `babel-jest`, `@babel/core`,
  `@wordpress/babel-preset-default` and `@wordpress/jest-preset-default` itself.
  Upstream retired that preset from active development and keeps the Jest command
  in maintenance only, and npm marks the preset and its `@wordpress/jest-console`
  as deprecated. `react` and `react-dom` are on 18.3.1, which WordPress 7.0 and
  7.1 ship; without them `@wordpress/scripts` 37 resolves React 19 for the
  tests. The Babel preset stays on its 8.x line, the one built for React 18,
  while the build uses the preset that `@wordpress/scripts` installs. That
  preset, and `@wordpress/scripts` itself, run on Babel 7 only, so `@babel/core`
  stays on 7.x: on Babel 8 every test suite fails to load with `Requires Babel
  "^7.0.0-0"`. Move it once the `@wordpress/*` toolchain supports Babel 8.
  Dependabot ignores the major updates of all four. `npm run packages-update`
  raises every `@wordpress/*` dependency, the preset included, so don't run it.
  Moving the suite to Vitest is a change of its own.
- **`eslint` is a direct dependency** because `@woocommerce/eslint-plugin` has it
  as a peer. Keep it on the major that `@wordpress/scripts` ships, so
  `wp-scripts lint-js` and the editor run the same copy.
- **`composer.json` pins `config.platform.php` to 8.3**, the declared minimum.
  Without it the lock resolves packages that need a newer PHP, and the jobs that
  install on 8.3 (static analysis and the release) can't. PHPStan reads the same
  pin as the PHP version it analyses for, so `phpstan.neon.dist` sets none.
- **The connector has no `env_var_name`.** WordPress would read the environment
  variable before the constant, and `ARKID_API_KEY` is set in the environment of
  this repository's tests and dev containers. See [Secrets](#secrets-dotenvx).
- **`load_plugin_textdomain()` is kept** even though Plugin Check warns about
  it. WordPress.org loads translations itself; the WooCommerce Marketplace
  build needs the call.
- **Playwright's system libraries live in `.devcontainer/Dockerfile`.** Bump
  that list together with `@playwright/test`.

## Translations

Eight languages ship in `languages/`: German (`de_DE`), Spanish (`es_ES`),
Italian (`it_IT`), Japanese (`ja`), Korean (`ko_KR`), Dutch (`nl_NL`) and Chinese
twice, simplified for the mainland (`zh_CN`) and traditional for Hong Kong
(`zh_HK`). `languages/*.pot` and `*.po` are the committed sources. The `.mo` and
`.json` files are compiled at release time and are gitignored.

### When you add or change a string

1. `npm run build`, then `npm run makepot`. The template is made from the PHP
   files and from the *built* scripts, so a string of the JS only gets into it
   after a build.
2. `npm run i18n:sync`. It brings every `.po` file to the template: a new string
   comes in with an empty translation, a string the code dropped goes out, and
   the comments and references follow the template. A `fuzzy` mark stays, so
   that the sync never approves a translation.
3. Translate what is empty, in all eight files. Any `.po` editor does it, and so
   does the script: `node bin/i18n.js todo de_DE` prints what `de_DE` lacks as
   JSON (the key is the string, with its context and a `\u0004` before it when it
   has one; the value has the note for the translator and, for a plural, the
   plural form). Fill in the answers, a string or a list of forms per key, and
   write them back with `node bin/i18n.js fill de_DE answers.json`. It keeps a
   translation that is there unless you add `--overwrite`.
4. `npm run i18n:check`. It reports every file and string it objects to.

Keep the words of the strings already in the file: a term (viewer, for one) is
translated the same way each time, and ARkid stays ARkid. Keep the placeholders
(`%s`, `%1$d`) and the tags of a string; the `translators:` comment above it
says what a placeholder is.

When you write a string, put the `translators:` comment on the line directly above
the line that holds the `__()` call. i18n-command 2.6 also finds a comment above
the `?` or the `:` of a ternary, and 3.1 does not, so the next `makepot` with a
newer wp-cli would drop the note from the template. Write the two branches as an
`if` with a `return` each (see `ColorDots::label()`). `TranslationTemplateTest`
fails on a comment above a `?` or a `:`.

### What CI checks

The **Translations** job builds the plugin, makes a template from the build and
one from `src/`, and fails on any of these:

- the committed `.pot` is not what a fresh build gives (run step 1 and commit it),
  or a string of `src/` is not in the build, so not in the `.pot`: that means the
  code has a string that no language can translate;
- the template of the wp-cli that CI installs lacks a `translators:` comment that
  the committed `.pot` has: the comment is where an older wp-cli finds it and the
  newer one does not (see above);
- a language lacks a string, still has one the code dropped, leaves one empty or
  `fuzzy`, has the wrong number of plural forms for its language, or has other
  placeholders or tags than the English;
- a language's entry does not cite a built script that the template cites for it
  (`build/admin-look.js`, say). `wp i18n make-json` sorts the strings into the
  JSON files by those references, so the script would not have the translation.
  This happens when a string that is in the PHP already gets used in a script, and
  the `.po` file is not synced (step 2);
- `msgfmt --check` of GNU gettext does not accept a file;
- `bin/compile-translations.sh` does not compile, or a script the `.pot` cites
  gets no `.json` for a language.

The Jest suite holds the committed files to the same rules (`bin/test/i18n.js`),
so `npm run test:js` and the gates of the release fail on them too. The tests
name the eight languages: adding a ninth means adding its `.po` file (copy the
`.pot`, add the `Language` and `Plural-Forms` headers to it, and run steps 2 to 4)
and its code to the list there.

Only the strings are compared with a fresh template, not the line numbers or the
header, so the newer wp-cli that CI installs does not fail the job for writing
them differently. A parser of wp-cli can also pass over a call without a word
(i18n-command 2.6 did so for a `_n()` with `count( $x ?? array() )` among its
arguments, and the string was in no template for that reason). Neither template
can show that, so `TranslationTemplateTest` reads the PHP with PHP's own
tokenizer and fails when the committed `.pot` lacks a string the code translates.
If it names a string that `makepot` does not list, write the call with plain
arguments (a variable for the count, not an expression).

`npm run check` fails on a string that was added and not put through the steps
above, without a build or wp-cli: `TranslationTemplateTest` does it for the PHP,
and `bin/test/i18n-source.js` for the scripts (it reads `src/`, and the `block.json`
of each block) and fails `npm run test:js` until the committed `.pot` has the
string. It finds a call by its text, `__( 'text'`, so write the string as a literal
in the call (`makepot` needs that too).

### The compiled files

`bin/compile-translations.sh [dir]` writes the `.mo` and `.json` files that
`bin/build-plugin-zip.sh` ships (into `languages/`) and that CI compiles into a
scratch directory. Strings only the JS uses ship in the `.json` files and are
left out of the `.mo`, since PHP never looks them up. The script compiles from a
scratch copy of the `.po` files so that it gives the same result on every wp-cli
version (`wp i18n` changed how it splits them in i18n-command 2.7); don't add
version-specific flags such as `--no-purge`.

**React bundles and their translations.** A script that WordPress loads gets its
strings from `<domain>-<locale>-<md5 of its path in the plugin>.json`, and
`wp i18n make-json` names the file after the path a string is cited at in the
`.po` file. The Edit look dialog is `build/admin-look.js` (the webpack entry
`admin-look`), registered with `wp_set_script_translations()` against
`languages/`; renaming or moving the entry makes every translation silently
disappear, which is why `AssetsTest` checks the path, and why the compile script
checks that every script the `.pot` cites has a `.json` in every language.

### Who wrote the translations

The 315 strings added in December 2026 were translated by a
model, and no native speaker has read them. The `.po` files say so in a comment
under the licence lines: remove that line from a language when someone who
speaks it has read the file and fixed what needs it. Corrections are welcome as
a pull request on the `.po` file.

The name of the Connectors screen in each file is the name WordPress's own
language pack gives its menu entry (de_DE Konnektoren, es_ES Conectores, it_IT
Connettori, ja コネクタ, ko_KR 커넥터, nl_NL Connectoren, zh_CN 连接), so that the
text of the plugin names what the merchant sees in the menu. WordPress has no
`zh_HK` pack for 7.0, so `zh_HK` follows `zh_TW` (連接器). Check them against
the packs when WordPress changes a name.

The two Chinese files are written separately, not converted from one another.
`zh_CN` is simplified with the words of mainland China, `zh_HK` is traditional
with the words of Hong Kong, and they differ in more than the script:

| | `zh_CN` | `zh_HK` |
| --- | --- | --- |
| Script | Simplified | Traditional |
| viewer | 查看器 | 檢視器 |
| key (API key) | 密钥 | 金鑰 |
| plugin | 插件 | 外掛 |
| theme | 主题 | 佈景主題 |
| site | 站点 | 網站 |
| Connectors (the screen) | 连接 | 連接器 |

A fix to one of them is not a fix to the other, and a conversion of one into
the other is not a translation.

### Text that stays English

The suggested privacy text (`Admin\PrivacyPolicy`) is a statement of law, and is
in English only until ARkid's data protection contact has approved a
translation. Its sentences are not wrapped in `__()`, so they are not in the
`.pot` and no `.po` file has them: WordPress shows the English. When they are
wrapped, a string cited only from a file in `ENGLISH_ONLY_FILES` (`bin/i18n.js`)
may keep an empty translation, and the check lets it through. Do not put a
translation of it in a `.po` file before it has been approved.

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
   queue the sweep with `Cron\RefreshEmbeds::schedule_full_resync()`, which queues
   one only when none is waiting. The `1.0.0` step does that, to give the products
   linked before the plugin stored a link status one. A site that stored `1.0.0`
   from an earlier build does not run that step again; `docs/architecture.md`
   ("Upgrades") says what it gets instead and how to run the step on it.
3. Tag `vX.Y.Z` on `main` and push the tag. The **Release** workflow reruns
   the gates, checks the tag matches the plugin version, builds the zip with
   `bin/build-plugin-zip.sh` and publishes it with a checksum to GitHub
   Releases.

The zip contains only what runs on a merchant's site — the main plugin file,
`uninstall.php`, `includes/`, `build/`, production `vendor/`, `composer.json`,
`languages/`, `assets/`, `readme.txt` and `license.txt`. Build it locally with
`npm run plugin-zip` (needs Node, PHP, Composer and wp-cli, so run it inside the
container), and never by zipping a checkout: its `vendor/` holds the dev tools.
WordPress.org turned down a zip that held them (`vendor/phpunit`,
`vendor/squizlabs/php_codesniffer`, `vendor/wp-coding-standards` and the rest).
The script installs `vendor/` into the staged payload with `--no-dev` from
`composer.lock`, without touching the checkout's, and then runs
`bin/check-release-payload.php` on the payload: a dev package, a folder of tests
or of sources, or any file outside the list above fails the build before
anything is zipped. `ReleasePayloadTest` holds the check to that.
