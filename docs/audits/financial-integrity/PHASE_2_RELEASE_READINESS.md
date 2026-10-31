# Phase 2 Razorpay Investigation — Release Readiness

**Date:** 2026-10-31  
**Decision:** **NO-GO** for production release or incident closure.

## Completed locally

- Read-only SuperWoo integration/source inspection and hook boundaries documented.
- Confirmed local defect: stale Buy Now request could overwrite a cart edit committed by an overlapping request. The flow-ID/durable-session fix is in local source and passes standalone and real WooCommerce session integration tests (35 checks).
- Fresh disposable WooCommerce tests passed for Offers (129), pricing/coupon/tax/shipping (39), Buy Now/session concurrency (35), synthetic order/shipping persistence, quantity re-entry, and all four Offers/Smart Cart mode combinations.
- Synthetic CRUD demonstrated distinction between shipping metadata and a chargeable Woo shipping line. No customer records or production orders were used.
- Read-only production evidence collection procedure and a nine-document Phase 2 audit set are prepared.
- Final local rerun: PHP standalone **27/27**, PHP lint **104 files**, `git diff --check` clean; Node **28 passed / 5 browser-environment failures**. The signed-update test used only an ephemeral localhost fixture.

## Blocking criteria

1. Razorpay/Magic Checkout plugin is not installed in the disposable runtime; exact supported version and callback contract are unknown.
2. No supported Razorpay test credentials are available. Therefore capture/cancel/duplicate/delayed/out-of-order callbacks, amount reconciliation, redirects, and the reported incidents were not exercised.
3. Supplied logs contain no exact #8780/#8784 identifiers. The final Razorpay order amount and callback history for those incidents remain unknown.
4. HPOS is off locally. No staging Classic/Blocks/Magic checkout or real shipping provider was tested.
5. The locally confirmed stale Buy Now session race was fixed and verified for the modeled request interleaving; actual Razorpay callback ordering and arbitrary concurrent request interleavings remain unverified. No confirmed evidence shows SuperWoo removed shipping, address data, or changed an order/payment status.
6. SuperWoo has no captured-payment reconciliation monitor. Do not interpret this audit or the redacted abandoned-cart receipt as payment monitoring.

## Regression matrix coverage

| Scenario | Local evidence | Phase 2 disposition |
|---|---|---|
| Smart Cart on/off × Offers on/off | `module-isolation.php` exercises all four synthetic local feature combinations. | Passed locally; not a full storefront/checkout browser matrix. |
| Buy Now on/off | Buy Now route tests cover `pdpCheckout` enabled, ordinary order-create bypass, invalid nonce, session snapshot/restore, and overlapping cart requests. | Local source/session behavior passed; Razorpay's own feature toggle and callback lifecycle unavailable. |
| Classic checkout | No checkout was submitted in this phase. | Not tested. |
| Razorpay Magic Checkout | No Razorpay plugin, test credentials, or supported test callback integration in local runtime. | Not tested; blocking. |
| HPOS enabled | Disposable local runtime has HPOS disabled. | Not tested; blocking for broad release compatibility. |
| ₹75 paid shipping | Synthetic cart and Woo CRUD tests verify ₹75 is included when an actual shipping item/rate is added; metadata-only shipping does not add cost. | Woo data behavior passed; Magic Checkout rate selection and payment amount remain unverified. |
| Free shipping | No real shipping-zone checkout was run. | Not tested. |
| Coupons | Native percent/fixed-cart/fixed-product coupon restrictions and offer stacking/removal are covered in isolated Woo tests. | Passed locally; not gateway checkout. |
| BOGO/free gift | Gift line pricing, transitions, session refresh, and offer totals are covered by standalone and Woo integrations. | Passed locally; no paid gateway order. |
| Variable products | Buy Now variation and offer variation pricing are covered locally. | Passed at cart/session level only. |
| Guest checkout | Guest session storage and recovery paths tested. | Passed locally; no order checkout. |
| Returning customer | Same-shopper/session identity is covered by synthetic unit/session tests, not a browser login or persistent-cart checkout. | Partial; persistent logged-in gateway behavior unverified. |
| Repeated callbacks | Duplicate/same request restoration is simulated in unit tests. | Passed for SuperWoo callback wrapper; Razorpay event idempotency unverified. |
| Concurrent cart requests | Two real Woo session objects model request B committing before request A resumes. | Passed for that interleaving; multi-worker staging stress test still required. |
| Captured payment followed by delayed order update | No gateway available. | Not tested; blocking. |

## Order/payment status boundary

Current-source scan and the 92-assertion isolation test found no ordinary checkout payment/status callback, `process_payment`, `payment_complete`, `set_paid`, or gateway status update implemented by SuperWoo. The isolated exception is Order Recovery: an administrator can explicitly create a custom payment-review order from verified/imported evidence, and that feature sets its own review status. This does not subscribe to or alter ordinary Razorpay order transitions. It must remain clearly separated from live checkout and should not be used to repair an incident without transaction evidence.

## Required before controlled release

- Install the same Razorpay/WooCommerce gateway plugin version and HPOS configuration on a disposable staging clone; provide supported test-mode credentials.
- Reproduce product-page Buy Now and normal checkout with ₹75 paid shipping, free shipping, coupons, a variable product, guest and returning customer paths.
- Record the authoritative cart/order/payment totals and redacted callback/webhook timeline at each boundary; verify duplicate/delayed/out-of-order callbacks in gateway test mode.
- Confirm customer field requirements and Woo CRUD persistence for the actually enabled checkout modes.
- Run concurrent cart requests against separate PHP workers with the staging object's cache/session configuration.
- Re-run full unit, Node/browser, PHP lint and HPOS/checkout compatibility suites; resolve failures or mark unrelated environment blocks with evidence.
- Keep historical order recovery manual and separately approved. Keep production deployment a separate explicit authorization.

Until these conditions pass, no claim that #8780/#8784 are fixed is supportable. No production deployment was performed.
