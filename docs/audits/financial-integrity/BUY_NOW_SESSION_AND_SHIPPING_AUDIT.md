# Buy Now Session and Shipping Audit — Phase 2

**Date:** 2026-10-31  
**Status:** Local source and WooCommerce session integration verified; Razorpay callback/shipping behavior unverified.

## Findings

### High — request-local Buy Now state could overwrite a newer cart

- **Component/source:** `includes/class-buy-now-cart.php:100-113,193-216,284-310`.
- **Reproduction:** Request A stores a recovery snapshot, prepares a one-item temporary Buy Now cart, and retains an in-memory Woo session. Overlapping request B loads the same durable session, restores the normal cart, adds an item, and saves. When A later restores its older in-memory snapshot and Woo saves A's session, B's item is lost.
- **Evidence:** Added the deterministic case to `tests/buy-now-cart-isolation.test.php`; it failed with `late Buy Now response overwrote a concurrent cart edit`. The current-source `tests/integration/buy-now-cart-woocommerce.php` uses two real `WC_Session_Handler` objects for one customer, real cart hydration, and a database session row. It passes 35 checks and confirms B's two-line cart remains after A's late callback and save.
- **Root cause:** WooCommerce session objects are request-local and save the whole session row. SuperWoo used A's in-memory recovery copy without checking whether another request had finalized or replaced the persisted flow.
- **Fix:** A flow ID is committed before the Buy Now click is acknowledged. Before starting a temporary gateway cart and before restoring, SuperWoo checks the current durable session snapshot. A stale response rehydrates current persisted cart/coupon/shipping-selection values rather than writing its stale cart back. Unknown/different shopper IDs are not allowed to receive the request-local snapshot.
- **Business impact:** A legitimate concurrent cart edit could disappear after Buy Now, and the cart could show stale products/quantities. This does not by itself alter a previously created Woo order or capture amount.
- **Deployment risk:** Medium. Local WooCommerce 11.2.1 guest-session concurrency interleaving passed. Logged-in persistent-cart behavior, persistent object-cache behavior across PHP workers, arbitrary overlapping writes, and live Razorpay callback order need staging coverage.

### Medium — shipping state is not fully snapshotted

- **Component/source:** `class-buy-now-cart.php:219-229,250-275`.
- **Observed behavior:** Cart lines, applied coupons, chosen shipping methods, method counts and previous methods are copied. Shipping package-rate objects and customer address/session state are not explicitly copied.
- **Evidence:** Unit test checks the three chosen-shipping session fields survive restoration; the real integration verifies cart/session restore but uses virtual products and does not exercise a shipping package. Separate Woo CRUD fixture verifies a real ₹75 shipping line persists when explicitly attached to an order.
- **Root cause:** Current adapter restores selected session keys and relies on WooCommerce to recalculate shipping from its current customer/address and installed shipping methods.
- **Business impact:** If Magic Checkout or a third-party extension mutates address/session state in the same request, selected rate/charge equivalence is unknown. The absence of a rate snapshot is a compatibility risk, not proof of an incident cause.
- **Fix/test:** No gateway-specific change is justified without the installed Razorpay source/configuration and a staging trace. Do not serialize/replay shipping-rate objects based only on the screenshots.

## Local invariance evidence

- Buy Now original cart with two items, empty-cart case, coupons, variations, custom field values, session replacement, later callback recovery and same-shopper binding passed against real Woo session storage.
- A deterministic stale cart request race was added and verified after the fix.
- Four Offers/Smart Cart feature combinations passed; pricing test included ₹75 synthetic shipping (₹500 + ₹75 = ₹575).
- `shipping-order-persistence.php` confirmed metadata-only “Standard Shipping” did not create a shipping charge; a real Woo shipping item of ₹75 on ₹269 merchandise persisted as ₹344.
- No checkout submission, gateway invocation, payment, shipping provider API, or HPOS persistence ran.

## Remaining blockers

Razorpay's actual Magic Checkout request sequence, selected rate retention after address entry, final gateway amount, and whether its callbacks replace Woo session/cart state remain **unverified** until the exact extension and test-mode staging environment are available.
