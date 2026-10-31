# Phase 4 — Incidents #8780 and #8784 Reproduction

**Date:** 2026-10-31  
**Status:** **BLOCKED** for transaction-level reproduction; historical root causes remain **UNVERIFIED**.

## Evidence considered

The supplied logs/screenshots and earlier local integration records are summarized in `INTEGRATION_GAP_CLOSURE_REPORT.md`. The supplied October 12/18 log files did not contain exact transaction matches for Woo orders #8780 or #8784. A Razorpay screenshot/log for order 8301 is a separate transaction and is not evidence for either incident.

## Incident matrix

| Incident | Reported discrepancy | Synthetic result | Historical conclusion |
|---|---|---|---|
| #8780 | ₹833 Woo merchandise order versus ₹908 reported captured amount; ₹75 shipping absent from Woo shipping lines | A metadata-only shipping label did not create a Woo shipping line or charge. A distinct control with a real ₹75 shipping line persisted as ₹908 on ₹833 merchandise. | **UNVERIFIED.** This demonstrates WooCommerce’s data model, not the historical provider request or selected rate. |
| #8784 | ₹269 Woo total versus ₹344 reported capture; order cancelled; name/street reportedly missing | A real ₹75 shipping line persisted under HPOS as a ₹344 order on ₹269 merchandise, and explicitly set synthetic billing/shipping addresses persisted. No payment or callback was executed. | **UNVERIFIED.** No provider amount, callback chronology, status transition source, or checkout address payload is available. |

## Mechanisms not distinguished by available evidence

- Shipping rate was displayed/configured but absent from the final gateway amount request.
- Provider amount included shipping while the Woo order omitted the shipping line.
- Checkout did not collect a required delivery field, provider omitted it, or a mapping/persistence path lost it.
- A delayed, duplicate, retried, or out-of-order callback changed status after capture.
- A cancellation came from an administrator, customer flow, timeout, another plugin, gateway integration, or scheduled task.

These are hypotheses only. No mechanism is confirmed for either order, and no SuperWoo component is implicated by the local synthetic result.

## Evidence needed to close the incidents

For each incident, the authorized store/payment owner should correlate privately and supply redacted extracts of: Woo order line items, shipping lines, totals, customer fields, payment method and complete status notes/timestamps; Razorpay order/payment IDs, requested amount, captured amount/status and timestamps; exact gateway request/response or notes; webhook delivery event IDs, attempts, HTTP responses and callback logs; and the checkout shipping-rate snapshot. Remove credentials, tokens, cookies, payment instruments, full address, phone and email. A payment ID may be replaced with a consistent per-incident alias if the owner retains the mapping.

No historical order was modified or used for a test. Do not copy customer details into an order or change its status as part of diagnosis.
