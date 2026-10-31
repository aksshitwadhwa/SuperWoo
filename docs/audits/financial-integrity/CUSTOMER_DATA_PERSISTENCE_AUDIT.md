# Customer Data Persistence Audit — Razorpay Magic Checkout Phase 2

**Date:** 2026-10-31  
**Conclusion:** SuperWoo has no verified code path that collects or persists Razorpay Magic Checkout billing/shipping addresses during ordinary checkout. Production incident cause remains **unverified**.

## Data flow evidence

- SuperWoo's active bootstrap creates the Buy Now adapter and cart UI in `includes/class-plugin.php:48-82`; it does not register checkout address-field or order-address synchronization hooks.
- `includes/class-buy-now-cart.php:170-190` forwards selected product variation data and scalar `fieldObj` data to WooCommerce's temporary cart. These are product/options fields; this code does not map customer first/last name, email, phone, billing address, or delivery address into the final Woo order.
- `class-buy-now-cart.php:219-229` snapshots cart, coupons and selected shipping method state, not `WC_Customer` billing/shipping addresses.
- `includes/class-plugin.php` and active runtime search show no SuperWoo callback on `woocommerce_checkout_create_order`, `woocommerce_checkout_update_order_meta`, `woocommerce_checkout_order_created`, or customer address persistence hooks.
- The Razorpay plugin/API contract is absent from this repository and no local Razorpay plugin is installed. The audit cannot say which fields Magic Checkout collects, returns, or maps for the store's installed version.

## Local verification

The synthetic `tests/integration/shipping-order-persistence.php` control wrote first/last name and address fields through WooCommerce CRUD, reloaded the order, and found those supplied values persisted. This verifies WooCommerce's CRUD path for supplied values only; it does not exercise Classic, Blocks, guest, returning-customer, Magic Checkout, or provider field collection.

`tests/order-payment-isolation.test.php` passes 92 assertions guarding SuperWoo against normal order/payment mutation hooks. No SuperWoo field-overwrite defect was reproduced.

## Incident status

For #8784, the reported missing first/last name and street could result from fields not collected, omitted in the provider response, absent in the callback, or lost by an external mapping/persistence component. Available logs do not include an exact #8784 trace. No old customer address should be copied into an order without customer confirmation.

## Staging verification required

With synthetic guest and registered accounts in staging, record field presence at the checkout form, the sanitized Razorpay order/customer data contract (only fields necessary to compare), callback payload, and final Woo order address through CRUD. Cover Magic Checkout, Classic checkout and Blocks only where actually enabled. No customer PII should be placed in general logs; compare presence flags and redacted values, and never print full street/address details in the audit report.
