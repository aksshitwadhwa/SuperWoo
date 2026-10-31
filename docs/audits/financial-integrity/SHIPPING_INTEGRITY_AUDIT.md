# Shipping Integrity Audit — Phase A

**Date:** 2026-10-31 · **Status:** Local source review plus synthetic WooCommerce CRUD fixture; transaction incidents remain unverified.

## Findings

No SuperWoo registration was found for `woocommerce_package_rates`, checkout order creation, order shipping-item creation, or checkout order metadata persistence. `includes/class-buy-now-cart.php:123-215` temporarily replaces the cart for Razorpay `/1cc/v1/order/create` Buy Now requests and recalculates the temporary cart; restoration occurs in `:284-296`. It snapshots WooCommerce `chosen_shipping_methods`, `shipping_method_counts`, and `previous_shipping_methods` at `:217-230`, but does not explicitly snapshot package rates or shipping address/session fields. This is a confirmed cart-isolation behavior and a compatibility risk; source alone does not show that it caused missing order shipping.

`includes/class-cart-drawer.php` changes quantities and runs WooCommerce totals, but does not set shipping rates. `includes/class-bundle-offers.php` alters product prices/free gifts, which can change free-shipping eligibility indirectly when a store threshold is based on discounted cart contents. The authoritative policy (pre/post-discount threshold) depends on WooCommerce/store configuration.

## Incident status

A disposable WooCommerce 11.2.1 fixture reproduced the relevant order shapes without payment: an ₹833 product order with a `Standard Shipping` metadata label but no shipping item persisted with shipping total ₹0 and order total ₹833; a control order with a real ₹75 shipping line persisted one shipping item and total ₹344 on ₹269 merchandise. Synthetic billing/shipping addresses persisted on the control. This confirms WooCommerce distinguishes descriptive metadata from a chargeable shipping line and persists the line when it is attached through CRUD. It does **not** show what occurred in #8780/#8784 or which component omitted the line.

For #8780 and #8784, available evidence lacks final checkout shipping-rate request/response, Razorpay order amount/notes, WooCommerce shipping package/rate selection, created order shipping item, and callback/webhook timeline. Metadata `1cc_shippinginfo` is not sufficient proof that ₹75 was included in the final payable amount. Mark root cause **UNVERIFIED**.

## Required reproduction

In staging only, capture a synthetic cart’s selected shipping rate, cart shipping total/tax, Razorpay order amount and shipping-related notes, resulting Woo shipping item/totals, and callback sequence for standard checkout and Magic Checkout. Include guest checkout and checkout refresh. Compare by Razorpay order ID/payment ID, never by approximate amount/customer alone. Do not run on production.

**Finding severity:** High potential impact; causality unverified. **Fix:** no source change justified from the available incident evidence. **Regression:** synthetic CRUD confirms correct Woo persistence for explicit shipping lines and no charge from metadata alone; equality with the actual Razorpay amount remains unverified. **Verification:** not run against Razorpay; local Razorpay plugin absent.
