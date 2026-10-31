# Razorpay Magic Checkout Integration Audit — Phase 2

**Date:** 2026-10-31  
**Scope:** Current SuperWoo source, local isolated WooCommerce 11.2.1 session/cart/CRUD tests, and redacted search for the supplied incident references. No Razorpay plugin, production access, payment credentials, payment attempt, or real order was used.

## Decision

**NO-GO for attributing or closing the historical payment incidents.** The local repository contains a SuperWoo Buy Now cart-isolation adapter for the `/1cc/v1/order/create` route, but the Razorpay for WooCommerce/Magic Checkout plugin and test credentials are unavailable. Therefore its callback order, shipping and address field contract, payment amount, authorization/capture behavior, webhook retries, and order status transitions cannot be verified. No unsupported Razorpay callback is inferred.

## Integration map

| Boundary | SuperWoo behavior | Evidence | State |
|---|---|---|---|
| Product-page Buy Now click | `public/js/buy-now-cart.js` blocks the original click until the normal Woo cart snapshot endpoint confirms durable persistence, then replays the button click for Razorpay. | Browser script inspection and `tests/buy-now-cart-isolation.test.php`. | Source/unit verified; actual Razorpay browser listener ordering not verified. |
| Snapshot | `includes/class-buy-now-cart.php:42-80` stores cart, coupons, and selected-shipping session fields with a flow ID, calls Woo session `save_data()`, and verifies the saved snapshot before acknowledging. | Fresh WooCommerce session integration, 35 checks. | Local isolated runtime verified. |
| Temporary Buy Now cart | `:131-216` validates a nonce/product/variation/quantity, then swaps the in-memory cart to the selected product for the Razorpay order-create callback. | Source and cart/session integration; no gateway plugin callback ran. | Cart isolation verified; external route contract unknown. |
| Restore after Razorpay REST callback | `:284-310` retains gateway response and restores the same shopper's original cart before Woo session save. If another request already committed a newer cart, it rehydrates the latest persisted Woo session instead of restoring stale state. | A synthetic two-request race was reproduced on real WooCommerce session storage, corrected, then passed in a 35-check integration. | Local verified for the modeled “request B committed before request A resumes” interleaving; arbitrary concurrent write interleavings still require staging stress coverage. |
| Normal checkout/payment | No SuperWoo `process_payment`, payment-complete, payment-failed, order-status transition, or ordinary checkout order creation callback found. | `tests/order-payment-isolation.test.php` (92 assertions) and whole-`includes` source scan. | SuperWoo boundary verified by source/test; third-party callbacks unknown. |
| Abandoned-cart webhook | Separate receive-only REST route at `includes/class-razorpay-abandoned-webhook.php:16-92`; token/HTTPS/rate/body checks and redacted receipt. It does not create or update orders or payment status. | `tests/razorpay-abandoned-webhook.test.php` and static boundary check. | Locally verified; this is not a payment callback. |

## Sensitive cart/session boundary

The Buy Now adapter saves the cart and coupon/shipping selection session keys, but not shipping package rates or customer billing/shipping address fields (`class-buy-now-cart.php:219-229`). Shipping package rates are expected to be recalculated by WooCommerce from the active customer/address and shipping extensions. The adapter does not register `woocommerce_package_rates` and does not create an order shipping line. Buy Now's temporary cart is a compatibility risk if the gateway callback depends on Woo cart context beyond the selected product and forwarded custom fields.

SuperWoo forwards selected variation data and scalar Razorpay `fieldObj` values to the temporary cart (`:170-190`). That code is not evidence that Razorpay returns complete billing/shipping fields or that WooCommerce persists them on the final order.

## Reproduction status

- **Locally reproduced and fixed:** stale Buy Now request A could overwrite a legitimate cart edit durably committed by overlapping request B. A standalone test failed before the fix. The implementation now checks the persisted snapshot `flow_id`; when superseded it hydrates the latest persisted cart/session. Both the standalone race test and actual WooCommerce database-session integration passed after the fix.
- **Not reproduced:** missing paid Woo orders, cancelled-after-capture state, captured/Woo amount mismatch, missing shipping/address on Razorpay orders. The local test environment has no Razorpay plugin or supported test credentials.
- **Exact incident evidence:** supplied SuperWoo, Razorpay and webhook logs were searched by exact order IDs 8780/8784; no exact ID occurrence was found. A previous supplied log screenshot referred to another order (8301), which does not prove behavior for these incidents.

## Required next evidence

To finish the real integration investigation, provide a disposable staging site configured with the same checkout, shipping, taxes, offers, Smart Cart and HPOS state, install the exact Razorpay/WooCommerce gateway version, and provide supported Razorpay test-mode credentials. Capture gateway order/payment IDs and redacted request/callback timelines. Test authorization/capture only in gateway test mode. Do not use production customer or payment data.

The exact scenario matrix and all local results are recorded in [RAZORPAY_REGRESSION_TEST_RESULTS.md](RAZORPAY_REGRESSION_TEST_RESULTS.md) and [PHASE_2_RELEASE_READINESS.md](PHASE_2_RELEASE_READINESS.md).
