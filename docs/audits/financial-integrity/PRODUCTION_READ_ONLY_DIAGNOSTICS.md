# Production Read-Only Diagnostics — Razorpay Incident Evidence

This procedure is for the authorized hosting/WooCommerce administrator. It is strictly read-only. Do not edit orders, replay callbacks, click “retry,” make a payment, or export unredacted customer/payment credentials.

## 1. Record the incident identifiers

For each payment, record Razorpay **order ID** and **payment ID**, WooCommerce order ID if present, amount/currency, captured/refund state, and UTC timestamps. Correlate using gateway IDs; do not match by approximate amount or email/phone.

## 2. Record environment/configuration

- WordPress, WooCommerce, SuperWoo, Razorpay plugin and shipping/tax/offer plugin versions.
- Active theme and checkout page type (Classic, Blocks, Magic Checkout, custom).
- HPOS enabled/disabled and actual order storage/table prefix.
- Magic Checkout feature settings and webhook endpoint/event names; redact bearer webhook URL/token.
- Shipping zones/method ID/instance, selected rate, tax status, and any free-shipping threshold. Do not change settings.

## 3. Read-only Woo order inspection

In WooCommerce admin, open the order without saving. Record:

- order ID/status/currency, line item subtotal/total/tax, shipping line item method/title/total/tax, fee/tax totals, grand total;
- payment method, transaction ID, Razorpay order/payment IDs, and status-note timestamps;
- billing/shipping field **presence only** in the audit report (redact full values).

For HPOS, use WooCommerce order CRUD or read-only SQL against the configured prefix. Inspect `wc_orders`, `wc_order_addresses`, `wc_order_operational_data`, `wc_orders_meta`, `woocommerce_order_items`, and `woocommerce_order_itemmeta`, plus legacy `posts/postmeta` only when applicable. Do not run updates/deletes or direct repair SQL.

## 4. Read-only log collection

Export a narrow UTC time window from WooCommerce → Status → Logs, Razorpay gateway logs, webhook delivery history, hosting access/error logs, and SuperWoo logs. Retain request/response codes, event IDs, retry times and IDs. Redact names, street, email, phone, tokens, signatures, cookies, full payloads, and unrelated transactions before sharing. Preserve the originals under the merchant's normal restricted retention policy.

## 5. Compare the financial lifecycle

Make a secure internal row keyed by Razorpay order ID/payment ID with: gateway captured amount/currency/refund amount, Woo order total/status, merchandise subtotal, shipping amount/tax and line-item presence, fee/tax, customer field-presence flags, callback delivery times and event IDs. Compute gateway-minus-Woo difference; do not amend either source record.

Flag captured-payment/no-order, captured/cancelled order, amount mismatch, missing shipping line, duplicate mapping, missing required fulfillment fields, and absent transaction identifiers. Route every flag to manual investigation. No automated order creation, status changes, emails, stock changes, payment capture or refunds are authorized by this diagnostic.
