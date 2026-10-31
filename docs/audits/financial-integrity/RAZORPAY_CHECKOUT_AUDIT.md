# Razorpay Checkout Audit — Phase A

**Date:** 2026-10-31 · **Status:** Local source only; deployed Razorpay integration not available.

## Findings

SuperWoo’s only active Razorpay-specific checkout coupling found is `SuperWoo_Buy_Now_Cart` (`includes/class-buy-now-cart.php:20-26,123-215,250-297`). It watches `/1cc/v1/` REST calls, and for a nonce-verified POST `/1cc/v1/order/create` with `pdpCheckout` replaces the Woo cart with the selected product, recalculates and stores the temporary cart so the gateway can build a Buy Now order. It then restores a stored cart snapshot after the endpoint callback. This code does **not** call Razorpay APIs, create a Woo order, set payment state, or handle webhooks. It is high-risk because it depends on third-party route and callback behavior.

The receive-only abandoned-cart endpoint in `includes/class-razorpay-abandoned-webhook.php` records a redacted payload receipt; it does not mutate orders or payment statuses. Order Recovery’s provider client (`includes/order-recovery/class-order-recovery-provider.php`) performs bounded read-only payment/refund API GETs only when an administrator explicitly starts recovery.

## Unknowns and incidents

Production plugin/version, Magic Checkout path, payload/field mapping, webhook configuration/delivery, callback retries/order, signature semantics, and checkout address persistence are not available. The local test runtime did not have Razorpay installed. The supplied logs lacked exact IDs 8780/8784. The source-level Buy Now path is a plausible interaction surface, **not a verified root cause** for missing orders, missing shipping, or cancellation.

**Required tests:** mocked callback success/failure/duplicate/out-of-order/timeout, response preservation, session restoration, totals/shipping invariance, address persistence, and real staging gateway version. Do not run live transactions. **Release status:** NO-GO for Razorpay-specific production assurances.
