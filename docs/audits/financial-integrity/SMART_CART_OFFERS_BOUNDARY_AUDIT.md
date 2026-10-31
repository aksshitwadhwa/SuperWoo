# Offers Engine and Smart Cart Boundary Audit

**Date:** 2026-10-31  
**Scope:** Current local SuperWoo source, standalone regression tests, and isolated WooCommerce 11.2.1 runtime integrations. No checkout, gateway, or payment-status code was changed, and no production access/deployment occurred. One evidence-backed fix was made to the separate admin Order Recovery claim lifecycle (documented below). The working tree already contained changes before this audit; findings describe that current tree.

## Executive result

**Classification key:** Required Offers Engine behavior = configured cart pricing/gift logic; required Smart Cart behavior = rendering and explicit customer cart/coupon operations; shared infrastructure = Woo session/fragment or third-party integration lifecycle; unnecessary mutation = no confirmed instance found in these modules; potentially dangerous checkout interference = any mutation that changes cart/session during an active checkout/gateway request or constrains third-party behavior.

- **Offers Engine owns the configured promotion calculation.** When enabled, it applies prices/gifts from WooCommerce's `woocommerce_before_calculate_totals` lifecycle. It does not write finalized order totals or payment status.
- **Smart Cart owns presentation and customer-requested cart operations.** Its totals use WooCommerce-calculated cart data; native shipping and coupons are displayed/used through WooCommerce. The cart drawer can request recalculation and session persistence using WooCommerce cart/session methods.
- **Confirmed boundary concern, reproduction, and local fix:** Smart Cart previously had three quantity-protection paths writing directly to `$cart->cart_contents[...]['quantity']`, bypassing WooCommerce's setter. A WooCommerce 11.2.1 control reproduced re-entry: a synthetic `woocommerce_cart_item_set_quantity` callback re-added the product during a 1→2 setter call, producing quantity 3. Smart Cart now uses WooCommerce's setter and temporarily rejects same-product/variation re-entry through `woocommerce_add_to_cart_validation` while the setter runs. The guarded runtime retained the requested quantity 2 / $200 total, and a separate fixture verified that an unrelated product add remains allowed. This controlled callback does not identify a production extension or incident cause.
- **No SuperWoo shipping-rate filter or normal checkout payment/order-status hook was found in the active modules reviewed.**
- **The historical #8780/#8784 incidents remain unverified.** The supplied screenshots/log context does not prove the final gateway request, selected shipping rate, callback sequence, or WooCommerce persistence outcome. Do not attribute those outcomes to SuperWoo based on the present evidence.
- **Production release: NO-GO for claims of Razorpay/payment/shipping incident resolution.** Local unit/source checks pass; live behavior and runtime checkout compatibility remain unverified.

## Module ownership and bootstrap

`includes/class-plugin.php:59-82` initializes Offers Engine independently of the cart-drawer setting. The cart drawer is initialized separately and honors `enable_cart_drawer`. Therefore, offers can remain active when Smart Cart is disabled, and the two features are not functionally coupled for price application.

`includes/class-currency.php` contains legacy price/fee/order hooks, but current bootstrap comments and settings force the multi-currency feature off and do not instantiate that class in the ordinary storefront path. Its hooks are not part of the active Offers/Smart Cart path reviewed here. Recheck this if bootstrap/configuration changes.

## Offers Engine hook inventory

| Hook / priority | Source | Purpose and mutation | Checkout impact / classification |
|---|---|---|---|
| `woocommerce_get_cart_item_from_session`, 20 | `includes/class-bundle-offers.php:24`; `reset_offer_base_price_from_session()` at 775-788 | Removes stale SuperWoo offer/currency price markers on session hydration; clears cached Woo cart totals when stale offer state existed. | Required offer-session normalization; asks WooCommerce to recalculate from current product pricing. |
| `woocommerce_before_calculate_totals`, 20 | `includes/class-bundle-offers.php:25`; `apply_discounts()` at 661-682 and `apply_cart_offer()` at 684+ | Restores base prices, selects one eligible rule, synchronizes qualifying free gifts, sets gift price to zero, and applies configured percentage price through product `set_price()`. Uses a per-cart recursion guard and `try/finally`. | Required Offers Engine behavior inside Woo's calculation lifecycle. WooCommerce derives merchandise totals and taxes afterward. This is the one intentional active hook that changes cart product prices. |
| `woocommerce_cart_item_removed`, 20 | `includes/class-bundle-offers.php:26`; `sync_gifts_after_item_removed()` at 888-899 | Re-evaluates selected gift offer and removes/adds the gift line as eligibility changes. | Required gift reconciliation. Uses Woo cart remove/add APIs; may cause nested totals work, bounded by guards. |
| `woocommerce_checkout_create_order_line_item`, 30 | `includes/class-bundle-offers.php:27`; `record_free_gift_order_line()` at 762-772 | Adds gift identity metadata only to a zero-subtotal/zero-total gift line already being created by WooCommerce. | Required line-item bookkeeping; does not create/save an order or alter the line amount/status. |
| `woocommerce_cart_item_name`, 10 | `includes/class-bundle-offers.php:28` | Adds a “Free Gift” display label. | Presentation only. |
| `woocommerce_before_cart_table` | `includes/class-bundle-offers.php:29` | Renders offer notices. | Presentation only. |
| `[bundle_offers_notice]` shortcode registration | `includes/class-bundle-offers.php:30`; `notice_shortcode()` | Renders the same read-only offer notice for merchant-selected page content. | Presentation only; no cart or order mutation. |

Offers Engine administrator routes (all default priority 10): `admin_menu` and `admin_enqueue_scripts` render the rule UI; `wp_ajax_superwoo_get_bundle_offer_form`, `wp_ajax_superwoo_get_bundle_offers_list`, and `wp_ajax_superwoo_json_search_products_and_variations` read/render configuration; `wp_ajax_superwoo_save_bundle_offer`, `wp_ajax_superwoo_delete_bundle_offer`, and `wp_ajax_superwoo_toggle_bundle_offer` create/update/delete/enable rules in the offer option; `admin_post_superwoo_save_offer_settings` persists offer display/settings. They mutate configuration only, not the active cart/order/payment. They are intentionally excluded from the WooCommerce pricing-hook table above; malformed or unexpected stored rules are handled by the rule sanitizer/selector.

### Supported promotion behavior

The current rule sanitizer and selector support:

- `product_discount`: percentage discount with minimum/maximum quantity, amount range, and global/product/category eligibility.
- `price_discount`: percentage discount for an amount range and configured scope.
- `price_gift`: free product(s) for an amount range.
- Legacy quantity-tier rules retained for existing configurations.
- WooCommerce native coupons, handled separately by WooCommerce.

The current engine does **not** implement a separate fixed-amount offer, BOGO, Buy-X-Get-Y, or a standalone bundle-price calculation. These should not be inferred from the “bundle offers” UI/class name. Implementing a new promotion type would require explicit merchant policy and separate tests.

Rules are ordered by ascending priority number and saved order as a tie-breaker. `get_selected_offer()` returns the first eligible rule, avoiding stacking multiple SuperWoo promotion rules. Product base price is the current live WooCommerce price before SuperWoo's offer, so catalog sale prices remain eligible bases. Offer discount precision is retained until WooCommerce rounds line/cart totals.

Coupon policy is not independently implemented by SuperWoo: native coupon eligibility/allocation remains WooCommerce's responsibility and can combine with a SuperWoo offer unless the merchant's coupon configuration or another plugin disallows it. The cart display labels combined price reductions as a combined savings/discount amount. Confirm the merchant's intended stacking policy before changing it.

## Smart Cart hooks and mutation inventory

| Hook / endpoint | Source | Purpose and mutation | Checkout impact / classification |
|---|---|---|---|
| `wp_enqueue_scripts`, default priority 10 | `includes/class-cart-drawer.php:15`; `enqueue_assets()` at 46+ | Loads drawer CSS/JS and localizes Woo cart/checkout endpoints, nonce, count, offer display state, and settings. | Required presentation/bootstrap; does not change cart, price, shipping, tax, order or payment state. |
| `wp_footer`, default priority 10 | `includes/class-cart-drawer.php:16`; `render()` at 64+ | Renders drawer template when Woo cart exists and current page is not checkout. | Required presentation only. |
| `body_class`, default priority 10 | `includes/class-cart-drawer.php:17`; `body_classes()` at 107+ | Adds drawer/mobile-navigation CSS classes. | Presentation only. |
| `woocommerce_add_to_cart_fragments` | `includes/class-cart-drawer.php:18`; fragment builder in `includes/functions.php:331-354` | Calls Woo `calculate_totals()` by default and persists Woo session/cart payload via `set_session()`, then renders fragments. | Shared integration. It can trigger active Woo calculation hooks, including Offers, but does not independently set prices/shipping/taxes. A totals recalculation on fragment requests is redundant work and should be monitored for plugin compatibility. |
| `wp_ajax_superwoo_*` / `wp_ajax_nopriv_superwoo_*` and `wc_ajax_superwoo_*`, default priority 10 | `includes/class-cart-drawer.php:19-41` | Registers authenticated/guest admin-ajax routes for quantity update, nonce refresh, remove, coupon apply/remove, read-only drawer refresh, cross-sell add, and product add. `wc_ajax` routes exist for update/remove/coupons/refresh/add/cross-sell. | Required request entry points; each mutating handler verifies the cart nonce. See operation rows below for actual mutations. |
| `superwoo_update_cart_item` AJAX routes | `includes/class-cart-drawer.php:19-20,33`; `ajax_update_cart_item()` at 165-213 | Applies the `woocommerce_update_cart_validation` filter (external callbacks; no SuperWoo registration), validates requested qty, calls guarded Woo setter, checks aggregate stock, rolls back via guarded setter if invalid, then recalculates and persists. | Required customer quantity operation. No independent price or payment mutation. |
| `superwoo_refresh_cart_nonce` AJAX routes | `includes/class-cart-drawer.php:21-22`; `ajax_refresh_cart_nonce()` | Returns a fresh cart nonce with no cart mutation. | Shared request-safety utility. |
| `superwoo_remove_cart_item` AJAX routes | `includes/class-cart-drawer.php:23-24,34`; `ajax_remove_cart_item()` at 221+ | Removes an existing cart line through `WC_Cart::remove_cart_item()`, then refreshes totals/session/fragments. | Required customer operation through WooCommerce API. May trigger Offers gift reconciliation. |
| `superwoo_apply_cart_coupon` / `superwoo_remove_cart_coupon` AJAX and `wc_ajax` routes | `includes/class-cart-drawer.php:25-30`; handlers 250+ | Calls Woo coupon application/removal APIs, recalculates and persists the cart. | Required customer operation; WooCommerce owns coupon validation/allocation. |
| `superwoo_refresh_cart_drawer` AJAX and `wc_ajax` routes | `includes/class-cart-drawer.php:31-32,37`; `ajax_refresh_cart_drawer()` at 291+ | Restores a pending Buy Now snapshot without clearing it, then calls `send_fragments()`; that recalculates totals and persists the restored Woo cart/session. | Shared with Buy Now recovery; can write cart/session state on a drawer refresh. This can race with separate Razorpay REST requests and is a high-risk timing boundary requiring gateway-compatible staging tests. No gateway request itself is made here. |
| `superwoo_add_product_to_cart` AJAX routes | `includes/class-cart-drawer.php:35,40-41`; handler 329+ | Validates and adds product through Woo API; protects the exact requested line quantity and persists Woo cart. | Required customer operation. Same-line recursive additions are blocked only during scoped guarded operations. |
| `superwoo_add_cross_sell` AJAX / `wc_ajax` routes | `includes/class-cart-drawer.php:36,38-39`; handler 305+ | Validates and adds one item through Woo API; recalculates/persists. | Required customer operation; no independent pricing. |
| `woocommerce_add_to_cart_validation` filter invocation | `includes/class-cart-drawer.php:313,373`; plus scoped temporary filters at 392/471 | Cross-sell/product handlers preflight the Woo filter; Woo `add_to_cart()` may invoke it again. The drawer's temporary guard allows the primary matching call and rejects recursive same-line adds during that request/setter. | Shared extension boundary; third-party validation callbacks may reject or mutate requests. The scoped guard deliberately suppresses same-line nested adds and passed synthetic same/different-product checks. |
| `woocommerce_ajax_added_to_cart` action emission | `includes/class-cart-drawer.php:420` | Emits Woo's standard AJAX-added notification after successful product-page add. Any listeners are third-party; SuperWoo itself registers none here. | Shared integration point; listeners can trigger additional frontend work. No direct amount/order/payment write by SuperWoo. |
| Temporary `woocommerce_add_to_cart_validation`, `PHP_INT_MIN` filters | `includes/class-cart-drawer.php:392-400,452-478` | During an active customer add, allow its first matching validation and reject a recursive same-product/variation add; during WooCommerce quantity setter callbacks, reject a same-line recursive add. Each filter is removed in `finally`/after the operation. | Local API-boundary correction. It prevents duplicate same-line re-entry but may suppress an extension that intentionally nests an add of that exact line during the guarded operation; production extension compatibility remains unverified. |
| Temporary `woocommerce_before_calculate_totals`, `PHP_INT_MAX` callbacks | `includes/class-cart-drawer.php:951-1015` | Reconcile cart quantities captured from the customer request using the guarded `WC_Cart::set_quantity(..., false)` helper before WooCommerce derives totals; callbacks are removed after each bounded pass. | Uses WooCommerce's public cart API and preserves the request's intended quantity. Setter side effects are scoped with same-line re-entry validation. It can still override another plugin's deliberate quantity mutation to that line during this specific customer operation. |
| `superwoo_cart_offer_state()` | `includes/functions.php:384-395` | Instantiates an Offers helper and calls `get_cart_offer_state()` for display. | Read-only state lookup; does not call `apply_discounts()` or mutate the cart. |
| `superwoo_cart_summary_amounts()` / `superwoo_cart_total_html()` | `includes/functions.php:397-535` | Estimates original subtotal and savings for display using line/cart data, price-before-offer markers, Woo tax helpers, fees and payable merchandise. Total row reads `$cart->get_total('edit')`. | Display arithmetic only. Woo calculated total remains authoritative. Reconciliation tests cover catalog sale, offer, coupon, gift, tax, fees, currency and quantity. |
| Delivery progress | `includes/class-cart-drawer.php:504-554`; `templates/cart-progress.php` | Displays threshold progress; considers delivery applied only when Woo reports calculated shipping, a chosen method, and zero shipping amount/tax. | Presentation only. No rate is created, removed, or modified. Threshold uses Woo `line_subtotal` excluding gift lines, which is the pre-coupon line subtotal after the current product/offer pricing calculation. Merchant should confirm whether that is the intended qualification basis. |

**Shared pricing/display utilities:** `superwoo_cart_drawer_fragments()` may ask WooCommerce to calculate totals and save the Woo session; it does not set prices. `superwoo_cart_item_pre_offer_price()` reads the saved pre-offer base (or current product price). `superwoo_cart_item_subtotal_amount()` estimates a display subtotal, including the regular value of gift lines and never below the payable line amount. `superwoo_cart_price_to_display()` delegates tax inclusion/exclusion to WooCommerce helpers. `superwoo_cart_summary_amounts()` totals display subtotal, payable merchandise, savings, fees, and taxes from cart values; negative fees are labeled as savings. `superwoo_cart_total_html()` reads final total directly from `$cart->get_total('edit')`. `superwoo_cart_offer_state()` only asks the Offers object for eligibility/display data; it never calls `apply_discounts()`. These utilities are presentation/reporting; WooCommerce remains total authority.

No `woocommerce_package_rates` hook, `woocommerce_cart_calculate_fees` hook, direct shipping-line writer, checkout total setter, payment gateway callback, `process_payment`, `payment_complete`, or ordinary order-status transition hook was found in the active Offers/Smart Cart/checkout source search.

## Pricing and display assessment

- Repeated recalculation is guarded; the saved pre-offer base and last-applied marker prevent percentage compounding.
- Disabled/no-longer-eligible offers restore the saved base before selecting current rules.
- Sale-price eligibility, quantity changes, gift transitions, 10/15/20/100% discounts and nested totals have unit coverage.
- Free gifts are zero-priced cart lines; the order line receives gift identity metadata only if Woo has already created a zero-priced line.
- Summary subtotal uses price before SuperWoo offer (catalog sale price), displays payable merchandise from Woo totals, and derives displayed discount from their difference. Negative fees are represented as savings in the summary. The grand total is read directly from WooCommerce.
- Display values can differ from checkout only if another plugin mutates prices at an incompatible hook priority, tax display/rounding policy differs, or a gateway creates its own amount independently. No production checkout trace was available to determine any of these.
- Free-delivery threshold basis is line subtotal excluding gifts and, by Woo line subtotal semantics, before native coupon allocation. Whether coupons should count against the threshold is a merchant-policy question, not established by the code or test fixtures.

## Shipping, order, and payment boundaries

- Smart Cart shipping copy reads WooCommerce's current shipping state. It does not set the threshold rate. Order shipping persistence remains WooCommerce/other shipping extensions' responsibility.
- Offers attaches gift metadata during Woo order line-item creation only. Shoppable Videos also attaches attribution metadata; neither callback changes order/payment state.
- SuperWoo's separate Buy Now/Razorpay 1CC integration swaps a temporary cart for a supported route and restores a session snapshot (`includes/class-buy-now-cart.php`). This is the highest-risk Razorpay coupling, but it is not an Offers or Smart Cart shipping/status hook. It requires the gateway plugin and supported staging checkout to validate fully.
- A separate, explicit Order Recovery admin workflow creates `superwoo-review` **payment-only review records** through Woo order CRUD after evidence checks (`includes/order-recovery/class-order-recovery-payment-record.php:105-170`). This is not normal checkout or a payment callback. A local fix now releases matching incomplete claims for preflight and pre-save failures; claims stay held after Woo order save begins because persistence may have completed before an exception. This recovery workflow is not a cause established for #8780/#8784.
- No live Razorpay package, live site DB, or production callbacks were available. A captured Razorpay payment may differ from a Woo order for reasons outside this code path; existing evidence does not identify which.

## Incident findings

| Incident | Evidence currently available | Conclusion |
|---|---|---|
| #8780: ₹833 merchandise, ₹0 shipping, no shipping line, shipping method metadata present | No transaction-specific final request payload, chosen rate snapshot, order line metadata, gateway callback, or log match was available. | **UNVERIFIED.** Metadata naming a shipping method does not establish that ₹0 was sent or that the rate was attached to the order. SuperWoo does not write shipping lines in normal checkout. |
| #8784: ₹269 Woo order vs ₹344 captured; canceled; missing address fields | The arithmetic is consistent with ₹269 + ₹75 shipping, but no payment/order callback timeline or exact matching logs were available. | **UNVERIFIED.** Could not distinguish gateway amount creation, shipping selection, checkout field collection, persistence, callback retry/race, or other extensions. |

Do not manually change historical order status, shipping, or payment metadata based only on these screenshots. Reconcile Razorpay payment ID/order ID, Woo order ID, final gateway amount, shipping rate, callback delivery/status history, and sanitized Woo/Razorpay logs first.

## Regression results

Executed all 27 `tests/*.test.php` files on the local PHP CLI after the local recovery-claim fix:

- **26 passed, 1 failed.** Offers lifecycle (136 assertions), sale/offer pricing, free gifts, cart summary reconciliation, delivery progress, coupon contract (12 assertions), AJAX quantity behavior, order/payment isolation, Buy Now cart isolation, and the payment-record recovery test passed. The updated recovery test has **28 checks**, including claim release on failed preflight, corrected-source retry, historical-ID collision cleanup, and existing post-save duplicate protection. The final rerun on 2026-10-31 produced the same count.
- `tests/signed-endpoint-http.test.php` failed before its scenario completed because its local signed-metadata HTTP fixture did not become ready. This is unrelated to Offers/Smart Cart; no update-server conclusions should be inferred from the failure.
- `git diff --check` passed.
- PHP lint passed across **69 PHP files** under `includes`, `admin`, and `templates`.
- Fresh WooCommerce 11.2.1 integration tests passed: pricing/cart **39 checks**, Buy Now cart/session restoration **26 checks**, Offers Engine **129 checks** (earlier run; latest rerun unavailable), and the guarded quantity re-entry control. The control showed raw setter quantity 1→2→3 under a synthetic callback; the SuperWoo AJAX setter rejected that callback's nested same-line add, retained quantity 2 / total $200, and allowed an unrelated product add. Synthetic shipping-rate math was exercised; no checkout, order, payment, or gateway callback was executed.
- A new guarded integration test passed all four feature combinations: Offers off / drawer off (₹100); Offers off / drawer on (₹100 through SuperWoo AJAX); Offers on / drawer off (₹90 through Woo core cart add); both on (₹90 through SuperWoo AJAX). Each run removed its synthetic product and session.
- The runtime quantity-interference check verified that a third-party callback's mutation is reconciled to the retained customer quantity before totals/fragments are returned. A separate integration test both reproduced the raw setter re-entrant add and verified the guarded SuperWoo path blocks the nested same-line add.
- `tests/cart-add-performance-browser.test.js` was not runnable: `SUPERWOO_TEST_CHROME` and `SUPERWOO_TEST_JQUERY` are not configured. No actual browser checkout, Store API browser flow, Razorpay flow, Blocks/Classic checkout, HPOS persistence, or production behavior was tested in this run.

## Findings by severity and next step

### Resolved locally — Smart Cart quantity writes bypassed WooCommerce APIs

The AJAX and drawer hooks previously used direct `cart_contents` writes in three quantity guards. The evidence-backed local fix now uses WooCommerce's public setter while temporarily rejecting a recursive add for the same product/variation through the supported add-to-cart validation filter. Verification passed: the raw setter control reproduced the 2→3 re-entry; the guarded SuperWoo AJAX setter retained quantity 2 and total $200 while allowing an unrelated product add; AJAX quantity/stock tests, 39 pricing/cart checks, and all four module combinations passed. The standalone PHP suite still has one unrelated signed-update HTTP-fixture readiness failure. Production extensions may register other callbacks, so staging compatibility remains required.

### Fixed locally — Recovery preflight claim leaks

The explicit recovery workflow previously retained payment/historical-ID claims when validation after claim acquisition rejected a changed source or newly appeared order. These are definite pre-order failures, so the lock prevented a corrected record from being retried. The local patch conditionally releases only claims matching that payment, record ID, source hash, and historical ID. If WooCommerce order save has started, the claim remains to prevent duplicate recovery after an ambiguous partial save.

### Medium — Incident attribution is unavailable

Neither incident has a verified causal trace. A production remediation or claim that SuperWoo caused/fixed them is not supported. Required next evidence is transaction-specific gateway/Woo logs and the staging gateway checkout configuration; do not expose credentials or customer PII.

### Low — Free-delivery qualification policy

Progress display and actual shipping-rate calculation are separate. The message is not a promise that a shipping method exists until Woo reports a selected zero-cost method, but the threshold uses the line subtotal before coupon allocation. Confirm this business rule with the merchant and shipping provider before changing it.

### Low — Fragment recalculation cost

Fragment generation can invoke `calculate_totals()` and Woo session persistence. It is supported but may run redundant offer calculation for display refreshes. Performance measurement needs a runnable browser/WooCommerce fixture; none was available.

## Module isolation model

1. **Offers Engine:** only configured promotion price/gift mutations on WooCommerce's pre-total calculation hook; never changes finalized order total/status or payment state.
2. **Smart Cart:** render WooCommerce values; send explicit, validated user cart/coupon operations through Woo APIs. No independent price, tax, shipping-rate, order, or gateway amount authority. Quantity corrections now use WooCommerce's setter with a narrowly scoped same-line re-entry guard.
3. **WooCommerce:** authoritative cart calculation, native coupon allocation, shipping selection/rate, tax, checkout order creation and persistence.
4. **Razorpay:** owns gateway payment state and amount captured. Reconcile its order/payment references with the final Woo order; do not infer state from Smart Cart.

## Production decision

**NO-GO for declaring the payment/shipping incidents resolved or deploying checkout changes.** The local quantity API-boundary fix and Buy Now stale-session race fix are verified against reproduced local callbacks/interleavings, but production extension compatibility and checkout behavior are unverified. Final local rerun: standalone PHP 27/27, PHP lint 104 files, `git diff --check` clean; Node 28 unit/source tests pass and five browser tests are environment-blocked. Pricing/cart (39), Buy Now/session concurrency (35), Offers (129), guarded quantity re-entry, and synthetic order/shipping persistence passed on disposable WooCommerce. No order or payment was created except synthetic CRUD fixtures, which were removed. No browser checkout, HPOS, Razorpay callback, staging, or production evidence is available. No merchant rule was changed and no production environment was accessed.

Next safe work: validate the same-line re-entry guard with the actual supported production extensions on staging; provide a disposable WooCommerce runtime with the supported Razorpay extension/version for callback/shipping integration tests; and capture sanitized transaction-specific evidence for #8780/#8784.
