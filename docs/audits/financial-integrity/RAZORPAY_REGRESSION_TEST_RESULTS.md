# Razorpay / Magic Checkout Regression Test Results — Phase 2

**Date:** 2026-10-31  
**Local runtime:** WordPress 7.1.4, WooCommerce 11.2.1, PHP 8.5.11, HPOS off; Razorpay plugin absent.

## Executed results

| Test | Result | Scope |
|---|---|---|
| `tests/buy-now-cart-isolation.test.php` | Pass | Snapshot durability, cart/coupon/shipping method state, variation/custom fields, response preservation, duplicate callback, other-shopper isolation and simulated stale request race. |
| `tests/integration/buy-now-cart-woocommerce.php` | **35 checks passed** | Real WC cart/session storage, guest sessions, Buy Now cart isolation, later callback recovery, and two request objects for a same-shopper cart edit race; no orders/payments. |
| `tests/integration/shipping-order-persistence.php` | Pass | Real Woo CRUD control: descriptive shipping metadata does not charge; an actual ₹75 shipping item persists in a ₹344 order; synthetic addresses reload. |
| `tests/integration/pricing-cart-coupon-audit.php` | **39 checks passed** | Offers/coupons/taxes/fees/quantity/stock and ₹75 synthetic cart shipping, no checkout/payment. |
| `tests/integration/offer-woocommerce.php` | **129 checks passed** | Real Woo offer calculation, ₹3,745 cart, coupon stacking, tier boundaries, gifts and session rehydration. |
| `tests/integration/module-isolation.php` | **4 of 4 modes passed** | Offers/Smart Cart each on/off; Woo totals $100/$90 according to configured synthetic 10% offer. |
| `tests/integration/quantity-setter-reentry.php` | Pass | Reproduced unguarded quantity 1→2→3; SuperWoo path retained qty 2/$200 and allowed unrelated add. |
| `tests/order-payment-isolation.test.php` | **92 assertions passed** | Static guard against SuperWoo normal payment/order status lifecycle mutations. |

The local Offers and Buy Now integrations were rerun against the hard-guarded disposable candidate site. Synthetic fixtures are cleaned by the scripts. WP-CLI emits a deprecation from its bundled React dependency; no SuperWoo fatal occurred in passing runs.

## Not executed / not claimed

- No Razorpay gateway or Magic Checkout plugin, test credentials, supported callbacks, webhook signature/delivery or sandbox were available.
- No checkout submit, authorization, capture, payment failure, payment retry, cancellation, refund, browser-close test, or external redirect ran.
- No HPOS-enabled runtime, Blocks/Classic checkout compatibility matrix, shipping provider API, live address field mapping, or multi-process stress/load test ran.
- No exact incident #8780/#8784 transaction trace was found in supplied logs.

The final rerun passed **27/27 standalone PHP test files**. The signed-update HTTP fixture passed all 13 assertions after granting localhost access to its ephemeral test server; it does not contact the production update endpoint. PHP lint passed for **104 files** and `git diff --check` passed. Node reported 28 unit/source passes and five browser environment failures (Chrome abort/DevTools startup and missing Chrome/jQuery configuration). These browser failures are unrelated to the gateway code but remain an acceptance limitation.
