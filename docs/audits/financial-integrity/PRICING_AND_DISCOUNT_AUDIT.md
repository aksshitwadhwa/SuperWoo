# Pricing and Discount Audit — Phase A

**Date:** 2026-10-31 · **Status:** Source inventory plus existing local test evidence.

## Sensitive pricing paths

- `includes/class-bundle-offers.php:25,683-832`: priority-20 cart-total hook restores the prior offer price, selects one applicable rule, syncs gifts, and applies a percentage to eligible cart lines. It tracks the last applied price to avoid compounding and to recognize an external price callback. Re-entrancy is guarded per cart. It is the only active SuperWoo path found changing payable product prices.
- `includes/class-cart-drawer.php:165-213,927-997`: quantity updates validate WooCommerce stock and recalculate/persist totals. Coupon AJAX delegates to WooCommerce coupon APIs; no custom fee hook was found.
- `includes/class-discount-percentage.php:7-20`: changes catalog price HTML only; not payable prices.
- `includes/class-currency.php:11-22`: contains currency mutations but is not instantiated; runtime settings force multi-currency off.
- No active `woocommerce_cart_calculate_fees` or shipping-rate override was found.

Existing tests documented for 1.6.34: `pricing-cart-coupon-audit.php` 39 checks, offer lifecycle 136 assertions, pricing/cart standalone tests, and prior suite totals in `SUPERWOO_FULL_PLUGIN_AUDIT.md`. These establish local tested cases, not all product types/tax classes/plugins or production state. Coupon stacking is business-policy dependent; do not change without merchant approval.

## Risks / incidents

Offer/third-party price callback ordering and repeated recalculations can create interoperability risk. Known report had a double-discount defect and says it was fixed in 1.6.34; no new independent production evidence in this phase verifies all offer configurations. Incident #8784’s ₹269 line plus ₹75 shipping cannot be resolved by pricing source alone.

**Severity:** Medium potential financial impact. **Root cause:** no new defect confirmed in Phase A. **Regression:** sale price, offer threshold/discount, gift, coupon, taxes, quantity, repeated totals, and order line totals must match Woo cart and payment request. **Verification:** prior local checks pass; complete compatibility matrix not run.
