# ARkid Catalogue Link

A WooCommerce extension that connects your store to the
[ARkid catalogue](https://catalogue.arkid.app) and embeds its 3D / AR viewers
on the product display page.

> Licensed under [GPL-3.0-or-later](./license.txt).

## Features

- **Enter your API key** under Settings → Connectors → ARkid, or set the constant
  `ARKID_API_KEY` in `wp-config.php` to keep it out of the database.
- **Settings** at WooCommerce → Settings → Integration → ARkid Catalogue Link set
  the default position, the button text and style (a thin outline, or your
  theme's button style) and the WP Consent API gate. The gate is on until the
  merchant turns it off: the viewer loads only once a visitor grants `marketing`
  consent, and without the WP Consent API plugin it loads for nobody (the
  setting and the setup checklist say so). The viewer reports its usage to
  ARkid, and WordPress.org requires that to wait for consent unless the site
  owner chooses otherwise.
- **Pick a viewer for each product** on the product edit screen, from your live
  ARkid catalogue and never from a cached copy. The viewers whose names match the
  product are listed first, under "Suggested".
- **Six viewer positions**: first image, last image (opens in a modal), above or
  below the product, a "See in 3D & AR" button, or none when you place the viewer
  yourself. Set a site default and override it per product.
- **Both product galleries**: WooCommerce's classic and block-based product
  galleries, on classic and block themes alike.
- **Place a viewer anywhere** with the product viewer block or the
  `[arkid_viewer]` shortcode, in a template, a product loop, a description or a
  page, as the viewer or as a button. A second block embeds any viewer of your
  account on any page or post.
- **Overview** at WooCommerce → ARkid Overview shows how your viewers were used in
  the last 7, 30 or 90 days, your busiest viewers, how many of your products show
  a viewer and what needs attention.
- **Viewer list** at WooCommerce → ARkid Viewers shows which products show each
  viewer, its colours and its interactions of the last 30 days. Filter, search and
  sort it, and preview a viewer without leaving wp-admin.
- **ARkid on the Products list**: a column shows each product's viewer and the
  state of its link, with filters for products with a viewer, without one or that
  need attention. Row actions link, change or unlink a viewer, with an Undo notice.
- **Create and edit viewers in wp-admin**: "Add viewer" creates one from the ARkid
  catalogue, and the colour dots and "Edit look" change its colours and
  environment. A confirmation says that a new viewer can count against your ARkid
  plan.
- **Product pages never call ARkid**, so the storefront keeps working if ARkid is
  unreachable, and a daily background job keeps each product's viewer link
  current. The API key stays on the server.
- **Suggested privacy policy text** under Settings → Privacy → Policy Guide says
  what the viewer sends to ARkid when a visitor sees it. The "External services"
  section of `readme.txt` lists every request the plugin makes, and tests compare
  it with the code.
- **Product page address** (opt-in, off by default): the plugin sends ARkid the
  address of a published product page that shows a viewer, once, from a
  production site only. It is the one place the plugin sends the address of the
  site.

## Requirements

| | Minimum |
| --- | --- |
| WordPress | 7.0 |
| WooCommerce | 10.9 |
| PHP | 8.3 |

Tested up to WordPress 7.2 and WooCommerce 11.3. HPOS and the Cart/Checkout
blocks are declared compatible (the plugin touches neither orders nor
checkout).

WooCommerce 10.9 is the first release in which the plugin's slide is reachable in
the block-based product gallery
([details](./docs/architecture.md#the-block-gallery-needs-woocommerce-109)).

## Installation

Download `arkid-catalogue-link.zip` from the
[Releases page](https://github.com/ARkid-Studio/arkid-woocommerce-plugin/releases)
and upload it via Plugins → Add New → Upload Plugin, then enter your API key under Settings → Connectors → ARkid,
or define `ARKID_API_KEY` in `wp-config.php`. [`readme.txt`](./readme.txt) is the
merchant-facing documentation, including an FAQ and what data is sent to ARkid.

Don't install from a clone of this repository: the compiled assets and the
Composer autoloader are build output, not committed.

## Development

```sh
npm install      # also runs composer install
npm run dev:up   # WordPress + WooCommerce + MariaDB in containers (docker or podman)
npm run start    # watch JS / SCSS
```

The dev site is then at <http://localhost:8888> (`admin` / `password`). Opening
the repo in a dev container does all of this for you.

- [CONTRIBUTING.md](./CONTRIBUTING.md) — commands, the test suites, checks,
  secrets, deliberate dependency pins, and releasing.
- [docs/architecture.md](./docs/architecture.md) — how it works, and the
  places where the obvious implementation is wrong.
- [.devcontainer/README.md](./.devcontainer/README.md) — the dev stack.

## Project layout

```text
arkid-catalogue-link.php   entry point: header, constants, bootstrap, compat declarations
uninstall.php              removes settings, scheduled jobs and Screen Options choices (keeps per-product choices)
includes/                  PHP, PSR-4 → Arkid\CatalogueLink\
  Plugin.php               bootstrap
  PostMeta.php             per-product meta: registration, sanitisers, snapshot writes, link status
  Api/                     HTTP client (read and write), DTOs, input rules, exceptions
  Links/                   the one writer of a product's link (LinkService), the state of a link (none, linked, not synced, missing), live lookup, which products show which viewer, the counts and the bounded scan behind the Products list
  Matching/                the port of the Shopify matcher: names, accents, candidates, classification, viewer ids
  Settings/                WooCommerce integration tab + typed options
  Admin/                   suggested privacy text, meta box, viewer list and its page, the Overview (and Overview/: statistics cards, trend chart, coverage), Products list column, views, filters and row actions, colour dots and the Edit look and Create new viewer buttons, preview and link dialogs, the API-key notice, the setup steps, assets
  Frontend/                renderer, iframe builder, modal, consent, gallery injectors, the product viewer (block and shortcode renderer) with the record of what was placed by hand
  Blocks/                  server-rendered blocks: embed (any viewer) and product-viewer (the product's)
  Cron/                    Action Scheduler: the daily refresh, and the page address of a product sent to ARkid (opt-in)
  Migrations/              schema-version upgrades: the steps a release needs, run once on a site with an older version
  Rest/                    /arkid-catalogue-link/v1: viewers, brands, link and unlink a product, change a viewer's look, the environments, the catalogue and creating a viewer
  Support/                 the write capability, multibyte-safe text helpers (viewer search, name ordering), API timestamps, https check
src/admin/                 the viewer picker, the Products list's link dialog and notices, colour dots (clickable, autosaved), the preview dialog and the Overview's trend toggle
src/admin/look/            the Edit look dialog: React, @wordpress/components, a script of its own (build/admin-look.js)
src/admin/create/          the dialog that creates a viewer, in the same script: the choice of model, the confirmation, the memory of a viewer that was made and not linked
src/blocks/                the two blocks' editor scripts and styles; product-viewer has a static placeholder and shares the button's styles (src/storefront/_button.scss)
src/shared/                the viewer address check and the picture address check, used by the storefront and wp-admin
src/                       JS / SCSS sources (built with @wordpress/scripts into build/)
languages/                 .pot and the .po files of the eight languages (the .mo and .json are made at release)
tests/
  phpunit/                 unit tests (Brain Monkey)
  integration/             real WordPress + WooCommerce
  e2e/                     Playwright, against an API stub; e2e/live/ writes to the live ARkid API with its public test key (not run in CI)
  fixtures/api/            ARkid API responses: recorded (viewers) and modelled (products, environments, stats)
  fixtures/matching/       what the Shopify matcher gave: the vectors the port must reproduce
  fixtures/urls/           the picture addresses that must and must not pass, read by PHP and by Jest
  store-assets/            the WordPress.org screenshots, icon and banner, with an API stub of their own
bin/                       release zip and the check of its payload, test provisioning, dev-stack wrapper, the generator of the accent table, the translations tool (i18n.js) and compile step
docs/                      architecture notes
readme.txt                 the WordPress.org plugin readme
```

## Publishing to WordPress.org

### Before submitting

- [x] **Source code is linked from `readme.txt`.** The zip ships the minified
      `build/` but not `src/`, and WordPress.org requires human-readable source
      for compiled code, or a link to it (plugin guideline 4). The "Source code"
      section in `readme.txt` points at this repository and the build command.
- [x] **`Contributors: arkid` is a real WordPress.org account** we control.
- [x] **The legal links in `readme.txt` resolve.** "External services" links the
      terms and privacy pages on arkid.app; the old `catalogue.arkid.app/terms`
      and `/privacy` were 404s.
- [x] **Screenshots, banner and icon are generated**, not drawn: run the **Store
      assets** workflow and download the artifact. See
      [tests/store-assets/README.md](./tests/store-assets/README.md). The
      `== Screenshots ==` captions in `readme.txt` match the images; a test checks it.
- [ ] **Store gates is green** on the commit you submit (Plugin Check, every
      category, against the release payload, and the release zip builds).

### Submitting

1. Build the zip: `npm run plugin-zip`, or take `arkid-catalogue-link.zip` from
   the GitHub Release for the tag. Never zip a checkout: its `vendor/` holds the
   dev tools, which WordPress.org's review refuses. The script builds a
   production `vendor/` and fails if the payload holds anything else.
2. While logged in as `arkid`, upload it at
   <https://wordpress.org/plugins/developers/add/>. The plugin team replies by
   email to that account.

### After approval

The images are not in the zip. WordPress.org serves them from an `assets/`
folder at the top level of the plugin's SVN repository, next to `trunk/` and
`tags/` — see [tests/store-assets/README.md](./tests/store-assets/README.md).

## License

GPL-3.0-or-later. See [`license.txt`](./license.txt).
