# Phase 4 — Magic Checkout Address Validation

**Date:** 2026-10-31  
**Status:** **BLOCKED** — no Magic Checkout sandbox session or provider-returned customer payload was available.

## Scope and evidence boundary

The isolated clone is prepared with WooCommerce 11.2.1, SuperWoo 1.6.33, Razorpay WooCommerce 4.8.8, and authoritative HPOS. Its Razorpay credentials are blank. No gateway checkout was initiated. Magic Checkout is a feature within Razorpay’s WooCommerce plugin; there is no separate Magic Checkout WordPress plugin version to pin.

Previously completed synthetic HPOS CRUD coverage confirms that WooCommerce stores billing and shipping names/address fields when those values are set on a `WC_Order`. It does not prove what Magic Checkout collects, returns, or maps into the order.

## Validation matrix

| Field / condition | Local Woo CRUD | Magic Checkout mapping |
|---|---|---|
| Guest email and phone | Not part of this gateway run | **Unverified** |
| Billing first/last name | Synthetic persistence passed | **Unverified** |
| Billing address lines, city, state, postcode, country | Synthetic persistence passed | **Unverified** |
| Shipping recipient and delivery address | Synthetic persistence passed | **Unverified** |
| Billing differs from shipping | **Unverified** | **Unverified** |
| Optional address fields omitted | **Unverified** | **Unverified** |
| Existing customer address preservation/update | **Unverified** | **Unverified** |
| Address on failed/retried payment | **Unverified** | **Unverified** |
| Address persisted after callback/browser closure | **Unverified** | **Unverified** |

## Acceptance criteria for the authorized sandbox run

1. Use synthetic guest and registered test customers only.
2. Capture the checkout fields presented, provider-returned values, final Woo order billing/shipping fields, and customer profile changes separately.
3. Verify required delivery fields against the chosen shipping method; do not infer missing fields from a display name or Razorpay notes.
4. Verify retries and duplicate callbacks do not erase or overwrite a complete address with blank/partial data.
5. Compare the HPOS order and customer profile after each outcome. Do not repair data automatically during the test.

The incident #8784’s missing name/street fields cannot be attributed to collection, provider response, callback mapping, or persistence from currently available evidence.

## Owner action

Provide the isolated sandbox credentials and confirm the intended checkout modes and required delivery fields. Do not supply real customer data or production credentials.
