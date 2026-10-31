# Order Persistence Audit — Phase A

**Date:** 2026-10-31 · **Status:** Read-only.

## Normal checkout boundary

The active bootstrap (`superwoo.php:122`; `includes/class-plugin.php:20-90`) wires cart/pricing display and line-item metadata features but no ordinary Woo order creation, `process_payment`, `payment_complete`, `set_paid`, or order-status transition hooks. `SuperWoo_Bundle_Offers::record_free_gift_order_line` and shoppable-video attribution add line-item metadata during WooCommerce’s own order construction; they do not save/transition the order themselves.

## Separate recovery feature

`includes/order-recovery/class-order-recovery-payment-record.php:105-216` creates custom `superwoo-review` payment-only records through `WC_Order` after explicit admin approval and evidence checks. It records the captured amount and transaction ID, and marks that items are missing; it does not claim to reconstruct a normal fulfillment order. `class-order-recovery-items.php:6-55` adds reviewed product lines only after evidence and an exact sum check. This is an intentional exception to the “no SuperWoo order creation” statement and must remain clearly isolated from regular checkout.

Confirmed defect fixed locally: payment/historical-ID claims were acquired before the fresh-source/order checks, and pre-order rejection left permanent retry locks. The handler now releases only claims matching its incomplete payment/source record for historical-ID collision, changed-source/order preflight, and exceptions before WooCommerce save starts. A 28-check test verifies that corrected evidence can be retried. If `WC_Order::save()` has begun, the claim remains when an error is ambiguous because an order may already exist; manual reconciliation still applies. **Residual severity: Medium for ambiguous post-save failures.**

No direct SQL writes to WooCommerce order tables were found in the inspected order flows. The recovery import/repository writes its own audit tables; order records use CRUD, compatible with HPOS in design, but not tested on HPOS-enabled runtime here.

Disposable WooCommerce CRUD evidence (HPOS off): a pending synthetic order with a real ₹75 shipping item on ₹269 merchandise reloaded with shipping total ₹75, total ₹344, one shipping line, and synthetic billing/shipping addresses. A separate ₹833 order with only a shipping-method metadata label reloaded with no shipping item and total ₹833. This validates the WooCommerce CRUD boundary for these shapes; it neither reproduces the merchant incidents nor tests HPOS or Razorpay synchronization.

## Incident status

The supplied evidence cannot identify why #8784 was cancelled after capture; there is no transaction-specific callback/status log. Do not change historical status based on this audit. Root cause **UNVERIFIED**.
