# GGM Magic Checkout amount discrepancy

**December 1, 2026 · Open.** The drawer showed three units at ₹449, a ₹0 discount, free shipping, and ₹1,347 payable. Magic Checkout showed the same product and quantity, free delivery, and ₹1 on both the product line and the Pay button. The customer stopped before payment. The screenshots establish a ₹1,346 difference between the two displays. Subsequent Razorpay dashboard evidence confirms a ₹1,347 order amount and zero payment attempts for both matching receipts. The cause of the hosted ₹1 quote remains open.

## Local control

The production log obtained subsequently confirms the outgoing amount for both matching attempts. See the production findings below for the remaining provider-side check.

A fresh, socket-only local database ran WooCommerce 11.2.1 with the current SuperWoo 1.6.35 source at `8134f8a`. The fixture loaded the official Razorpay for WooCommerce 4.8.8 amount builders with no payment credentials. A synthetic simple product had a regular price of ₹699 and a sale price of ₹449. The cart quantity was changed from one to three. No coupon, shipping charge or tax applied.

| Checkpoint | Observed |
|---|---:|
| SuperWoo checkout button | ₹1,347.00 |
| WooCommerce cart total | ₹1,347.00 |
| Razorpay cart response, `cart.total_price` | 134700 paise |
| WooCommerce order total after save and reload | ₹1,347.00 |
| Razorpay order builder, `amount` and `line_items_total` | 134700 paise each |
| Razorpay order builder, unit `offer_price` and quantity | 44900 paise × 3 |

The test exercised WooCommerce cart calculation and order creation and the actual gateway payload builder. It stopped before sending the payload. It did not exercise the hosted checkout, multiple browser requests, store-specific plugins/settings, or a real payment. The guest-prefill path warned about an undefined user variable and WooCommerce warned about a missing payment-method key on draft creation. Neither altered the observed amounts. The production requests are documented below. The customer’s mobile screen does not show an order ID.

## Initial investigation criteria

Look in WooCommerce → Status → Logs for the Razorpay log around the screenshot time (approximately 1:30–1:31, allowing for the log time zone). Match the draft receipt or Woo order ID to its Razorpay order ID. Three units of honey are a search aid. Confirm the link by ID before attributing the record. Inspect the JSON immediately following `For order <id>` if present. Preserve the Woo line totals and grand total, currency, outgoing amount, line items total, unit price, offer price, quantity, and the corresponding Razorpay order's amount and amount due. Redact customer data, cookies, nonces and credentials.

| First discrepancy on the same order | Investigation |
|---|---|
| The Woo draft already has the wrong total or line value | Trace cart rehydration, discounts, fees, and order creation on the installed store versions. |
| Woo has ₹1,347 and the outgoing payload has 100 paise or inconsistent line values | Inspect the installed gateway's payload construction and any store-side price/total filters active on that request. |
| The outgoing payload is consistent at 134700 paise | Compare the matching Razorpay order amount, amount due and subsequent promotional adjustments to the hosted display. Escalate a confirmed gateway-side discrepancy with the redacted order reference. |
| No matching order/request exists | Investigate the earlier Magic Checkout cart response and the checkout session shown to the shopper. Keep attribution open. |

No production order, configuration, payment, or plugin file was changed. The local control does not establish a fix for the live incident.

## Follow-up on December 1

The public GGM honey page advertised a ₹449 product price and Razorpay integration version 4.8.10. Repeating the same offline control with the official 4.8.10 plugin produced ₹1,347 in the saved order, 134700 paise in both gateway amount fields, quantity three and 44900 paise per unit. The live SuperWoo version remains unverified.

A separate headless Chrome regression exposed a drawer timing defect. Clicking checkout immediately after increasing the quantity reached the checkout handler during the debounce period, while WooCommerce still had the prior quantity. The local drawer now holds the click while a quantity edit or queued cart request is outstanding. The regression passed after the change, including an in-flight quantity update, checkout after confirmation, and a pending coupon removal. The drawer still uses the Razorpay button. Both incident screenshots already show three units, so this test cannot establish what produced the ₹1 quote.

## Production findings from the supplied December 1 gateway log

The log covers 00:00:55–09:26:05 UTC. SHA-256 of the supplied file is `46765beb4f7486e76b143d06e1bb34015908f88feb998f6722c7a742f3984f64`. Two order-creation records match the incident window, product and quantity. Each outbound receipt is linked to its own WooCommerce ID and returned Razorpay order ID. The screenshot does not identify which of these sessions was on screen.

| Local time (IST) | Woo receipt | Razorpay order | Outgoing request line | Recorded ID / checkout response lines |
|---|---:|---|---:|---|
| 13:29:26 | 9350 | `order_U6hzd4Nh4hbesd` | 572 | 573 / 575 |
| 13:31:10 | 9351 | `order_U6i1SMWrlw7wru` | 605 | 606 / 608 |

Both requests specify INR, `amount=134700`, `line_items_total=134700`, one honey line with `price=44900`, `offer_price=44900` and `quantity=3`. In the official 4.8.10 gateway, the JSON printed after “For order” is the data passed to the Razorpay Orders SDK. Both checkout responses identify their corresponding Woo order and gateway order, and report an analytics cart value of 1347. Shipping responses (576, 609) returned a zero fee. The store's coupon-list responses (577, 610) had empty promotions. The subsequent abandonment summaries also recorded a cart total of 1347. An empty Woo coupon list does not establish whether the hosted checkout applied another adjustment.

## Razorpay dashboard reconciliation

The two supplied order detail screens match the gateway order IDs above and independently identify WooCommerce receipts 9350 and 9351 in their notes. Razorpay's order list shows ₹1,347 for each. The detail screens show creation at 13:29:27 and 13:31:10 respectively on December 1, status Created, zero attempts and No Payments. The detail label “Total Amount Paid” also displays ₹1,347. The payment list and status provide no evidence of a capture on either order. The daily captured total covers the merchant account.

**Finding.** The drawer calculation, outbound order requests and Razorpay order records agree on ₹1,347. The first observed ₹1 appears on the hosted product line and Pay button. The mobile screen lacks an order ID, and the dashboard shows neither the session's final payable calculation nor its adjustments. These records do not establish a SuperWoo pricing defect, a Razorpay rendering defect, or what would have been charged.

**Open dependency.** Razorpay Support can trace both order IDs to the hosted session, confirm the bound order and currency, and compare the raw line total, adjustments, amount due and amount rendered on Review and Pay with PayTM selected. This can be investigated from existing records without a live payment. Keep the affected checkout on hold when the displayed amounts differ.
