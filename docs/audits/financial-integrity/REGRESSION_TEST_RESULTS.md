# Regression Test Results — Audit Baseline

**Date:** 2026-10-31 · Tests are not all from the same exact source snapshot.

## Fresh execution on 2026-10-31

- PHP standalone: **27/27 passed**. The signed-update endpoint fixture initially could not reach its ephemeral localhost server under the default sandbox, then passed all 13 assertions when rerun with localhost fixture access. No production endpoint was contacted.
- PHP lint: **69 files under `admin`, `includes`, and `templates` passed**; zero syntax errors.
- Expanded PHP lint on 2026-10-31: **104 PHP files** across `admin`, `includes`, `templates`, and `tests` passed; zero syntax errors.
- WooCommerce 11.2.1 integration tests against the disposable local database: `pricing-cart-coupon-audit.php` **39 checks passed**; updated `buy-now-cart-woocommerce.php` **35 checks passed**, including overlapping requests; `offer-woocommerce.php` **129 checks passed**; `quantity-setter-reentry.php` passed its raw-setter control and guarded SuperWoo path. They used synthetic carts/products; only the separate shipping CRUD fixture creates temporary local orders and deletes them. No checkout or payment was executed.
- `module-isolation.php` passed all four Offers/Smart Cart combinations: both off = ₹100, drawer only = ₹100 through the SuperWoo AJAX handler, Offers only = ₹90 through core WooCommerce add, and both enabled = ₹90 through the SuperWoo AJAX handler. It deleted its synthetic product/session in each run.
- The 39 pricing/cart checks covered the reported ₹3,745 cart: one 10% offer produced ₹3,370.50; offer plus an explicit 10% native coupon produced ₹3,033.45; coupon removal restored ₹3,370.50. They also covered free-gift pricing, repeated calculations, sale/custom prices, discount boundaries, tax display, coupon restrictions, shipping ₹75, fees, variable-sale badges, aggregate-stock rollback, and quantity reconciliation. The isolated quantity-interference case ended at the retained quantity and matching WooCommerce total.
- Quantity setter control: without SuperWoo's scoped guard, a synthetic `woocommerce_cart_item_set_quantity` callback changed a requested quantity 1→2 into 3 by recursively adding the same product. Through SuperWoo's AJAX setter, the nested same-line add was rejected, quantity 2 / $200 total were retained, and a separate test confirmed a different product could still be added by the callback.
- `shipping-order-persistence.php` passed on the disposable WooCommerce site: a metadata-only shipping label yielded no shipping line and an ₹833 total; a real ₹75 shipping item on ₹269 merchandise reloaded with one shipping line, ₹75 shipping total, ₹344 order total, and supplied synthetic billing/shipping addresses. The fixture deleted both orders and products; no gateway or payment state was created. HPOS remained off.
- The 35 Buy Now integration checks verified snapshot persistence, temporary product isolation, shipping-selection state, restore/retry/session replacement and same-customer binding. A real Woo session-row concurrency simulation confirmed a cart edit committed by request B survives request A's later gateway response/save. No order or payment was created.
- Node suite rerun: **28 passed, 5 failed**. Five browser-driven files remain blocked: four Chrome-based tests abort with `SIGABRT` or fail to start DevTools, and the cart-add performance test reports missing `SUPERWOO_TEST_CHROME` and `SUPERWOO_TEST_JQUERY`. The 28 non-browser tests passed.
- No test submitted checkout, created an order, or invoked a payment gateway. Shipping was tested with synthetic WooCommerce rates, not a production shipping provider or gateway.

## Existing evidence for prior 1.6.34 work

- 27 standalone PHP test scripts passed.
- 33 Node/browser tests passed.
- `tests/integration/pricing-cart-coupon-audit.php`: 39 checks passed.
- 101 PHP files linted; 0 failures.
- `git diff --check` passed.
- Offer lifecycle suite: 136 assertions passed.
- Current `tests/integration/offer-woocommerce.php` rerun: **129 real WooCommerce checks passed** against its separate disposable audit database.

## Environment and limitations

Current runtime: WP 7.1.4 / WC 11.2.1 / PHP CLI 8.5.11, HPOS off, no Razorpay plugin. Integration scripts skip the installed SuperWoo copy and load current source where required. Tests and site state relate to a disposable local database, not merchant staging. The standalone PHP suite passed 27/27; the 28/5 Node result reflects 28 unit/source tests passing and five browser environment failures. Pricing/cart, Buy Now concurrency, module isolation, synthetic order/shipping, quantity re-entry, and Offers are fresh runtime evidence. No browser checkout, real Razorpay callback, payment attempt, capture, refund, HPOS persistence, or production database was tested.

Phase B/E remains incomplete for browser, HPOS, checkout-mode, and Razorpay runtime coverage. The existing disposable database was accessed through an approved local-only test command; no service was restarted. Future summaries must continue distinguishing local evidence from staging/production verification.
