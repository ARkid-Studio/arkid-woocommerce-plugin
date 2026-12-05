# ARkid Catalogue Link

A WooCommerce extension that connects your store to the
[ARkid catalogue](https://catalogue.arkid.app) and embeds its 3D / AR viewers
on the product display page.

> Licensed under [GPL-3.0-or-later](./license.txt).

## Features

- **API key** under Settings → Connectors → ARkid (WordPress 7.0 and later), or
  as the constant `ARKID_API_KEY` in `wp-config.php`. WordPress stores a key saved
  on its screen in the database as plain text; the constant keeps it out of the
  database. The plugin does not read an environment variable.
- **Settings** at WooCommerce → Settings → Integration → ARkid Catalogue Link:
  where the key is kept and whether ARkid accepts it, default viewer position,
  button text, button style, and an optional WP Consent API gate.
- **Per-product viewer picker** on the product edit screen, fed live from the
  API — you always see the current catalogue, never a cached copy. Results show
  the thumbnail, number, brand, type and colours; the viewers whose names match
  the product, and the other viewers of the one it has, come first under a
  "Suggested" badge; a brand dropdown narrows the list. The editor block's picker has a search from six viewers on.
- **Six viewer positions** — first image, last image (opens a modal), above
  product, below product, a standalone "View in 3D" button, or none. A
  per-product override beats the site default. "None" shows nothing by itself,
  for a store that places viewers with the block or the shortcode below.
- **Button style** (`button_style`): the standalone button is an outline by
  default, which follows the text colour; "Theme button" adds
  `button alt wp-element-button`, so the theme styles it like its Add to cart
  button. The outline's radius and padding are the custom properties
  `--arkid-catalogue-link-button-radius` (default `4px`) and
  `--arkid-catalogue-link-button-padding` (default `0.625em 1em`), which a theme
  can set; they do not apply to the theme button.
- **The product viewer block and shortcode.** `arkid-catalogue-link/product-viewer`
  and `[arkid_viewer]` show the viewer of the product being displayed wherever a
  template, a template part, a product loop, a description or a widget puts them:
  the viewer (`inline`), a button that opens it in the modal (`button`) or a button
  that scrolls to the next viewer on the page (`scroll`, shown by the storefront
  script once there is one). The block's supports (colour, typography, spacing,
  border, alignment, anchor) style the button, which is the block's root element.
  The shortcode takes `product`, `mode` and `label`. Both render from the product's
  snapshot (no API call), ask `Consent::may_render()` like the positions, load the
  storefront script as they render (a template is on no page `has_block()` sees)
  and make a position stand down for the products they show a viewer for.
  [How](./docs/architecture.md#placing-a-viewer-by-hand-the-block-and-the-shortcode).
- **Both product galleries**: the classic FlexSlider gallery and, from
  WooCommerce 10.9, the block-based `woocommerce/product-gallery`, on classic and
  block themes alike. On WooCommerce 9.6 to 10.8 the block does not show the
  plugin's slide reliably; the positions "Above product", "Below product" and
  "Button only" work there
  ([details](./docs/architecture.md#the-block-gallery-needs-woocommerce-109)).
- **A general-purpose block** (`arkid-catalogue-link/embed`) for embedding any
  one viewer, picked from the account, on any page or post.
- **Overview** at WooCommerce → ARkid Overview: the statistics of the last 7, 30
  or 90 days with their change from the period before, a trend as inline SVG (no
  chart library) with a text alternative, the busiest viewers, brands without a
  viewer and the newest catalogue products, the coverage of the shop (live
  against possible matches), what needs attention, and the three setup steps.
  Each source fails on its own. It shows data and plugin text only, never HTML
  from ARkid.
- **One notice for the API key**: missing or rejected, in the same words and
  with the same ways out (Connectors, where to find the key, ARkid's support) on
  the settings, the Overview, the viewer list, the Products list and the
  product screen. The settings tab shows whether the key is connected.
- **Viewer list** at WooCommerce → ARkid Viewers, a `WP_List_Table`: the
  products that show each viewer, its colours, interactions of the last 30
  days and last update; views (All, Live on a product, Not linked, No
  interactions), search, type and brand filters, sorting, paging with a
  Screen Options page size, a preview dialog, and Edit / Analytics links into
  ARkid.
- **ARkid on the Products list**: a column with each product's viewer
  (thumbnail, name, colours, a preview, and the state of the link in words) or
  the viewer or catalogue product its name matches; views with counts (With
  viewer, Without viewer, Match available, Needs attention) and dropdown filters
  for the state and for one viewer. Names are compared on the server and never
  sent to ARkid.
- **Link, change and unlink from the Products list**: row actions open a dialog
  with the picker (started on the viewer the product's name matches) or take the
  viewer off at once, with an Undo notice. Everything goes through
  `Links\LinkService` and POSTs to the plugin's REST routes; who may do it is
  one filter, `arkid_catalogue_link_write_capability`.
- **Change a viewer's look without leaving wp-admin**: the colour dots of the
  viewers list, the Products list and the product edit screen are buttons for
  whoever may change viewers; a click shows or hides the colour and is saved
  after a pause (800 ms, one request at a time, taken back with a notice if ARkid
  refuses it, sent as the page is left). "Edit look" opens a dialog, built with
  WordPress's own components, for the colours to show, the two background
  colours and the environment (grouped, in the user's language), with the viewer
  beside it; only what changed is sent, a viewer the API key may not change is
  shown read-only, and a viewer is shared by every product that shows it. Same
  write capability filter.
- **Create a viewer from the ARkid catalogue** without leaving wp-admin: "Add
  viewer" on the viewer list and the Overview, "Create new viewer" on the product
  edit screen (the picker chooses it, and it is linked when the product is saved)
  and in the Products list's link dialog (linked to the product at once). The
  dialog is the "Edit look" form behind a choice of type (product, experience,
  assembly), brand and model, the model the product's name matches first, and a
  confirmation that says a viewer can count against the ARkid plan. The viewer is
  made under the note "Created via WooCommerce extension". Creating and linking are
  two requests: a viewer that was made and could not be linked is remembered for
  the product and linked on the next try, never made again. What ARkid says (a
  plan with no room, a refused colour) is shown as plain text. Same write
  capability filter.
- **Product page address** (opt-in, off by default): sends ARkid the address of
  a published product page that shows a viewer that has no page address yet,
  once, in the background, from a production site only (see
  `WP_ENVIRONMENT_TYPE`), and never an address on `localhost` or with a port. It
  is the one place the plugin sends the address of the site.
- **No API calls on product pages.** Each product stores its own viewer link,
  so the storefront keeps working if ARkid is unreachable; a daily Action
  Scheduler job keeps those links current.
- **The API key stays on the server.** The picker and the editor block go
  through the plugin's own REST endpoints, restricted to store managers (and,
  for writes, to `arkid_catalogue_link_write_capability`).
- **WP Consent API integration** (optional): the viewer loads only once the
  visitor grants `marketing` consent.
- **Suggested privacy policy text** under Settings → Privacy → Policy Guide
  (`wp_add_privacy_policy_content()`): what the viewer sends to ARkid when a
  visitor sees it, who is responsible, AR, consent, and the plugin's own
  connection to ARkid, with the paragraphs for the person who writes the policy
  marked as such. In English only, until ARkid's data protection contact has
  approved a translation.
- **What the plugin sends to ARkid is written down and tested.** The "External
  services" section of `readme.txt` lists every endpoint, parameter, field and
  moment; `ExternalServicesTest` and `ExternalServicesRequestsTest` fail when the
  code sends something it does not say. See "The disclosure gate" in
  [CONTRIBUTING.md](./CONTRIBUTING.md).
- **Upgrades from older versions.** `Migrations\Migrator` runs a data step once on
  a site that has an older version stored, or none: the 1.0.0 step drops the old
  transient cache and queues one sweep, so that the products that were linked
  before link status existed are checked against ARkid at once.

## Requirements

| | Minimum |
| --- | --- |
| WordPress | 7.0 |
| WooCommerce | 9.6 |
| PHP | 8.3 |

Tested up to WordPress 7.1 and WooCommerce 11.0. HPOS and the Cart/Checkout
blocks are declared compatible (the plugin touches neither orders nor
checkout).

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
bin/                       release zip, test provisioning, dev-stack wrapper, the generator of the accent table, the translations tool (i18n.js) and compile step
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
   the GitHub Release for the tag.
2. While logged in as `arkid`, upload it at
   <https://wordpress.org/plugins/developers/add/>. The plugin team replies by
   email to that account.

### After approval

The images are not in the zip. WordPress.org serves them from an `assets/`
folder at the top level of the plugin's SVN repository, next to `trunk/` and
`tags/` — see [tests/store-assets/README.md](./tests/store-assets/README.md).

## License

GPL-3.0-or-later. See [`license.txt`](./license.txt).
