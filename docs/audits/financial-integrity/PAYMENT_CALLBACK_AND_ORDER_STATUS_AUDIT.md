# Payment Callback and Order Status Audit — Phase 2

**Date:** 2026-10-31  
**Conclusion:** No SuperWoo ordinary payment/order-status callback was found. Whether the installed Razorpay extension can cancel an order after capture remains **unverified**.

## SuperWoo callback inventory

1. **Buy Now REST adapter:** `includes/class-buy-now-cart.php:20-27,100-113,131-216,284-310` temporarily isolates a cart for Razorpay `/1cc/v1/order/create` and restores Woo cart/session state. It preserves the third-party REST response; it does not call `payment_complete`, `set_paid`, `update_status`, or create the payment order.
2. **Abandoned-cart webhook:** `includes/class-razorpay-abandoned-webhook.php:16-92` authenticates a bearer URL token, requires HTTPS, limits requests, hashes/redacts the received body and records a receipt. It is not the payment webhook and never reads or mutates a Woo order.
3. **Order Recovery:** `includes/order-recovery/class-order-recovery-payment-record.php:105-253` may create a custom payment-review record only after explicit admin action/evidence checks. Pre-save claims are released when a correctable preflight failure occurs; ambiguous failures after Woo save starts keep the duplicate-prevention claim. This is not normal checkout or an automatic gateway callback.
4. `tests/order-payment-isolation.test.php` scans runtime includes and passes 92 assertions that guard against payment/order lifecycle hook registration and gateway mutation APIs.

## Lifecycle scenarios

| Scenario | Local SuperWoo result | Razorpay/Woo gateway result |
|---|---|---|
| Successful payment then order creation | No SuperWoo payment callback; no mutation found. | Not run; plugin/credentials unavailable. |
| Delayed/duplicate/out-of-order callback | SuperWoo has no corresponding callback handler to test. | Not run. |
| Captured payment with cancelled/missing order | No SuperWoo cancellation/status transition found. | Responsible component unknown. |
| Failed payment/retry/cancellation | SuperWoo does not process gateway payment lifecycle. | Not run. |
| Browser closes/network interruption | Buy Now cart recovery is tested; order/payment recovery is not implemented by this adapter. | Not run. |

## Critical gap

This plugin does not provide a durable captured-payment reconciliation monitor. Therefore this audit cannot assert that every captured payment becomes an actionable discrepancy if the gateway callback or Woo persistence fails. The separate payment reconciliation design is read-only and does not mean such monitoring is active. A live assertion requires gateway delivery records and Woo order data correlated by Razorpay order/payment IDs.

Do not add a guessed callback or infer capture from abandoned-cart events. Implementing payment status synchronization requires the exact supported Razorpay integration contract and dedicated idempotency tests.
