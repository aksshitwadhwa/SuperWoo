# Phase 4 — Razorpay Payment Acceptance

**Date:** 2026-10-31  
**Status:** **BLOCKED** — no authorized Razorpay test credentials are configured in the isolated environment.

## Environment prepared

The local isolated environment contains WooCommerce 11.2.1, SuperWoo 1.6.33 source, official Razorpay WooCommerce 4.8.8, and authoritative HPOS with compatibility synchronization enabled. Razorpay is active but its gateway credentials are blank. The prior HPOS integration and browser suites are complete and are not repeated here. No production key was requested or used.

## Scenario results

| Scenario | Result | Evidence / reason |
|---|---|---|
| ₹269 product + ₹75 shipping = ₹344 provider amount and captured amount | **BLOCKED** | No sandbox credentials; no provider request or capture made. Local Woo CRUD validates the arithmetic and persisted shipping line only. |
| Standard checkout | **BLOCKED** | Requires configured Razorpay sandbox checkout. |
| Buy Now checkout | **BLOCKED** | Requires configured Magic Checkout sandbox flow. |
| Offers enabled | **BLOCKED** | Local offer integration passed without gateway; provider amount construction not exercised. |
| Offers disabled | **BLOCKED** | Same limitation. |
| Guest checkout | **BLOCKED** | No gateway session executed. |
| Customer name/address persistence through gateway | **BLOCKED** | Synthetic WooCommerce CRUD address persistence passed; no Razorpay checkout fields/response exercised. |
| Successful payment | **BLOCKED** | No sandbox payment. |
| Failed payment | **BLOCKED** | No sandbox payment. |
| Payment retry | **BLOCKED** | No sandbox payment/callback lifecycle. |
| Duplicate callbacks | **BLOCKED** | No callback delivery replay. |
| Delayed callbacks | **BLOCKED** | No callback delivery control. |
| Success followed by browser closure | **BLOCKED** | Requires a real sandbox session and subsequent callback reconciliation. |
| Cart changes during checkout | **BLOCKED** | Local cart concurrency tests passed outside provider checkout; no in-flight Razorpay session. |
| Success followed by unexpected Woo order status transition | **BLOCKED** | Requires successful provider event plus status history. |
| Cancelled Woo order paired with captured payment | **BLOCKED** | No payment capture/cancellation test. |

No gateway transaction ledger exists for this phase. No order IDs, Razorpay order/payment IDs, amounts, customer fields or payment states are fabricated.

## Required transaction record for the next run

For each synthetic test customer, capture a redacted row containing Woo order ID; Razorpay order/payment IDs; cart total; provider-requested and provider-confirmed paise amounts; persisted HPOS total; shipping method/title/line amount; status timeline; billing/shipping field completeness; callback event ID/type/received time/response. Never record credentials, card/UPI data, cookies, full address, or full contact details in the report.

## Owner action

Provide a dedicated Razorpay **test-mode** key pair through an approved secret manager/secure channel and confirm that the isolated clone is allowed to contact Razorpay test APIs. Do not provide production credentials. After configuration, execute this matrix on synthetic customers and preserve gateway and WooCommerce logs with secrets/PII redacted.
