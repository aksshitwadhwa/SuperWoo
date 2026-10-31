# ₹75 Shipping Discrepancy — Root-Cause Status

**Date:** 2026-10-31  
**Conclusion:** **Root cause unverified.** The available production evidence does not show the final Razorpay order request or a matching callback/order persistence trace.

## Reported amounts

| Incident | Woo merchandise/order | Reported captured amount | Difference | Observed shipping state |
|---|---:|---:|---:|---|
| #8780 | ₹833 | ₹908 | ₹75 | No Woo shipping line; shipping label/configuration metadata reported. |
| #8784 | ₹269 | ₹344 | ₹75 | No Woo shipping line; `1cc_shippinginfo` reportedly contains a ₹75 configuration; order cancelled despite reported capture. |

The arithmetic is consistent with a ₹75 shipping charge, but arithmetic and metadata are not evidence of the amount actually sent in the Razorpay payment-order request.

## Source investigation

- `includes/class-buy-now-cart.php:131-216,219-229,250-275` prepares the Razorpay product-page Buy Now cart and preserves selected shipping-method session fields. It does not write order shipping lines or hook `woocommerce_package_rates`.
- `includes/class-cart-drawer.php` mutates normal cart quantities/coupons and renders calculated Woo shipping state; it does not add/remove rates.
- `includes/class-bundle-offers.php:661-743` changes eligible merchandise product prices and free gifts during cart totals. It does not alter shipping rates.
- Source search found no active SuperWoo `woocommerce_package_rates`, `woocommerce_cart_calculate_fees`, `woocommerce_after_calculate_totals`, checkout shipping-item creation, or ordinary checkout order-update hook.

## Local evidence and reproduction

`tests/integration/shipping-order-persistence.php` passed on disposable WooCommerce 11.2.1:

1. ₹833 merchandise plus descriptive `Standard Shipping` metadata and no shipping line persisted as ₹833 with shipping ₹0.
2. ₹269 merchandise plus a real ₹75 `WC_Order_Item_Shipping` persisted with one shipping item and total ₹344.

`tests/integration/pricing-cart-coupon-audit.php` separately verified synthetic Woo cart arithmetic ₹500 + ₹75 shipping = ₹575. These controls demonstrate Woo CRUD behavior; they do **not** reproduce either Razorpay incident or establish the gateway amount.

The supplied SuperWoo, Razorpay and webhook logs were searched for exact order IDs 8780 and 8784. No exact match was present. The available historical Razorpay log evidence for order 8301 is unrelated and cannot be used to infer these outcomes.

## Root-cause candidates (not findings)

Possible boundaries include shipping selection/rate calculation, Magic Checkout address updates, gateway request amount assembly, order shipping-item construction, asynchronous callback/order persistence, or another checkout/shipping extension. Current evidence cannot distinguish them. SuperWoo's Buy Now session swap is a risk surface, but no evidence proves it removed a ₹75 line or changed a captured amount.

## Required staging trace

For a synthetic cart with the same shipping/tax configuration, record by Razorpay order ID and payment ID:

1. Woo cart subtotal, selected method ID, shipping total/tax, fees, tax and total immediately before payment initiation.
2. Sanitized Razorpay order-create amount/currency/receipt and only relevant shipping notes.
3. Callback/webhook event ID/type, delivery time/response and retry order.
4. Woo order ID/status, line items, shipping item/method/total/tax and address fields after each callback.
5. Compare final Woo order total to the captured payment amount; retain both values if they differ.

No production order should be edited based on the current evidence.
