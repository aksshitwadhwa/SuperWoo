# Incident #8780 / #8784 Reproduction Status — Phase 2

**Date:** 2026-10-31  
**Status:** Synthetic WooCommerce controls passed; exact Razorpay incidents not reproduced. The incidents remain open/unverified.

## Required synthetic shapes

| Incident fixture | Expected state from report | Local result |
|---|---|---|
| #8780 | ₹833 product + ₹75 captured shipping = ₹908; no Woo shipping item and incomplete address. | The CRUD control reproduced “metadata only, no shipping item” as a ₹833 order. A separate control with a real ₹75 shipping item gives ₹908 if attached to ₹833 merchandise. No payment or missing address was reproduced. |
| #8784 | ₹269 product + ₹75 capture = ₹344; Woo order cancelled at ₹269, no shipping line, missing name/street. | CRUD control proved a real ₹75 shipping line on ₹269 merchandise persists as ₹344. It did not create a Razorpay capture or cancelled order; missing-address cause was not tested. |

The reported ₹908/₹344 amounts were not used to create or alter customer orders. Only synthetic products/orders were used in the local Woo CRUD test; both temporary orders and their products were deleted.

## Search of supplied incident evidence

The supplied October 12/18 SuperWoo, Razorpay and webhook logs were searched for exact standalone order IDs `8780` and `8784`. No exact occurrence was present. The previously shown Razorpay log entry for Woo order 8301 is a different transaction. Consequently there is no transaction-level causal trace for either incident.

## Reproduction limitations

No Razorpay plugin or test credentials exist in the local WooCommerce environment. No checkout was submitted; no authorization, capture, webhook, retry, cancellation, or customer address collection was invoked. A mocked or synthetic Woo CRUD result is not represented as live Magic Checkout verification.

## Required to close

Use a disposable HPOS-enabled staging store with the exact gateway plugin/version and equivalent shipping/tax/offer settings. For each synthetic incident, correlate the final Razorpay order ID/payment ID, gateway amount, callback delivery/status, Woo order ID/status, shipping line/totals, and address field-presence flags. Use Razorpay test mode only. Preserve a mismatch as evidence; do not manipulate historical production orders.
