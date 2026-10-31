# Payment Reconciliation Design — Read-only proposal

**Date:** 2026-10-31 · **Not implemented.**

## Inputs and exact correlation

Use a read-only Razorpay payment/refund export or API feed and WooCommerce CRUD query/export. Correlate first on Razorpay payment ID and Razorpay order ID; then verify the Woo order’s transaction ID, gateway order metadata, currency and amount. Email/phone/approximate amount must never be a unique match key.

## Report fields

Woo order ID/number; Razorpay order/payment IDs; gateway captured amount/currency; Woo total/currency; delta; status; shipping total and item presence; refund state; required fulfillment-field completeness; discrepancy class; source timestamps; review status; recommended operator action.

## Discrepancies

Captured payment with no linked Woo order; captured payment linked to cancelled/failed order; amount/currency mismatch; payment shipping included but Woo shipping line absent; duplicate transaction mapping; missing payment identifiers; missing required address; refund mismatch. Flag only, never auto-edit.

## Operational controls

Read-only initial mode; least-privilege credentials; redact customer data in logs; stable evidence hashes; deduplicated alerts keyed by payment ID + classification; append-only review audit trail; manual approval for any recovery. Never auto-create orders, adjust totals/status, send email, reduce stock, or emit analytics. Do not store API secrets in plugin options.

**Blocker:** no authorized production Razorpay/Woo data feed was provided. Reconciliation cannot currently classify incidents 8780/8784.
