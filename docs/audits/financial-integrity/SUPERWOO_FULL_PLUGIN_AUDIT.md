# SuperWoo Full Plugin Audit — Phase A

**Audit date:** 2026-10-31  
**Phase:** A, read-only repository/environment discovery  
**Scope:** Local plugin source, local disposable WordPress/WooCommerce runtime, existing test artifacts, and the incident evidence supplied in this conversation. No production access, orders, payments, settings, or files were changed.

## Executive findings

| Severity | Finding | Status |
|---|---|---|
| High | `SuperWoo_Buy_Now_Cart` swaps the live WooCommerce cart for an isolated product cart around Razorpay Magic Checkout REST requests, then restores a saved session snapshot. This is a high-risk integration boundary for cart/session context, but no source evidence shows it writes order totals, shipping lines, or payment status. | Confirmed behavior; incident causality unverified |
| High | An overlapping normal cart request could commit an edit while an earlier Buy Now request retained an old in-memory session, then the later Buy Now response could write the stale snapshot over the newer cart. | Reproduced with two session objects and real WooCommerce session persistence; local correction verified (35-check cart/session integration). |
| High | Order Recovery can create a separate custom-status payment review order after explicit administrator action. It uses WooCommerce CRUD; it is not a normal checkout order/payment callback. | Confirmed behavior; scoped feature |
| Medium | Bundle offers mutate product object prices on `woocommerce_before_calculate_totals` and synchronize free gifts. This is intentionally monetary behavior and requires broad compatibility tests with external pricing/coupon plugins. | Confirmed behavior |
| Medium | SuperWoo cart drawer AJAX paths recalculate totals, synchronize quantities, and persist the cart session. No shipping-rate or checkout-order hooks were found in this module. | Confirmed behavior |
| Unknown | Production Razorpay plugin/version, Magic Checkout behavior, webhook delivery, checkout fields, shipping method state, HPOS mode, and the exact payment/order correlation for incidents #8780/#8784. | External evidence required |

## Runtime/test environment

Local disposable site: WordPress 7.1.4, WooCommerce 11.2.1, HPOS option `no`; no Razorpay payment gateway plugin was installed. PHP CLI is 8.5.11. The current source is SuperWoo 1.6.34; WooCommerce integration tests skip the installed SuperWoo copy and load the audited source where needed. This is synthetic local evidence, not merchant staging. Fresh integration results: 39 pricing/cart checks, **35 Buy Now cart/session checks** including a durable overlapping-request race, 129 Offers Engine checks, all four Offers/Smart Cart enablement combinations, quantity re-entry, and synthetic Woo order/shipping CRUD. The raw setter control reproduced duplicate re-entry (1→2→3); SuperWoo's guarded setter retained quantity 2 / $200 and allowed the callback to add an unrelated product. A shipping method metadata label alone produced no shipping item/charge, while a real ₹75 line on ₹269 merchandise persisted as a ₹344 order. The unrelated signed-update HTTP fixture and some browser tests remain unavailable/failing. None of these results validate the live Razorpay integration.

The supplied October 12/18 logs were searched for exact incident IDs 8780 and 8784; neither ID was present in those files. A prior log screenshot for a different order showed Razorpay `createWcOrder` completed and metadata mapping for order 8301, which demonstrates that one request worked, not that every payment was reconciled. No private customer data is reproduced here.

## Hook/dependency map (sensitive paths)

| Hook | Callback | Source | Priority | Effect | Checkout/payment exposure |
|---|---|---|---:|---|---|
| `woocommerce_before_calculate_totals` | `SuperWoo_Bundle_Offers::apply_discounts` | `includes/class-bundle-offers.php:25` | 20 | Changes eligible cart product prices, free-gift quantity/price, and offer markers; guarded against re-entry per cart. | Runs during cart and checkout totals; external price/coupon interoperability risk. |
| `woocommerce_get_cart_item_from_session` | `reset_offer_base_price_from_session` | `includes/class-bundle-offers.php:24` | 20 | Removes stale cached offer/currency markers before price recalculation. | Session hydration. |
| `woocommerce_cart_item_removed` | `sync_gifts_after_item_removed` | `includes/class-bundle-offers.php:26` | 20 | Reconciles qualifying free-gift lines. | Cart mutation; may trigger recalculation. |
| `woocommerce_checkout_create_order_line_item` | `record_free_gift_order_line` | `includes/class-bundle-offers.php:27` | 30 | Adds offer/gift metadata to generated line items; does not create the order. | Standard checkout line-item construction. |
| `woocommerce_add_to_cart` | `SuperWoo_Plugin::log_cart_add` | `includes/class-plugin.php:42` | 10 | Diagnostic logging. | Cart mutation observation only. |
| `woocommerce_add_to_cart_validation` | Buy Now restore + plugin logging | `includes/class-buy-now-cart.php:24`; `includes/class-plugin.php:43` | 1 / max | Restores saved cart before customer add; logging callback observes validation. | Cart/session boundary; must not break add flow. |
| `rest_dispatch_request` | Buy Now prepare/restore callbacks | `includes/class-buy-now-cart.php:20-22` | 3/4/5 | Snapshot and temporarily isolate cart for `/1cc/v1/order/create` with `pdpCheckout`; restores after callback. | Highest-risk gateway integration; exact third-party callback order is external. |
| `rest_request_after_callbacks` | `restore_after_razorpay_request` | `includes/class-buy-now-cart.php:23` | max | Restores saved cart after `/1cc/v1/` requests. | Runs after response generation; does not directly modify order/payment state. |
| Woo cart/drawer AJAX actions | `SuperWoo_Cart_Drawer::*` | `includes/class-cart-drawer.php:19-42` | default; request-scoped validation filters and temporary max-priority totals reconciliation | Add/remove/update/coupon/cross-sell, total recalculation, session save. | Cart/session only; no order/payment transition. Quantity corrections use WooCommerce's public setter with same-line re-entry protection. |
| `woocommerce_checkout_create_order_line_item` | `SuperWoo_Shoppable_Videos::order_attribution` | `includes/class-shoppable-videos.php:34` | 10 | Adds attribution metadata to checkout item. | Does not change amount/status. Feature-gated. |
| `woocommerce_currency`, `woocommerce_before_calculate_totals`, checkout order hooks | `SuperWoo_Currency::*` | `includes/class-currency.php:11-22` | varies | Currency conversion and order currency metadata if wired. | Class is not instantiated by active bootstrap; `enable_multi_currency` is forced false in `superwoo_get_settings()`. Dormant in observed runtime. |
| Recovery admin-post actions | `SuperWoo_Order_Recovery_Admin::*` | `includes/order-recovery/class-order-recovery-admin.php:10-18` | default | Explicit operator import/verification/recovery actions. | Separate administrative recovery workflow. |

No active SuperWoo registrations were found for `woocommerce_package_rates`, `woocommerce_cart_calculate_fees`, `woocommerce_after_calculate_totals`, `woocommerce_checkout_create_order`, `woocommerce_checkout_create_order_shipping_item`, `woocommerce_checkout_order_created`, `woocommerce_checkout_update_order_meta`, `woocommerce_checkout_order_processed`, `woocommerce_payment_complete`, or gateway `process_payment`. `class-cart-recovery.php` is not included/instantiated by the normal bootstrap. Normal payment status transitions are therefore outside the observed SuperWoo runtime.

## Highest-risk components

1. `includes/class-buy-now-cart.php:123-216,250-310`: nonce-guarded, product-validated cart replacement/restoration around Razorpay Magic Checkout. An overlapping-request stale-cart overwrite was reproduced and locally fixed using durable flow identity and persisted-cart rehydration. Real gateway/payment/shipping effects remain unverified.
2. `includes/class-bundle-offers.php:683-832`: repeated totals callbacks adjust prices, offers and gifts. Existing regression tests cover known double-discount issues; production third-party interactions remain untested.
3. `includes/class-cart-drawer.php:165-213,329-425,951-1015`: Smart Cart reconciles quantities through `WC_Cart::set_quantity()` and a temporary validation filter rejects recursive same-product/variation additions while setter callbacks run. A controlled WooCommerce 11.2.1 test reproduced the raw setter's duplicate-add risk and verified the guarded path retained the requested quantity and total while allowing a different product add. Same-line nested adds from extensions are suppressed only during the guarded operation; deployed extension compatibility still requires staging validation.
4. `includes/order-recovery/class-order-recovery-payment-record.php:105-216`: creates payment-only review orders after administrator verification/import. Preflight and pre-save failures now release only the incomplete claims matching that payment/source record. If WooCommerce save begins and then fails ambiguously, the claim remains to prevent duplicate recovery pending manual reconciliation. This is a separate recovery workflow, not normal payment processing.

## Incident disposition at Phase A

- **#8780 shipping missing:** unverified. SuperWoo source has no shipping-rate/order-shipping hooks. Shipping metadata alone cannot prove a payable charge existed in the final Razorpay order request.
- **#8784 ₹344 captured vs ₹269 Woo total, cancelled order:** unverified. ₹269 + ₹75 is arithmetically consistent with the captured amount, but checkout request, gateway callback/webhook, shipping item creation, and status history are absent. No evidence attributes cancellation to SuperWoo.
- **Missing customer street/name:** unverified. SuperWoo does not register checkout field persistence hooks. Buy Now copies selected product fields into the temporary cart; customer address creation/persistence belongs to checkout and Razorpay/Woo gateway integration.
- **Missing orders:** unverified. Supplied logs do not contain the incident IDs; the local environment has no Razorpay plugin. A delayed/missing callback, failed Woo persistence, or gateway integration defect cannot be distinguished.

## Phase A conclusion

No confirmed SuperWoo code path directly creates ordinary checkout orders, sets payment-complete status, captures/authorizes payments, or writes shipping rates/lines. SuperWoo can mutate cart price/cart session and can create explicitly requested recovery review orders. Proceed to isolated reproduction and static review only; production readiness is **NO-GO** pending transaction-level gateway evidence and staging compatibility tests.

## Phase B local update

The payment-only recovery workflow had a confirmed pre-order claim leak. It now conditionally releases the matching incomplete payment/historical-ID claims when a preflight check or pre-save step prevents record creation. If WooCommerce order save begins and the result is ambiguous, the claim remains to prevent duplicates. `tests/order-recovery-payment-record.test.php` now passes 28 checks, including a successful retry after corrected preflight evidence.

The standalone PHP suite passed 27/27 test files; the signed-update HTTP fixture passed when run with access to its ephemeral localhost endpoint. PHP lint passed for 104 files across `includes`, `admin`, `templates`, and `tests`; `git diff --check` passed. Fresh integrations against the hard-guarded disposable runtime passed: 39 pricing/cart checks, 35 Buy Now session-recovery/concurrency checks, a guarded quantity re-entry case, 129 Offers checks, synthetic order/shipping CRUD, and all four Offers/Smart Cart setting combinations. The Node suite had 28 unit/source tests pass and five browser tests blocked by Chrome `SIGABRT`/DevTools failures or missing Chrome/jQuery fixtures. The raw setter control reproduced callback re-entry; the guarded SuperWoo AJAX setter retained quantity 2 / $200 and allowed an unrelated product callback. The session-race control reproduced stale cart overwrite before the fix and verified that a committed concurrent cart edit survives after it. The shipping persistence fixture distinguished metadata-only shipping from a real Woo shipping line. No checkout submission, payment, gateway callback, staging, or production state was exercised; its synthetic order fixtures were deleted.
