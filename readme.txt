=== ARkid Catalogue Link ===
Contributors: arkid
Tags: 3d, ar, augmented-reality, woocommerce, product-viewer
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.3
WC requires at least: 10.9
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Show interactive 3D and AR viewers from your ARkid catalogue on WooCommerce product pages. Pick one per product, no code needed.

== Description ==

**Let shoppers turn the product around, change its colour and place it in their own room.**

ARkid Catalogue Link puts interactive 3D and augmented-reality (AR) viewers from [ARkid Catalogue](https://arkid.app/catalogue/) on your WooCommerce product pages. ARkid Catalogue is a platform for 3D and AR models of baby and juvenile products, signed off by the brands that make them. Pick a viewer from your catalogue on the product edit screen, choose where it appears, and it is live.

= What your shoppers get =

* A 3D viewer they can turn and zoom, with colour and variant options where the model offers them.
* Augmented reality on supported phones and tablets: shoppers place the product in their own room, with no app to install.
* A viewer that loads from ARkid's servers, so the models do not weigh on your hosting. Inline viewers are lazy-loaded; a viewer in a modal only loads when it is opened.

= What you get as a merchant =

* **Pick from your live catalogue** on every product: a searchable picker with each viewer's thumbnail, number, brand, type and colours, a brand filter, and the viewers whose names match the product first, under "Suggested". It always reads the current catalogue, never a cached copy.
* **Positions**: first image, last image (opens in a modal), above or below the product, a standalone button (labelled "See in 3D & AR" unless you change it, in an outline or in your theme's button style), or none, when you place the viewer yourself. Set a site default and override it per product.
* **Both product galleries**: the classic FlexSlider gallery and WooCommerce's block-based product gallery, on classic and block themes alike.
* **A product viewer block and a shortcode** that put the viewer of the product on display anywhere: in a block theme's template, a product loop, a description or a page builder, as the viewer or as a button that opens it or scrolls to it. A position never shows a second copy. A second block embeds any viewer on any page or post.
* **An Overview** under WooCommerce → ARkid Overview: how your viewers were used in the last 7, 30 or 90 days (impressions, interactions and AR sessions, each with its change from the period before), a trend, your busiest viewers, catalogue brands and products you have no viewer of yet, how many of your products show a viewer, what needs a look, and the three steps from install to a viewer.
* **A viewer list** under WooCommerce → ARkid Viewers: which products show each viewer, its colours (hidden ones are struck through), its interactions in the last 30 days and who changed it last. Filter, search, sort and page it, and preview a viewer without leaving wp-admin. Each viewer links to its editor and analytics in ARkid.
* **ARkid on your Products list**: a column with each product's viewer (thumbnail, name, colours, a preview and the state of the link) or, for a product without one, the viewer or catalogue product whose name matches it. Views with counts, next to Published and Drafts, and dropdowns narrow the list to products with a viewer, without one, with a match available, that need attention, or that show one viewer. Names are compared on your server.
* **Link, change and unlink a viewer from the Products list**: "Link viewer", "Change viewer" and "Unlink viewer" in each product's row actions, without opening the product. A dialog starts on the viewer the product's name matches, and a notice after each change has an Undo.
* **Change how a viewer looks without leaving wp-admin.** The colour dots in the viewer list, the Products list and the product edit screen are buttons: click one to show or hide that colour, saved to ARkid after your last click. "Edit look" opens a dialog for the colours, the two background colours and the environment, with the viewer beside it. A viewer is shared, so a change applies to every product that shows it.
* **Create a viewer without leaving WordPress**: pick a model from ARkid's catalogue, set its look and confirm. It can count against your ARkid plan.
* **Product pages make no API calls.** Each product stores its own viewer link, so your shop keeps working even if ARkid is unreachable. A daily background job keeps those links in step with your catalogue.
* **One clear message when something is wrong with your API key**, the same on the settings, the Overview, the viewer list, the Products list and the product edit screen: what is wrong, a link to Settings → Connectors, where to find your key and ARkid's support address. The plugin's settings also show whether the key is connected.
* **Your API key is never sent to your visitors.** It is kept under Settings → Connectors, or in `wp-config.php` as `ARKID_API_KEY`, and no screen, REST answer or log of the plugin shows it. Viewers are browsed and linked in wp-admin through the plugin's own REST endpoints, restricted to store managers (and, for linking and for changing a viewer's look, to whoever the `arkid_catalogue_link_write_capability` filter allows).
* **Visitor consent first**: "Require visitor consent" is on until you turn it off. The viewer is left out for visitors who have not granted marketing consent through the WP Consent API plugin, and without that plugin nobody sees it. See the FAQ.

= What you need =

An ARkid Catalogue account and its API key. The plugin is free; ARkid Catalogue is a separate service from ARkid Technologies GmbH with a free plan (currently up to 10,000 views a month and 10 products) and paid plans that scale with views. See [ARkid pricing](https://arkid.app/pricing/). Creating a viewer from the plugin is the same operation as creating one in ARkid, so it can count against your plan. To get started, [request a free account](https://catalogue.arkid.app/register): ARkid reviews each request and emails you when your account is ready.

= How it works =

1. Install and activate the plugin, then enter your API key under Settings → Connectors → ARkid.
2. Edit a product, pick a viewer in the "ARkid Catalogue Link" box and, if you like, a position for this product.
3. Update the product and open it on your storefront.

== External services ==

This plugin connects to ARkid Catalogue, a service operated by ARkid Technologies GmbH (Austria), to read and change the viewers in your ARkid account and to show them to your visitors. It asks ARkid for anything only once an API key is set, and it shows a viewer to your visitors only on the products and pages where you have placed one. It makes three kinds of request.

**1. The ARkid Catalogue API, from your server (catalogue.arkid.app)**

Your server makes these requests to `https://catalogue.arkid.app/api/ecom/`, never your visitors' browsers, and never when a product page is shown:

* `GET embed` and `GET embed/{id}`: your viewers, all or one.
* `PUT embed/{id}`: changes a viewer, only what you changed: the colours it shows (`variants`), its two background colours (`color_a`, `color_b`) and its environment (`environment`). With "Product page address" on (it is off), it also sends a product page's address (`embedder_url`).
* `POST embed`: creates a viewer from a product of ARkid's catalogue: the product (`product_id`), its look (the fields above) and the note "Created via WooCommerce extension" (`name`). It can count against your ARkid plan.
* `GET product` and `GET product/{id}`: the products of ARkid's catalogue that a viewer can be made of.
* `GET environment`: the environments a viewer can be set to, named in the language (`lang`, as in `de`) of your profile in WordPress.
* `GET stats`: your viewing statistics for the last 7, 30 or 90 days (`days`): impressions, interactions and AR sessions, how long viewers were used, how often each viewer was interacted with, and the brands and newest products of ARkid's catalogue.

Sent with each request: your API key (as the password of an HTTP Basic login whose user name is `woocommerce`), `source=woocommerce` and a User-Agent naming the plugin and its version, plus what is named above. As with any request, your server's IP address is visible to ARkid. No customer data, order data or product data is sent, and neither is your site's address, except the one case below. The names of your products are compared with your viewers and the catalogue on your own server and are not sent.

The one case: with "Product page address" on, the permalink of a published product page is sent in the background as the page address of a viewer that has none, from a production site only (`WP_ENVIRONMENT_TYPE`), not on localhost or with a port. ARkid keeps the first address and uses it for the viewer's QR code, and, if you turn on colour detection for that viewer in ARkid, ARkid reads that page to match the viewer's colours to the colours the page offers.

A request is made, by someone who may manage the shop, when:

* WooCommerce → ARkid Overview is opened: the viewers, the statistics of the period you chose (and of the last 30 days if you chose another), and the catalogue's products, to count the products that may have a viewer.
* WooCommerce → ARkid Viewers is opened: the viewers and the statistics of the last 30 days.
* Products → All Products is opened: the viewers and the catalogue's products, to show each product's viewer and find the names that match. Its link dialog asks for the brands of your viewers and, as you search, for the viewers. Linking or changing a viewer asks for it. Unlinking asks ARkid nothing.
* WooCommerce → Settings → Integration → ARkid Catalogue Link is opened with a key set: the viewers, to say whether the key is connected.
* A product is opened, saved or searched in the picker: its viewer (if it has one), the viewers for the picker's brand filter and search, and the viewer chosen on save.
* "Add viewer" or "Create new viewer" is opened: the catalogue's products, the one you choose and the environments. Creating asks for that product, and the environments if you chose one, and creates the viewer; from the Products list it is then linked.
* A colour dot is clicked (a moment after the last click): the viewer, then the change. "Edit look" asks for the viewer and the environments, and saving asks again and sends the change.
* A post or page with the "ARkid Catalogue Link" block is edited: the viewers, and again as you search.
* Once a day in the background, once after an update that needs it, and once after a new key is saved in Connectors, for each product with a viewer: that viewer. With "Product page address" on, a link or that refresh also queues the page address.

**2. The ARkid viewer, from your visitors' browsers (catalogue.arkid.app)**

The viewer is an iframe loaded from catalogue.arkid.app on your product pages, in the modal, and in the blocks and the shortcode. It is also loaded inside wp-admin: in the block editor; when you click "Preview" on WooCommerce → ARkid Viewers, on Products → All Products or on the product edit screen (nothing loads until you click); and beside the form of "Edit look", for the viewer you are editing. In those cases editors' browsers contact ARkid too. When it loads, the visitor's browser contacts ARkid directly, and the viewer downloads its 3D model files and textures from cloud.arkid.app. According to [ARkid's viewer privacy notice](https://arkid.app/viewer-privacy/), ARkid receives at least the visitor's IP address, browser and operating system, display resolution, the viewer requested, the website it was requested from, and the time of the request. The viewer also reports usage events to ARkid (for example that it loaded or was viewed, how long loading took, whether and for how long AR was used, and errors), together with the browser language and whether the device has touch or AR support. ARkid uses this data to deliver the viewer and to give you aggregate view statistics. ARkid states that the viewer sets no cookies and stores no identifiers on the visitor's device. The viewer shows a small "3D by ARkid" credit that links to https://arkid.app/.

Under ARkid's viewer privacy notice, you as the site operator are the controller for this usage measurement and ARkid acts as your processor under a data processing agreement (Art. 28 GDPR). ARkid keeps raw request logs for at most 14 months, for billing verification and security.

When a visitor starts AR on a phone or tablet, the viewer hands the model to the browser's WebXR support or to the device's own AR viewer (Google Scene Viewer on Android, Apple Quick Look on iOS), which uses the camera and is provided by Google or Apple. The viewer can also show a QR code that opens it on a phone.

None of this happens before the visitor consents, unless you choose otherwise: "Require visitor consent" is on until you turn it off, and it needs the WP Consent API plugin. The plugin leaves the viewer, its preview images and its modal out of the page for visitors who have not granted marketing consent, and without that plugin no visitor sees a viewer. Turn it off only if you ask for consent another way. Consent is checked when the page is built; the FAQ says what that means for page caching.

**3. Preview images (cloud.arkid.app)**

Each viewer has a preview image served from ARkid's content delivery network at cloud.arkid.app, which also serves the viewer's 3D model files (see 2 above). The preview image is shown in wp-admin (the picker, the viewer list, the Overview, the product edit screen, the Products list and the dialog that creates a viewer) and on product pages where a viewer sits in the gallery. The Overview and the dialog that creates a viewer also show the logos of brands and the pictures of products of ARkid's catalogue, which ARkid serves from the same address; they are shown as pictures and nothing more. A picture is loaded only over https and only from cloud.arkid.app, catalogue.arkid.app or arkid.app: an address on any other host is left out, and nothing is requested from it. Requesting a picture discloses the requester's IP address, browser and the address of your site to its host, as any image request does. That host is ARkid.

* Terms of use: [arkid.app/terms](https://arkid.app/terms/). This covers ARkid's website; your use of ARkid Catalogue itself is governed by the agreement between you and ARkid Technologies GmbH.
* Privacy policy: [arkid.app/privacy](https://arkid.app/privacy/)
* Viewer privacy notice (what visitors' browsers send): [arkid.app/viewer-privacy](https://arkid.app/viewer-privacy/)

== Source code ==

The plugin's JavaScript and CSS are compiled and minified in the `build/` folder. The human-readable source is in `src/` of the public repository at https://github.com/ARkid-Studio/arkid-woocommerce-plugin and can be rebuilt with Node.js 24 and npm:

`npm ci --ignore-scripts && npm run build`

The PHP in `includes/` is not compiled. The `vendor/` folder holds only the Composer autoloader (`composer install --no-dev --optimize-autoloader`); the plugin bundles no third-party libraries.

== Installation ==

You need an ARkid Catalogue account first; the Description tab explains how to get one.

1. Install the plugin from Plugins → Add New (search for "ARkid Catalogue Link"), or upload the zip via Plugins → Add New → Upload Plugin, or extract it into `/wp-content/plugins/arkid-catalogue-link/`.
2. Activate the plugin via the WordPress Plugins screen. WooCommerce must be active.
3. Enter your API key, from your [ARkid developer settings](https://catalogue.arkid.app/settings/developer), under Settings → Connectors → ARkid (click "Set up"). Or define it in `wp-config.php`, which keeps it out of the database: `define( 'ARKID_API_KEY', 'your key' );`. WooCommerce → Settings → Integration → ARkid Catalogue Link says where the key is kept and whether ARkid accepts it.
4. Edit any product and pick a viewer from the "ARkid Catalogue Link" meta box, or open WooCommerce → ARkid Overview to see which products may have a viewer.
5. Decide how visitors consent. "Require visitor consent" is on until you turn it off, and visitors see a viewer only once they have granted marketing consent through the [WP Consent API](https://wordpress.org/plugins/wp-consent-api/) plugin. Install it with a consent banner that supports it, or, if you ask for consent another way or do not need to, turn the setting off under WooCommerce → Settings → Integration → ARkid Catalogue Link. Until you do one or the other, no visitor sees a viewer.

== Frequently Asked Questions ==

= Do I need an ARkid account? =

Yes. The viewers come from your ARkid Catalogue account, and the plugin connects to it with your API key. [Request a free account](https://catalogue.arkid.app/register); ARkid reviews each request and emails you when it is ready.

= What does it cost? =

The plugin is free. ARkid Catalogue has a free plan (currently up to 10,000 views a month and 10 products) and paid plans that scale with views. Current plans are on [arkid.app/pricing](https://arkid.app/pricing/).

= Where do I find my API key? =

Sign in to ARkid Catalogue and open your developer settings at [catalogue.arkid.app/settings/developer](https://catalogue.arkid.app/settings/developer). If you cannot find it there, write to support@arkid.app.

= Where do I put my API key, and how is it stored? =

Under Settings → Connectors → ARkid (WordPress 7.0 or later; click "Set up"). Only an administrator can open that screen. WordPress stores the key in your database, in the options table, as plain text, and shows it masked: whoever can read your database, or a backup of it, can read the key. To keep it out of the database, define it in `wp-config.php` instead, and it is used before any saved key:

`define( 'ARKID_API_KEY', 'your key' );`

The plugin does not read an environment variable of that name. WooCommerce → Settings → Integration → ARkid Catalogue Link says where the key of your site is kept and whether ARkid accepts it, and has a link to the Connectors screen, but it has no field for the key. A key that an earlier development build had saved in those settings keeps working until you save a key on the Connectors screen, and an update from a version before 1.0.0 moves it there for you. On a multisite network, each site has its own key, unless the constant is defined for the whole network.

= What does the Overview show? =

Under WooCommerce → ARkid Overview: the number of times your viewers were shown (impressions), interacted with (turned or zoomed) and opened in AR in the last 7, 30 or 90 days, each with its change from the period of the same length before it ("No data for the period before" when there was nothing to compare with), and the average time a shopper spends with a viewer and in an AR session. The trend draws one of the three at a time, with the period before as a dashed line, and has the same numbers as a table. "Top viewers" are the viewers of your account with the most interactions. "Brands without a viewer" are brands of ARkid's catalogue that you have no viewer of: "Find products" searches your Products list for the brand. "Latest products" are the newest products of the catalogue, and whether you have made a viewer of them.

"Coverage" counts the products of your shop that show a viewer on their page, and how many more have a name that matches a viewer or a product of ARkid's catalogue ("possible matches": nothing is linked until you do it, see "What do the ARkid column and views on the Products list mean?"). "Needs attention" lists the products whose viewer their page cannot show, the viewers that had no interactions in the last 30 days, and the viewers that no product shows, each with the list that shows them.

The figures come from ARkid when you open the page, nothing is kept between visits, and a failure is left out and said so: if ARkid cannot give the statistics the page still shows what your own shop knows. Only your own account's data is shown, and none of it is a link: the names, numbers and pictures from ARkid are text and images.

= What does "Check your API key" mean? =

ARkid did not accept the API key of the plugin: it is wrong, or it was changed or revoked. Copy it again from your [ARkid developer settings](https://catalogue.arkid.app/settings/developer) into Settings → Connectors → ARkid (or, if you keep it in `wp-config.php`, into the constant `ARKID_API_KEY`). The notice says the same on every ARkid screen and has the links to do it. If the key is right, write to support@arkid.app. Product pages keep showing the viewers that were synced before, because they never ask ARkid.

= What do the filters of the viewer list mean? =

Under WooCommerce → ARkid Viewers, "Live on a product" lists the viewers that are selected on at least one of your products (drafts and private products count, and are marked, but not products in the trash), and "Not linked" the ones that are not selected anywhere. "No interactions, 30 days" lists the viewers that nobody interacted with (turned, zoomed or opened in AR) in the last 30 days, which includes viewers nobody has opened at all. The counts come from ARkid's statistics; if ARkid cannot be reached for them, the list says so and leaves that filter and the "Interactions" column out rather than showing zeros. "Total views" counts all views since the viewer was created.

= What do the ARkid column and views on the Products list mean? =

Under Products → All Products, the "ARkid" column shows the viewer a product has: its thumbnail, number, brand and name (click it to preview), its colours, and in words whether the link is in order. "Linked" means the product page shows the viewer. "Not synced yet" means it shows nothing yet, and "Unknown viewer" (or "Viewer missing", which is what it says while ARkid cannot be asked) means your ARkid account does not have the viewer any more: it was deleted, or your API key belongs to another account. The next question has the details.

A product without a viewer is compared with the viewers of your account and with ARkid's catalogue by its title (and its brand, if you use WooCommerce's brands). If one matches closely, the column says "Match available" and suggests it. The plugin never links a viewer by itself: choose "Link viewer" in the row's actions (or click the suggestion, which opens the same dialog), or open the product and choose it there. If your account may not link viewers, the suggestion opens the product instead.

The views next to Published and Drafts are "With viewer", "Without viewer", "Match available" and "Needs attention" (links that show nothing, or to a viewer your account does not list). The dropdowns above the list filter by the same, and by one viewer. The first three counts are exact. "Match available" compares the first 2,000 products without a viewer, in the order of their IDs, and shows a plus after the count when your shop has more. If ARkid cannot be reached, the list is shown as usual with a notice, the column shows what is stored for each product, and "Match available" is left out. Names are matched with the same rules as in ARkid's Shopify app: accents and capitals do not matter, and a word counts as the same as a longer word that starts with it.

= How do I link a viewer from the Products list? =

Hover over a product's row under Products → All Products and choose "Link viewer" (or "Change viewer", if it has one). A dialog opens with the picker: if the product has no viewer yet and one matches its name, that one is already chosen; search, narrow by brand, pick another, and confirm. "Unlink viewer" takes the viewer off at once. Either way a notice tells you what happened and has an "Undo" that puts the product back as it was. Unlinking keeps the product's position override, as it does on the product edit screen.

= How do I change the colours or the environment of a viewer? =

Click a colour dot under WooCommerce → ARkid Viewers, in the ARkid column of Products → All Products, or under the picker on a product's edit screen: the colour is shown or hidden at once and saved to ARkid after a pause in your clicks, and put back with a notice if ARkid refuses it. A viewer always shows at least one colour. For more, choose "Edit look" next to a viewer: a dialog with the colours to show, the two background colours (as `#rrggbb` or `#rgb`) and the environment, and the viewer beside it, which loads again after you save. Only what you changed is sent. A viewer is shared by every product that shows it, so the change applies to all of them, and it is a change in your ARkid account: it also shows in ARkid's own app. If your API key may not change a viewer, or its design fixes some of these, the dots are plain pictures and the dialog shows them without letting you change them; you can still link the viewer to products.

= How do I create a viewer? =

Under WooCommerce → ARkid Viewers (or the Overview) choose "Add viewer". To make one for a product, choose "Create new viewer" under the picker on its edit screen, or in the dialog that "Link viewer" opens on the Products list. Choose a type (a product, an experience or assembly instructions: a type of which your account has no models is greyed out), a brand and a model; the model your product's name matches is chosen already, and the others it matches are offered above. Set the colours to show, the background colours and the environment, as in "Edit look" (a model whose design fixes some of them shows them and does not let you change them), choose "Continue", read what will be made and choose "Create viewer". The viewer is made in your ARkid account under the note "Created via WooCommerce extension", and is also there in the ARkid app. From the Products list it is linked to the product at once, with a notice that has an Undo (which unlinks it and leaves the viewer in your account). From the product edit screen it is chosen in the picker and linked when you update the product.

= Does creating a viewer cost anything? =

It can count against your ARkid plan, exactly as creating one in ARkid does (it is the same operation); the plugin does not know your plan, so the dialog says so before it creates anything, and shows what ARkid says if it refuses (for example that your plan has no room). Nothing is created in that case. See [arkid.app/pricing](https://arkid.app/pricing/).

= A viewer was created but is not linked to my product. What now? =

Open "Create new viewer" for the same product again, in the same browser tab: the dialog finds the viewer it made and offers "Link viewer", and "Create another viewer" only if you ask for it. If you left the product edit screen without updating the product, the dialog offers "Use this viewer". A viewer that the plugin forgot (another browser, a closed tab) is in WooCommerce → ARkid Viewers under "Not linked", and you can pick it for the product like any other.

= The dialog says the viewer may have been created. What now? =

The request to create the viewer went out and no answer you can trust came back (it timed out, ARkid answered with an error, or the connection dropped). ARkid may have made the viewer anyway, and a second try would make another one, which counts again against your plan. Open WooCommerce → ARkid Viewers first: a viewer that was made is there, under "Not linked", and you can link it to your product like any other. If it is not there, create it again.

= What does "Product page address" do? =

It is a setting under WooCommerce → Settings → Integration → ARkid Catalogue Link, and it is off. When it is on, the address of a published product page (without a password) is sent to the viewer that product shows, once, in the background, if the viewer has no page address in ARkid yet and your API key may change it. ARkid keeps the first address it gets, so a viewer on several products keeps the first page, and it uses it to open that page from the viewer's QR code. If you also turn on the detection of colours for that viewer in ARkid, ARkid reads the page to show the colours the page offers. It is the only thing the plugin sends that is the address of your site, and it asks ARkid for the viewer again before it sends it. A link you make and the daily refresh queue it. Nothing is sent from a site that WordPress does not take for a production site: on a copy of your shop for staging or development set `WP_ENVIRONMENT_TYPE` (to `staging`, `development` or `local`), or an address that is gone tomorrow could be sent to your live ARkid account. For the same reason no address on `localhost` (or on a name that ends in `.localhost`, or a loopback address such as `127.0.0.1`) is sent, and none with a port, such as `https://example.com:8443`, or with a user name or password. A failure is written to WooCommerce → Status → Logs (source `arkid-catalogue-link`) and does not stop anything else. `arkid_catalogue_link_embedder_url_environments` changes which environment types may send it.

= Who can change a product's viewer? =

Store managers (the `manage_woocommerce` capability) who may also edit the product. Everyone else who can edit the product sees its viewer, read-only, in the "ARkid Catalogue Link" box. Changing how a viewer looks (see the next question) and creating a viewer need the same capability, but not the right to edit any one product, because a viewer is shared and is made before it is linked. A site that wants it stricter (administrators only, say) can change the capability with the `arkid_catalogue_link_write_capability` filter:

`add_filter( 'arkid_catalogue_link_write_capability', fn() => 'manage_options' );`

= Why doesn't my viewer show up on the product page? =

Check "Require visitor consent" under WooCommerce → Settings → Integration → ARkid Catalogue Link. It is on until you turn it off, and while it is on a visitor sees the viewer only after granting marketing consent through the WP Consent API plugin. Without that plugin nobody does: the setting and the "Set up ARkid" checklist on that page and on the Overview say so.

Check that WooCommerce's "Coming soon" mode is off: WooCommerce → Settings → Site visibility must be set to Live. While "Coming soon" is on, every storefront URL is replaced with a placeholder.

The "ARkid Catalogue Link" box on the product edit screen says what is wrong with a selected viewer:

* "This viewer no longer exists in your ARkid account" — ARkid does not have it (it was deleted, or your API key belongs to another account). It will not come back by itself unless you restore it in ARkid. Pick another viewer or remove it.
* "This viewer has not been synced from ARkid yet" — the plugin has a viewer selected but has not been able to fetch its details, usually a wrong API key or a temporary connection problem. The plugin retries in the background, and the viewer appears once the connection succeeds.
* "Check your API key" — ARkid did not accept the key, so the viewer could not be checked just now. The notice links to Settings → Connectors and to where the key is found. The product page keeps showing the last synced viewer.
* "ARkid could not be reached, so this viewer could not be checked just now" — the product page keeps showing the last synced viewer. It is a connection problem or an outage on ARkid's side; try again later.

= Can I use this on a block theme? =

Yes. The classic FlexSlider gallery is supported, and so is the
`woocommerce/product-gallery` block. The positions "Above product", "Below
product" and "Button only" do not depend on the gallery. If a theme or a future
WooCommerce release changes the block gallery's markup beyond what the plugin
recognises, the viewer is rendered directly below the gallery rather than
disappearing. The classic gallery has no such fallback: if a theme replaces its
markup, the "First image" and "Last image" positions may show nothing, and
"Above product", "Below product" or "Button only" is the safe choice.

= How do I show a viewer somewhere other than a product page? =

Add the "ARkid Catalogue Link" block in the block editor on any page or post and pick a viewer.

= How do I put the viewer of a product where I want it? =

Add the "ARkid product viewer" block to a block theme's template (Appearance → Editor → Templates → Single Product, say), to a template part, to a product loop or to a post, or put `[arkid_viewer]` in a product's description, a page builder or a widget. Both show the viewer of the product the page is about, from what the product stores, so they make no API call, and a product without a viewer shows nothing. Choose how it appears: the viewer itself, a button that opens it in the modal, or a button that scrolls to the next viewer on the page (it is shown only when there is one).

The block takes WordPress's own colour, typography, spacing, border and alignment settings, and an anchor, and its button text can be its own or the one of the settings. The shortcode takes `product="123"` (a product by its ID, instead of the one on display), `mode="inline"`, `"button"` or `"scroll"`, and `label="Text"`, as in `[arkid_viewer mode="button" label="See it in your room"]`. Both leave out the viewer for a visitor who has not consented when "Require visitor consent" is on, as the positions do.

= Will the viewer show twice if I use the block and a position? =

No. A position stands down for a product whose viewer the block or the shortcode shows: when the block theme's template (or a template part, pattern or synced pattern in it) has the block outside a product loop, when the product's description or short description has the block or the shortcode, and when one has already been shown. Every position stands down, not only the one in the same place as the block, so a product has its viewer from the block or the shortcode, or from a position, not from both. A button that scrolls to the next viewer is no viewer, so it leaves the position alone. Where the plugin cannot see (a shortcode printed by a theme file, a widget), choose the position "None" in the settings, or for one product: it shows nothing by itself.

= How do I change the look of the button? =

"Button style", in WooCommerce → Settings → Integration → ARkid Catalogue Link, is "Outline" (the plugin's thin outline, and the default) or "Theme button" (your theme's button style, like the Add to cart button). It applies to the "Button only" position and to the buttons of the block and the shortcode. The block also has its own colours, border (and so its corner radius), spacing, text size and alignment in the editor. The outline's radius and padding are CSS custom properties, `--arkid-catalogue-link-button-radius` and `--arkid-catalogue-link-button-padding`, that your theme can set.

= Does it slow down my product pages? =

Product pages make no API calls: each product stores its own viewer link. The viewer itself loads from ARkid. Inline viewers are lazy-loaded, and a viewer in a modal only loads when a visitor opens it.

= Does the viewer set cookies, and what about consent? =

ARkid states that the viewer sets no cookies and stores no identifiers on the visitor's device. It does load from ARkid's servers, so the visitor's IP address reaches ARkid, and it reports to ARkid how it is used; the "External services" part of the Description tab lists what is sent. So the plugin asks for consent first: "Require visitor consent" is on until you turn it off. It needs the WP Consent API plugin and a consent banner that supports it, and without them no visitor sees a viewer. It applies to the positions, the blocks and the shortcode. Turn it off only if you ask for consent another way or do not need to; the viewer then loads for every visitor. Consent is checked when the page is built, so if a caching plugin serves your product pages, make it vary on the consent cookie (`wp_consent_marketing`) or exclude those pages.

= What is the viewer's frame allowed to do? =

The viewer is shown in a frame that the browser sandboxes, and the plugin gives it only the permissions the viewer uses: to run its scripts and keep its own origin (catalogue.arkid.app, never your site's), to open a link in a new tab or window that is no longer sandboxed, to start a download and, only after a tap or click, to take the visitor's tab on to another page, as the buy button of a viewer does. It cannot submit a form. The previews in wp-admin have the same permissions.

= Where is the privacy text for the viewer? =

Under Settings → Privacy → Policy Guide, WordPress lists what each plugin suggests you say. This plugin adds a section about the 3D and AR viewer: what ARkid receives when a visitor sees it, who is responsible, AR, consent, and the plugin's own connection to ARkid. Check it against your shop and have the person responsible for data protection on your site approve it. It is in English only, for now, because it is a legal text: a translation should be read by ARkid's data protection contact before it is shown.

= Does the viewer show ARkid branding? =

Yes. The viewer shows a small "3D by ARkid" credit that links to arkid.app. It is part of the viewer, which ARkid serves; the plugin has no setting for it.

= What happens to my data if I uninstall? =

The API key (the setting of the ARkid connector, not a constant in `wp-config.php`), the plugin's settings and its scheduled jobs are removed, and so
are the page size and column choices that users made in Screen Options on the
viewers list. The viewer chosen for each product is deliberately kept, so
reinstalling restores every product's viewer without you re-picking them. On a
multisite network the settings and jobs are removed for every site.

= Does it work with variable products? =

Yes, but on the block-based gallery the viewer slide is reset when a visitor
switches variation, because WooCommerce rebuilds the gallery from the
variation's own images. The "Above product", "Below product" and "Button only"
positions are unaffected.

= Where do I get support? =

For the plugin, use the support forum on WordPress.org. For questions about your ARkid account or catalogue, write to support@arkid.app.

== Screenshots ==

1. Picking a viewer from your ARkid catalogue on the product edit screen.
2. The 3D viewer below the product on the storefront, with colour options and an AR button.
3. The same viewer opened in a modal from the product gallery.
4. Integration settings: where the API key is kept and whether ARkid accepts it, default viewer position, button text and consent gating.
5. The ARkid Viewers list: where each viewer is shown, its colours and interactions, with a preview and links into ARkid.
6. The ARkid Overview: your impressions, interactions and AR sessions with their trend, how many products show a viewer, and your busiest viewers.
7. The ARkid column on the Products list: each product's viewer, its colours and whether the link is in order, with views for products with and without a viewer.
8. Edit look: choose the colours a viewer shows, its background colours and its environment, with the viewer as it is saved beside the form.
9. Create a viewer from the ARkid catalogue without leaving WordPress: choose a model and its colours, then create it.

== Changelog ==

= 1.0.0 =
* Initial release.
* Change: "Require visitor consent" is on until you turn it off, because the viewer reports to ARkid how it is used. Without the WP Consent API plugin no visitor sees a viewer, and the setting and the "Set up ARkid" checklist say so.
* Tweak: The notice that asks for the API key, on the Plugins screen and the Products list, can be dismissed, for good, by each person who sees it.
* New: The "ARkid product viewer" block shows the viewer of the product the page is about, wherever a block theme's template, a template part, a product loop or a post puts it: the viewer itself, a button that opens it in the modal, or a button that scrolls to the next viewer on the page. In the editor it is a placeholder that asks ARkid for nothing. Its colour, typography, spacing, border and alignment settings are WordPress's own, and they style the button.
* New: The `[arkid_viewer]` shortcode, for classic content, widgets and page builders, with `product`, `mode` and `label`. It shows what the block shows. Like the block and every position it makes no API call, and it asks for the visitor's consent when "Require visitor consent" is on.
* New: The position "None", as the site default or for one product, shows nothing by itself, for a store that places its viewers with the block or the shortcode.
* New: The setting "Button style": "Outline" (the default, as before) or "Theme button", which gives the standalone button the classes of WooCommerce's and the block themes' buttons. The outline's radius and padding are CSS custom properties.
* Tweak: A position stands down for a product whose viewer the block or the shortcode already shows, or will show (in the block theme's template or in the product's description), so that the viewer is not shown twice.
* Tweak: The storefront script loads as the block or the shortcode renders, so that a button in a template or a product loop opens the viewer. It no longer resets the padding, border and background of the standalone button, which a theme's button style needs.
* New: Create a viewer from the ARkid catalogue without leaving WordPress. "Add viewer" on the viewer list and the Overview, "Create new viewer" on the product edit screen and in the Products list's link dialog open a dialog for a type, a brand and a model (the one the product's name matches first), the look of "Edit look", and a confirmation that says a viewer can count against your ARkid plan. The viewer is made under the note "Created via WooCommerce extension" and linked at once from the Products list, or chosen in the picker and linked when the product is updated. A viewer that was made and could not be linked is remembered for the product and linked on the next try, and never made again. If the answer to the create is lost (a timeout, an error from ARkid, an error page), the dialog says that the viewer may have been created and to look in WooCommerce → ARkid Viewers before a second try, and does not say "try again". What ARkid says (a plan with no room, a refused colour) is shown as plain text.
* New: Routes to list the catalogue and read one of its products, and to create a viewer (`arkid-catalogue-link/v1/catalogue`, `catalogue/{id}` and `embeds` with POST). `arkid_catalogue_link_write_capability` also decides who may create a viewer.
* New: The setting "Product page address" (off by default) sends the address of a published product page to a viewer that has no page address yet, once, in the background, from a production site only, and not for an address on localhost or with a port. A failure goes to WooCommerce's log. The External services section says what is sent and what ARkid uses it for.
* Tweak: The Overview loads the dialogs of the viewer list (for whoever may change viewers), for its "Add viewer" button. Nothing of them is on the page until the button is pressed.
* New: The colour dots of the viewer list, the Products list and the product edit screen are buttons for whoever may change viewers: a click shows or hides the colour at once and saves it to ARkid after a pause of 800 ms in the clicks, one request at a time. If ARkid refuses it the colours are put back and a notice says so; a viewer always shows at least one colour; what is waiting is sent as you leave the page; and every row that shows the same viewer changes together.
* New: "Edit look" in the viewer list, the Products list and the product edit screen opens a dialog, made with WordPress's own components, for a viewer's colours, background colours and environment (in groups, in your language), with the viewer beside it. Only what you change is sent. A viewer your API key may not change, or a field its design fixes, is shown and cannot be changed.
* New: Routes to change a viewer's look and to list the environments (`arkid-catalogue-link/v1/embeds/{id}` with POST, PUT or PATCH, and `environments`), which keep the API key on your server and check what a viewer allows before they ask ARkid.
* Tweak: `arkid_catalogue_link_write_capability` also decides who may change how a viewer looks. Changing a viewer needs no right to edit any one product, since a viewer is shared by every product that shows it.
* Tweak: The plugin now also sends changes to ARkid, when you change a viewer's look. The External services section says what is sent.
* Tweak: A page that was left open for a day renews its REST nonce and sends the request again, instead of failing, for the link actions of the Products list as well.
* Tweak: A page that has been open for hours renews its REST nonce before it can expire, on the first click, key press or return to the tab, so that a colour change you make as you leave the page is not lost to an expired one.
* New: WooCommerce → ARkid Overview, next to the viewers list: your impressions, interactions and AR sessions for the last 7, 30 or 90 days with their change from the period before, the average interaction and AR time, a trend you can switch between the three (drawn without a chart library, with a text summary and the numbers as a table), your busiest viewers, the brands without a viewer (with a link into the Products list search) and the newest products of the ARkid catalogue.
* New: The Overview shows how far your shop is: how many products show a viewer against how many more may have one (a possible match is never counted as live), and what needs attention (products whose viewer the page cannot show, viewers without interactions in 30 days, viewers no product shows), each linking to the list that shows it.
* New: The three steps from install to a viewer on a product page, as a checklist on the Overview and on the settings tab.
* New: The settings tab says whether the API key is connected (with the number of viewers), rejected or not reachable, and links to where the key is found and to ARkid's support.
* New: One notice for a missing or rejected API key ("Check your API key", with Open Connectors, Get your API key and Contact ARkid support) on the Overview, the viewers list, the Products list and the product edit screen, in place of the hand-written messages of each.
* New: The plugin's row on the Plugins screen links to the Overview as well as to the settings and the viewers list. The viewers list keeps its address (`admin.php?page=arkid-viewers`).
* New: The API key is kept on WordPress's Connectors screen (Settings → Connectors → ARkid, WordPress 7.0 and later), where WordPress masks it in its REST answers, or in `wp-config.php` as the constant `ARKID_API_KEY`. The integration settings have no field for it: they say where the key is kept and whether ARkid accepts it. WordPress stores a key saved on its screen in the database as plain text; the constant keeps it out. The plugin does not read an environment variable. A key saved by an earlier development build in the integration settings keeps working. An update from a version before 1.0.0 moves it to Connectors, and so does saving a key there.
* Tweak: The product edit screen tells a rejected API key from ARkid being unreachable; before, one message said "could not be reached, or it did not accept the API key".
* Tweak: The settings tab asks ARkid for the viewers of the key when it is opened, to say whether it is connected. A new key saved on the Connectors screen queues a re-sync of the products in the background.
* Tweak: The Overview asks ARkid for the viewers, the statistics and the catalogue's products when it is opened. Product pages still never do.
* New: "Link viewer", "Change viewer" and "Unlink viewer" in the row actions of Products → All Products. A dialog with the viewer picker opens, started on the viewer the product has or, for a product without one, the viewer its name matches. Unlinking needs no confirmation and keeps the product's position override. A notice after each change is announced to screen readers and has an Undo that links what was there before.
* New: The viewer picker shows each viewer's thumbnail, number, brand, type and colours, lists the viewers whose names match the product, and the other viewers of the catalogue product of the viewer it has, first under a "Suggested" badge, and has a brand filter. The picker of the ARkid block has a search from six viewers on.
* New: The `arkid_catalogue_link_write_capability` filter (default `manage_woocommerce`) says who may link, change and unlink viewers, in the product edit screen, the Products list and the plugin's REST routes.
* Tweak: Someone who may edit a product but not write its viewer link (without `manage_woocommerce`, or without the capability the filter chose) now sees the product's viewer read-only in the product edit screen, and saving the product leaves it as it is. Before, saving the product could change it.
* Tweak: The product edit screen asks ARkid for the brands of your viewers when it is opened, for the picker's brand filter.
* Tweak: The ARkid block no longer loads an empty front-end script.
* Tweak: Every frame that shows the viewer (inline, in the modal, the previews in wp-admin and the preview of "Edit look") has the sandbox that ARkid sets on its own embed code: its scripts and its own origin, new tabs and windows that are not sandboxed, downloads and, only after a tap or click, the visitor's tab, as a buy button needs. Forms are no longer allowed, which the viewer does not use. A host that sets `data-iframe-sandbox` on the modal can narrow the list, never widen it.
* Fix: Removing a viewer from a product no longer discards the product's position override.
* Fix: The "Button text" setting no longer claims to label the last-image modal button. It labels the standalone "Button only" trigger, as it always did.
* Fix: The viewers list sorts by product and brand without regard to case or accents, and numbers in names by value, instead of putting every capital letter before every lower-case one.
* Fix: The viewer picker search no longer misses non-ASCII names (for example German, Danish, Polish or Japanese brands) and matches every word of the query across brand, product and note, so "felix learning" finds "Felix - Learning Tower". This holds on a server without PHP's mbstring extension too.
* Fix: A viewer that was deleted in ARkid is no longer reported on the product edit screen as "not synced yet" with the promise that it will appear once the connection succeeds. The screen now says that the viewer no longer exists in your ARkid account, and tells that apart from ARkid being unreachable.
* New: The viewers list shows which products each viewer is shown on (the first three, then "+N more", which opens the Products list narrowed to that viewer's products), the colours of each viewer, the interactions of the last 30 days, the total views, and when and by whom each viewer was last changed.
* New: The viewers list has views for "Live on a product", "Not linked" and "No interactions, 30 days" with their counts, a search box, type and brand filters, and pages. "Viewers per page" and the columns to show are in Screen Options. On a phone the table collapses to the product column.
* New: A viewer can be previewed in a dialog from the viewers list and from the product edit screen. The viewer loads only when you click Preview.
* New: The colours of a viewer are shown as dots in the viewers list, under the selected viewer on the product edit screen and in the picker's results. A colour the viewer hides is struck through.
* New: An "ARkid" column on Products → All Products shows each product's viewer (thumbnail, name, colours, a preview) and the state of its link in words, or, for a product without a viewer, the viewer or catalogue product whose name matches it. Names are compared on your server by the rules of ARkid's Shopify matcher, and are not sent to ARkid.
* New: The Products list has views with counts (With viewer, Without viewer, Match available, Needs attention) and dropdowns that filter by them and by one viewer. If ARkid cannot be reached the list is shown as usual, with a notice.
* Tweak: The Products list asks ARkid for the viewers and for the catalogue's products when it is opened. Product pages still never do.
* Tweak: The links, thumbnails and previews of the viewers list only use https addresses from ARkid.
* Tweak: The connection to ARkid creates and changes viewers ("Add viewer", "Edit look" and the colour dots), and reads the catalogue's products, the available environments and your viewing statistics.
* Tweak: The suggestion in the ARkid column of the Products list is a button that opens the row's "Link viewer" dialog, for whoever may link viewers.
* Tweak: The notice that no API key is set shows on the Plugins and Products lists only, instead of on every admin screen. The plugin's own screens and the product edit screen say it themselves.
* Tweak: Pictures from ARkid (the thumbnails of viewers, the logos of brands and the pictures of catalogue products) are only used from https addresses on cloud.arkid.app, catalogue.arkid.app or arkid.app, when they are read from the plugin's own storage as well as when they are fetched. A picture on any other host is left out.
* Tweak: Messages about what ARkid answered are translated and, where ARkid gave its own words, they are shown as plain text.
* Tweak: The plugin no longer follows redirects of ARkid's API, so that the API key is only ever sent to the address it was set for.
* Tweak: A viewer's address is checked once more when the viewer is shown: a link with a user name or a host that is not ARkid's is not used.
* Fix: Deactivating the plugin also cancels the background tasks that fill in a linked viewer's address.
* Fix: The viewers list says that your ARkid account has no viewers, and where to make one, instead of telling you to add one in ARkid's own catalogue.
* New: Suggested text for your privacy policy under Settings → Privacy → Policy Guide: what the viewer sends to ARkid when a visitor sees it, who is responsible, AR, consent and the plugin's connection to ARkid. It is in English only.
* Tweak: The External services section lists every request the plugin makes to ARkid, with what it sends and when. Tests compare it with the code, so a release that sends more fails until the section says so.
* Tweak: When a site is updated from a version before 1.0.0, the products that already have a viewer are checked against ARkid once, in the background, so that a viewer ARkid no longer has is flagged in the Products list and the Overview at once, not at the next daily check.
* Tweak: The strings added since the plugin's first translations are now translated into the eight languages it ships in: German, Spanish, Italian, Japanese, Korean, Dutch and Chinese (simplified and traditional, each written for its readers). They are machine translations that no native speaker has read yet. The suggested privacy text stays in English.
* Tweak: The plugin needs PHP 8.3 or later (before: 8.1) and WooCommerce 10.9 or later (before: 8.0). WordPress 7.0 is still the lowest WordPress. WordPress itself recommends PHP 8.3.
