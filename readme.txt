=== Affiliate & External Products for WooCommerce: Where to Buy, Prices & New Tab ===
Contributors: wpcodefactory, anbinder, karzin, omardabbas
Tags: affiliate, external product, where to buy, affiliate links, new tab
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.8.1
License: GNU General Public License v3.0
License URI: http://www.gnu.org/licenses/gpl-3.0.html

List every shop that sells your affiliate products, with its price, so shoppers pick where to buy while your store stays open.

== Description ==

Affiliate & External Products is for review sites, affiliate stores and authors who send shoppers to other shops. On WooCommerce's External/Affiliate products, list every shop that sells the product, each with its own link and, if you like, its own price and currency. Shoppers see where to buy, pick a shop, and the partner shop opens in a new tab while your store stays open behind it.

Everything below is in the free plugin, on as many products and shops as you need.

= Where to buy, on every affiliate product =

* **One row per shop.** Shop name, the link to the product at that shop, and the button text. Leave the text empty and the button says "Buy at" and the shop name. No codes or special format to learn.
* **Price and currency per shop (optional).** Show PeakGear UK at 129 GBP and Basecamp Store at 139 USD on the same product, with an optional "prices checked on" date.
* **Saved shops.** Set up a shop once with its tracking tag, then paste a link to it on any product and its name and tag are added. When the partner changes your tag, change it once under Saved shops, then review and update every product that still has the old tag in one step.
* **Checked when you save.** Empty rows are skipped and a link that would not work is marked with a plain reason, so shoppers never get a button that goes nowhere.
* **Ready on new products.** The editor shows as soon as you choose External/Affiliate product.
* **See and move shops in bulk.** A Shops column in the Products list, and shop columns in the WooCommerce product CSV importer and exporter.
* Shops you added in older versions of the plugin show as rows and keep working.

= What shoppers see =

* **Buttons or a list with prices.** Pick the layout that suits your theme.
* **Everywhere your products show:** product pages, shop and category lists, block themes and the Product Collection block, the [products] shortcode, related products and upsells. Lists show the first shop and a "More shops" link, or every shop if you prefer.
* **Where to buy block and shortcode** for posts and pages, so the shop list sits right inside your review.
* **New tab.** Partner shops open in a new tab, for the whole store or per product. Screen reader users hear that the link opens a new tab.
* Built for phones and keyboards: compact rows on small screens, real buttons and links in tab order.

= Paid links, marked =

* **Mark links as paid.** Adds rel="sponsored" to partner links, the way Google asks sites to mark paid links, and noopener.
* **Paid link note (optional).** A short line next to the shops, in your own words, with the Amazon Associates statement as a ready choice. You choose the wording that fits your country and your partner programs.

= Currency, said plainly =

* Show affiliate prices in the partner shop's currency: for all affiliate products, per product or per shop.
* The currency is a label. Prices are not converted: type each price as the partner shop shows it.
* Your own products, cart and checkout always stay in your store currency.

= AI help with WPFactory AI credits (optional) =

AI is off until an administrator connects. Create a free WPFactory AI account with your email and a 6-digit code and get 100 free credits a month on a live site. Every AI button shows its cost in credits before you click, and nothing is saved until you accept it.

* **Find shops with AI.** Searches the web for other shops that sell this exact product and suggests rows to add. Your saved shops add your tracking tag. It never suggests a price for an Amazon link.
* **Write with AI.** A short description, pros and cons and key specs from your own notes and the partner page you linked, in your store's language, as a draft you edit. It does not copy the partner's text or invent specs or prices.
* **Name with AI.** Fills in shop names and button text ("PeakGear UK", "Buy at PeakGear UK") from the links, in your store's language.
* **Write the paid link note.** Two or three short choices in your store's language.

Tracking parameters are removed from links before anything is sent, and no customer or order data is ever sent.

= What Pro adds =

Everything above stays free. The [Pro version](https://wpfactory.com/item/advanced-external-products-for-woocommerce/) adds:

* **Dropdown layout.** Shoppers pick a shop from one compact list showing each shop's name and price, then go straight to that shop's own link.
* **Click counts per shop** with a report: see which shops shoppers pick, per product and per shop. Counted on your own site, with no personal data and no cookies. Links stay direct.
* **Weekly link check.** Every shop link is checked in the background, a few at a time, with a list of broken links and "Find the new page with AI" to replace a dead link in one click.
* **Shops on products you sell yourself.** Show partner shops under "Also available at" on your own products, always or only when your product is out of stock.
* **Visitor country picks the first shop.** Give a shop its countries and visitors from there see it first, for example Amazon US for the US and Amazon UK for the UK. Optionally hide shops meant for other countries.
* **Shops per variation.** Give each size or colour its own shops, shown instead of Add to cart or only while that variation is out of stock.

AI credits work the same way in the free and Pro versions.

== External services ==

The plugin works without outside services. The AI features are optional and connect to one only when you turn them on:

This plugin can use WPFactory AI (https://ai.wpfactory.com), a service by WPFactory, for its AI features, paid with WPFactory credits. Nothing is sent until a site administrator connects the site on the AI Credits screen with an email address and a 6-digit code sent to it. When connecting, the site address and that email address are sent. After that, the text of each AI request the plugin makes is sent when a user starts it; WPFactory AI passes it to Anthropic, its AI provider, to produce the answer. WPFactory AI keeps only numbers about each request (tokens, credits, time), never its content. Terms: https://wpfactory.com/terms-conditions/#wpfactory-ai Privacy: https://wpfactory.com/privacy-policy/#wpfactory-ai

For Find shops and Write with AI, the AI may search the web and open the partner shop page you linked.

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the plugin folder to `/wp-content/plugins/`.
2. Activate it. WooCommerce must be active.
3. Open an External/Affiliate product and add your shops in the Where to buy tab. Settings are in the WPFactory menu, under Affiliate & External Products.

== Frequently Asked Questions ==

= Which products does it work on? =
WooCommerce's External/Affiliate products, as many as you have, with as many shops per product as you need.

= Do I need an affiliate disclosure? =
Many countries and partner programs ask for a clear note that a link is paid, for example the US FTC and the Amazon Associates program. The plugin can show a short paid link note next to the shops and offers the Amazon Associates statement as a ready choice. The wording is yours to choose: the plugin does not give legal advice and cannot tell you whether a text is enough for your country or program.

= What does rel="sponsored" do? =
It tells search engines that a link is paid. Google asks sites in affiliate programs to mark their affiliate links this way. New stores start with "Mark links as paid" on. Stores that update from an older version see a notice to turn it on with one click, and can change it any time in the settings. It also adds noopener to those links.

= Can I show Amazon prices? =
The Amazon Associates program allows Amazon prices only when they come from Amazon's own API or from content Amazon serves. This plugin does not fetch prices from Amazon, so leave the price empty on Amazon rows. The editor reminds you when a link goes to Amazon, and Find shops with AI never suggests an Amazon price. Please check Amazon's current rules for your country.

= Does it convert prices into another currency? =
No. The currency is a label: it changes the currency sign next to the price, not the amount. Type each price as the partner shop shows it. Your own products, cart and checkout stay in your store currency. If you need real conversion, use a currency switcher plugin.

= How does the new tab work? =
Turn it on for the whole store or set it per product. It covers product pages, shop and category lists, blocks and the Where to buy block. Screen reader users hear that the link opens a new tab. Some themes print their own buy link (for example a sticky buy bar); those links follow the theme.

= I used the old "Extra product URLs" box. What happens when I update? =
Every shop you typed shows as a row in the new editor and keeps showing on your store, and every setting keeps its value. Shop lists keep showing every shop, and paid link marking stays off until you turn it on. A few fixes change what shoppers see on purpose, for example the header cart now always shows your store currency. They are listed in the changelog.

= Can I import shops from a CSV file? =
Yes. The WooCommerce product importer and exporter get shop columns, so you can add or move shops for many products at once.

= Does the AI send my data somewhere? =
Only after an administrator connects the site to WPFactory AI, and only when someone starts an AI job. See External services above for what is sent. Tracking parameters are removed from links first, and no customer or order data is sent.

= Does it work with block themes and HPOS? =
Yes. It works with block themes and the Product Collection block, and it is compatible with WooCommerce High-Performance Order Storage (HPOS).

= What does Pro add? =
The Dropdown layout, click counts, the weekly link check, shops on your own products, country first shops and shops per variation, as listed under What Pro adds. Everything in the free plugin works without Pro.

== Screenshots ==

1. Where to buy on a product page: one button per shop, with the paid link note.
2. Where to buy on a phone.
3. The Where to buy tab on the product screen: one row per shop, with price, currency and countries.
4. Find shops with AI at work.
5. Saved shops with their tracking tags.
6. Settings: where shops show, links and currency, on one screen.
7. The Shops column in the Products list.

== Changelog ==

= 2.8.1 - 27/12/2026 =
* Fix - Pro: a shop keeps its countries when the plugin changes its link, with "Update products" on Saved shops or "Use this link" on Link check. Before, the shop counted as meant for every country.
* Fix - Pro: WPFactory Key Manager - Library updated (to v1.1.3). Fixes a fatal error on the Plugins screen on sites where another WPFactory plugin has an older copy of the library.
* Tweak - Admin - The note shown while Links are turned off now says when links are still marked as paid.

= 2.8.0 - 26/12/2026 =
* Improved - Admin - New look for the plugin's screens that matches WordPress: a white header bar with the version, Documentation and Support links, and the screens as tabs. Colors follow your WordPress admin color scheme. Settings, features and menu places stay the same.
* Improved - Admin - Free: settings that need Pro now carry a small linked "Pro" badge.
* Dev - Pro: WPFactory Key Manager - Library updated (to v1.1.2).

= 2.7.1 - 20/12/2026 =
* Tweak - Admin - Free: settings that need Pro (dropdown layout, shops on products you sell yourself, shops by country, click counts, weekly link check) show as disabled fields with a "You will need Pro" note.
* WC tested up to: 11.3.

= 2.7.0 - 13/12/2026 =
* New - New name: Affiliate & External Products for WooCommerce: Where to Buy, Prices & New Tab. The plugin folder, slug and settings stay the same, so updates, links and saved shops keep working.
* New - "Where to buy" tab on every External/Affiliate product: one row per shop with shop name, link and button text, instead of the "url|text|label" text box. Shops you typed in the old box show as rows and keep showing on your store.
* New - Optional price and currency per shop, with an optional "prices checked on" date. On an Amazon link the editor reminds you that Amazon allows prices only from its own API.
* New - List layout: the shops in a compact list with their prices, as a choice next to Buttons.
* New - Saved shops: set up a shop once with its tracking tag and paste a link to it on any product. Change the tag in one place and every product follows.
* New - "Mark links as paid" adds rel="sponsored" to partner links, as Google asks for paid links, and noopener when they open in a new tab. On for new stores; stores that update see a notice to turn it on with one click.
* New - Optional paid link note next to the shops, in your own words or with the Amazon Associates statement as a ready choice. Off until you turn it on.
* New - "Where to buy" block and shortcode, so you can show a product's shops inside a review post or any page.
* New - "Shops" column in the Products list.
* New - Shop columns in the WooCommerce product CSV importer and exporter, so you can add or move shops in bulk.
* New - Currency per product and new tab per product are now in the free plugin.
* New - AI with WPFactory AI credits (off until an administrator connects; 100 free credits a month on a live site): Find shops with AI searches the web for other shops that sell the product, Write with AI drafts a short description and pros and cons from your notes and the partner page, Name with AI fills in shop names and button text, and Write the paid link note offers wording in your store's language. Every button shows its cost first, and nothing is saved until you accept it.
* New - Pro: click counts per shop with a report, counted on your own site with no personal data.
* New - Pro: weekly link check of every shop link, with "Find the new page with AI" for dead links.
* New - Pro: shops on products you sell yourself, under "Also available at", always or only when out of stock.
* New - Pro: visitor country picks the first shop; optionally hide shops meant for other countries.
* New - Pro: shops per variation.
* Improved - All settings on one screen under WPFactory > Affiliate & External Products, in a new design, with a Getting started card on new stores.
* Improved - Where to buy and the new tab cover every product list: shop and category pages, block themes and the Product Collection block, the [products] shortcode, related products and upsells.
* Improved - New stores start with Where to buy shown on product pages and in shop lists (the first shop and "More shops"), and with partner shops opening in a new tab. Existing stores keep their settings and keep every shop in lists.
* Improved - A product with shops that are switched off on the store now says so, with the switch right there.
* Improved - Each shop link is checked when you save: empty rows are skipped and a bad link is marked with a plain reason, so shoppers never get a button that goes nowhere.
* Improved - Screen reader users hear "opens in a new tab" on partner links.
* Improved - The currency settings say plainly that the currency is a label: prices are not converted, and your own products, cart and checkout stay in your store currency.
* Improved - Locked Pro controls are gone from the free settings; one card says what Pro adds.
* Improved - Pro: each choice in the Dropdown layout shows the shop name and, when you set them, its price and currency.
* Fix - The store's own header cart and mini cart stay in your store currency. Before, they showed the partner currency on the shop page and on affiliate product pages.
* Fix - The Store API, blocks and product feeds now get the affiliate product's own currency.
* Fix - "Open in a new tab: No" on a product now wins over the store-wide new tab setting.
* Fix - New products show the plugin's fields as soon as you choose External/Affiliate product, without saving first.
* Fix - A blank line in the old shop box no longer adds a button that reloads the page.
* Fix - A shop without its own button text no longer borrows the main button text (which named another shop); it shows "Buy at" and the shop name.
* Fix - Pro: picking a shop in the dropdown now opens that shop's own link with its own tracking tag. Before, every choice landed on the first shop's link parameters.
* Fix - Pro: the dropdown in shop lists now follows "open in a new tab", shows shop names instead of full links, has a label for screen readers, and is not shown when a product has only one shop.
* Dev - Requires at least: WordPress 5.6.
* Dev - Slug, folder, text domain, option keys, product meta keys, hooks and nonces are unchanged. Shops are still saved in the same product meta, readable by 2.6.1; new fields use new keys.
* Dev - WPFactory AI library 1.8.0 added.
* Dev - POT file regenerated.
* Dev - WPFactory Cross-Selling - Library updated (to v1.2.4).
* WC tested up to: 11.3.
* Tested up to: 7.2.

= 2.6.1 - 23/11/2026 =
* WC tested up to: 11.3.

= 2.6.0 - 21/10/2026 =
* Dev - Code refactoring.
* Dev - Coding standards improved.
* Dev - WPFactory Admin Menu - Library updated (to v1.1.4).
* Dev - WPFactory Cross-Selling - Library updated (to v1.1.7).
* Dev - WPFactory Key Manager - Library updated (to v1.1.1).
* WC tested up to: 11.2.
* Tested up to: 7.1.
* Requires at least: 4.7.
* Requires PHP: 7.4.

= 2.5.3 - 24/05/2026 =
* WC tested up to: 10.7.
* Tested up to: 7.0.

= 2.5.2 - 05/09/2025 =
* WC tested up to: 10.1.

= 2.5.1 - 04/07/2025 =
* Dev - WPFactory Admin Menu - Library updated.
* Dev - WPFactory Admin Menu - Moved to the `init` hook.
* Dev - WPFactory Admin Menu - Icon added.
* Dev - WPFactory Recommendations - Moved to the `init` hook.
* Dev - WPFactory Key Manager - Library updated.
* Dev - WPFactory Key Manager - Moved to the `init` hook.
* WC tested up to: 9.9.
* Tested up to: 6.8.

= 2.5.0 - 28/01/2025 =
* Fix - Multiple URLs - Archives - Hide an extra "Buy product" button.
* Dev - Security - Output escaped.
* Dev - Security - Input sanitized.
* Dev - Security - Nonces added.
* Dev - Plugin settings moved to the "WPFactory" menu.
* Dev - "Recommendations" added.
* Dev - "Key Manager" added.
* Dev - PHP 8.2 compatibility - "Creation of dynamic property is deprecated" notice fixed.
* Dev - Admin settings descriptions updated.
* Dev - Code refactoring.
* Dev - Coding standards improved.
* WC tested up to: 9.6.
* Tested up to: 6.7.
* Plugin name updated.

= 2.4.5 - 30/07/2024 =
* WC tested up to: 9.1.
* Tested up to: 6.5.
* WooCommerce added to the "Requires Plugins" (plugin header).

= 2.4.4 - 23/09/2023 =
* WC tested up to: 8.1.

= 2.4.3 - 07/09/2023 =
* Dev - "High-Performance Order Storage (HPOS)" compatibility.
* Dev - Code refactoring.

= 2.4.2 - 11/08/2023 =
* Dev - Multiple URLs - Admin settings - Product data - Description updated.
* WC tested up to: 8.0.
* Tested up to: 6.3.

= 2.4.1 - 19/06/2023 =
* WC tested up to: 7.8.

= 2.4.0 - 04/05/2023 =
* Dev - Multiple URLs - Pro - "Template" options added (defaults to "Buttons"). "Dropdown" template added.
* WC tested up to: 7.6.
* Tested up to: 6.2.

= 2.3.0 - 22/03/2023 =
* Dev - "Multiple URLs" section added.
* Dev - Currency - "Enable section" option added (defaults to `yes`).
* Dev - Links - "Enable section" option added (defaults to `yes`).
* Dev - "Enable plugin" option removed (i.e., now the plugin is always "enabled").
* Dev - Admin settings - Meta box redone as fields in the "Product data > General" tab.
* Dev - Admin settings rearranged - "Links" section added. "General" section renamed to "Currency".
* Dev - Admin settings descriptions updated.
* Dev - Code refactoring.
* WC tested up to: 7.5.

= 2.2.0 - 23/12/2022 =
* Dev - The plugin is initialized in the `plugins_loaded` action now.
* Dev - Localization - The `load_plugin_textdomain` function moved to the `init` action.
* Dev - Code refactoring.
* WC tested up to: 7.2.
* Tested up to: 6.1.
* Readme.txt updated.
* Deploy script added.

= 2.1.0 - 04/08/2020 =
* Fix - "wc_get_product was called incorrectly" notice fixed.
* Dev - Currency Options - "Currency symbol" options added.
* Dev - Admin settings descriptions updated.
* Dev - Code refactoring.
* WC tested up to: 4.3.
* Tested up to: 5.4.

= 2.0.0 - 16/12/2019 =
* Fix - Hiding meta box for non-external products.
* Dev - Plugin renamed to "Advanced External Products for WooCommerce" (was "External Products Currency for WooCommerce").
* Dev - "Link Options" section (i.e., "Open link in a new tab") added.
* Dev - Sanitizing all admin settings on save now.
* Dev - Admin settings restyled; "settings have been reset" notice added.
* Dev - Major code refactoring.
* Plugin URI updated.
* WC tested up to: 3.8.
* Tested up to: 5.3.

= 1.0.0 - 18/08/2017 =
* Initial Release.

== Upgrade Notice ==

= 2.7.0 =
A large update: a Where to buy tab, price and currency per shop, paid link marking, an optional paid link note, a block, a new settings screen and optional AI help. Your shops and settings are kept. The store's own cart now always shows your store currency. Back up your site before updating, as for any major update.

= 1.0.0 =
This is the first release of the plugin.
