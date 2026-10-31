# Plugin Compatibility Audit — Phase A

**Date:** 2026-10-31 · **Status:** Environment inventory.

Local test environment: macOS arm64, PHP CLI 8.5.11; disposable WP 7.1.4 / WC 11.2.1 / SuperWoo 1.6.33, HPOS disabled, no Razorpay plugin. The earlier 1.6.34 test run is documented in the full audit and release reports. Production WP/WC/PHP, HPOS, theme, checkout block/classic status, caching/minification, pricing plugins, and Razorpay version are unknown.

Compatibility-sensitive SuperWoo features are: `Buy_Now_Cart`’s Razorpay route/session coupling; bundle offer cart price mutations; cart drawer AJAX/session recalculations; and custom recovery order CRUD/status. Multi-currency hooks exist in `class-currency.php` but are dormant in active bootstrap; setting is forced off by `superwoo_get_settings()`.

**Risk:** High for untested Razorpay and HPOS combinations. **Required matrix:** supported WP/WC/PHP versions, HPOS on/off, Classic/Blocks, guest/login, shipping/tax, cart/offer/coupon, relevant payment extensions, and cache/minification. No production compatibility claim is supported.
