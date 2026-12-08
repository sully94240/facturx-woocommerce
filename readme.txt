=== Facture électronique Factur-X ===
Contributors: sully94240
Tags: e-invoicing, factur-x, invoice, credit note, france
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Factur-X (PDF + EN 16931 XML) invoices for every WooCommerce order and credit notes for every refund, for French e-invoicing.

== Description ==

From 1 September 2027, small and medium French businesses must issue their business-to-business invoices electronically. A plain PDF is no longer enough: the invoice must carry structured data that the customer's accounting software can read.

Factur-X is the simplest format for a shop. It is a normal PDF that anyone can open, with the invoice XML embedded inside. This plugin creates one for every WooCommerce order, without changing the way you sell.

The plugin interface is in French, since it targets French businesses.

**What it does**

* The invoice is issued automatically when an order becomes "processing" or "completed" (your choice).
* A refund in WooCommerce issues a credit note that references the original invoice.
* Invoice numbers are sequential with no gaps, even when two orders arrive in the same second. You can continue the numbering of your previous tool.
* Business customers enter their SIREN and VAT number at checkout. Invalid numbers are rejected.
* VAT exemption for micro-businesses (franchise en base), EU customers (intra-community supply) and non-EU customers (export) are handled, with the right legal mentions.
* The invoice is attached to the order email and stays downloadable from the customer's account.
* Every XML is checked against the official schema before it is saved. If something is wrong, the order is not blocked: a note tells you what to fix.

**What it does not do (yet)**

* It does not send invoices to an approved platform (Plateforme Agréée). From September 2027 you will need to file them there yourself, or wait for the version that does it.
* It does not handle e-reporting of sales to consumers.
* It does not edit an issued invoice. French law forbids it: issue a credit note instead.

Tested with WooCommerce 11.3, with both legacy and HPOS order storage. The generated invoices pass the official EN 16931 validation rules.

An optional paid add-on adds a monthly export for your accountant, automatic sending on the 1st of each month, your logo on invoices, and invoices for past orders.

== Installation ==

1. Install and activate the plugin.
2. In WooCommerce > Settings > Factur-X, enter your SIREN, VAT number and legal form.
3. Check the store address in WooCommerce > Settings > General: it is printed on the invoices.

Place a test order: the invoice appears in the "Factur-X" box of the order screen.

== Frequently Asked Questions ==

= I made a mistake on an invoice. Can I fix it? =

No, an issued invoice cannot be changed. Refund the order (fully or partly) in WooCommerce: a credit note is issued automatically, and you can then create a correct order.

= Do my existing orders get an invoice? =

Only orders whose status changes after activation. For a paid order without an invoice, open it and click "Émettre la facture".

= The invoice total differs by one cent from the order =

The standard requires VAT to be rounded per rate, while WooCommerce rounds it per line. The plugin keeps WooCommerce's VAT whenever the standard allows it, which covers almost every case. Otherwise an order note shows the difference.

= Where are the files stored? =

In a folder under wp-content/uploads with an unguessable name, closed to visitors. Keep them for 10 years, like any invoice. Uninstalling the plugin does not delete them.

= I run a micro-business without VAT =

Tick "Franchise en base de TVA". The mention "TVA non applicable, art. 293 B du CGI" is added and the XML is adjusted.

== Screenshots ==

1. An invoice: a readable PDF with the Factur-X XML embedded.
2. The settings, in the Factur-X tab of WooCommerce.
3. The order box with the invoice and the credit note.

== Changelog ==

= 0.1.0 =
* First release.
