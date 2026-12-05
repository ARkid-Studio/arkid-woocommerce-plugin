# WordPress.org listing assets

Generates the images WordPress.org shows on the plugin page: nine screenshots,
an icon and a banner. They are built, not drawn, so they track the real UI and a
re-run after a redesign is one click.

| File | Made by | Shows |
| --- | --- | --- |
| `screenshot-1.png` | `screenshots.spec.js` | Picking a viewer in the product edit screen |
| `screenshot-2.png` | `screenshots.spec.js` | The viewer below the product, storefront |
| `screenshot-3.png` | `screenshots.spec.js` | The viewer open in a modal from the gallery |
| `screenshot-4.png` | `screenshots.spec.js` | Integration settings, to the Save button: key, position, button text, consent |
| `screenshot-5.png` | `screenshots.spec.js` | The ARkid Viewers list |
| `screenshot-6.png` | `screenshots.spec.js` | The ARkid Overview, whole page: figures, trend, coverage, busiest viewers |
| `screenshot-7.png` | `screenshots.spec.js` | The ARkid column and views of the Products list |
| `screenshot-8.png` | `screenshots.spec.js` | The "Edit look" dialog, with the real viewer beside the form |
| `screenshot-9.png` | `screenshots.spec.js` | The "Create a viewer" dialog |
| `icon-128x128.png`, `icon-256x256.png` | `render-brand-assets.js` | The ARkid "a" on navy |
| `banner-772x250.png`, `banner-1544x500.png` | `render-brand-assets.js` | Wordmark, tagline, three products |

The numbers match the list under `== Screenshots ==` in [`readme.txt`](../../readme.txt),
which is how WordPress.org pairs a caption with an image. Reorder one and you
must reorder the other; `tests/phpunit/StoreAssetsTest.php` fails when the
captions, the shots of the spec and this table disagree. The shots run in the order
that suits the site (shot 1 attaches the viewer the others show), not in the order of
their numbers.

## Getting the files

**In CI** — the easy way. Run the **Store assets** workflow (Actions → Store
assets → Run workflow → pick a branch) and download the `wordpress-org-assets`
artifact. It also runs on a push to `main` that touches this folder, and not on a
pull request: it loads the real viewer and takes a long time.

> The button runs the workflow file of the branch you pick, so a change under
> `tests/store-assets/` or to the workflow can be tried on its branch before it is
> merged.

**Locally** — needs a throwaway WordPress + WooCommerce site, because the run
renames the shop, adds a demo product and installs an API stub (global-teardown
puts it all back). That is the same site CI builds:

```sh
composer install --no-dev --optimize-autoloader
npm ci && npm run build
WP_PATH=/tmp/wp-assets bash bin/install-e2e-site.sh        # needs MariaDB, see ci.yml
WP_PATH=/tmp/wp-assets wp server --host=127.0.0.1 --port=8888 &
npm run assets                                             # → .wordpress-org/
```

Do not point it at a real store: besides the shop's name and the demo products,
the run changes the admin's display name, the order of the product edit screen's
boxes and the columns of the Products list (all put back by the teardown). `npm run assets:screenshots` and
`npm run assets:brand` run the two halves separately.

## How it works

- **Real viewer, stubbed API.** The ARkid API is answered by
  `mu-plugins/arkid-assets-api-stub.php` from a recorded catalogue, so no API
  key is needed to *run* it (see "Recording the catalogue" below). The run sets
  a demo key as the plugin's key, in the setting of its connector, and the
  teardown puts back what was there. The stub
  answers by method and path, as ARkid does: the viewers (`GET`, `PUT`, `POST`),
  the catalogue's products, the environments and the statistics of the last 7,
  30 or 90 days, which it makes up on the spot. A write is answered and not kept.
  `tests/integration/Api/StoreAssetsStubTest.php` reads every endpoint of it with
  the plugin's own client, so a screen that needs more of the API shows up as a
  failing test, not as an error message in a published picture. The 3D viewer
  and the cover images are *not* stubbed: they load from `catalogue.arkid.app`
  and `cloud.arkid.app`, which is the point of the picture. That is why this
  is its own Playwright config (`playwright.assets.config.js`) and not part of
  the e2e suite, which stays offline.
- **WebGL without a GPU.** CI runners have none; Chromium is started with
  SwiftShader flags (`config.CHROMIUM_ARGS`) and the viewer renders in software.
- **A blank viewer fails the run.** After the viewer's `load`, the shot waits for
  its model to draw, then refuses to continue if the iframe is almost uniform
  (`MIN_VIEWER_PNG_BYTES`). Better a red job than a white box on the plugin page.
- **The whole Overview.** Shot 6 is as tall as the page, so that the cards at
  the foot are not cut off. The admin bar's update count and avatar are hidden
  in every admin shot (`CLEAN_ADMIN_CSS`): the first dates the picture, and the
  second shows as a broken picture on a machine that cannot reach Gravatar.
- **The real flow.** Shot 1 attaches the viewer through the actual meta box and
  Update button, so the later shots show what that save produced. The other rows of
  the Products list in shot 7 are linked the way a link is stored (the viewer's id,
  address and picture), and one is left unlinked on purpose, named for a viewer the
  account has, so that the list offers it.
- **Made-up figures, real names.** The statistics are generated and the same every
  day; each viewer's share of them follows its recorded view count. The two brands
  under "Brands without a viewer" are made up and have no logo, so that no third
  party's appears. Nothing in a picture claims to be a real shop's traffic.

## Changing what they show

Everything is in [`config.js`](./config.js).

- `HERO_VIEWER` — which catalogue entry the demo product is built around (its
  title, cover and the viewer). Must match a `product_name` in the catalogue.
- `STORE_NAME`, `PRODUCT` — the demo shop's name and placeholder copy.
- `LIST_PRODUCTS` — the other rows of the Products list in shot 7: which are
  linked, and whose picture each has.
- Wording and layout of the banner: `bannerHtml()` in `render-brand-assets.js`.
- The logo: [`brand/`](./brand/README.md).

### Recording the catalogue

The viewers, names and covers in the screenshots come from
`tests/store-assets/catalogue.json`: a verbatim response from the ARkid test
account, written by

```sh
npm run assets:record      # dotenvx supplies ARKID_API_KEY; see CONTRIBUTING.md
```

Re-record when the account's catalogue changes, and read the file before you
commit it — the repository is public. Without `catalogue.json` the pipeline
falls back to the contract fixtures in `tests/fixtures/api/`, which the test
suite owns and which should not change for marketing reasons.

### Brands and logos

A viewer draws its brand's logo inside the 3D scene, and the catalogue holds
products from several brands. The rule for anything published on WordPress.org:
**the only logos that may appear are ARkid's and Maxi-Cosi's.**

`config.heroViewer()` enforces it: it refuses a `HERO_VIEWER` by any other brand
(`APPROVED_LOGO_BRANDS`). Other brands' products may still appear as rows in the
picker and the viewer list, and as banner artwork, because a cover image carries
no logo. Look at every image before it goes anywhere; the check covers the hero,
not what a cover happens to show.

## After WordPress.org approves the plugin

The review needs only the zip. These images are not part of it — WordPress.org
serves them from the `assets/` folder at the **top level of the plugin's SVN
repository** (next to `trunk/` and `tags/`, not inside them), under exactly
these file names. The folder name `.wordpress-org/` is the one the common deploy
actions (`10up/action-wordpress-plugin-asset-update`) read from, which is why the
output goes there.
