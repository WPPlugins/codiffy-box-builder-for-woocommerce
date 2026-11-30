=== Codiffy Box Builder for WooCommerce ===
Contributors: codiffy, haroon5233
Tags: woocommerce, gift box, build your own box, product box, custom box
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers build their own gift or pick-your-own box from products you choose, with a live counter, live total and server-checked rules.

== Description ==

**Codiffy Box Builder for WooCommerce** adds a new product type, **Box (build your own)**. Customers open the box's product page, pick the items they want from a grid, and add the whole box to the cart as one product. A chocolate shop can sell "any 6 truffles", a wine shop a "build your own 12-bottle case", a tea shop a "pick 4 teas" gift box.

You decide which products may go in the box, how many items it holds and how it is priced. Every rule is checked again on the server when the box is added to the cart and before checkout, so a box can never be bought with items, quantities or prices you did not allow.

= Features =

* **New product type "Box (build your own)"** with its own **Box** tab in the product editor.
* **Choose what goes in:** pick individual simple products and variations, whole categories, or both.
* **Box size:** a minimum and maximum number of items (set both to the same number for an exact size), plus an optional limit for any one item.
* **Three pricing modes:**
  * *Fixed box price:* the regular and sale price from the General tab.
  * *Sum of the chosen items:* the current prices of the items inside.
  * *Sum of the items + box fee:* for example for packaging.
* **Tax done right:** the box uses the tax status and tax class you set on the General tab.
* **Storefront builder:** a responsive grid with image, name, price and stock for each item, +/- buttons, a live "4 of 6 chosen" counter and a live total. Add to cart is enabled only when the box is complete.
* **Large catalogues:** items load 12 at a time with a "Load more" button.
* **One cart line per box:** the contents are listed under the box in the cart, checkout, order emails, My account and the admin order screen. The same box with different contents becomes a separate line.
* **Stock of the items inside is reduced** when the order is placed, and restored when the order is cancelled or the refunded boxes are restocked.
* **Secure by design:** contents, quantities, stock, product status and prices are all validated on the server, including add-to-cart requests through the Store API.
* Works with **block themes** such as Twenty Twenty-Five and classic themes, and with the **block and classic cart and checkout**.
* Accessible: labelled buttons and quantity fields, keyboard friendly, and a live region that announces the counter.
* Lightweight: no settings page, no external services, no tracking. The builder's files load only on box product pages.

= How it works =

1. Go to **Products > Add New** and choose **Box (build your own)** as the product type.
2. On the **General** tab set the box price (for a fixed-price box) and its tax status and class.
3. On the **Box** tab choose the allowed products or categories, the minimum and maximum number of items and the pricing mode.
4. Publish. Customers fill the box on its product page and add it to the cart.

= Developers =

The filter `codiffy_box_builder_items_per_page` changes how many items the builder shows before "Load more" (default 12).

= About Codiffy =

Codiffy Box Builder is built and maintained by [Codiffy](https://codiffy.com/), a WordPress and WooCommerce development studio. Need a custom feature for your store? Get in touch.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. In WordPress go to **Plugins > Add New**, search for "Codiffy Box Builder" and click **Install Now**, then **Activate**. (Or upload the plugin ZIP through **Plugins > Add New > Upload Plugin**.)
3. Create a product and choose **Box (build your own)** as the product type.

Activating the plugin changes nothing in your store until you create a box product.

== Frequently Asked Questions ==

= Which products can go in a box? =

Published simple products and single variations that can be bought. Pick them under **Allowed products**, or allow whole categories under **Allowed categories** (which adds the simple products in those categories). To offer variations, add the variations themselves under Allowed products.

= Can a customer cheat the price or add products I did not allow? =

No. The browser only helps the customer choose. When the box is added to the cart, and again before checkout, the server checks that every item is allowed, published, purchasable and in stock, that the number of items is within your limits, and it calculates the price itself.

= How is a box priced? =

Choose a pricing mode on the Box tab. *Fixed box price* uses the General tab price. *Sum of the chosen items* adds up the items' current prices (including sale prices). *Sum of the items + box fee* adds your fee once per box.

= How is tax calculated? =

The box is taxed as one product with the tax status and tax class from its General tab. In the "sum" modes the item prices are added up first, then the box's tax settings apply.

= What happens to stock? =

The stock of every item inside the box is reduced when WooCommerce reduces the order's stock (for example when it is paid or set to processing), and restored when the order is cancelled. When you refund boxes with "Restock refunded items" ticked, their contents are restocked too. The box product can also have its own stock if you want to limit how many boxes you sell.

= What if an item sells out while a box is in a customer's cart? =

The box is removed from the cart with a notice explaining why, so the customer can build it again.

= Does it work with the block cart and checkout? =

Yes. The contents are shown under the box in both the block and classic cart and checkout.

= What is removed when I delete the plugin? =

The plugin stores no options of its own. The box settings stay on your box products and order history stays untouched, so you can reinstall without losing anything. While the plugin is not active, box products cannot be bought.

== Screenshots ==

1. The Box tab in the product editor: allowed products and categories, box size, pricing mode and layout.
2. The box builder on the product page with some items chosen, the live counter and the live total.
3. The cart shows one line per box with its contents listed underneath.
4. The order confirmation lists the box contents.
5. The admin order screen shows the box contents on the order item.

== Changelog ==

= 1.0.1 =
* Tested with WordPress 7.1.5 and WooCommerce 11.3.1. No code changes.

= 1.0.0 =
* First public release on WordPress.org, rebuilt from Codiffy's in-house "Box Products" plugin.
* New: storefront box builder with +/- controls, live counter and total, and "Load more".
* New: three pricing modes, per-item limits, and contents shown in the cart, checkout, emails and orders.
* New: stock of the items inside each box is reduced and restored with the order.
* Fixed: box contents are now fully validated on the server; tax settings are saved and used; box settings save on current WordPress.
* Improved: works with block themes and the block cart and checkout; accessible controls.

== Upgrade Notice ==

= 1.0.1 =
Compatibility update: tested with WordPress 7.1.5 and WooCommerce 11.3.1.

= 1.0.0 =
First public release.
