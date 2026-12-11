# Architecture notes

How the plugin is put together, and the handful of places where the obvious
implementation is wrong. Read the relevant section before "fixing" anything that
looks odd — most of the oddities are load-bearing.

## Data flow

```text
wp-admin                                     storefront
────────                                     ──────────
product edit screen ──REST──▶ /arkid-catalogue-link/v1/embeds ──▶ ARkid API
Products list actions ─REST──▶ …/products/{id}/link | unlink   (no API call to
        │                     unlink; one GET of the viewer to link)
        │                     (manage_woocommerce, writes also the filterable
        │                      write capability; the API key never leaves the server)
colour dots, Edit look ─REST─▶ …/embeds/{id} (POST|PUT|PATCH) ──▶ GET, then PUT, of
        │                     the viewer; …/environments           the viewer at ARkid
Create new viewer ─REST──────▶ …/catalogue, …/catalogue/{id}  ──▶ GET product, product/{id}
        │                     …/embeds (POST)                     POST embed (the link is a
        │                                                         second request: …/link)
        ▼ save_post_product
post meta snapshot  ─────────────────────────▶ Renderer / gallery injectors
  _arkid_embed_id                                (zero API calls per page view)
  _arkid_embed_url
  _arkid_embed_image
  _arkid_embed_position
  _arkid_embed_status  (absent, or `missing`)
        ▲
        └── Action Scheduler: a daily sweep fans out one async task per linked
            product (`arkid_catalogue_link_refresh_interval` filters the period).
            Saving a new API key in Connectors queues a full re-sync, because a new key can
            belong to a different ARkid account, and so does an upgrade that
            needs every snapshot looked at (see [Upgrades](#upgrades)). With "Product page address" on,
            a link (or the sweep) also queues the page of a product to be sent
            to a viewer that has none (see [below](#sending-the-page-of-a-product)).
```

- **Product pages never call the API.** Each product stores a snapshot of its
  viewer's URL and thumbnail, so the storefront keeps working when ARkid is
  unreachable. Admin screens (the picker, the viewer list, the Overview, the
  Products list, the settings tab) always read live — there is no cache to go
  stale. (See [The viewers screen](#the-viewers-screen),
  [The Overview](#the-overview) and [The Products list](#the-products-list).)
- **The blocks do the same.** `arkid-catalogue-link/embed` persists `embedUrl`
  in its attributes, and `arkid-catalogue-link/product-viewer` (and the shortcode)
  reads the product's snapshot, so front-end rendering never needs the API either. The
  editor matches a block to its viewer by `embedId` alone, never by comparing
  URLs: ARkid derives the URL from the ID and keeps URLs in its older ID format
  working, so a saved `embedUrl` that differs from the API's is not out of date.
- **If ARkid is unreachable while a merchant switches viewers**, the new ID is
  saved but the URL/image snapshot is dropped rather than left describing the
  previous viewer, and a retry is queued. A snapshot must never describe a
  different embed than the stored ID.

## Link states

A product that has a viewer selected is in one of four states
(`Links\LinkState`), told apart by what is stored, so a list of any size needs
no request:

| State | Stored | Meaning |
| --- | --- | --- |
| `None` | no id | no viewer selected |
| `Linked` | id and URL | the product page shows it |
| `NotSynced` | id, no URL, no status | selected but never fetched, or ARkid could not be reached when it was tried; the refresh retries |
| `Missing` | id, status `missing` | ARkid answered **404** for it: deleted, or it belongs to another account's key. It will not sync until the merchant acts |

`NotSynced` and `Missing` are what "needs attention" counts: the merchant chose
a viewer and the product page shows none. The Products list adds, when it has
read the account's viewers, a link to a viewer the account does not list
([The Products list](#the-products-list)).

- **`_arkid_embed_status` is written only by a live 404**, by the refresh job
  or by a save, through `Links\EmbedLookup`, which is the single place that
  reads an answer of ARkid as "gone" (404 only) or "could not ask" (a bad key, a
  limit, an outage, a body that cannot be read). It is never derived from a
  list of viewers: a list says nothing about a viewer created after it was
  read, and a viewer created a minute ago would be flagged as missing.
- **The live answer wins on the edit screen.** The meta box asks ARkid once per
  render. A viewer it has is shown as in order even if an earlier refresh left
  `missing` behind (the next refresh clears it); a 404 is shown as missing
  before the refresh has noticed; when ARkid cannot say, the stored state is
  shown, with a note that it could not be checked if the viewer is `Linked`.
- **A re-link never inherits a verdict about the old viewer.** Linking, unlinking
  and saving a different viewer while ARkid is down all clear the status.
  Saving the same viewer while ARkid is down keeps it. A save that gets a 404
  keeps the choice, drops the snapshot, sets `missing` and queues a retry,
  because a viewer created a moment ago may not be visible to the API yet.
- **An answer about a viewer that is no longer selected is dropped.** Asking
  ARkid takes up to a few seconds, and the merchant may save a different viewer
  in that time. The refresh job therefore re-reads the selection (bypassing its
  own meta cache, because the save happened in another process) before it writes
  anything, so neither a 404 nor a found viewer of the old choice lands under
  the new one.
- **A changed API key** queues a full resync (`Settings\Connector`, on the
  `add_option_` and `update_option_` hooks of the setting, since WordPress saves
  it itself and tells the plugin nothing). The viewers of the old account
  answer 404 for the new key (ARkid answers an id of another organisation with a
  404, not a 403), so they become `Missing`; a rejected key
  leaves everything as it is.
- **A site that had links before this status existed** has some that were already
  deleted upstream, and nothing says so: they read as `NotSynced` until a refresh
  finds the 404. The `1.0.0` step of the [migrator](#upgrades) queues one sweep
  when such a site first loads the new code, so they are found in the background
  at once and not at the next daily run.

## Linking a viewer

Three places link, change or unlink a product's viewer: the meta box on the
product edit screen (it posts with the product form), the row actions of the
Products list, and any script that calls the REST routes. They share one writer.

- **One writer.** `Links\LinkService::link()` and `unlink()` are the only code
  that writes `_arkid_embed_id`, the snapshot and the status. `link()` asks ARkid
  once for the viewer (`Links\EmbedLookup`) and then does what
  [the link states](#link-states) describe: store the viewer whole; on a 404 keep
  the choice, drop the snapshot, set `missing` and queue a retry; when ARkid cannot
  be asked keep the choice without a snapshot (a snapshot of another viewer must
  never sit under a new id) and queue a retry. `unlink()` removes the link and
  **keeps the position override**, which is the merchant's own setting. Both
  answer with a `LinkResult`: what the product has now and what it had before,
  which is all an undo needs. A position of `null` means "leave it", `''` "the site
  default".
- **Who may write.** `Support\Capabilities::write()` is `manage_woocommerce`
  unless the `arkid_catalogue_link_write_capability` filter says otherwise, and a
  filter that answers something that is no capability locks writing for everyone
  (`do_not_allow`) rather than opening it. Every write also needs `edit_post` on
  the product.

  | Action | Needs |
  | --- | --- |
  | See the ARkid parts of the Products list, preview a viewer | `manage_woocommerce` |
  | Read the viewers, brands and one viewer (the picker) | `manage_woocommerce`, or the write capability |
  | Link, change, unlink, set the position (meta box, Products list, REST) | the write capability and `edit_post` on that product |
  | Change a viewer's colours, background colours or environment (colour dots, Edit look, REST) | the write capability; no product, since a viewer is shared by every product that shows it |
  | Create a viewer from the ARkid catalogue (REST; it can count against the plan) | the write capability; no product, since a viewer is made before it is linked |

  Someone who may edit the product but not write sees the meta box read-only, and
  `MetaBox::save()` returns before it reads the form, so a forged form changes
  nothing. A loosened filter does not show the Products list's column to people
  without `manage_woocommerce`; it is meant for tightening.
- **REST routes** (`Rest\Controller`, namespace `arkid-catalogue-link/v1`; the
  browser sends the `wp_rest` nonce, and WordPress treats a request without it as
  anonymous, which these routes answer with 401). Arguments are validated
  (`validate_callback`), not only sanitised.

  | Route | Does |
  | --- | --- |
  | `GET embeds` `?search=` `&brand=` `&type=` `&for_product=<id>` | The viewers, filtered; with a product the viewers whose names match it come first and carry `suggested: true`, closest first, followed by the other viewers made from the catalogue product of the viewer the product has (that viewer among them), in the account's order. Matched among all the account's viewers, so a filter changes what is listed and not what is suggested. |
  | `GET brands` | The account's brands, once each, in reading order, for the brand filter. A route of its own, not `embeds/brands`, which is a viewer called "brands". |
  | `GET embeds/{id}` | One viewer. |
  | `POST`, `PUT` or `PATCH embeds/{id}` `variants?`, `color_a?`, `color_b?`, `environment?` | Change a viewer's look; [see below](#changing-a-viewers-look). Answers with the viewer as ARkid saved it. |
  | `GET environments` | The environments a viewer can be set to, with their groups, named in the user's language. |
  | `GET catalogue` `?for_product=<id>` | The catalogue's products a viewer can be made of, light (id, name, brand, type, picture, `suggested`), with the ones whose names match the shop product first, and `suggested_id`; [see below](#creating-a-viewer). |
  | `GET catalogue/{id}` | One catalogue product whole: its colours, whether a viewer of it may set colours and the environment, and the look a new viewer of it starts with. |
  | `POST embeds` `product_id`, `variants?`, `color_a?`, `color_b?`, `environment?` | Create a viewer; answers 201 with `embed` and its picker `label`. |
  | `POST products/{id}/link` `embed_id`, `position?` | Link; answers 200 with the state, `previous`, and the product's cell. |
  | `POST products/{id}/unlink` `position?` | Unlink; needs no API key and asks ARkid nothing. |

  A viewer that ARkid says is gone, or cannot be asked about, is still linked,
  with `state` `missing` or `not_synced`, exactly as a save of the product would
  leave it, and the notice says so. A viewer picked from a list that was read a
  moment ago is deleted in that time only very rarely, and an undo has to be able
  to put back a link that was broken already.
- **The row actions** (`Admin\ProductListActions`) are one `post_row_actions` item
  with two `<button type="button">`s: "Link viewer"/"Change viewer" and "Unlink
  viewer". They are not links, so nothing a prefetch or a forged `<img>` could
  follow changes anything, and `href`s with a nonce would be exactly that. "Unlink
  viewer" is inside a `<span hidden>` that carries its own separator, so the
  script shows it after a link without touching WordPress's separators between
  actions. With no API key only "Unlink viewer" is offered.
- **The answer carries the cell.** After a write the list shows the change in place
  (`src/admin/link-dialog.js`, `updateRow()`): the ARkid cell, the buttons' text
  and `aria-label`s, the unlink action. The cell is HTML built on the server with
  every value escaped (`ProductListColumns::cell( $id, $embed, false )`), put in
  the row the way core's Quick Edit puts the row it gets. It is built **without
  asking ARkid again**: the viewer just linked is known, and a product without one
  shows a dash and not a suggestion, which comes back when the page is loaded.
- **Undo.** A notice (`list-notice.js`: after `.wp-header-end`, announced with
  `wp.a11y.speak`, one at a time) offers "Undo" after an unlink of a viewer and after
  a link that replaced something else. It is the `previous` of the answer sent back
  to `link` (or to `unlink`, when there was no viewer), so it restores the position
  too, and it asks ARkid again for the viewer like any link.
- **The dialog** (`Admin\LinkDialog`, `src/admin/link-dialog.js`) is one `<dialog>`
  for the screen, opened with `showModal()` (focus trap, Escape). It starts on the
  viewer the product has, or on the one its name matches (`data-suggested-id` of
  the button, from `AccountData::suggestion()`, which the column shares so a name is
  matched once). The confirm button is off until the choice differs from what the
  product has. Nothing closes it while a request is out, and focus returns to the
  row action. Two things about the picker inside it are easy to get wrong:
  - **A modal dialog is in the browser's top layer.** selectWoo appends its
    dropdown to `<body>`, which then opens *under* the dialog, so the picker is
    given `dropdownParent: dialog` (`e2e`: "picks a viewer from the dropdown inside
    the dialog" fails without it, because Playwright will not click what another
    element covers).
  - **selectWoo works out `top` from the page, not from the parent.** Its
    `_positionDropdown` subtracts the parent's offset for `left` only, so in a
    dialog in the middle of the screen the dropdown opens far below its field.
    `alignDropdown()` measures the dropdown after selectWoo has placed it and moves
    it under (or, upwards, over) its field, so it is right whether or not a later
    selectWoo fixes `top` itself.
- **The picker** (`src/admin/viewer-picker.js`, used by the meta box and the dialog)
  builds a result with the DOM only, since every string is ARkid's: thumbnail
  (https only), `#row brand product`, a detail line, type, a "Suggested" badge in
  words, colour dots. The brand dropdown is filled from `GET brands` when the page
  (or the dialog) is opened, and stays hidden for fewer than two brands. It costs
  one more list request when a product is opened; the picker's selected viewer is
  shown whatever the filter says, because it is the `<option>` of the select and
  not a result. The block's picker has a search from six viewers on that asks the
  same `embeds` route, so the rules (every word, across fields, accents and case
  do not matter) are the one the meta box has.
- **What is suggested.** The viewers whose names match the product (the rules of
  the matcher, closest first), then the other viewers of the catalogue product
  that the viewer the product has is made from, the viewer itself among them
  (`Support\EmbedSearch::of_same_product()`, `Rest\Controller::rank()`). Shopify
  does the same (`AddEmbedModal`: `byName`, then `ofProduct`). It needs only the
  viewer list, which says each viewer's `product_id`, so it costs no request for
  the catalogue and applies to a product that has a viewer, whatever it is called.
  For a product *without* a viewer Shopify takes the catalogue product its name
  matches and adds that product's viewers. That is left out because it adds
  nothing, there as here: ARkid's API gives a viewer the `brand_name` and
  `product_name` of the very catalogue product it is made from, so the viewers of
  the product that matched have the same names, score the same and are name
  matches already.
- **What is not built.** A bulk "Unlink viewer" on the Products list. Shopify has
  none: its Products table has row actions only (the word "bulk" appears in its
  merchant documentation, not in its code). In WordPress it would be a bulk action
  (`bulk_actions-edit-product`).

## Changing a viewer's look

Two things change how a viewer looks from wp-admin: the **colour dots**, which
are buttons, and the **Edit look** dialog. Both write through one route,
`Rest\LookRoutes`, registered on the same address as the read of one viewer
(`Controller::EMBED_ROUTE`), which WordPress merges into one route.

- **The route** (`POST|PUT|PATCH embeds/{id}`; `WP_REST_Server::EDITABLE`). The
  scripts **post**: some hosts and firewalls refuse `PUT`, and the three are the
  same route to WordPress. ARkid is asked with a `PUT`, which its API needs.
  Whoever may write (`Support\Capabilities`, see above) may call it, with the
  `wp_rest` nonce; without it WordPress treats the request as anonymous and the
  answer is 401. What it does, in this order:
  1. Reads only `variants` (the ids of the colours to show, in display order),
     `color_a`, `color_b` and `environment`; any other field of the request is
     never forwarded. Each is checked with the rules of `Api\EmbedInput`, which
     are ARkid's (`#rrggbb`, UUID variant ids, an environment id of at most 32
     letters, digits, `-` and `_`), so a bad value is a 400 and no request.
  2. **Asks ARkid for the viewer**, which is how the request is held to what that
     viewer allows: `can_edit` false is a 403 ("You can still link it to
     products"), a colour that is not one of the viewer's is a 422, `color_a` and
     `color_b` need `colors_editable`, the environment needs
     `environment_editable` and has to be in `GET environment`.
  3. Sends **only what differs** from the viewer, so an environment that the
     configurator no longer offers stays as it is when something else is saved,
     and a request that changes nothing asks ARkid for nothing.
  4. Answers with the viewer ARkid answered (the same shape as `GET embeds/{id}`).
  What ARkid says about the data (its `{"errors": {"field": "message"}}`) is
  passed on as `data.errors` and in `message`, as the plain text it is: every
  script shows it as text. A 403 that is about the viewer or the plan and not
  about the key is not read as "check your API key" (`Api\Client::failure()`).
  The id of the viewer is the same shape every route takes
  (`[A-Za-z0-9-]{1,64}`, rawurlencoded when it is sent on); it is not held to a
  UUID because the API takes its 22-character form as well and the viewer is
  looked up with the account's key before anything is written, so an id that is
  not the account's is a 404.
- **Colour dots** (`Admin\ColorDots`, `src/admin/dots-editor.js`,
  `src/admin/color-saver.js`) are buttons (`aria-pressed`; the name is the
  colour's, and the tooltip says what a click does) when the person may write and
  the viewer's `can_edit` is true, and pictures otherwise. A click shows at once;
  the save waits until the clicks stop for 800 ms, so a row of clicks is one
  request. The rules that took the time:
  - **One request at a time per viewer.** A second request sent while the first
    is out could be handled by the server first, and the older state would win.
    What was clicked meanwhile goes out when the first is answered.
  - **A refusal puts the colours back as ARkid last confirmed them**, drops the
    clicks that waited on top of the refused ones, and says so in a notice
    (`list-notice.js`, announced to screen readers). An answer replaces the local
    state unless newer clicks are waiting.
  - **A viewer shows at least one colour**: the click that would hide the last
    one is refused, with a notice.
  - **Every row of dots for a viewer on the page changes together** (the same
    viewer on many rows of the Products list; the viewers list; the meta box),
    found by `data-embed-id`, and the one that was clicked keeps its focus.
  - **Leaving the page**: what is waiting is sent when the tab is hidden and on
    `pagehide`, with `fetch(..., { keepalive: true })`. A click made while a
    request is already out can still be lost on the way out, and so can one that
    meets a nonce that could not be renewed in time (below).
  - **An expired nonce** (a tab left open for a day: WordPress counts a nonce
    valid for twelve to twenty-four hours) is answered `rest_cookie_invalid_nonce`;
    `src/admin/rest.js` fetches a new one from `admin-ajax.php?action=rest-nonce`
    (what `wp.apiFetch` does, and what its `nonceEndpoint` is) and sends the request
    again once. The Products list's link actions use the same helper.
  - **A nonce is renewed before it can expire**, because that renewal after a
    refusal cannot help a save sent as the page is left: its fetch is a request of
    a page that is going and dies with it. `Assets::script_data()` gives the script
    `nonceTtl`, the seconds a nonce is certain to be honoured: half of the filtered
    `nonce_life` (WordPress counts in ticks of half that life and accepts the
    current tick and the one before). Once the page is older than nine tenths of it,
    `keepNonceFresh()` (`rest.js`) renews the nonce on the first click, key press or
    return to the tab, which leaves the 800 ms before a colour is saved for the
    answer. There is **no timer**: a tab that nobody touches makes no request, and
    a renewal that fails is not tried again for 30 s. Heartbeat is not relied on,
    since sites often switch it off and it pauses in an idle tab. What can still
    be lost: a save sent as the page is left, when the renewal that the first click
    on such an old tab started is not answered yet (it is a request of the
    shop's own `admin-ajax.php`, a few tens of milliseconds, against the 800 ms
    that the save waits), or when the renewal fails (offline, logged out). A save
    that waits for its answer is never lost to a nonce: the renewal after a
    refusal covers it.
  Dots built by the script (the meta box, when another viewer is picked) are
  buttons by the same rule; `arkidCatalogueLinkAdmin.canWrite` says whether the
  person may write.
- **Edit look** (`Admin\LookButton`, `src/admin/look/`) is a button in the actions of
  the viewers list, next to the dots of the Products list and beside Preview on the
  product edit screen (hidden until there is a viewer; it follows the picker). Its
  dialog is the **first React in this plugin**:
  - **A bundle of its own.** `webpack.config.js` has an entry `admin-look`, which
    builds `build/admin-look.js`, its `.asset.php` and `build/admin-look.css`. The
    WordPress packages it uses (`wp-components`, `wp-element`, `wp-i18n`,
    `wp-api-fetch`, `wp-a11y`) are externals, so the file is 12 KB. `Admin\Assets`
    enqueues it, with the style of `wp-components` and the admin script it reads
    its settings from, **only on the viewers list, the Products list and the
    product edit screen, and only for someone who may write**. WordPress loads
    `wp-components` on admin screens already for its command palette (checked on
    7.1: it is in the concatenated admin styles of the viewers list), so stating
    the dependency costs nothing there. Nothing of the dialog is
    mounted until a button is clicked (`createRoot` on click, unmounted on close);
    loading the script itself on first click would need the closure of its
    dependencies, which WordPress does not offer for classic scripts.
  - **Translations.** The strings are `@wordpress/i18n`'s, and
    `wp_set_script_translations()` points at the plugin's `languages/` folder. The
    JSON file WordPress looks for is `arkid-catalogue-link-<locale>-<md5>.json`,
    with the md5 of the script's path in the plugin, `build/admin-look.js`, which
    is what `wp i18n make-json` writes when a .po file cites the string there. The
    .pot is therefore made after `npm run build` (the strings are in the built
    file), and moving the entry breaks the name: `AssetsTest` pins the path.
    `bin/compile-translations.sh` fails when a script the .pot cites gets no
    JSON file for a language, and the Translations job of CI runs it on every
    pull request, together with `bin/i18n.js check`, which holds each .po file to
    the .pot (see "Translations" in CONTRIBUTING.md).
  - **What the dialog does.** It reads the viewer and the environments (the second
    with `?_locale=user`, which `wp.apiFetch` adds, so that the names are in the
    user's language and `GET environment?lang=` gets its first segment), shows the
    colours to show, colour A and B (`#rrggbb` or `#rgb`, normalised; a wrong one is
    marked in words and blocks the save), and the environment in its groups, and
    sends only what changed (`look-state.js`). A viewer the API key may not change
    is shown with the controls off and a notice that it can still be linked; a
    field that the design fixes (`colors_editable`, `environment_editable`) is
    shown and says "Set by the design of the viewer". The colours to show are not
    a background colour: a design that fixes those still lets them change. Closing
    waits for a save that is out, and a click outside does not close it.
  - **The preview** (`LookPreview.js`) is **one component with one mount point**,
    and it takes only an address: the plain `embed_url` of the viewer as saved
    (owner decision: no call to the preview endpoint yet), checked against
    `IframeFactory::allowed_hosts()` like every other frame, in a sandboxed
    `<iframe>` (with the six tokens of
    [the sandbox](#embedding-and-the-host-allow-list)) that is loaded again after a
    save. A live preview would replace this one file. The frame is **not in the tab order**: tabbing out of an `<iframe>`
    leaves the dialog's own handling of Tab and the focus reaches the page behind
    (found in a browser; `edit-look.spec.js` presses Tab sixteen times).
  - **With the dots.** Before the dialog reads the viewer it sends
    `arkid-catalogue-link:flush` on `document`, and the dots send what is waiting
    and are waited for; once saved it sends `arkid-catalogue-link:embed-saved` with
    the viewer, and every row of dots for it changes (`src/admin/events.js`).
- **Tests.** `tests/integration/Rest/LookRoutesTest.php` (the route: who may,
  every refusal, diff-only, the environments, the language), the unit and Jest
  tests of the saver (fake timers: debounce, order, rollback, last colour, leaving
  the page), the dots, the nonce renewal, the form logic and the dialog (with
  stand-ins for the `@wordpress/*` packages, which are not installed here: the
  build marks them external), and `color-dots.spec.js`, `edit-look.spec.js` and
  `rest-nonce.spec.js` in a browser against the API stub, which keeps what a `PUT`
  sets. Against ARkid itself, `tests/e2e/live/live-writes.spec.js` runs the dots
  and the dialog with the public test key (see "What has been checked against
  the live API"). WordPress cannot be made to age its nonces, and a nonce that
  has expired is to it one that it does not accept, so `rest-nonce.spec.js` sends one that is
  wrong (the real `403 rest_cookie_invalid_nonce` and the real
  `admin-ajax.php?action=rest-nonce`) and moves the browser's clock with
  Playwright's to make the script think the page is old.

## Creating a viewer

A viewer is made of a product of ARkid's catalogue. The dialog that does it
(`src/admin/create/`, mounted on demand, in the look script `build/admin-look.js`
so that the form of the look is the one "Edit look" has) is opened from four
places: "Add viewer" on the viewer list and on the Overview (a viewer for no
product, which reloads the page once one was made), "Create new viewer" under
the picker of the product edit screen, and "Create new viewer" in the Products
list's link dialog. All of them are for whoever may write
(`Support\Capabilities`).

- **Routes** (`Rest\CreateRoutes`, merged onto the address of `embeds`, as
  `LookRoutes` is). `GET catalogue` is one request for the whole catalogue, light,
  filtered by type and brand in the browser; nothing is kept on the server between
  requests. With `for_product` it ranks the catalogue by the shop product's title
  and brand with the matcher (`Suggester::ranked_catalog()`), which is checked
  against `edit_post` like the viewer picker's `for_product`. `GET catalogue/{id}`
  reads one product whole when it is chosen. `POST embeds` reads the product, holds
  the request to what the product allows (the colours must be its own; `color_a`
  and `color_b` only where `colors_editable`, the environment only where
  `environment_editable` and offered by `GET environment`; what a design fixes can
  be sent only as it already is, and is then left out), and creates the viewer with
  `variants` (the colours to show, in order; all of them unless the form said
  otherwise), the look, and `name`.
- **The name.** Every viewer made here is called `Created via WooCommerce extension`
  (`CreateRoutes::CREATED_NAME`), whatever the request says. ARkid's `name` is the
  viewer's note, which its app and the viewer list show. The shop system is not
  in the note: every request of the client carries `source`. The note says
  "extension", not "plugin": WooCommerce's own admin, marketplace and developer
  documentation call an add-on an extension, and WordPress.org
  calls it a plugin. Shopify's plugin does the same with "Created via Shopify
  extension". The name is a constant sent to ARkid as it is; it is not translated, so
  it is in no `.pot` or `.po` file.
- **It counts.** Creating can count against the plan of the ARkid account, which
  ARkid does not say in advance. The dialog says so on its first screen,
  asks "Create this viewer?" with the model, the colours and the environment on its
  second, and creates only when that is confirmed. A refusal is shown as what ARkid
  said, in plain text: the routes strip the markup from what ARkid sent, cut it to
  300 characters, and answer a 402 with a sentence of their own about the plan, a
  403 about the key's permission to write (which is not "check your API key"; that
  is a 401), a 429 with its `retry_after`, and a 422 field by field into the form.
  React puts all of it in the page as text.
- **Two requests, and a viewer that is never made twice.** The route does not link:
  the dialog links with the Products list's route (`POST products/{id}/link`), so
  that the link is the same link, with the same answer, notice and undo. Between
  the two a viewer exists that the plugin may not know about. The id is written to
  `sessionStorage` (`src/admin/created-memory.js`, one entry per product, a day)
  *before* the link is asked for, and forgotten when it is confirmed. A dialog
  opened for the same product finds it, asks ARkid for it, and offers "Link viewer"
  and "Create another viewer"; it never creates unasked. The product edit screen has
  no link request (the picker chooses, the save links), so it keeps the id until the
  page is loaded with that viewer saved (`forgetIfLinked()`). Storage that is not
  there leaves nothing remembered and breaks nothing: a viewer that is forgotten
  shows in the viewer list as one that is not linked.
- **An answer that is lost.** What cannot be guarded is a create whose answer
  never arrived (ARkid saved the viewer and the connection dropped): ARkid has no
  idempotency key, so the next try makes another. The dialog cannot know, so it
  does not say "try again". `POST embeds` answers a failure of the create itself
  (a timeout, a 5xx, a body that is not JSON: a `TransportException`) with `502`
  and the code `arkid_catalogue_link_create_unconfirmed`, "ARkid did not confirm
  the viewer, so it may have been created. Check WooCommerce → ARkid Viewers
  before you try again: a second try can make a second viewer." The dialog says
  the same of what `apiFetch` rejects with when the site's own answer is lost
  (`fetch_error`, `invalid_json`: `isAnswerLost()` in `create-api.js`). A failure
  *before* the create (reading the product or the environments) is still the plain
  `arkid_catalogue_link_transport`, "Try again in a moment": nothing was asked to
  make anything. The form stays open after either, so the person can try again
  once they have looked; a viewer that was made is in the viewer list under "Not
  linked".
- **One press, one request.** `exclusive()` in `CreateModal.js` is a ref and not
  the state: two presses in one render both see an idle dialog, and a viewer made
  twice counts twice. The Jest test presses twice in one `act`.
- **The Products list's dialog.** It is a `<dialog>` in the browser's top layer,
  which nothing else can be above, so "Create new viewer" closes it and the other
  dialog is opened by an event (`arkid-catalogue-link:create-viewer`) for the same
  product, with focus going back to the row's button. What is made there is
  announced as `arkid-catalogue-link:embed-linked` and the row, the notice
  ("Viewer created and linked to ...", with an Undo) and the counts are
  `link-dialog.js`'s, in the main script, which the two scripts do not share. On
  the edit screen `arkid-catalogue-link:embed-created` makes the picker choose the
  viewer as if it had been picked, and nothing is linked before the product is
  saved. A new product (an auto-draft) is not given to the dialog: there is nothing
  to remember a viewer for, and "Auto Draft" is not a name.
- **The preview** (`CreatePreview.js`) is one component with one mount point, as
  the look dialog's is, and shows the picture of the model: a viewer that does not
  exist has no address to show. The live preview is left for later (owner decision).
- **Accessibility.** The type is a group of radio buttons (the arrow keys move
  between the cards; a type without models is disabled and says "0 models
  available"), each step's heading takes the focus when it is reached, errors are
  notices (announced) with the words of what is wrong and not only a colour, and
  nothing closes the dialog while a request is out.
- **Tests.** `tests/integration/Rest/CreateRoutesTest.php` (every refusal, what a
  design fixes, plain text, who may), `tests/integration/Admin/CreateButtonTest.php`,
  the Jest tests of the dialog (`src/admin/create/test/`, with the same stand-ins
  for `@wordpress/*` as the look dialog), and `create-viewer.spec.js` in a browser
  against the API stub, which keeps what a `POST` makes. The same dialog runs
  against ARkid itself in `tests/e2e/live/live-writes.spec.js`.

## Sending the page of a product

ARkid keeps a page address for each viewer, `embedder_url`. The QR code of a viewer
opens it, and ARkid can read the page to match the viewer's colours where the merchant turns that on in ARkid. A viewer made
in ARkid's app has none until someone types it. The setting **Product page
address** (`fill_embedder_url`, a checkbox, **off**) sends it.

- **When.** `Links\LinkService::link()` and the daily refresh
  (`Cron\RefreshEmbeds::refresh_product()`) call `FillEmbedderUrl::queue_for()`
  with the viewer ARkid has just answered with. It queues an Action Scheduler task
  (hook `arkid_catalogue_link_fill_embedder_url`, once for each product) only when
  the setting is on, the site is a production site, the viewer's `can_edit` is true
  and it has no address (white space counts as none). A save
  never waits for it. The refresh is also what sends the page of a product that was
  a draft, or whose viewer was not known to ARkid yet, when it was linked.
- **The worker** asks again, because the task may be old: the setting, the
  environment, the viewer (it may have got an address since, or the key may no
  longer change it), and that the product still has this viewer. Then it sends
  `{"embedder_url": "<permalink>"}` and nothing else. The permalink is that of a
  **published** product with **no password**, and an address that
  `FillEmbedderUrl::is_sendable()` accepts (see "Not a development address"). ARkid keeps the
  first address it gets.
- **Production only.** `wp_get_environment_type()` must be `production`
  (`arkid_catalogue_link_embedder_url_environments` filters the list of types): a
  staging or development copy that uses the live API key would otherwise write an
  address that is gone tomorrow, permanently, into the live account. WordPress
  takes a site for production unless `WP_ENVIRONMENT_TYPE` says otherwise, so the
  setting's text and the readme say to set it on a copy.
- **Not a development address.** `FillEmbedderUrl::page_of()` is the one place
  that decides which address goes, and the worker asks it when the job runs, not
  when it was queued: the database of a shop copied to a developer's machine
  brings the shop's queued jobs with it. `is_sendable()` takes an `http(s)`
  address of at most 510 characters (ARkid's rule) when
  - the host is not `localhost` (in any case, with or without a trailing dot), a
    name that ends in `.localhost`, a loopback address (`127.0.0.0/8`, `::1`, and
    `::ffff:` followed by a 127 address, in any spelling of IPv6) or an address
    that a machine takes for itself (`0.0.0.0/8`, `::`);
  - it has no port, whichever (`:443` too: an online shop needs none), and no user
    name or password, which must not leave the site either;
  - a browser reads it as this plugin does. A host with a character that is no
    part of a name (a percent sign, a backslash) is refused. So is a host whose
    last part is a number and that is not four decimal parts (`127.1`,
    `2130706433`, `0x7f.0.0.1`, `127.0.0.1.`): a browser reads every such host as
    an IPv4 address, and a name never ends in a number. A name in another script
    is turned into ASCII first, as a browser does it, so that `localhost。` and
    the full-width `ｌｏｃａｌｈｏｓｔ` are `localhost`; that needs ext-intl, and
    without it the name is judged as it is written.

  The text between `//` and the path has to be the host and nothing else, so an
  address that two parsers read differently (`example.com\@localhost`) is refused
  too. The jobs are queued all the same and end with no request, not even the read
  of the viewer. `.test`, `.local`, the private ranges and a name that points to a
  loopback address (`127.0.0.1.nip.io`) are not refused.
- **Failure** is a line in WooCommerce's log (source `arkid-catalogue-link`; the
  API key is never in a message) and nothing else: the link that queued it was
  saved before. A viewer that is gone, or a key that ARkid does not accept, is not
  logged here, since the product and the key notices say so.
- **Disclosure.** It is the only place the plugin sends the address of the site,
  so `readme.txt` ("External services") says so, and so does the setting.
  Uninstalling cancels what is queued.

## The viewers screen

WooCommerce → ARkid Viewers (`Admin\ViewersPage`, `Admin\ViewersListTable`) is
a `WP_List_Table`. A request asks ARkid for the list of viewers (`GET embed`)
and, if there are any, once for the traffic of the last 30 days
(`GET stats?days=30`), and reads the rest from the shop's own database. The
page blocks while it waits (5 s and 10 s at most); there is no cache. Each
call is made once per request.

- **Where each viewer is shown** comes from one query over the
  `_arkid_embed_id` meta (`Links\ProductLinks`), with the same predicate as the
  refresh job: products that are not in the trash or an auto-draft. A draft or
  private product is listed, with its status; the viewer is selected on it, but
  it does not show to visitors yet. "Live on a product" means selected on at
  least one such product. A viewer id is compared in lower case everywhere, the
  list's, the stored link's and the statistics'.
- **"+N more"** links to `edit.php?post_type=product&arkid_embed=<id>`
  (`ProductLinks::QUERY_VAR`, `ProductLinks::products_url()`).
  `Admin\ProductListFilter` answers it: on the Products list's main query it
  sets `post__in` to `ProductLinks::product_ids()`, the products the "Shown on"
  cell counts for that viewer (same predicate as `by_embed()`, same order; a
  test pins that). A viewer no product shows lists nothing and does not fall
  back to every product, and a `post__in` another filter already set is
  intersected, not replaced. The id has to look like a viewer id
  (`PostMeta::sanitize_embed_id()`); anything else is ignored. A notice with
  a "Show all products" link says the list is narrowed. The filter reads only
  the shop's own database. The column, views and dropdowns of the Products list
  build on the same query variable: see [The Products list](#the-products-list).
- **Interactions** are joined from `stats.embeds` by viewer id
  (`StatsDto::interactions_by_embed()`). ARkid's statistics list every live
  standalone viewer that had at least one impression in the period, with its
  interactions, and are not cut off at a number of rows. A viewer that is not
  listed was not viewed, and so had no interactions: it shows `0` and is in
  "No interactions, 30 days", as is one that was viewed and not interacted
  with. The statistics cover every viewer the list has (both leave out deleted
  viewers and those of a collection), so a viewer missing from them is not one
  they do not know. The window is fixed at 30 days.
- **If the statistics call fails** (an outage, a rejected key, an answer that
  cannot be read), the screen still renders. The interactions column, its sort
  and the "No interactions" view are left out, and a notice says why: a count
  of zero would claim that ARkid had been asked and answered "none". A
  bookmarked `?show=quiet` shows all viewers in that case.
- **"Total views"** is the `views` of a viewer as ARkid answers it: the count
  over the viewer's whole life, not over the period.
- **Times.** The API writes `created` and `modified` without a zone
  (`2025-07-16 02:51:43`), so `Support\ApiTime` reads a time without a zone as
  UTC and shows it in the site's time zone, as "3 hours ago" with the exact
  time as the tooltip. Treat that as an assumption to confirm with ARkid: if the
  zone were different, the relative times would be off by that difference. A
  date with no time of day (`2026-01-01`) names a day, not an instant, and is
  shown as that day whatever the site's zone is; moved into a zone west of UTC
  it would read as the day before. ARkid sends date-times, so this is for a
  payload that does not.
- **Screen Options.** WordPress handles the Screen Options form in
  `wp-admin/admin.php`, before the admin menu is built and before any `load-*`
  hook. The `set_screen_option_arkid_viewers_per_page` filter is therefore
  registered when the page registers (at plugin load), not from the screen's
  load hook, where it would be too late and the value would never save. A test
  submits the form through WordPress's own `set_screen_options()`. The page
  size defaults to 20; the "Created" column starts hidden
  (`default_hidden_columns`) and can be shown there.
- **The form.** The search box and the type and brand filters submit one GET
  form that carries `page` (and the selected view), so the screen survives a
  search. The views (the links above the table) reset the other filters, as
  those of a post list do. On a screen 782px wide or narrower, which includes
  phones, WordPress core hides the actions in the top table navigation
  (`.tablenav.top .actions`, `wp-admin/css/list-tables.css`), and so the type
  and brand dropdowns, as it does the category filter of the Posts list and the
  filters of the WooCommerce Products list. The views and the search box stay,
  and the search covers brand, product and note. The plugin keeps to that
  rather than showing the dropdowns in a way the rest of wp-admin does not.
- **The preview** is one native `<dialog>` per screen
  (`Admin\PreviewDialog`, `src/admin/preview-dialog.js`), empty until a button
  with `data-embed-url` is clicked: the viewer is WebGL and wp-admin must not
  start one per row. The address goes through `IframeFactory::viewer_url()` on
  the server (https, an allowed host, `source=woocommerce`) and through the
  same check in the browser (`src/shared/viewer-url.js`, given
  `IframeFactory::allowed_hosts()` as `arkidCatalogueLinkAdmin.allowedHosts`),
  so the two cannot disagree; a viewer that fails it gets no button.
  `showModal()` supplies the focus trap and Escape; the script returns focus to
  the button and empties the frame on close. The viewers list, the product
  meta box and the Products list use the same dialog, and
  `Admin\PreviewButton` makes the same data attributes for all three. The
  colour dots are buttons for whoever may change viewers, and "Edit look" sits
  beside Preview ([Changing a viewer's look](#changing-a-viewers-look)).
- **Links from API data must be https** (`Support\Url::https()`): `esc_url()`
  alone also lets `http:` and `ftp:` through.
- **Pictures from API data must be https and on one of three hosts**
  (`Support\Url::thumbnail()`; see [Pictures](#pictures)).

## The Overview

WooCommerce → ARkid Overview (`Admin\OverviewPage`, with its cards in
`Admin\Overview\`) is the start page. It has a page of its own
(`arkid-overview`) and does not share the slug of the viewers list: the plugin
row's "Viewers" link, the store screenshots and anything bookmarked keep the
address `admin.php?page=arkid-viewers` and the page it always had. Both pages
print the same tabs (`Admin\PageTabs`, a `nav-tab-wrapper`), so they read as one
place.

- **What it asks ARkid, and when.** All of it through `Links\AccountData`, once
  per request and never kept: the viewers (`GET embed`), the statistics of the
  period (`GET stats?days=N`, N one of 7, 30 or 90, from `?days=`; ARkid answers
  any other value as 30, and so does `StatsDto::normalize_period()`), and, for
  the matches, the catalogue's products (`GET product`). When the period is not
  30 days it asks the statistics once more for 30 days, because the "quiet
  viewers" of "Needs attention" link to the viewers list's "No interactions, 30
  days" view and must count the same viewers; it does not, when ARkid did not
  answer for the period (see "Each source fails on its own"). The page blocks
  while it waits (5 s for the viewers, 10 s for the others, in sequence); there
  is no cache and no background request, by design. It never asks for ARkid's
  banner or intro, and nothing ARkid sends is written as HTML: names and numbers
  are text, pictures are `<img>` with an https address, and the only links from
  remote data go into wp-admin.
- **The change from the period before** needs no second request. The statistics
  carry `before`, the total of the period of equal length before, and
  `before_series` for the chart. `StatsSeries::percent_change()` rounds half up,
  as JavaScript's `Math.round` does in the Shopify app, and is null when the base
  is 0 ("No data for the period before"; a percentage of nothing says nothing).
- **`stats.embeds` is every viewer that was viewed in the period**, not a top
  few, so a viewer it does not list had no interactions. The "top viewers" are
  that list joined to the account's own viewers by lower-case id; a row for a
  viewer the account no longer has, and a viewer without interactions, are left
  out (`StatsCards::rank()`). Brand logos and the pictures of the newest products
  come from `cloud.arkid.app`, as the viewers' thumbnails do, so the third kind
  of request in `readme.txt` stays true; they are held to the same three hosts
  ([Pictures](#pictures)).
- **Each source fails on its own.** The viewers failing leaves the shop's own
  counts, the steps and the notice; the statistics failing leaves everything but
  the figures, the trend and the two lists; the catalogue failing leaves out the
  coverage and the matches only. A failure of the statistics is not asked again
  in the same request, for the same period or another (`AccountData::stats()`):
  a period is no reason for ARkid to fail, so a page on 7 days whose statistics
  failed does not wait a second time for the 30 days of the quiet viewers, which
  are then left out of "Needs attention" as not counted. A period that was read
  stays read when another one fails. When the viewers could not be read nothing
  else is asked.
- **The trend** (`Overview\TrendChart`) is inline SVG drawn on the server, with
  the curve of the Shopify app's `TrendChart` (a test compares it with that
  function's own output). All three series are in the page, each with a
  `<title>` for the drawing, its figures and a `<details>` table; the script
  (`src/admin/overview.js`) only reveals the toggle group and shows one panel at
  a time, so the page is complete without it. The previous period is dashed, so
  the two lines differ by more than colour. Numbers in path data are written
  with `%.2F`, never with the locale's decimal comma.
- **Coverage** is `live` over `live + possible matches`. `live` is the products
  that have a viewer selected minus the ones that need attention (one grouped
  SQL count each, `ProductStates`), which is what the Products list's views
  count, so the two agree. The matches are `Links\ProductMatches`, the bounded
  scan of the Products list (a `+` after the count when the shop has more than
  2,000 products without a viewer). A match is a name that looks alike and is
  called a possible match; it is never counted as live. The matching result is
  not cached: it is CPU work on at most 2,000 products, the same the Products
  list does on each load.
- **"Needs attention"** counts the products whose page cannot show their viewer,
  the viewers with no interactions in 30 days, and the viewers no product shows
  (from `ProductStates::by_viewer()`, the same predicate as the viewers list's
  "Not linked"), each linking to the list that shows it
  (`edit.php?post_type=product&arkid=attention`, `admin.php?page=arkid-viewers&show=quiet`
  or `show=unlinked`). A count that could not be made is left out and not shown
  as zero.
- **The three steps** (`Admin\SetupSteps`) are local and static: connected, where
  viewers appear (done once the settings were saved with a position, since the
  default applies until then), and how many products show a viewer. They show on
  the Overview until all are done, and always on the settings tab. The second
  step needs no choice of its own: WooCommerce saves every field of the
  integration form, so one "Save changes" saves the position (the form's
  default, unless it was changed) and closes it (`settings.spec.js` checks this
  in a browser). The key is not in that form, so setting it, in Connectors, in
  `wp-config.php` or with WP-CLI, leaves the step open until the form has been
  saved once, which is true: nothing was saved.
- **The key notice.** `Admin\ApiStatus` is the one place that says the key is
  missing (`MISSING`, a first step), rejected (`REJECTED`) or that ARkid could not
  be reached (`UNREACHABLE`, with ARkid's reason, and not blamed on the key).
  The viewers list, the Overview, the Products list (`ProductListViews::notice`)
  and the product meta box (`Links\Lookup::$key_rejected`) all print it, with the
  Connectors screen, `catalogue.arkid.app/settings/developer` and `support@arkid.app` as
  ways out for whoever may open it (`ApiStatus::key_url()` sends a store manager,
  who may not, to the integration screen, which says where the key is kept). Notices WordPress moves to the top
  of `.wrap` are kept where they are with `inline`; the Products list prints it
  on `admin_notices`, where WordPress places it. `Admin\Notices`, the missing-key
  notice that cannot be dismissed, is printed only on the Plugins screen and the
  Products list: a notice on every screen of wp-admin is a nag, which
  WordPress.org asks plugins not to put there. The screens of ARkid, the settings
  and a product's edit screen print the `ApiStatus` notice themselves.
- **The settings tab** has three rows that only show something (`arkid_status`,
  `arkid_steps` and `arkid_key`, custom field types of the `WC_Integration`).
  WooCommerce saves every field that is not a heading, so
  `woocommerce_settings_api_sanitized_fields_arkid-catalogue-link` drops them from
  what is stored. The tab has no field for the key (see [the API key](#the-api-key)):
  `arkid_key` says where it is kept and links to Connectors. The status asks
  `GET embed` once per request, when the tab is opened. Saving the form asks
  nothing, and neither does saving the key in Connectors, which is WordPress's
  own REST request: the tab says what ARkid answers the next time it is opened.

## The Products list

Products → All Products is WooCommerce's own list table. The plugin adds to it,
for people who can `manage_woocommerce` (it asks ARkid with the shop's key, as
the viewers screen does): a column, four views and two dropdowns.

- **The "ARkid" column** (`Admin\ProductListColumns`, before the date) shows, per
  product: the viewer's thumbnail, `#row brand product` (which opens the preview
  dialog), its colours as dots, and a badge with the state of the link in words
  (Linked, Not synced yet, Viewer missing, Unknown viewer). A product without a
  viewer shows, when a viewer of the account or a catalogue product matches its
  name, a "Match available" badge and a dashed "Suggested viewer: ..." chip that
  links to the product's edit screen, where the viewer is chosen; otherwise a
  dash. Nothing is ever linked because a name matches: the row actions
  ([Linking a viewer](#linking-a-viewer)) start the dialog on the match, and the
  person confirms.
- **The views** (`Admin\ProductListViews`, after the status views) are With
  viewer, Without viewer, Match available and Needs attention, each with its count
  (`?arkid=with|without|match|attention`), and **two dropdowns** beside the
  other filters: the same four, and the viewers that products show, each with its
  number of products (`?arkid_embed=<id>`, which
  [the viewers screen](#the-viewers-screen) links to). They combine with each
  other and with core's filters.
- **What each one is.** *With viewer*: the `_arkid_embed_id` meta is not empty,
  whatever the state of the link. *Without viewer*: it is absent or empty. Those two and the
  count of *Needs attention* are one SQL query each (`Links\ProductStates`),
  whatever the size of the shop (the count of "needs attention" is grouped by
  viewer and state, so it reads a row per viewer, not per product);
  "with" and "without" filter with a `meta_query`,
  "needs attention" and "match" with `post__in`.
  *Needs attention* is a link whose product page shows nothing: no snapshot stored
  (`LinkState::NotSynced`) or marked missing by a live 404 (`Missing`); and, when
  the account's viewers were read, a link to a viewer the account does not list.
  That is told by the list ARkid answered a moment ago, not by a cache of one, so
  a viewer created a minute ago is not "missing"; a viewer the list has is not
  missing either, whatever a refresh once left behind, as on the product edit
  screen. The count and the filter read the same columns with two fixed queries
  and apply one rule in PHP (`ProductStates::needs_attention()`), so they cannot
  disagree.
  *Match available*: a product without a viewer whose title (and brand) matches a
  viewer of the account or a product of ARkid's catalogue.
- **Requests.** Opening the list asks ARkid once for the viewers (`GET embed`) and
  once for the catalogue's products (`GET product`), through `Links\AccountData`,
  which every part of the screen shares, so an identical request is never made
  twice in a request. Nothing is kept between requests: there is no cache of
  ARkid's answers (the screen blocks for 5 s and 10 s at most, like the viewers
  screen). A product page never asks. Names of the shop's products are compared
  here and are never sent to ARkid. Without an API key nothing is asked and the
  list is core's, plus the counts that need no account.
- **When ARkid cannot answer, the list renders as it always did.** A notice
  says why (a rejected key, or the error), and what is left out: the column shows
  what is stored for each product (the thumbnail, the id, the state the last
  refresh found), the "Match available" view and the suggestions are left out, and
  "Needs attention" counts only the links already known to be broken. If the
  viewers were read and the catalogue was not, the viewers still suggest. A
  failed request is not repeated in the request, and the catalogue is not asked
  once the viewers could not be read. A bookmarked `?arkid=match` lists nothing
  then, and says why, rather than pretend that all products match.
- **The scan behind "Match available"** is bounded the way Shopify's is: the first
  2,000 products without a viewer, by id (`Links\ProductScan::LIMIT`), so the same
  products are read on every request. The count has a "+" when there are more, and
  the filtered list says how many were compared. Products are the same ones the
  refresh job walks: not in the trash, not an auto-draft. Titles are decoded
  (WordPress stores `&` as `&amp;`), and the brand is the first by name of
  WooCommerce's `product_brand` taxonomy, which is what Shopify calls the vendor.
  A private product is matched by its own title, not "Private: ...".
  **Suggestions in the column are worked out for the products on the page only**,
  with the same matcher, so they do not depend on the scan.
- **The matcher is an exact port of the Shopify plugin's** (`Matching\`; see
  [CONTRIBUTING](../CONTRIBUTING.md#the-name-matcher) for how that is held). Words
  are the name without accents and case, split at everything that is not a
  letter or number; a word is the same as itself or as a prefix of it of four or
  more characters; each word pairs once; the score is the mean of the overlap and
  the Dice coefficient; 0.7 matches; by title, or brand and title, against the
  viewer's product, or brand and product. Accents are removed as Unicode's NFD
  does and **no more**: "ß", "ø", "æ", "ł" and "đ" stay, so "Straße" and "Strasse"
  are different words in both plugins. `remove_accents()` and `iconv` fold them
  and would give other scores, so neither is used. With `ext-intl` that is
  `Normalizer`; without it (many WordPress hosts) a table of every canonical
  decomposition, generated from ICU, gives the same result, and Hangul is split
  by arithmetic. Case is lowered by `mb_strtolower()`, and without `mbstring`
  (`Support\Text::lower()`) by a table of every character that JavaScript's
  `toLowerCase()` changes (`Support/lowercase-table.php`, generated by
  `bin/generate-lowercase-table.js`), so scores do not depend on the host, but
  for the Unicode version. A capital sigma that ends a word is made the final
  sigma first, as `toLowerCase()` does. **What can still differ is the Unicode
  version**: which characters are letters, numbers or marks is the PCRE's of the
  host's PHP, how they are lower-cased is its mbstring's or the table's, and the
  Shopify plugin's is its JavaScript engine's. A character that only the newer
  one knows splits a word, or is lower-cased, on one side only, so a name with a
  letter from the last Unicode versions scores differently there. The table is
  Unicode 17.0 (Node 22). The mbstring of PHP 8.3 is 15.0 or older, that of 8.4
  is 16.0, of 8.5 17.0 and of 8.6 18.0 (php-src's NEWS). So **a newer mbstring
  knows characters that the table does not**: PHP 8.6 lower-cases 20 capital
  Latin letters that Unicode 18.0 added (U+A7DD, U+A7E2, U+AB6C, U+AB6D and 16
  of U+1DF40 to U+1DF7E), and Node 22 and the table leave them alone. A name
  with one of them is lower-cased on PHP 8.6 with mbstring and not on an older
  PHP with it, nor by the Shopify plugin. A host without mbstring reads the
  table, and does not either until the table is made with a Node that knows
  Unicode 18. An older mbstring lacks what the table has: the 55 capital letters
  of Unicode 16.0 and 17.0 on PHP 8.3, the 28 of 17.0 on 8.4. `TextTest` holds
  the table to mbstring on every code point, and lets pass only a letter that
  the table's Unicode has not assigned. It also refuses a table older than
  Unicode 17.0, so that only the newest PHP of the matrix can know more than the
  table. Comparing the words of every code point of Unicode, alone and between
  letters, with Node 22 (Unicode 17) on PHP 8.1 to 8.4, before 8.5 and 8.6 were
  in the matrix, found no other cause in the PCRE: all of the differences but
  one involved a character that the PHP's PCRE does not know, and the one was
  U+0295, which Unicode 15.1 counts among the lower-case letters and Unicode 17
  among the other letters, so that a capital sigma after it is a final sigma in
  one and not in the other. The classes that the matcher reads (letters,
  numbers, marks, cased letters) were compared once more on PHP 8.3 to 8.6, and
  differ the same way, with one more character that the two read differently:
  U+1171E, a nonspacing mark to the PCRE and a spacing one to Node 22, so that a
  capital sigma next to it can be a final sigma in one and not in the other. The
  characters concerned are mostly rare ideographs and historic scripts, which a
  shop's names seldom hold.
- **Why it is fast enough without a cache.** Scoring every product against
  every candidate is thousands of times thousands of names.
  `CandidateIndex` looks up the candidates that share a word with a product
  (also by prefix), and skips those that cannot reach 0.7 even if every shared
  word pairs. It gives the answer of scoring them all, held by tests against the
  plain loop. Measured here (PHP 8.3, 2,000 products without a viewer, 250
  viewers and 3,000 catalogue products, names made to overlap heavily): reading
  the scan 6 ms, matching 90 ms; without the pruning 1.7 s. A shop where every
  name of the products and of the catalogue shares one word is the worst case,
  about 2.5 s for 2,000 products. That did not justify caching derived results,
  which would need invalidating on every product save, delete, untrash, import and
  link; if a real shop shows it does, cache only product ids by what they matched
  and never ARkid's answers.
- **Known limits.** "Match available" compares the first 2,000 products without a
  viewer; the "+" says so. The two dropdowns are hidden by WordPress core on a
  screen 782px wide or narrower (as are its own filters), and so is the column,
  until a row is expanded; the views stay. The hooks are those of core's classic
  list table (`manage_edit-product_columns`, `views_edit-product`,
  `restrict_manage_posts`, `pre_get_posts`); if WooCommerce ever replaces that list
  they stop applying.

## Embedding and the host allow-list

`IframeFactory::viewer_url()` is the single choke point for every render path.
It returns `''` for anything that is not `https` on an allowed host, and every
builder early-returns on an empty URL. Embed URLs arrive from post meta and from
block attributes in `post_content`, neither of which is host-checked on the way
in, so this check is what keeps an arbitrary iframe off the product page.

- Allowed by default: `catalogue.arkid.app` and its subdomains. Filterable via
  `arkid_catalogue_link_allowed_embed_hosts`.
- **Thumbnails come from `cloud.arkid.app`, which is deliberately not on the
  list.** The allow-list governs iframe sources, not images; applying it to
  thumbnails would blank every one of them. A test pins this. Pictures have a
  list of their own, [below](#pictures).
- **The two lists are two on purpose.** The viewer list is for a frame, which
  runs code in the page: it has a filter, takes subdomains and today names one
  host. The picture list is for an `<img>`, has no filter and takes each host
  exactly. They share `catalogue.arkid.app` and nothing else; one list for both
  would either blank every picture or let a frame load from `cloud.arkid.app` and
  `arkid.app`.
- **Every frame that shows the real viewer has the same sandbox: the six tokens
  ARkid sets on its own embed code**, in its order (owner decision, the same for
  the three plugins): `allow-same-origin allow-scripts
  allow-top-navigation-by-user-activation allow-downloads allow-popups
  allow-popups-to-escape-sandbox`. The frames are the inline one and the dialog of
  the storefront, the preview of wp-admin and the preview of "Edit look". The
  viewer uses them like this: its scripts and its own origin (`allow-scripts`,
  `allow-same-origin`), its links open in a new tab (`allow-popups`, and the page
  that opens is no longer sandboxed, `allow-popups-to-escape-sandbox`), its
  downloads (`allow-downloads`), and the buy button of a viewer takes the visitor's
  tab to its page, but only on a tap or click
  (`allow-top-navigation-by-user-activation`). **`allow-forms` is not given**: the
  viewer page has no form and sends its usage events with `fetch`. The preview of
  "Edit look" has the six as well, because it loads the saved viewer itself, whose
  links, downloads and buy button need what they need on the storefront.
- **The list is held once per language.** PHP has `IframeFactory::SANDBOX`, which
  the inline frame and the dialog's markup read. The scripts have `VIEWER_SANDBOX`
  in `src/shared/viewer-sandbox.js`, which the three scripts that build a frame
  read. `src/storefront` is a bundle of its own, so a script cannot read the PHP
  constant: `ViewerSandboxTest` fails when the two differ, when another file lists
  a token, or when a frame is built that it does not know, and `PrivacyPolicyTest`
  when the readme's FAQ answer or the privacy text stops saying what a token lets
  the frame do.
- **A host can narrow the sandbox of the dialog, never widen it.** `Modal` prints
  the list as `data-iframe-sandbox` on the host of the frame, and
  `viewerSandbox()` keeps only the tokens of the six that the attribute names, in
  their order. A token outside them is dropped; an attribute that names none of
  the six makes a frame that may do nothing. There is no PHP filter for the
  sandbox, as there is for the hosts.

### Pictures

Every picture that comes from ARkid (a viewer's thumbnail, a brand's logo, the
picture of a catalogue product) is shown or kept only when
`Support\Url::thumbnail()` accepts its address: a literal `https://` followed
by a host that is, exactly and in any case, one of `Url::THUMBNAIL_HOSTS`
(`cloud.arkid.app`, `catalogue.arkid.app`, `arkid.app`), with no user name or
password and no port but 443. The constant is the one list: the admin script is
handed it as `thumbnailHosts`, and the privacy text and the readme's External
services section are built from, or held by a test to, the same three names.

- **Nothing is parsed.** Whatever stands before the first `/`, `?` or `#` must be
  a bare ASCII host and perhaps `:443`; `wp_parse_url()` is not asked. A `@`, a
  backslash, a `%`, a space, a letter that is not ASCII and a dot at the end all
  fail, because they are how an address is made to name one host for PHP and
  another for a browser (`https://cloud.arkid.app\@evil.com/`,
  `https://cloud%2Earkid.app/`, an IDN look-alike, an ideographic full stop). The
  address is returned as it came, trimmed of ASCII white space.
- **A trailing dot is another host.** DNS reads `cloud.arkid.app.` as the same
  machine; a browser keeps it as another origin, and ARkid never sends one. It is
  refused, with a test of its own, like a subdomain, a port other than 443 and an
  upper-case `HTTPS`.
- **Where it is applied.** When a viewer is linked, `PostMeta::write()` stores the
  picture or nothing; `PostMeta::embed_image()` checks it again when it is read,
  so a value stored before the list was this one, or edited by hand, is not
  printed on a product page (`EmbedResolver` is the only thing that reads it
  there). wp-admin applies it at the `<img>` itself: the viewers list, the
  Products list column, the three pictures of the Overview, and the two routes of
  the create dialog (`CreateRoutes`). In the browser, `isThumbnailUrl()`
  (`src/shared/viewer-url.js`) is the same rule, used by the picker's results, the
  picture under the picker of the product edit screen (`admin/preview-image.js`)
  and the create dialog's preview. Without `thumbnailHosts` it shows nothing.
- **One list of vectors.** `tests/fixtures/urls/thumbnail-vectors.json` holds the
  addresses that must and must not pass; `UrlTest` (PHP) and
  `src/shared/test/viewer-url.js` (Jest) read it, and `UrlTest` holds its `hosts`
  to the constant, so the two languages cannot drift apart. `LiveApiContractTest`
  (opt in) checks that every picture the live service sends is still on the list.
- **`to_array()` is not filtered.** `EmbedDto::to_array()` is documented to read
  back without loss, so the plugin's own REST routes send a viewer's picture as
  ARkid gave it and the script checks it, as it does every address it shows.

## Placing a viewer by hand: the block and the shortcode

The `arkid-catalogue-link/product-viewer` block and the `[arkid_viewer]` shortcode
show the viewer of a product wherever the merchant puts them, and a position
(`Renderer`) shows it where its own hook fires. They share one renderer,
`Frontend\ProductViewer`, and four rules.

- **Consent first.** `ProductViewer::render()` asks `Consent::may_render()` before
  it looks at the product. `EmbedResolver` does not ask, and a renderer that went
  straight to it loaded the viewer, its thumbnails and the modal for a visitor who
  had said no. `ProductViewerTest`, `ViewerShortcodeTest`, `ProductViewerBlockTest`
  and the browser spec test it for each mode.
- **No API call, ever.** The renderer reads the product's snapshot through
  `EmbedResolver`. A product that is not published (and that the visitor may not
  read), or that is behind a password they have not given, shows nothing: a
  shortcode can name any product by ID.
- **The assets load as it renders**, through `Assets::load()` (once, with the list
  of allowed hosts localised). `Assets::enqueue()` on `wp_enqueue_scripts` cannot
  know about a block in a template or a template part (`has_block()` reads the
  current post's content only) or in a product loop on an archive page, and for a
  block theme the template renders before `wp_head`, so enqueuing from the render
  callback still lands in the head. Without `allowedHosts` the script refuses every
  address (`isAllowedEmbedUrl` fails closed), and a button there would do nothing.
  `has_block()` and `has_shortcode()` on the post's content still enqueue early, for
  the stylesheet to be in the head on a classic theme.
- **A position stands down.** Every position asks `Renderer::context_for_position()`
  for its context, and that returns nothing when `ExplicitPlacements::covers()` says
  the product's viewer was placed by hand. It says so in three cases, in the order
  they can be known: the block theme's template holds the block (`$_wp_current_template_content`,
  followed through `core/template-part`, `core/pattern` and `core/block` references,
  six deep, each reference once, because two template parts can include each other,
  and not into `core/post-template` or `woocommerce/product-template`: a block in a
  loop renders for the loop's products, such as the related products of a product
  page, so it is no viewer of the product on display and that product keeps its
  position);
  the product's description or short description holds the block or the shortcode
  (a `product="…"` of another product does not count); the block or shortcode has
  already rendered for the product (`note()`). The first two are what catch a
  position that fires **before** the block, as "Above product" and the gallery
  positions do, which a record of what rendered cannot. What none of the three can
  see (a shortcode printed by a theme file, a widget) is why "None" is a position.
  A button that scrolls to the next viewer is no viewer, so it never counts.

The block's button is the block's **root element**, so that WordPress's supports
(`get_block_wrapper_attributes()`: colour, typography, spacing, border, alignment,
anchor) style it. `IframeFactory::text_trigger_attributes()` hands over the
attributes unescaped and the block merges them into its own, so the tag has one
`class`. The border support is the **experimental key**: WordPress 7.0 and 7.1
read `__experimentalBorder` and ignore a stable `border`, which is why the block
does not use one. In the editor the block is a `div` with the button inside, and a
static placeholder instead of a viewer: a template has no product, and the editor
must not load anything from ARkid.

The three modes are `ProductViewer::MODE_*`: `inline` (the iframe), `button` (the
modal trigger, which also asks for the dialog once: `Modal` is shared by the
positions, the block and the shortcode, or the page would have the dialog's `id`
twice) and `scroll`. A scroll button is printed `hidden`; the storefront script
shows it when there is an `iframe.arkid-catalogue-link__viewer` after it (or, from
the last one on, before it) that is not in the modal, scrolls to it with
`prefers-reduced-motion` respected, and moves focus to it. It does **not** carry
`arkid-catalogue-link__trigger`, which the same script opens the modal for.

### The button's look

`.arkid-catalogue-link__trigger--standalone` and `__scroll` share `src/storefront/_button.scss`
(also used by the block editor). Unless the classes of the theme are on the button,
`:not(.wp-element-button)`, it is an outline whose radius and padding are custom
properties. With "Theme button" it carries `button alt wp-element-button` and the
stylesheet leaves everything but the layout to the theme. The base rules of the
gallery trigger (`padding: 0; border: 0; background: transparent`) no longer apply
to the standalone button: they would beat a theme's `.wp-element-button`, which has
the same specificity, depending on which stylesheet came last.

## Where it hooks into WooCommerce

- **Bootstrap** waits for `plugins_loaded`, and bails with an admin notice if
  the Composer autoloader or WooCommerce is missing. HPOS and Cart/Checkout
  blocks compatibility is declared on `before_woocommerce_init`.
- **Classic gallery**: `woocommerce_single_product_image_thumbnail_html`
  replaces the first slide; `woocommerce_product_thumbnails` @ 30 appends the
  last one.
- **Block gallery**: `pre_render_block` observes the gallery blocks; the
  `render_block_woocommerce/product-gallery` and
  `…/product-gallery-large-image` filters (@ 20) update the Interactivity API
  state and inject the slide with `WP_HTML_Tag_Processor`. See
  [the injected gallery slide](#the-injected-gallery-slide); the slide is
  reachable in the gallery on every supported release, and the minimum is
  WooCommerce 10.9 for that reason ([the block gallery needs
  WooCommerce 10.9](#the-block-gallery-needs-woocommerce-109)).
- **Above / below / button**: `woocommerce_before_single_product_summary` @ 5,
  `woocommerce_after_single_product_summary` @ 5 and
  `woocommerce_single_product_summary` @ 35. Block themes reach these through
  WooCommerce's template compatibility layer, which is right for "above" and
  the button but wrong for "below" — see [below](#below-product-placement).
- **Block and shortcode**: the `arkid-catalogue-link/product-viewer` block is
  registered on `init` from `build/blocks/product-viewer` with a render callback,
  and `[arkid_viewer]` with `add_shortcode()`; both are registered in every request
  (the editor needs the block), and render through the services `Plugin::boot()`
  shares with `Frontend\Setup` (the dialog, the assets, the record of what was
  placed by hand). See [placing a viewer by hand](#placing-a-viewer-by-hand-the-block-and-the-shortcode).
- **Settings** are a `WC_Integration`, so they live on WooCommerce's
  Integration tab. The API key is not among them: it is a connector of
  WordPress (see [the API key](#the-api-key)).

## What the plugin needs of WooCommerce

The plugin declares `WC requires at least: 10.9` (the plugin file, `readme.txt`,
`ARKID_CATALOGUE_LINK_MIN_WC` and the README table agree, and
`tests/phpunit/DeclaredMinimumsTest.php` holds them to each other). The tests
read the constant; the plugin does not check the release when it runs. This
section says what each use of WooCommerce needs, from which release WooCommerce
documents it, and where. The sources are WooCommerce's own: its developer blog
(`developer.woocommerce.com`), its
[`changelog.txt`](https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/changelog.txt),
the `@since` of its docblocks, and the code of the releases that WordPress.org
serves (`https://downloads.wordpress.org/plugin/woocommerce.<version>.zip`).

| The plugin uses | Where | Documented from |
| --- | --- | --- |
| The `product_brand` taxonomy | `Links\ProductScan`, the brand of a product in the matching | 9.4 behind a rollout flag, **every store from 9.6** |
| Action Scheduler: `as_has_scheduled_action()`, `as_enqueue_async_action()`, `as_schedule_recurring_action()`, `as_unschedule_all_actions()` | `Cron\RefreshEmbeds`, `Links\LinkService`, deactivation | 5.8 (Action Scheduler 3.3.0, which adds `as_has_scheduled_action()`); a copy that is clean on PHP 8.4 and later, **9.6** (3.9.0) |
| `FeaturesUtil::declare_compatibility()` | `before_woocommerce_init`, guarded by `class_exists()` | 7.1 |
| The `cart_checkout_blocks` feature id | the same declaration | in 8.0.5; the blocks are the default from 8.3 |
| The `woocommerce/product-gallery` block | `Frontend\BlockGalleryInjector` | 8.6 (the Product Gallery block, Beta in 9.6); the plugin's slide in it is reachable from **10.9**, the declared minimum, which is measured, not documented |
| The `woocommerce/product-details` block | `Frontend\Renderer` | in 8.0.5 (the `ProductDetails` block type of its `packages/woocommerce-blocks`); no later release is needed |
| `wc_get_product()` | everywhere a product is read | 2.2 (`@since 2.2.0`) |
| `wc_get_logger()` | `Cron\FillEmbedderUrl`, behind `function_exists()` | 3.2 (`@since 3.2.0`) |
| `WC_Integration` and its settings hooks | `Settings\IntegrationSettings` | 3.4 (`@since 3.4.0` of `WC_Settings_API::update_option()`, which applies `woocommerce_settings_api_sanitized_fields_{id}`); the filter, the class and `woocommerce_integrations` have no `@since` of their own, and are in 8.0.5 |
| The hooks of the classic single product page | `Frontend\ClassicGalleryInjector`, the placements | no `@since`; in the templates of 8.0.5 |
| Helpers, screens and the loop block: `is_product()`, `WC_Product`, the `woocommerce` menu and the `manage_woocommerce` capability, the `wc-settings` screen, the `wc-enhanced-select` script and the `woocommerce_admin_styles` style, the `woocommerce/product-template` block | `Frontend\Assets`, `Admin\Assets`, `Admin\ViewersPage`, `Frontend\ExplicitPlacements` | in 8.0.5, the oldest release read; no later release is needed |
| A table of WooCommerce | none: the queries read `wp_posts` and `wp_postmeta` (a product is a post), and terms are read through WordPress's own functions | |

**The minimum, 10.9, comes from the block gallery, and it is measured, not
documented.** No WooCommerce document names it; see
[the block gallery needs WooCommerce 10.9](#the-block-gallery-needs-woocommerce-109).
Every bound in the table that WooCommerce documents is at 9.6 or earlier, so
none of them binds at 10.9. The highest of those bounds is 9.6, for two things at
once: the brand taxonomy is on for every store from that release, and that
release bundles Action Scheduler 3.9.0, the first copy whose classes are clean
on PHP 8.4. Everything else in the table is documented at 8.6 or earlier.

The sources, with what each says:

- **Brands are in core from 9.4, off for most stores.** "Starting with
  WooCommerce 9.4, to be released October 21, 2024, all functionality
  previously offered by the WooCommerce Brands plugin will now be part of
  WooCommerce core" and "it will be initially disabled for all users"
  ([Introducing Brands](https://developer.woocommerce.com/2024/10/01/introducing-brands/)).
  The brands are "implemented as a custom taxonomy", and the plugin they came
  from was "previously available only as a premium plugin". In the code of 9.4.5
  and 9.5.4, `src/Internal/Brands.php` reads "Ensures that the Brands feature is
  released initially only to 5% of users" and answers
  `return ( $assignment <= 6 ); // Considering 5% of the 0-120 range.`, with
  `false` where the option `woocommerce_remote_variant_assignment` is not set.
- **Brands are on for every store from 9.6.** "Starting with WooCommerce 9.6,
  scheduled for Monday, January 20th, Brands will move out of beta and be
  automatically enabled for everyone"
  ([Enabling Brands](https://developer.woocommerce.com/2025/01/17/enabling-brands-update-for-woocommerce-9-6/)).
  The 9.6.0 changelog says "Update - Enabled Brands to all users. #53083", and
  `is_enabled()` of 9.6.4 is `return true;`. A store below 9.6 has the taxonomy
  only where it is among the 5%, or has set `woocommerce_remote_variant_assignment`
  to 6 or less. The post also names `wc_feature_woocommerce_brands_enabled`, which
  the code of 9.4.5 and 9.5.4 does not read.
  `ProductScan` asks `taxonomy_exists( 'product_brand' )` before it reads a
  brand, so a store without the taxonomy works and matches by the name of the
  product alone. A store at the minimum, 10.9, has the taxonomy; the check
  covers a plugin that has removed it. The Brands page of the documentation on
  woocommerce.com names no release.
- **Action Scheduler.** The 5.8.0 changelog says "Dev - Action Scheduler updated
  to 3.3.0. #30719", and `as_has_scheduled_action()` is documented `@since 3.3.0`
  in `packages/action-scheduler/functions.php`. The same section of the 5.8.0
  changelog lists the entry of Action Scheduler 3.3.0 itself: "Enhancement -
  Adds as_has_scheduled_action() to provide a performant way to test for
  existing actions. #645". WooCommerce guards its own calls against "an Action
  Scheduler older than 3.3.0" (11.2.0 changelog). The other
  three functions have no `@since`, and are in the copy of 8.0.5 (Action
  Scheduler 3.6.1). The 9.6.0 changelog says "Add -
  Updates the Action Scheduler library to 3.9.0. #52857", and the changelog of
  Action Scheduler 3.9.0 (`packages/action-scheduler/changelog.txt`) says
  "Improved compatibility with PHP 8.4, specifically by making implicitly
  nullable parameters explicitly nullable." Action Scheduler 3.8.2 is bundled in
  9.4 and 9.5, 3.9.0 in 9.6 and 9.7, 3.9.2 from 9.8 to 10.0, and 4.0.0 and 4.1.0
  in 11.0.0 and 11.2.0.
- **`FeaturesUtil::declare_compatibility()`.** "You will be able to remove it
  [the `class_exists` check] once the minimum supported WC version for your
  plugin goes above 7.1"
  ([High-Performance Order Storage Upgrade: FAQs](https://developer.woocommerce.com/2022/10/11/hpos-upgrade-faqs/)).
  The plugin keeps the check, which is harmless above 7.1. The
  `cart_checkout_blocks` id is the one of
  [FAQ: Cart and Checkout Blocks by Default](https://developer.woocommerce.com/2023/11/06/faq-extending-cart-and-checkout-blocks/):
  "Cart and Checkout blocks will become available as the default experience
  with the release of WooCommerce 8.3".
- **The Product Gallery block.** The 8.6.0 changelog says "Add - Add the
  Product Gallery block #43586"; the 9.4.0 and 9.6.0 changelogs still call it
  "Product Gallery (Beta)".
- **The state of the gallery block.** The 9.8.0 changelog says "Update - Migrate
  iAPI blocks to `@wordpress/interactivity` #55080", and the 9.9.0 changelog
  "Tweak - Product Gallery ( Beta ): migrates thumbnails to iAPI and simplifies
  the code. #56291" and "Dev - Remove `@woocommerce/interactivity`. Migrate
  remaining blocks to `@wordpress/interactivity` #55949". No entry of the 10.x
  changelogs names the release in which the gallery began to order its slides by
  `callbacks.toggleImageVisibility`; that release was found in the code (below).

### The block gallery needs WooCommerce 10.9

`BlockGalleryInjector` splices its slide into the gallery's list and then adds
the slide to `imageData` in the `data-wp-context` of the gallery's wrapper
(`apply_sentinel()`). Rendering the gallery block through the plugin's filters
(`render_block()` with the product set) gives:

| WooCommerce | The wrapper | The slide in the list | `imageData` |
| --- | --- | --- | --- |
| 9.6.4, 9.7.3 | `data-wc-*` directives, no `data-wp-context` | yes | no |
| 9.8.7 | `data-wp-*` directives | yes | no |
| 9.9.7, 10.0.6, 10.9.4, 11.0.1, 11.3.1 | `data-wp-*` directives | yes | yes |

`tests/integration/Frontend/BlockGalleryRenderTest.php` renders WooCommerce's
block on every leg, which installs 10.9 or later. It asserts that the slide is
in the list and that `imageData` has the slide where the position puts it.
The releases of this table below 10.9 (9.6.4 to 10.0.6) are evidence from the
measurements, not something the test holds. Where the wrapper has no `imageData`
(the first two rows), `apply_sentinel()` returns WooCommerce's markup as it is,
and does not take its fallback, the viewer below the gallery, because the slide
is already in the list.

What a browser does with the slide is a separate question, and the markup does
not answer it. It was tried in Chromium on a product with three images and a
viewer, in the positions "First image" and "Last image", on Twenty Twenty-Five
with the template of [`tests/e2e/fixtures/`](../tests/e2e/fixtures/README.md):
"Next image" was clicked until it was disabled, and on some releases "Previous
image" back to the start.

| WooCommerce | "First image" | "Last image" |
| --- | --- | --- |
| 9.6.4, 9.7.3, 9.8.7 | the first real image is shown; the slide is off to the side and is never shown | "Next image" ends on the last real image; the slide is never reached |
| 9.9.7, 10.0.6, 10.8.1 | the slide is shown on load; "Previous image" does not bring it back (tried on 10.8.1) | the slide is never reached |
| 10.9.0, 10.9.4, 11.0.1, 11.3.1 | the slide is shown on load and when "Previous image" returns to the start (tried on 11.0.1 and 11.3.1) | the slide is reached with "Next image" |

The plugin's markup contract is `data-image-id` and
`data-wp-watch="callbacks.toggleImageVisibility"`, which sets `hidden` and
`style.order` from the index in `imageData`. `callbacks.toggleImageVisibility` is
in `assets/client/blocks/woocommerce/product-gallery.js` and in
`ProductGalleryLargeImage.php` of 10.9.0, 10.9.1 and 10.9.4, and it is not in
10.0.6, 10.4.4, 10.6.2, 10.7.0 and 10.8.1. Without it the gallery moves by
scrolling: `selectImage()` of 10.0.6 scrolls the list to
`img[data-image-id="…"]`, and the slide of the plugin has no such `img`.

For this reason the plugin declares 10.9 as the minimum. It does not check the
release when it runs. A store below the minimum that has the Product Gallery
block in its single-product template gets a slide that WooCommerce's gallery does
not show reliably, in the positions "First image" and "Last image" (WooCommerce
11's default template uses the legacy gallery). The positions "Above product",
"Below product" and "Button only" do not depend on the gallery.

### What backs the minimums in CI

The integration leg `Integration (WP 7.0 / WC 10.9)` runs the suite on the three
declared minimums at once: PHP 8.3, WordPress 7.0 and the newest patch of
WooCommerce 10.9. The unit job runs on PHP 8.3 with `ext-intl` and without it.
[Which PHP CI runs on](../CONTRIBUTING.md#which-php-ci-runs-on) lists every leg
and the name GitHub shows for it.

## The API key

One class answers "what is the API key": `Settings\ApiKey`. The client factory, the
settings tab, the REST routes, the notices, the Overview and the viewer list, and
the live tests all ask it, and nothing reads the option or the constant itself.
It looks, in this order, at

1. the constant `ARKID_API_KEY` (`wp-config.php`), which keeps the key out of the
   database;
2. the setting of the connector, `arkid_catalogue_link_api_key`, which is what the
   Connectors screen saves;
3. until it has been moved, the key that an earlier build kept in the integration
   settings (`woocommerce_arkid-catalogue-link_settings`, `api_key`).

A value that is not a string is no key, and a space or line break around a pasted
key is not part of it. `source()` says which of the four answers (`constant`,
`connector`, `legacy`, `none`) the key came from, for the settings tab.

**The connector** (`Settings\Connector`, on `wp_connectors_init`) registers `arkid_catalogue_link`
with the `api_key` method, so WordPress 7.0 and later give it a card on Settings →
Connectors, register the setting, and mask the value in the REST answers of
`/wp/v2/settings` (a key goes in, and only a masked copy comes out). It names the
constant and the plugin's main file and has no `env_var_name`: WordPress would take
an environment variable of that name before the constant, and `ARKID_API_KEY` is the
variable that dotenvx, the live tests and the dev containers set for their own use,
which a site must not pick up. On a WordPress without the registry the action never
fires, and `add()` returns when it is handed anything but a `WP_Connector_Registry`.
The plugin then keeps working with the constant and the legacy copy, and nothing
else can set the key. It calls no function of WordPress that starts with an
underscore.

**What WordPress does not do** is encrypt: the value is a plain `wp_options` row
(core's own text says "stored securely", which is not so), so whoever can read the
database or a backup of it can read the key. The plugin says so in the readme, on
the settings tab and in the privacy text, and recommends the constant. The key never
appears in the HTML of a page, in a REST answer of this plugin, in a log line or in
an error message.

**Saving** is WordPress's, over REST, by an administrator (`manage_options`). The
plugin does not see the request, only the option changing: `Connector::key_changed()`
queues the full resync when the new value is not empty, and always clears the legacy copy, so that
"Remove and replace" in Connectors cannot bring the old copy back. A store manager
who may not open the screen gets the integration tab, whose key row says an
administrator must do it.

**Multisite**: the setting is a per-site option, as the settings were. Nothing changes
but the option's name. A constant in `wp-config.php` is shared by every site of the
network, as any constant is.

**Uninstall** deletes the setting from every site, and not the constant, which is not
the plugin's. See [Upgrades](#upgrades) for the move of an older key.

## The ARkid API contract

- `GET /api/ecom/embed` returns `{"data": [...]}`.
  `GET /api/ecom/embed/{id}` returns a **bare object**, not a wrapper.
- Auth is HTTP Basic. The username is always `woocommerce`; the API key is the
  password.
- Every request carries `?source=woocommerce`. The API writes that value into
  `embed_url` and `embed_code`. `viewer_url()` still sets it through
  `add_query_arg()`, which *replaces* the parameter, so a stored URL from an
  older response ends up with exactly one `source=woocommerce`. Pinned by a
  test against fixtures recorded with `?source=magento`.
- **The API also sends `embed_code`**, a ready-made `<iframe>`. It is ignored:
  ours is built on the server from the checked address, with a `referrerpolicy`,
  and with the sandbox of one constant. The `embed_code` of the recorded
  fixtures has a sandbox of its own (`allow-top-navigation`, with no limit to a
  tap), which is not the six tokens above.
- `colors` lists every colour of the product, each with a `variant_id`, its
  `rgb` and an `enabled` flag. `EmbedDto` keeps all of them in `all_colors`
  (and `shown_colors()` the enabled ones). Its `colors` property and the
  `colors` key of `to_array()` keep the legacy meaning, the colours the viewer
  shows with name and rgb only, because the picker and the block read that.
  `from_array( to_array() )` loses nothing.
- The same payload carries what editing needs, and `EmbedDto` keeps it:
  `product_id`, `variants` (the enabled variant ids in display order),
  `color_a`, `color_b`, `environment`, `can_edit`, `colors_editable` and
  `environment_editable`. Check the last three before offering a change: a
  viewer the key may not change, or whose skin fixes the look, answers a write
  with a 403 or 422.

### The client

`Client` implements `EmbedSource` and is the only thing that talks to ARkid.
Every call goes out when it is made: there is no cache, so an admin screen
always shows what ARkid says now. A **storefront request never calls any method
of it**; product pages render from the stored snapshot.

| Method | Request |
| --- | --- |
| `list_embeds()`, `get_embed( $id )` | `GET embed`, `GET embed/{id}` |
| `create_embed( EmbedInput )` | `POST embed`, JSON body, needs the key's write permission |
| `update_embed( $id, EmbedInput )` | `PUT embed/{id}`, needs the viewer's `can_edit` |
| `list_products()` | `GET product`, the catalogue products a viewer can be created for |
| `list_environments( $locale )` | `GET environment?lang=`, named in the language asked for |
| `stats( $days )` | `GET stats?days=`; 7, 30 or 90, anything else is read as 30 |

`create_embed` and `update_embed` are called by the colour dots and the "Edit
look" dialog (`PUT`), by the "Create a viewer" dialog (`POST`) and, for the page
address, by `Cron\FillEmbedderUrl` (`PUT`), always from a REST route or a
background job: a request to a storefront page calls none of them.

- **Query strings are encoded here, not by `add_query_arg()`**, which encodes
  only the query string it is handed and splices argument values in as they
  are. `source=woocommerce` always comes first and cannot be overridden.
  `days` is whitelisted, and `lang` is reduced to the two or three letters of a
  WordPress locale (`de_DE` gives `de`) or left out, so a locale can never add
  a parameter. A test pins that `de&source=magento` sends no `lang` at all.
  WordPress's two Norwegians (`nb`, `nn`) go out as they are: ARkid reads both
  as its one Norwegian, `no`, and the opt-in live contract test holds it to
  that. ARkid answers a language it does not know in English, without an
  error. The plugin sends a bare code, so it does not depend on ARkid reading
  `nb-NO` or `NO`.
- **Ids in a path** are 1 to 64 characters of `A-Za-z0-9_-` (a UUID, or the
  22-character form of viewer URLs) and are `rawurlencode`d. Anything else
  throws `NotFoundException` without a request. `product_id` and variant ids in
  a body must be UUIDs.
- **Writes** send `Content-Type: application/json` (ARkid answers 415 otherwise),
  wait up to 10 s instead of 5, and follow no redirect, which would replay the
  write as a body-less GET. The products and statistics reads also get 10 s.
  `EmbedInput` checks the rules ARkid applies to a write first and throws
  the same `ValidationException` a 422 would, so one handler serves both. Only
  fields that are set are sent; ARkid keeps the rest (or, on a create, takes
  the account's default). ARkid keeps a page URL a viewer already has, so
  `embedder_url` only ever fills an empty one.
- **What a failed answer means.** ARkid reports problems as
  `{"errors": {"field": "message"}}`.

  | Answer | Exception |
  | --- | --- |
  | 401 | `AuthException`: check the API key |
  | 403 on a read, or on a write whose `errors.auth` says "invalid API key", or without any explanation | `AuthException` |
  | 403 on a write with another explanation ("The user of this API key may not do this.", a plan limit) | `RefusedException` |
  | 402, 429 | `RefusedException`; `retry_after()` carries `Retry-After` of a 429 |
  | 422, 400 | `ValidationException` with `errors()` by field |
  | 404 | `NotFoundException`, its message names what was asked for |
  | 5xx, 405, 415, other, network error, non-JSON body | `TransportException` |

  ARkid answers a **bad key with 403**, not 401, with the body
  `{"errors": {"auth": "Missing or invalid API key."}}`, so a 403 with a
  structured body cannot simply be taken as "not the key". A
  read can only fail on the key, which makes every 403 on a read an
  `AuthException`. On a write the same 403 carries "The user of this API key
  may not do this." when the key is fine and the action is not allowed. A
  plan limit or a rate limit therefore never reads as "check your API key".
  `ErrorReplyException::errors()` holds the messages exactly as ARkid sent them
  (bounded in number of characters): escape them where they are shown.
- **Timeouts and retries.** One attempt per call. `Retry-After` is exposed, never
  waited on.

How the contract is tested — the offline schema test against recorded fixtures,
the opt-in live reads and the opt-in live writes — is in
[CONTRIBUTING.md](../CONTRIBUTING.md#the-arkid-api-contract).

### What has been checked against the live API

On 2026-12-03 the plugin's own write code (the `Client`, the REST routes, the job
that sends the page address, and the admin screens in a browser) was run against
`catalogue.arkid.app` with ARkid's public test key. For that key ARkid answers
with sample data and stores nothing, so a **write is answered but cannot be
read afterwards**: what was checked is that ARkid accepts what the plugin sends
and that the plugin reads what ARkid answers, not that a change is kept. The page
address of that run was a permalink of the test site, `localhost:8888`. The plugin
no longer sends such an address, so the live tests now put the shop at
`https://shop.example` for the job.

- **Taken as sent**: `POST embed` (a viewer from a catalogue product, 201),
  `PUT embed/{id}` of the look (`color_a`, `color_b`, `environment`, `variants`)
  and of `embedder_url`, `{}` as a no-op, and a page address that a viewer has is
  kept. A write must be JSON: anything else is a 415, which the client reads as a
  failure. Every form of viewer id that the plugin lets through, in a path, is one
  that ARkid reads.
- **Refused as the client reads it**: 422 by field (`color_a`, `color_b`,
  `environment` with the list of valid ones, `variants`, `embedder_url`, an
  unknown field, `product_id`), 404 for an id that is unknown or not a UUID.
- **The plugin's own check and ARkid's agree.** 108 values were sent to ARkid and
  to `EmbedInput`: colours, environments, page addresses (scheme, space, 510 and
  511 characters, with multibyte ones), names (255 and 256), lists of colours and
  products. Where one refuses, the other does, except where only ARkid can know
  (an environment that does not exist, a colour that is not the product's); the
  routes check those against ARkid's own lists before they write.
- **Not checked**: 403 "may not do this", 402, 429 and a skin that fixes a look
  (nothing in the sample data provokes them), a rejected key (the proxy of the
  sandbox signs every request with the public test key), and that a write is
  stored.
  The plugin's reading of these answers is tested against stubs only.

The tests are described in [CONTRIBUTING.md](../CONTRIBUTING.md#writes-against-the-live-api).

## What the plugin says it sends

The "External services" section of `readme.txt` is the plugin's public statement
of what it sends to ARkid (WordPress.org and the WooCommerce Marketplace publish
it), so it is held to the code by tests rather than by review:

- `tests/phpunit/ExternalServicesTest.php` runs every public method of `Client`
  against a recording stub and compares what went out with the section: the
  endpoints (the backticked `` `GET embed/{id}` `` bullets), the query parameters,
  the fields of a write against the constructor of `EmbedInput`, that only `POST`
  and `PUT` carry a body, the user name and `User-Agent`, that no key or page
  address is in a URL, and that every `*.arkid.app` host named in `includes/` or
  `src/` is in the section. It also fails when any file but `Api/Client.php` makes
  an outbound request, and when a script names an address to call. It holds the
  readme to the lengths WordPress.org shows (2,500 words for the Description tab,
  which the External services and Source code sections count toward).
- `tests/integration/ExternalServicesRequestsTest.php` is the "when": a table of
  moments (a screen opened, a link, an unlink, a create, a product saved, the
  daily refresh, the page address) with the requests each makes, that none of the
  moments that queue the page address sends one from a shop on `localhost`, a
  loopback address, a port or a user name, and the check that without an API key
  none of them asks ARkid anything. A screen that starts
  asking for more fails there, and the section's "when a request is made" list is
  to be changed with it.

What a visitor's browser sends is not the plugin's to test: the viewer loads from
ARkid, and the section only says so.

What the plugin decides is whether the browser loads it at all. The viewer reports
its use to ARkid (`/api/stat`: loaded, viewed, interacted, AR, errors) and has no
switch to stop that, so WordPress.org's review asked that it wait for the
visitor's consent unless the site owner chooses otherwise (guidelines 7 and 9).
`Options::require_consent()` is therefore on until a saved `no` turns it off,
and `Frontend\Consent` fails closed without the WP Consent API: the positions, the
blocks and the shortcode then show nothing to anyone. That would leave a fresh
store's product pages empty without a word, so `Consent::hides_every_viewer()`
is read by the consent field of the settings, which says so, and by
`Admin\SetupSteps`, which keeps "Choose where viewers appear" to do, with the way
out, until the merchant has installed the WP Consent API or turned the gate off.
That keeps the checklist on the Overview, which hides it once every step is done.
The integration tests of the storefront run as a store that turned it off
(`TestCase::load_viewers_without_consent()`), and the e2e and store-asset sites
are seeded the same way; the tests of the gate turn it on, or take it out.

`Admin\PrivacyPolicy` gives the same facts to WordPress's own privacy tools, as
suggested text under Settings → Privacy → Policy Guide
(`wp_add_privacy_policy_content()`, which WordPress only accepts on `admin_init`).
The paragraphs for the person who writes the policy are marked, and the sentences to
copy are marked, in WordPress's classes. It is in English only on purpose: it is a
statement of law as much as of fact, and a translation should be read by ARkid's data
protection contact first; when one has been, the sentences go through `__()` and the
translations are added. `PrivacyPolicyTest` holds the hosts, the retention period and
the links to the readme.

## Upgrades

`Migrations\Migrator` runs on `init` (priority 5) on every kind of request. It reads
the version the site last stored (`arkid_catalogue_link_db_version`); when that
differs from the code's, it takes a lock (an `add_option()` row, so that two requests
cannot both run it), runs every step in `STEPS` whose version is higher than the
stored one, and stores the code's version. A step is named for the release that needs
it and must be safe to run twice: a request that dies before the version is written
runs it again. A site that skips releases still gets every step in between. A fresh
install, whose stored version is empty, gets all of them, and so ends in the same state
as an upgrade: the version stored, nothing left of the old cache and one sweep queued
(which finds no product on a new site).

| Step | What it does |
| --- | --- |
| `1.0.0` | Removes the transients, index and lock of the cache that 0.2.x kept, and queues a full sweep. The sweep replaces a snapshot that 0.2.x left describing another viewer. It also asks ARkid about each linked product, which stores the link status (`_arkid_embed_status`) and, when the site asks for it, the page address, neither of which older data has. It moves the API key from the integration settings to the setting of the connector (`ApiKey::migrate_legacy()`): copied only when the setting is empty, and cleared from the old place only once the copy reads back, so a key that was chosen in Connectors stays and a write that failed loses nothing. |

A sweep is `Cron\RefreshEmbeds::schedule_full_resync()`, which asks for one only
when none is waiting, so a migration and a changed key that ask together do not queue
it twice. Nothing the migrator does calls ARkid itself: the sweep is Action
Scheduler's, in the background.

A site that stored `1.0.0` from an earlier build of this tree does not run the step
again, because its stored version is the code's. A product of it that was linked
before the link status existed gets one from the daily sweep, within a day. To run the
step on such a site at once, delete the stored version and load any page:
`wp option delete arkid_catalogue_link_db_version`. Deactivating and activating the
plugin does not do it, since neither hook reads or writes the version. Such a site
still works: `ApiKey` falls back to the key of the integration settings, which saving
a key in Connectors clears. The same command moves it.

## Block themes: two contracts that are easy to get wrong

### "Below product" placement

Block themes never hook the data tabs onto
`woocommerce_after_single_product_summary`. The tabs are the
`woocommerce/product-details` block, and WooCommerce's
`SingleProductTemplateCompatibility` maps that action to `position => after` on
that same block — so the classic priority-5 callback would be buffered and
injected *below* the tabs and reviews.

`Renderer` therefore prepends to the block instead, using **two** hooks:

- `render_block` @ **5** only *claims* the block (`note_product_details_block`).
- `render_block_woocommerce/product-details` @ **20** does the prepending.

Why not just prepend at priority 5? WooCommerce puts two callbacks on
`render_block` at priority 10: `BlockTypesController::add_data_attributes`,
which stamps `data-block-name` onto the **first tag in the content**, and then
`inject_hooks`. Prepending ahead of the stamper moves `data-block-name` off
WooCommerce's wrapper and onto ours. There is no integer priority between the
two, so the work happens on the block-specific filter, which core applies after
every generic `render_block` callback.

The latch is keyed on **product ID**, not a boolean, so a request that renders
several products still gets one viewer each.

### The injected gallery slide

WooCommerce's `callbacks.toggleImageVisibility` reads `data-image-id` off the
element it is bound to, finds that value in `imageData`, and sets the slide's
`hidden` and — crucially — `style.order` from its index. A slide without that
attribute is never ordered, so it sorts to the front of the flex container no
matter what `imageData` says.

So the injected `<li>` carries `data-image-id` and `data-wp-watch`, and
`apply_sentinel()` also fixes up `selectedImageId`, `isDisabledPrevious` and
`isDisabledNext`. WooCommerce derives all of them from the selected image's
index, and adding a slide changes both the index and the length; without the
fix-up `isDisabledNext` stayed `true` on a one-image product and the viewer was
unreachable.

`selectedImageId` must always name a member of `imageData`, or the store's
`imageIndex` getter returns -1 and prev/next stop moving entirely.

`append_thumbnail()` is an **intentional no-op**. WooCommerce 11 renders
thumbnails as `<div class="…__scrollable">`, not a `<ul>`, and the store bails
cleanly when a slide has no thumbnail, so the slide stays reachable through
next/previous.

## Known limitations

- **A picture on a host that is not one of the three is not shown.** ARkid can
  answer a viewer or a catalogue product with a picture on another host, and then
  none of it is shown: its name and its viewer still show, and the picture stays
  out of wp-admin and of the product page. The same holds if ARkid
  moves its pictures to a new host: they all vanish until `Url::THUMBNAIL_HOSTS`
  names it, which is a release (the readme and the privacy text name the hosts
  from the constant, and `ExternalServicesTest` and `PrivacyPolicyTest` fail until
  they say so). There is no filter on purpose. The live contract test notices a
  move.
- **The privacy policy text is in English only.** The words of a legal text are
  not for a machine translation. A translation needs the approval of ARkid's data
  protection contact, and then it is `__()` and a `.po` entry like any other string
  (`bin/i18n.js` lets a string cited only from that file stay empty until then).
  The other strings added in December 2026 are machine translations that no native
  speaker has read; the header of each .po file says so.
- **A viewer is created in ARkid with no idempotency key.** The dialog never
  creates twice when the link fails, and a press is one request, but an answer that
  does not arrive (the browser or the network goes away just after ARkid has
  saved it) leaves a viewer the plugin does not know. It shows in the viewer list
  as one that is not linked, and the next try makes another. ARkid's API offers no
  way to tell the two apart before the answer, so the dialog says that the viewer
  may exist and sends the person to the viewer list before a second try; it cannot
  check for them.
- **The plan limit is not known in advance.** The plugin has not seen ARkid's
  answer for a plan that has no room; it reads a 402 (or a 403 with words) as
  such, shows what ARkid says as text and creates nothing. The wording of that
  text is ARkid's.
- **A staging copy that was not told it is one is a production site.** WordPress
  has no other way to know, and "Product page address" is off until it is asked for.
  A copy on `localhost` or on a port sends nothing anyway, but one at a public name
  (`staging.example.com`) does.
- **The link dialog's dropdown leans on a private method of selectWoo.**
  `alignDropdown()` (`src/admin/viewer-picker.js`) wraps `_positionDropdown` of
  the select2 instance that WooCommerce bundles, to correct a `top` that selectWoo
  works out from the page. It measures instead of assuming, so a selectWoo that
  fixes `top` itself leaves the dropdown where it is, and one that has no such
  method leaves the dropdown as selectWoo placed it (under the field of a dialog
  only by luck). The browser spec "picks a viewer from the dropdown inside the
  dialog" is what tells. The fix is needed over the whole range the plugin
  declares: WooCommerce 10.9.4 (the newest patch of `WC requires at least`),
  11.0.1 and 11.3.1 ship the same `selectWoo.js`, byte for byte (the same
  checksum), and so do 9.6.4 and 10.0.6. In that file `_positionDropdown`
  subtracts the parent's offset from `left` only. selectWoo has
  no option for where a dropdown opens other than `dropdownParent`, so a public
  way to the same result would be a non-modal dialog (no focus trap, no Escape) or
  an own dropdown; neither is better than a measured correction that is tested.
- **Variation switching on the block gallery drops the viewer slide.**
  WooCommerce rebuilds `imageData` from the variation's images. This is not
  fixable from outside: WooCommerce's `isValidImageId` is
  `typeof id === 'number' && Number.isInteger(id) && id > 0`, and our sentinel is
  negative by necessity (WooCommerce itself uses `-1` for "no images"); any
  positive sentinel could collide with a real attachment ID. It needs an
  upstream extension point. The `above_product`, `below_product` and
  `button_only` positions are unaffected. Also documented in the readme FAQ.
- **The block gallery has no default browser coverage.** WooCommerce 11's
  default single-product template uses the *legacy* gallery, so
  `ClassicGalleryInjector` is what runs and `BlockGalleryInjector` never fires
  on a default install. [`tests/e2e/fixtures/`](../tests/e2e/fixtures/README.md)
  holds a template override that exercises it. No spec uses it; the browser
  results of [the block gallery needs WooCommerce
  10.9](#the-block-gallery-needs-woocommerce-109) were measured by hand with it.
