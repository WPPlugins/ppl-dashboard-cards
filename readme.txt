=== PPL Dashboard Cards ===
Contributors: pplds
Tags: woocommerce, dashboard, reports, inventory, orders
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

View 30-day revenue, top products by line revenue, stock counts, and order queues under WooCommerce > Store Snapshot.

== Description ==

PPL Dashboard Cards gives WordPress administrators a read-only view of their WooCommerce store. Open WooCommerce > Store Snapshot to see:

* Revenue per currency for up to the 500 most recent paid orders created in the last 30 days.
* Up to five entries per currency with the highest line revenue from those orders. Items are grouped by their current SKU, or by product ID when a SKU is missing.
* Counts of published and draft products, plus counts of published products that are out of stock or on backorder.
* Counts of processing, on-hold, and pending-payment orders, and the number of orders created in the last 30 days.
* An Actions table linking to those three order queues and to the out-of-stock product list.

Download the snapshot as JSON. It includes the metrics, SKUs or fallback product IDs, scan and environment details, a timestamp, and links to your store's WooCommerce admin screens.

Every value is calculated through WordPress and WooCommerce data-store APIs. The plugin is compatible with WooCommerce custom order tables and does not modify products or orders.

== External services ==

This plugin does not connect to external services. It does not send data to PPL Digital Solutions or any analytics or telemetry provider.

== Privacy ==

The JSON export is generated on your site and downloaded to the browser of a WordPress administrator with permission to manage site options. Customer details and individual order IDs are excluded.

== Installation ==

1. Install and activate WooCommerce.
2. Upload and activate PPL Dashboard Cards.
3. Open WooCommerce > Store Snapshot.
4. Review the live metrics or download the aggregate JSON report.

== Frequently Asked Questions ==

= Does the plugin change products or orders? =

No. The snapshot is read-only.

= Does it support WooCommerce HPOS? =

Yes. Order counts use the WooCommerce data-store APIs and the plugin declares custom-order-table compatibility.

= Is an account or license required? =

No. All functions included in this package are available without a quota or license key.

== Changelog ==

= 1.1.1 =
* WordPress.org edition with current-period revenue, top SKU, and action views plus aggregate product, inventory, and order metrics and JSON export.
