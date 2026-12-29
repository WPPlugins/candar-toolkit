=== Candar Toolkit ===
Contributors: candarteknoloji
Tags: theme companion, settings, blocks, catalog, security
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Companion plugin for Candar themes: settings screens, blocks, page sections, catalog tools, security, legal pages and demo content.

== Description ==

Candar Toolkit adds the editing screens and site features that Candar themes use. The theme describes its screens, fields and blocks in a definition file; the plugin draws the screens, stores the values and gives them back to the theme. The look stays in the theme.

Everything is free. There is no "Pro" version, no account, no tracking and no ads.

= With a Candar theme =

* A "Candar" admin menu with the theme's settings screens, split into tabs
* Friendly fields: icon picker with search, in-page color palette, media picker, lists you can sort by drag and drop, section lists you can show, hide and reorder, managed name lists that rename everywhere at once
* Saving a screen without changes leaves the stored values exactly as they were
* The theme's blocks: preview exactly as on the site, settings in the sidebar, click an item in the preview to edit, duplicate, delete or move it, drag items to reorder
* Page contents: edit the sections of any page from one list (show, hide, reorder, add); the same blocks are edited in the block editor
* Page layouts as block patterns, "Reset to layout" that keeps your texts, reset screens to the theme defaults with one undo
* Content types of the theme (for example services) with tabbed fields
* Candar > Customize: links that open each section of the theme in Appearance > Customize (logo, colors, fonts, layout); the settings stay in the Customizer with its live preview.
* Demo content (Appearance > Candar Demo Import): the theme's sample pages, products, menus, settings, logo, fonts, a contact form (in Fluent Forms or WPForms, if one of them is active) and legal pages in one click, imported in small steps with a progress bar; everything the demo adds is marked and can be removed again, and the settings it changed are restored

= With any theme =

These work with every theme, Candar or not (Candar menu, at the end):

* Company details: legal name, address, registry and tax numbers, contact; used by the legal pages and the imprint table
* Legal pages: KVKK notice, cookie policy, privacy notice, imprint and disclaimer written from templates in the site language (Turkish or English) with your company details; statuses show pages edited by hand and pages whose settings changed; the imprint and cookie tables stay up to date by themselves; footer links for themes
* Cookie consent: a light banner and choices dialog without inline scripts, Google Analytics 4 loaded only after consent, or a bridge to the Complianz plugin
* Security: no WordPress version, PHP version header or user names for visitors (pages, feeds, REST API, sitemaps, oEmbed); security headers, HSTS and Content Security Policy; failed login limit, email-only login, one error message, application passwords, XML-RPC and comments switches; protective .htaccess rules on Apache and LiteSpeed, tested after writing; a status tab that checks the site the way a visitor sees it
* Fonts: upload WOFF2 files for your theme; WordPress automatic typography off (characters stay as typed)
* Icons: your own icons from Font Awesome or small PNG, WebP or SVG images (SVG files are cleaned when uploaded)
* Search: grouped results (products with exact SKU matches first, pages including their block texts, posts) and a length limit on every search query

= SEO =

The plugin is not an SEO plugin: titles, meta descriptions, Open Graph, sitemaps and structured data such as Organization or BreadcrumbList are left to an SEO plugin of your choice (for example Rank Math). Candar Toolkit only adds what such plugins cannot know: short product category addresses, noindex on filtered and sorted product lists and on the compare page, and FAQPage data from the FAQ block.

= For theme developers =

The theme connects with `add_theme_support( 'candar-toolkit', array( 'format' => 1, 'definition' => ... ) )` and reads values with functions such as `candar_toolkit_get()`, `candar_toolkit_text()`, `candar_toolkit_rows()` and `candar_toolkit_sections()`. The theme keeps working when the plugin is not active.

= Languages =

The plugin is written in English. Translations, Turkish included, come from translate.wordpress.org.

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the `candar-toolkit` folder to `/wp-content/plugins/`.
2. Activate it. With a Candar theme active, the "Candar" menu appears in the admin.

== Frequently Asked Questions ==

= Does it work without a Candar theme? =

Yes. Screens that belong to a theme are not shown; the common modules work with any theme.

= What happens if I deactivate the plugin? =

Nothing is deleted. The theme still opens and shows its default design; the stored settings come back when the plugin is activated again.

= Can I turn the plugin off without deactivating it? =

Add `define( 'CANDAR_TOOLKIT_DISABLE', true );` to wp-config.php. The plugin then does nothing.

== External services ==

The demo content screen (Appearance > Candar Demo Import) connects to candarteknoloji.com, the site of the theme author, to download the demo content of the active Candar theme.

* When: only after you click "Show the available demo" and "Import demo content" on that screen. Nothing is requested when the plugin is activated or when the screen is opened.
* What is requested: `https://candarteknoloji.com/candar-demos/<theme>/manifest.json` (the list of demos), the preview image, the demo file and its images from the same folder. All requests are made by the site's server; the administrator's browser never connects to candarteknoloji.com (the preview image is shown from the downloaded copy).
* What is sent: the theme name (in the address) and, in the user agent, the theme version and the Candar Toolkit version. The site address, user data and content are not sent. As with any download, candarteknoloji.com sees the IP address of the site's server.
* Privacy policy: https://candarteknoloji.com/privacy-policy/

Google Analytics 4 (optional, off by default). If you enter a measurement ID in Candar > Legal pages > Cookie consent, the visitor's browser loads `https://www.googletagmanager.com/gtag/js` and sends usage data to Google, but only after the visitor accepts analytics cookies in the consent banner. Without an ID nothing is sent.

* Google Analytics Terms of Service: https://marketingplatform.google.com/about/analytics/terms/us/
* Google Privacy Policy: https://policies.google.com/privacy

== Screenshots ==

1. Theme settings in the Candar menu, in tabs, with fields anyone can use.
2. The sections of a page in one list: show, hide, reorder or add.
3. Click an item in the block preview to edit, move, duplicate or delete it.
4. Product fields in WooCommerce: series, model code, card features, key features and specifications.
5. Catalog settings: prices and currency, stock, badges, compare, filters and short addresses.
6. Attribute filters with live counts on a category page (Candar Store Pyramid theme).
7. Compare up to four products of the same category (Candar Store Pyramid theme).
8. Legal pages written from your company details, with their status.
9. Cookie banner; analytics loads only after consent.
10. Security settings with safe defaults and a status check.
11. Icon picker with search, used by every icon field.
12. Demo content in one click, with a report of what was added.

== Changelog ==

= 1.0.9 =
* Demo import: the preview image is downloaded by the site's server together with the demo list and shown from that copy; the administrator's browser never connects to candarteknoloji.com. The consent text says so.
* FAQ schema reads reusable patterns only when they are published and not password-protected, the same rule WordPress uses to display them.

= 1.0.8 =
* The post picker in the settings screens returns only posts the user can see: published posts, and drafts, private or password-protected posts only when the user can edit them.
* Form fields and address parameters are read by separate helpers; form fields only after a verified nonce.

= 1.0.7 =
* Form data is read only after the nonce of the request has been verified; nonce and permission checks are separate steps.
* Page contents opens only pages the user can edit.
* The search index keeps one text per post, written when that post changes. Missing texts are filled in small batches in the admin and by WP-Cron; a visitor's search never builds the index.

= 1.0.6 =
* Request values and nonces are sanitized as soon as they are read.
* Category redirects keep only sanitized query arguments.
* The Candar menu sits below Settings.
* Notices about the theme definition appear only on Candar screens, Themes and Plugins; the demo notice only on Themes.
* The filter index table is marked as installed only after it really exists.
* The security status check reports a feed or home page that could not be loaded.

= 1.0.5 =
* Tested with WordPress 7.2.
* Translations are no longer bundled; they come from translate.wordpress.org.
* The Candar admin menu uses the Candar Toolkit icon.

= 1.0.4 =
* Plugin URI points to the plugin page: https://candarteknoloji.com/plugins/candar-toolkit/
* Block editor: list fields in the block settings panel (such as slider slides) no longer run past the panel edge; the copy and delete buttons of each row are visible again.

= 1.0.3 =
* Demo import: the progress bar moves (striped fill and a light sweep) while a step runs; it stays still when the import ends or stops, and for visitors who prefer reduced motion.

= 1.0.2 =
* The demo screen is now called Appearance > Candar Demo Import.

= 1.0.1 =
* Candar > Guide: the theme's guide and Candar Toolkit's own sections on one page.
* Candar > Customize: links that open each section of the theme in Appearance > Customize.
* Demo content: Customizer settings (logo, fonts), legal pages, and a contact form in Fluent Forms or WPForms.
* Login with email address only is now off by default.

= 1.0.0 =
* First version (in development): theme definition, settings screen engine with every field type; blocks, block editor, page contents, layouts, shared sections list, reset to defaults, content types; product catalog (catalog mode, prices, stock, badges, product fields, category filters, compare, short category addresses); FAQ schema; demo content import and removal (content, settings, Customizer settings such as the logo, legal pages); common modules: company details, legal pages and cookie consent, security, fonts and typography, icons, grouped search.

== Upgrade Notice ==

= 1.0.9 =
Review fixes: the demo preview no longer loads in the browser from candarteknoloji.com; unpublished patterns are not read for the FAQ schema.

= 1.0.8 =
Review fix: the post picker checks access to each result.

= 1.0.7 =
Review fixes: nonce checks before reading form data, page permission on Page contents, and a search index that is never rebuilt during a visitor's request.

= 1.0.6 =
Review fixes: input sanitizing, menu position and notices.

= 1.0.5 =
Tested with WordPress 7.2. Translations now come from translate.wordpress.org.

= 1.0.4 =
List fields in the block settings panel fit the panel again.

= 1.0.3 =
Animated progress bar on the demo import screen.

= 1.0.2 =
The demo screen is renamed to Candar Demo Import.

= 1.0.1 =
Guide and Customize screens; the demo also sets the logo, fonts, contact form and legal pages.

= 1.0.0 =
First version.

== Third party resources ==

* Font Awesome Free 7.3.1 (https://fontawesome.com), used in the icon picker on admin screens. Icons: CC BY 4.0. Fonts: SIL OFL 1.1. Code: MIT. See assets/vendor/fontawesome/LICENSE.txt.
