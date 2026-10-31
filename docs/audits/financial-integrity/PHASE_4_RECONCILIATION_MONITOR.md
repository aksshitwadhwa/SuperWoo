# Phase 4 — Read-only Payment Reconciliation Monitor Design

**Date:** 2026-10-31  
**Status:** Design only. No monitor, API polling, order mutation, or production access was performed.

## Purpose and safety contract

Provide an operator-visible report of possible mismatches between Razorpay’s captured-payment records and WooCommerce orders. The monitor is **read-only**: it must never create, edit, cancel, refund, or transition an order; change payment state; update customer/address data; retry a callback; or send customer communications. It produces findings for human review only.

## Data sources and matching

Preferred inputs are a Razorpay payment/order export or narrowly scoped read-only API credentials, plus WooCommerce order data retrieved through WooCommerce CRUD/HPOS-aware APIs. Do not read order tables as if legacy post storage is authoritative when HPOS is active. Use stable linkage fields (Razorpay order ID, payment ID, Woo order ID) only. Do not match on name, email, phone, amount, or timestamp alone. If a linkage identifier is missing or ambiguous, mark the record `NEEDS_REVIEW` rather than guessing.

No Razorpay read-only API credential or production data feed is currently available; this design has not been connected to a live source.

## Detection rules

1. **Captured payment without Woo order:** a captured Razorpay payment/order has no linked Woo order ID or linked order cannot be loaded.
2. **Captured payment linked to cancelled order:** captured amount/status is positive/captured while the matched Woo order status is cancelled. Report both timestamps and status notes, without changing either state.
3. **Amount mismatch:** compare integer paise values between captured amount, expected provider order amount, and Woo order grand total. Apply currency conversion only when explicitly represented in the transaction; otherwise flag currency mismatch.
4. **Shipping line mismatch:** where the transaction/order is expected to have delivery shipping (based on the persisted selected method/order snapshot), flag missing shipping line or discrepant shipping amount. Do not treat a `shipping_method_name` or `1cc_shippinginfo` metadata string by itself as proof of a payable shipping charge.
5. **Missing delivery information:** apply only to orders whose fulfillment method requires delivery. Check a configurable required-field policy (recipient, address line, city, state/region where required, postcode where required, country, phone if operationally required). Pickup/digital/virtual orders need a different policy. Report field presence booleans, not field contents.

## Output and operations

Each row should contain a run ID/time, finding type/severity, stable redacted aliases for Woo and Razorpay IDs, currency and amount values, Woo status/time, gateway status/time, shipping expectation/result, required-field presence flags, match confidence, and links available only to authorized operators. Exclude secrets, raw request headers, card/UPI details, full addresses, names, phone and email.

Use read-only permissions, short retention, encrypted storage, access logging, bounded polling, rate-limit handling, and an explicit “report only” interface. Deduplicate findings by incident key and state snapshot; retain history so status changes are auditable. Any proposed remediation is a separate human decision and workflow.

## Validation before production use

- Build fixtures for every detection and non-detection case, ambiguous joins, partial data, retries, currency mismatch and duplicate source rows.
- Verify HPOS reads through WooCommerce CRUD APIs.
- Validate report accuracy against authorized sandbox transactions and a read-only staging export.
- Confirm API credential scope and data retention with the payment/store owner.
- Keep order mutation endpoints and WooCommerce write permissions unavailable to the monitor process.

## Current status

```text
MONITOR_IMPLEMENTED=NO
LIVE_DATA_CONNECTED=NO
ORDER_MUTATION_CAPABILITY=NONE
PRODUCTION_READINESS=NO — source access, matching policy approval, privacy review, and sandbox validation required
```
