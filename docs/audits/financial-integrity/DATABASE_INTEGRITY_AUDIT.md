# Database Integrity Audit — Phase A

**Date:** 2026-10-31 · **Status:** Static source review; no production database access.

No direct SQL writes to WooCommerce order/order-item tables were found by source search. Recovery orders/items use WooCommerce CRUD (`WC_Order`, `WC_Order_Item_Product`); recovery import and video analytics write plugin-owned tables using `$wpdb`/`dbDelta`. `class-cart-recovery.php` has cart/session/order metadata behavior but is not loaded or instantiated by current `superwoo.php` bootstrap.

The order-recovery claim mechanism uses `add_option` for payment and historical-ID idempotency. The local update conditionally releases its own incomplete claims when a historical-ID collision, changed source, newly visible matching order, or pre-save failure prevents creation. If WooCommerce save begins and throws/returns ambiguously, the claim remains to prevent duplicate records until an administrator reconciles whether the order persisted. No evidence shows these claims modify normal Woo order state. The updated PHP regression covers rejected claims, retry after corrected evidence, and post-save duplicate protection.

HPOS production setting is unknown. The local test DB was HPOS off. No comparison between HPOS and legacy order tables is possible from the supplied logs alone. Do not query or modify production DB during this phase.

**Severity:** Medium for ambiguous post-save recovery claims; High unknown for production incident. **Verification gap:** synthetic HPOS/legacy runtime tests remain unavailable. **Root cause for missing orders:** unverified.
