# SuperWoo Price, Cart, Coupon and Discount Audit

**Date:** 2026-10-31  
**Audited version:** 1.6.33 working tree, whose runtime files match the previously published ZIP byte-for-byte. Archive SHA-256: `a2140b8a093ba40501205e548e53488f50305b26026c722d0b53b5f7cf48510b`. The workspace includes prior release changes relative to Git commit `082e6cd`; no runtime plugin file was edited for this audit.

**Result: seven confirmed local findings; no clean functional signoff.** Two findings can produce incorrect amounts when other cart/pricing integrations are present. The remaining findings affect validation, discount/tax display, or advertised currency behavior. Reproducing a conditional integration defect does not establish that the triggering integration/settings are enabled on the merchant's live site.

## Scope and execution

Reviewed all runtime commerce mutation entry points and their callers: cart drawer AJAX/Store API interactions, Buy Now preservation, offer selection/application, free gifts, cached base prices, coupon handlers, quantity protection, tax/fee/shipping presentation, percentage badges, variation-card pricing, shoppable-video additions, currency boot/configuration, and dormant cart-recovery code. Product metadata, settings persistence and explicit administrative recovery are covered by the existing regression suites. This is a commerce audit, not a full security, hosting, compatibility, or live-payment certification.

Tests used the existing disposable WordPress 7.1.4 / WooCommerce 11.2.1 / PHP 8.5.11 site at `http://127.0.0.1:8770`, with an exact database guard for `superwoo_phase14_candidate`. The older offer integration suite used its separate guarded `superwoo_offer_audit` database. No production page interaction, customer cart, order, payment, site setting, plugin file, update feed, or deployment was changed during this audit.

Machine-readable evidence: [pricing-cart-coupon-1.6.33.json](evidence/pricing-cart-coupon-1.6.33.json). Reproduction: `tests/integration/pricing-cart-coupon-audit.php`.

## Findings by priority

| ID | Priority | Finding | Trigger | Observed result |
|---|---|---|---|---|
| F1 | High | Quantities restored after total calculation leave stale line/cart amounts | Another integration changes an existing line during the final totals pass | Quantity 1 of a ₹50 item is retained, but total includes 2: ₹200 instead of ₹150 |
| F4 | High | Cached pre-offer price overrides a new custom price | Dynamic/add-on pricing changes between totals passes while offers module is enabled | Requested ₹120 becomes ₹110, even with no offer rules |
| F2 | Medium | Recommendation Add bypasses add-to-cart validation filters | A restriction uses WooCommerce's normal validation hook | Cross-sell adds an item that the regular Add handler rejects |
| F3 | Medium | Quantity endpoint bypasses update validation and aggregate stock checks | Min/max rules or separate lines sharing product/variation stock | Four units accepted into cart when stock is three; WooCommerce's later stock check rejects it |
| F5 | Medium | Cart display uses shop tax mode for its subtotal basis | Shop and cart tax-display settings differ | An undiscounted ₹100 product with 18% tax is shown with a phantom ₹18 discount |
| F6 | Medium | Mixed variations can advertise 100% off incorrectly | Percentage badges enabled, one variation on sale and another without a sale price | Real sale is 20%; parent badge says “-100%” |
| F7 | Medium | Currency settings advertise checkout conversion that is not booted | SuperWoo multi-currency enabled | Helpers display USD while WooCommerce remains INR |

### F1 — Stored quantities and totals can disagree

**Source:** `includes/class-cart-drawer.php:934`, `:939`, `:942`, and quantity restoration at `:863`.

`send_fragments()` calculates totals, then calls `restore_customer_cart_quantities()`, which can change or remove lines without another totals pass. `persist_cart_session()` then stores those altered quantities together with line totals and cart totals calculated for the previous quantities. The final-priority protector only covers the specific newly added/edited line; other existing lines can still be changed by an integration during calculation.

**Reproduced:** start with item B at ₹50 × 1; add item A at ₹100 × 1. An extension-style callback changes B to quantity 2 during the final totals pass. SuperWoo restores B to 1 but reports/stores total ₹200. A clean recalculation with unchanged retained items returns ₹150. This was exercised through the actual SuperWoo Add handler using real WooCommerce cart objects.

**Impact:** an incorrect quote, line total or stored cart total persists until another valid recalculation. Whether it reaches checkout depends on that checkout's recalculation/session behavior; no production overcharge was observed or tested.

**Remediation:** reconcile every retained line before the authoritative totals calculation, or perform a bounded fresh calculation whenever post-calculation reconciliation changes contents. Verify line totals, coupon allocation, fees, taxes, shipping and final totals against the final quantities. Preserve re-entrancy safeguards.

### F4 — The offers module can freeze another integration's price

**Source:** `includes/class-bundle-offers.php:687`, `:788`, `:798`.

The offers module caches `_superwoo_offer_base_price` and restores it on each totals pass. It restores that cached price even when there are no qualifying rules. A legitimate new price set by another earlier pricing hook is overwritten by the older cached base.

**Reproduced:** an extension-style priority-10 callback sets a product to ₹110, then ₹120 on the next calculation. With SuperWoo offers enabled but the rule list empty, the cart stays at ₹110. Removing only SuperWoo's offer calculation hook gives ₹120. No catalog price or product record was changed by the simulated pricing hook.

**Impact:** undercharging or overcharging when add-ons, dynamic pricing, customer pricing or similar integrations update the line's price. This is conditional on those integrations; their presence on the live store was not established.

**Remediation:** distinguish a price written by SuperWoo from a newly supplied external price. Avoid overwriting untouched line prices when no offer applies. Refresh the base only under a defined ownership strategy that also prevents repeated discount compounding. Test both increases and decreases and session hydration.

### F2 — Cross-sell additions bypass normal validation

**Source:** `includes/class-cart-drawer.php:288` and `:299`; compare the regular Add handler's explicit validation at `:352`.

The cross-sell handler calls `WC()->cart->add_to_cart()` directly. That cart method performs core product/stock checks, but it does not invoke the front-end `woocommerce_add_to_cart_validation` filter on behalf of callers. The regular SuperWoo Add handler explicitly invokes that filter; the cross-sell handler does not.

**Reproduced:** a filter returning false blocks the regular Add handler. The same filter is never called by the cross-sell handler, which returns success and inserts the item.

**Impact:** extensions enforcing purchase restrictions, required add-on selections, membership eligibility or other conditions through that hook can be bypassed from recommendations. Core purchasability and stock checks were not shown to be bypassed by this finding.

**Remediation:** run the same native validation contract before a recommendation add, including the appropriate product type/options and quantity. Return the validation notice and leave the cart unchanged on rejection.

### F3 — Quantity validation is incomplete

**Source:** `includes/class-cart-drawer.php:165`, `:182`, `:190`.

The endpoint checks sold-individually and the individual line's maximum purchase quantity, then calls `set_quantity()`. It does not call `woocommerce_update_cart_validation` and does not validate required stock across all lines sharing a stock-managed product ID, including variation-parent stock.

**Reproduced A:** an update-validation filter that returns false receives zero calls; the endpoint accepts a change from one to three units.

**Reproduced B:** a product with stock 3 is in two distinct cart lines, initially quantity 1 each. Updating one line to 3 returns success, leaving cart quantity 4. `WC()->cart->check_cart_item_stock()` rejects the resulting cart.

**Impact:** cart accepts invalid quantities and presents an unfulfillable quote, leading to later checkout failure. This test does not show overselling or a successful payment: normal WooCommerce stock validation still rejects the cart. Min/max or quantity-step extension rules may also be ignored.

**Remediation:** invoke native update validation; account for all lines sharing the managed-stock ID and held stock; roll back tentative changes on rejection. Preserve WooCommerce's sold-individually and backorder behavior and the normal checkout validation.

### F5 — Tax mode creates misleading discounts

**Source:** `includes/functions.php:463`, particularly `:483`; related unit-price display in `templates/cart-drawer-inner.php:49`.

`wc_get_price_to_display()` defaults to the shop's tax-display mode. The function receives `$including_tax` for the cart, but uses that flag only for the payable line and not for the pre-offer subtotal basis. Existing unit tests used a mock that always made the helper follow the cart's mode, so they missed differing shop/cart settings.

**Reproduced A:** product ₹100 excluding 18% tax, shop displays including tax, cart excluding tax. No coupon or offer applies. WooCommerce total is ₹118, but the drawer reports subtotal ₹118, discount ₹18, tax ₹18. The total reconciles arithmetically, but the discount is fictitious.

**Reproduced B:** shop excluding tax, cart including tax, 10% automatic offer. Actual total is ₹106.20. Expected subtotal/discount are ₹118 / ₹11.80; drawer shows ₹106.20 / ₹0. This is a presentation defect; these tests did not find an incorrect WooCommerce tax charge.

**Remediation:** derive pre-offer and displayed unit values explicitly using the cart's tax context, consistent line-level rounding and WooCommerce's cart tax rules.

### F6 — Empty variation sale price becomes a 100% discount

**Source:** `includes/class-discount-percentage.php:18`, `:20`, `:24`.

`sale_percentage()` casts an empty sale-price string to zero. For a variable parent with any sale variation, `variable_percentage()` calls this helper for all children and takes the maximum. A non-sale child consequently contributes 100%.

**Reproduced:** a real variable product with one variation regular ₹100 / sale ₹80 and another regular ₹200 / empty sale price produces a “-100%” parent badge. The true sale variation is 20% off. The defect needs `show_discount_percentage` enabled and this mixed variation configuration.

**Remediation:** reject empty sale prices before casting and consider only eligible variations currently on sale. Cover future/expired sales and hidden/unavailable children when defining the badge policy. Cart prices were not changed by this display helper.

### F7 — Multi-currency UI and runtime disagree

**Source:** `admin/views/settings-page.php:289`, boot in `includes/class-plugin.php:76`, helper in `includes/class-currency.php:676` and `includes/functions.php:312`.

The settings UI promises charging checkout in the selected currency. The current composition root does not call `SuperWoo_Currency::hooks()`, and `superwoo_currency()` only creates the object. Nevertheless, display helpers consult its enabled setting and perform their own conversion.

**Reproduced on the active disposable 1.6.33 plugin boot:** in-memory settings enable INR/USD, default USD and rate 0.01. Selected helper currency is USD, actual WooCommerce currency remains INR, and both the currency filter and price-restoration hook are absent. A ₹3,000 notice formats as $30. No setting was saved.

**Impact:** misleading configuration and mixed-currency messaging if this feature is enabled. This audit did not find the dormant currency class actively converting checkout amounts in the current standard boot.

**Remediation:** retire/disable the unsupported controls and conversion helpers, or implement a separately reviewed end-to-end currency design. Do not simply switch the dormant hooks back on: its fixed coupon, shipping, tax and gateway currency compatibility has not been established, and that would change actual checkout amounts/currency.

## Controls that behaved correctly

- The ₹3,745 cart receives one automatic 10% offer reduction, giving ₹3,370.50 at two display decimals. Repeated calculations do not compound it. The existing 129-check suite additionally covers zero/two decimal modes and offer boundary transitions.
- A separate valid 10% coupon reduces ₹3,370.50 to ₹3,033.45, a combined 19% reduction from the original subtotal. Removing it restores the offer-only amount. Automatic offers and coupons currently stack; an `individual_use` coupon excludes other coupons, not SuperWoo's price adjustment. A merchant-wide promotion cap/exclusivity rule is a policy decision not implemented here.
- Real percent, fixed-cart and fixed-product coupon apply/remove handlers behaved correctly. Native expiry, minimum/maximum spend, usage limit, product inclusion, exclude-sale and individual-use controls rejected inappropriate coupons in these fixtures.
- A free gift costs zero even when a paid copy of the same product is present; the purchased copy remains priced normally.
- A ₹500 physical product plus a synthetic ₹75 shipping rate totals ₹575. Positive and negative fees reconcile correctly in the tested no-tax fixture. This does not validate the merchant's real shipping zones, carrier plugins or mixed tax/fee configurations.
- The prior 26-check real cart/session Buy Now suite passes, as do the existing browser and order/payment isolation checks. This does not exercise the live Razorpay dismissal flow or simultaneous requests from different tabs.

## Test evidence and limits

| Check | Result |
|---|---|
| New audit reproduction/control harness | 36 assertions matched expected results; this includes reproducing the defects, not passing them as correct behavior |
| Standard-boot currency observation | Confirmed selected USD vs actual INR and absent currency hooks |
| Existing standalone PHP suites | 27 scripts passed |
| Existing Node/browser suites | 33 passed, 0 failed/skipped; Chromium sandbox enabled |
| Existing real WooCommerce offer integration | 129 checks passed |
| Real Buy Now cart/session integration | 26 checks passed |
| Runtime PHP lint / JS syntax | 71 PHP files / 15 JS files passed |
| New audit harness syntax / diff check | Passed |
| Runtime files vs published 1.6.33 ZIP | Exact match before/after the audit |
| Candidate fixture cleanup | Zero audit products, coupons or tax classes remain |
| Stored plugin settings | Unchanged; SHA-256 `16708407865b0b032b31332e0bff89d7114b8d0f9c4fb0b342d88ed8a8c0fed4` |

The new tests use real cart/session/product/coupon/tax objects and storage, plus explicitly synthetic extension callbacks and in-memory shipping rates. They simulate separate AJAX controllers within one CLI process and clean up their products, coupons and tax data. Earlier harness attempts were corrected for native add-time calculation, controller lifetime, coupon array keys and shipping availability; those harness setup errors are not counted as product findings. The older offer suite operates on its own disposable database and retains its pre-existing synthetic fixture convention.

WP-CLI emits a pre-existing PHP 8.5 React dependency deprecation. It did not prevent the final passing runs. No exploit payload, production order, payment authorization/capture, refund, webhook, live customer-data inspection or infrastructure change was performed.

## Recommended remediation order

1. Fix F1 and F4, then convert their audit reproductions into regressions expecting consistent final quantities and the correct external base price.
2. Unify recommendation and quantity validation with WooCommerce (F2/F3), including shared stock and rejection rollback.
3. Correct tax-context presentation and variation percentages (F5/F6).
4. Remove the misleading currency promise or scope a dedicated compatibility project (F7).
5. Verify the fixes against an export of the live store's active extensions, offer rules, tax settings, coupon restrictions and shipping configuration on staging before publishing another release. Do not infer current live exposure solely from these synthetic conditions.

This audit added only its report, evidence and reproduction harness. It did not fix or deploy the newly identified defects.

## Local remediation addendum — 2026-10-31

The seven findings above were subsequently addressed in the local development tree. This addendum records the remediation outcome without changing the historical audit observations.

| Finding | Local remediation |
|---|---|
| F1 — Cart summary used stale line quantities | Cart quantity AJAX now validates stock, rolls back rejected changes, and recalculates the complete cart using the authoritative retained quantities before returning fragments. |
| F2 — Cross-sell bypassed WooCommerce add validation | Cross-sell additions now run `woocommerce_add_to_cart_validation` and return the WooCommerce error on rejection. |
| F3 — Quantity AJAX bypassed validation/stock checks | Quantity changes now use the native validation hook and cart-wide stock check; rejected changes restore the old quantity and totals. |
| F4 — Dynamic external price was replaced with stale offer cache | The offer module tracks the last price it applied and reconciles that marker against later external prices, so external price changes become the new base and the offer is reapplied once. |
| F5 — Tax display contexts could create phantom discount rows | Cart summary and line prices now use WooCommerce's explicit cart tax-display context. |
| F6 — A non-sale variation could produce a 100% badge | Empty sale prices are ignored and variable badges consider only variations currently on sale. |
| F7 — Currency UI promised unsupported conversion | Multi-currency is fail-closed and its misleading controls were removed. Legacy settings and conversion markers are ignored; prices use the store currency. |

Regression coverage was updated in the AJAX, cart-pricing and integration harnesses. Verification on the disposable local WordPress/WooCommerce runtime completed after the changes:

- All standalone PHP regression scripts passed; PHP lint passed for all 101 PHP files under `admin`, `includes`, `templates` and `tests`.
- JavaScript suite: 33 passed, 0 failed, 0 skipped.
- New WooCommerce pricing/cart/coupon integration harness: 39 checks passed, including reconciled quantity totals, validation rejection/rollback, custom dynamic prices, repeated offer calculations, tax-inclusive/exclusive display, coupon stacking/removal, gift pricing, shipping/fees, mixed variation sale badges and store-currency fallback.
- `git diff --check` passed.
- The separate older `tests/integration/offer-woocommerce.php` was not rerun: its disposable database had stopped. The standalone 136-assertion offer lifecycle test passed, and the new 39-check harness exercised offer/cart totals on the available disposable runtime.

These results establish local behavior for the covered WooCommerce fixtures, not compatibility with every live-store extension, offer configuration, tax/shipping plugin or concurrent-cart scenario. No live order, payment, production database or site setting was changed. The verified 1.6.34 package was subsequently published to the existing WordPress update feed; individual customer sites still need to install it before the fixes take effect there.
