=== CarryTheOne Accounting Connector for WooCommerce ===
Contributors: carrytheone
Tags: woocommerce, accounting, xero, quickbooks, invoices
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WooCommerce to CarryTheOne, the service that imports your orders into Xero, QuickBooks Online, Sage, FreshBooks and more.

== Description ==

[CarryTheOne](https://www.carrytheone.co.uk/woocommerce.html) imports your WooCommerce orders into your accounting app as invoices, creating or matching customers and products, recording payments, and turning refunds into credit notes. It works with Xero, QuickBooks Online, Sage, FreshBooks, KashFlow and e-conomic, handles VAT, GST and sales tax, and runs in the background once it is set up. CarryTheOne has connected online shops to accounting apps since 2009.

This plugin makes connecting your store to CarryTheOne quick and safe. On its page, under **WooCommerce > CarryTheOne**, it:

* checks that your store is ready for CarryTheOne's connection (your WooCommerce version, your permalinks, the REST API's address and HTTPS), and says how to put right anything that is not;
* creates a WooCommerce REST API key for CarryTheOne in one click, read-only unless you choose otherwise, and shows the three details to copy into CarryTheOne's Control Panel: your WordPress Site URL, the consumer key and the consumer secret;
* lists your keys for CarryTheOne with when CarryTheOne last used each one, and links to WooCommerce's own screen for revoking them.

It also keeps an **order status log**: each change of an order's status, with its time. WooCommerce itself keeps a status change only as the text of an order note. With the log, CarryTheOne dates an invoice by the moment the order reached the status you import orders at (if you choose that date for your invoices), dates a cancellation by the moment the order was cancelled, and imports an order that reached that status and then moved to another one. The log holds the order's number, the statuses and the time, and no customer details. CarryTheOne reads an order's changes, oldest first, together with the order, through the WooCommerce REST API.

It replaces the helper plugins CarryTheOne used to offer for download, which are no longer needed with WooCommerce 8.3 or newer: the plugin tells you if one of them is still active.

The plugin sends nothing to CarryTheOne or anyone else and adds nothing to your shop's pages. Apart from the order status log, kept in a table of its own and deleted with the plugin, it stores no settings.

= About CarryTheOne =

CarryTheOne is a paid service with a 30-day free trial. You need a CarryTheOne account to use this plugin: [start a free trial](https://www.carrytheone.co.uk/signup.php) or see [pricing](https://www.carrytheone.co.uk/pricing.php). Everything in the plugin works the same whether or not you are subscribed.

== External services ==

This plugin is the store side of an external service, CarryTheOne (https://www.carrytheone.co.uk/), provided by CarryTheOne. The plugin itself makes no requests to CarryTheOne's servers or to any other server.

When you create a key on the plugin's page (or in WooCommerce's own settings) and enter it in CarryTheOne's Control Panel, CarryTheOne's servers connect to your store through the WooCommerce REST API with that key. They do so when you connect and then regularly for as long as your integration is active, to import new and changed orders. They read:

* your orders, including each customer's name, email address, telephone number, billing and shipping addresses, the products, prices, taxes, discounts, shipping and payment method of the order, its refunds and, from this plugin's order status log, its status changes;
* the customer records those orders refer to and, if you use CarryTheOne's inventory features, your products and their stock levels;
* your store's tax and general settings and its system status (such as the WooCommerce and WordPress versions), which decide how orders are imported.

If you give the key Read/Write permission for CarryTheOne's Live Inventory Sync, CarryTheOne also updates the stock levels of your products from your accounting app, and creates WooCommerce webhooks that tell CarryTheOne when a product changes.

CarryTheOne sends this data on to the accounting app you connect it to. You can stop it at any time by revoking the key in WooCommerce > Settings > Advanced > REST API, or by stopping your integration in the Control Panel.

* Terms and conditions: https://www.carrytheone.co.uk/termsandconditions.php
* Privacy policy: https://www.carrytheone.co.uk/privacy.html

== Installation ==

1. Install and activate the plugin. WooCommerce 8.3 or newer must be installed and active.
2. Go to **WooCommerce > CarryTheOne**.
3. Start a free trial at CarryTheOne, or sign in to the Control Panel, and add an integration for WooCommerce and your accounting app.
4. On the plugin's page, put right anything the checks show, then click **Create key**.
5. Copy the WordPress Site URL, consumer key and consumer secret into the Control Panel when it asks for your store.

== Frequently Asked Questions ==

= Do I need a CarryTheOne account? =

Yes. The plugin connects your store to CarryTheOne, and does nothing on its own. You can start a 30-day free trial at https://www.carrytheone.co.uk/signup.php.

= Does the plugin send my data anywhere? =

No. CarryTheOne reads your store through the WooCommerce REST API, with the key you create and enter in its Control Panel. See "External services" for what it reads.

= Which permission should the key have? =

Read, unless you use CarryTheOne's Live Inventory Sync, which updates your stock levels and needs Read/Write.

= I lost the consumer secret. =

WooCommerce shows a key's secret only once. Create another key on the plugin's page, enter it in the Control Panel, then revoke the old one in WooCommerce > Settings > Advanced > REST API.

= How do I disconnect CarryTheOne? =

Revoke its key in WooCommerce > Settings > Advanced > REST API, and stop or delete your integration in the Control Panel. Deleting the plugin leaves your keys in place, so that it never stops an integration without your say.

= I installed one of CarryTheOne's older helper plugins. =

With WooCommerce 8.3 or newer they are no longer needed, and the plugin's page tells you if one is still active, so that you can deactivate and delete it.

= Does it work with High-Performance Order Storage and the block checkout? =

Yes. The plugin does not change your orders, cart or checkout: it only records each order's status changes, through WooCommerce's own hooks, with either order storage.

= What does the order status log keep, and for how long? =

For each change of an order's status: the order's number, the status before and after, and the time. No customer details. The entries are kept while the plugin is installed, and deleting the plugin deletes the log. The log starts when the plugin is activated: for older orders CarryTheOne uses the dates WooCommerce keeps, as it does without the plugin.

== Screenshots ==

1. The CarryTheOne page under WooCommerce: the store checks and the form that creates a key.
2. A new key for CarryTheOne, with the WordPress Site URL, consumer key and consumer secret ready to copy into the Control Panel.
3. The keys for CarryTheOne, with when CarryTheOne last used each one.

== Changelog ==

= 1.0.0 =
* First release: store checks, one-click key for CarryTheOne, the details for the Control Panel, the keys CarryTheOne uses, and the order status log.
