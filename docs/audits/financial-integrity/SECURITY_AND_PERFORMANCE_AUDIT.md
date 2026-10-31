# Security and Performance Audit — Phase A

**Date:** 2026-10-31 · **Status:** Static review.

## Financially sensitive security observations

- Buy Now snapshot endpoint validates a WordPress nonce and requires valid Woo session/cart; product, variation ownership, quantity, and purchasability are checked (`class-buy-now-cart.php:34-75,123-190`). Review session-binding and cross-request concurrency before production assurance.
- Cart drawer actions use `verify_ajax()` and cart keys/products are checked before mutation (`class-cart-drawer.php`); existing security tests exist. Full endpoint-by-endpoint capability/nonce review remains in Phase B/E.
- Abandoned-cart webhook uses bearer URL token, HTTPS check, size limit, rate limit, JSON validation, redacted receipt logging and no order mutation (`class-razorpay-abandoned-webhook.php`). Token exposure in admin page/link/log access remains a secret-handling consideration.
- Razorpay provider read requests use HTTPS, TLS verification, no redirects and bounded response size (`class-order-recovery-provider.php:77-103`). Credentials are expected in constants, not source.
- Recovery admin operations are capability-gated and use Woo CRUD. Claim partial-failure handling is a retry/integrity risk.

## Performance

Cart drawer and Buy Now deliberately calculate totals and persist sessions; AJAX recalculation may run more than once for restoration/reconciliation. No profile evidence establishes a production latency problem. Review conditional DB/log work and repeated totals under concurrent requests in isolated tests. Existing audit logs can include request/context data; do not export customer PII.

**Severity:** Medium pending full security/performance test; no confirmed exploit or checkout blocker identified in Phase A. **Verification:** security test suite and all test results are summarized separately; production config remains unknown.
