# SuperWoo Incident Audit — WooCommerce Order #8886

**Prepared:** 2026-11-05 (Asia/Kolkata)  
**Scope:** Incident-specific source review and local regression checks. Read-only with respect to production. No production order, payment, setting, database, plugin, or service was changed; no payment was attempted.

## Executive finding

**Root cause: UNVERIFIED. Production attribution to SuperWoo: NOT ESTABLISHED. Confidence: low for causation; high that the current local SuperWoo source contains no direct payment-completion or order-status transition in its ordinary Buy Now path.**

The incident brief reports that order #8886 was created for ₹2,326 on 2026-11-04 at 13:20:27 UTC, later cancelled at 15:12:45 UTC with “Unpaid order cancelled — time limit reached,” and is associated in WooCommerce with Razorpay order ID order_Tw72UdsMOf5FBo. The brief reports an empty WooCommerce payment method and transaction ID, and says the merchant sees a captured Razorpay payment. These are incident-reported facts; the underlying order, provider payment detail, delivery history, and logs were not available for independent verification.

The cancellation message is consistent with WooCommerce’s unpaid-order cancellation routine, which uses the configured hold-stock duration and cancels qualifying unpaid orders. This makes an automatic unpaid timeout a plausible explanation for the cancellation action. It does not establish why WooCommerce still considered the order unpaid, whether payment capture happened before or after cancellation, whether the cancellation was delayed, or whether a callback failed. [WooCommerce code reference for wc_cancel_unpaid_orders](https://woocommerce.github.io/code-reference/files/woocommerce-includes-wc-order-functions.html)

Current local SuperWoo code intercepts Razorpay Magic Checkout’s /1cc/v1/ REST request boundary to isolate and restore the cart for product-page Buy Now. That is an indirect session/cart interaction worth checking against the installed production version. The inspected path preserves the gateway response and does not call payment completion, set a transaction ID, or change order status. No transaction-level evidence shows that this cart/session code caused the missing payment fields or unpaid cancellation.

**Disposition:** preserve order #8886 and the payment record as evidence. Do not create a replacement order or edit its status until exact Razorpay payment identity, capture time, amount/currency, callback results, and Woo status history are correlated. No recovery write is authorized or proposed for execution.

## Incident timeline

All times below are UTC and come from the incident brief, not an independently inspected production export.

| Time | Event | Evidence state |
|---|---|---|
| 2026-11-04 13:20:27 | WooCommerce order #8886 reportedly created, total ₹2,326 | **Reported; not independently verified.** Order items, shipping line, addresses, initial status, and creation actor unavailable. |
| Unknown | Razorpay order order_Tw72UdsMOf5FBo reportedly associated with the Woo order / Magic Checkout | **Reported metadata; not independently verified.** Request/response trace and provider-side record unavailable. |
| Unknown | Woo pending/draft transitions, if any | **Not observed.** The lifecycle sequence in the incident prompt is a requested reconstruction, not event evidence. |
| Unknown | Customer payment and Razorpay capture | **Merchant-reported only.** Payment ID, amount, currency, captured timestamp, refund state, and order association unavailable. |
| Unknown | Razorpay callback/webhook attempts and WooCommerce response | **Not observed.** No event IDs, delivery attempts, response codes, retries, or gateway callback log. |
| 2026-11-04 15:12:45 | Order reportedly cancelled with “Unpaid order cancelled — time limit reached” | **Reported; not independently verified.** Status note author and scheduled-action record unavailable. |

The reported create-to-cancel interval is 1 hour, 52 minutes, 18 seconds. The actual capture time cannot be compared with cancellation time, so capture-before-cancel versus capture-after-cancel remains **indeterminate**.

## Production version and environment evidence

| Item | Finding |
|---|---|
| Production SuperWoo version | **Unknown.** The incident brief says 1.6.35 is an undeployed release candidate; no authenticated production inventory was available to verify the installed version. |
| Local SuperWoo source | **1.6.35**, from the local plugin header. This is not proof of production parity. |
| Published release context | Local publication record says the 1.6.35 update feed was published on 2026-10-31. The incident brief calls it undeployed; that may mean not installed on this client. No client-site installation was independently verified, so installed production version remains unknown. |
| Production WooCommerce / WordPress / PHP | **Unknown for this incident.** Prior October evidence indicates WooCommerce 11.2.1, but is not a November 4 production inventory. |
| Production Razorpay gateway version | **Unknown for this incident.** Prior October logs indicated 4.8.8; that does not prove the November 4 installed version. Magic Checkout is a feature of the gateway plugin, not a separately versioned plugin. |
| Production HPOS authority | **Unknown.** Isolated local HPOS test results are not production evidence. |
| Production settings / hold-stock interval / stock management | **Unknown.** No live settings were read. |

## Lifecycle reconstruction

| Lifecycle step | Status | What is known |
|---|---|---|
| WooCommerce created order #8886 | **Reported** | Order number, total, and creation time are in the brief; raw order export unavailable. |
| Razorpay Magic Checkout created/used a gateway order | **Reported / partial** | A Razorpay order ID is reported on the Woo order and Magic Checkout is reported as Yes. Request/response and provider-side record unavailable. |
| Woo order became pending or draft | **Not observed** | No status-note timeline or HPOS order history supplied. |
| Customer submitted payment | **Not observed** | No provider payment ID or payment timeline supplied. |
| Razorpay captured the payment | **Merchant-reported, unverified** | No captured payment export/detail or capture timestamp. |
| Razorpay callback/webhook was delivered | **Not observed** | No event/delivery record or endpoint response. Do not assume delivery. |
| WooCommerce accepted payment and saved method/transaction ID | **Not observed; reported fields empty at inspection** | The brief says method and transaction ID were empty on the cancelled order. It does not show whether they were ever populated and later cleared. |
| WooCommerce cancelled the order as unpaid | **Reported** | Exact cancellation reason/time resembles WooCommerce’s unpaid-order cancellation path; actual scheduler/action and effective hold-stock configuration not verified. |

## Focused SuperWoo source review

### Buy Now / Razorpay session boundary

In the current local 1.6.35 source:

- includes/class-plugin.php:48-51 initializes SuperWoo_Buy_Now_Cart when WooCommerce is available. The nearby comment says the module does not register WooCommerce payment or order-processing hooks.
- includes/class-buy-now-cart.php:21-28 registers filters around REST dispatch and after-callback processing, plus cart restoration hooks.
- includes/class-buy-now-cart.php:108-120 observes requests under /1cc/v1/ and snapshots the Buy Now recovery marker/customer session identity; it does not itself write order/payment fields.
- includes/class-buy-now-cart.php:138-168 only prepares a temporary product cart for POST /1cc/v1/order/create when pdpCheckout is set and the feature is enabled.
- includes/class-buy-now-cart.php:207-238 verifies or saves the recovery snapshot, empties the runtime cart, adds the selected PDP product, recalculates cart totals, and saves the temporary cart session before the Razorpay endpoint callback runs.
- includes/class-buy-now-cart.php:419-445 handles the REST response after /1cc/v1/ callbacks. It checks session/customer/snapshot identity, restores the matching saved cart or latest durable cart, and returns the original gateway response. It does not call order payment APIs.
- includes/class-buy-now-cart.php:366-410 rehydrates cart, coupons, and shipping-method session values. This affects cart/session state and totals, not an order’s payment method, transaction ID, or status.

This is a plausible surface for an indirect checkout/session interaction if production runs this implementation and the gateway depends on cart/session data across those calls. It does not prove one occurred for #8886. The precise production REST request sequence and installed plugin code are unavailable.

### Offers, Smart Cart, webhooks, and order-status paths

- includes/class-bundle-offers.php:22-30 applies configured offer discounts during woocommerce_before_calculate_totals, synchronizes free gifts, and records free-gift line metadata when checkout creates order line items. This can affect the cart/order amount at order creation; no evidence links an offer recalculation to #8886’s ₹2,326 total or payment amount.
- Smart Cart/cart drawer code is cart operations; the current local source is not shown registering payment status hooks.
- includes/class-razorpay-abandoned-webhook.php is a receive-only abandoned-cart endpoint, separate from a payment-captured webhook. It records a redacted receipt and does not find, create, or mutate WooCommerce orders.
- includes/order-recovery/class-order-recovery-payment-record.php can create a payment-review record only through explicit administrator recovery actions; it is not an automatic gateway callback.
- includes/class-cart-recovery.php:18-32 tracks cart/checkout recovery state and schedules recovery tasks. Its checkout-order-processed listener updates SuperWoo’s recovery record; it does not implement Razorpay payment confirmation.

The focused static suite tests/order-payment-isolation.test.php passed 92 assertions. It checks for SuperWoo payment/order lifecycle hook registration and calls such as payment_complete(), set_paid(), process_payment(), and wc_create_order() in guarded scopes. This supports “no direct payment/status mutation found in current local source”; it cannot prove production uses this source, and it cannot exclude an indirect cart/session effect or third-party interaction.

### Requested interference checks

| Question | Finding from current local source | Incident conclusion |
|---|---|---|
| Stale session restored during/after payment completion? | Restore logic runs after any /1cc/v1/ REST callback, when its session/snapshot conditions hold. | Handler names and production request ordering unavailable; overlap with payment-confirmation callback is **not established**. |
| Buy Now recovery during Magic Checkout? | Yes, for pdpCheckout POST to /1cc/v1/order/create; generic /1cc/v1/ requests are also observed for restoration. | Production Buy Now usage for #8886 is **unknown**. Magic Checkout Yes alone does not prove PDP Buy Now was used. |
| Session fields Razorpay needs cleared/replaced? | Local code replaces cart/coupon/shipping session keys for a PDP order-create request and later restores them. It does not intentionally clear gateway payment IDs/status. | Possible indirect session conflict is **unverified**; no production session dump/request trace. |
| Offer recalculation changes payable amount after Razorpay order creation? | Offer discounts run during cart totals calculation; Buy Now calculates the temporary cart before endpoint response. | No amount request, capture amount, Woo line breakdown, or offer state supplied; **not determined**. |
| SuperWoo triggers recalculation/state changes during payment confirmation? | Cart restoration may calculate totals on cart restore; current source has no payment-confirmation hook. | No callback route/source for the installed gateway; coincidence with confirmation is **unverified**. |
| SuperWoo modifies payment method, transaction ID, or status? | No such mutation in ordinary local Buy Now path; static isolation suite passed. Explicit admin payment-recovery path can set a transaction ID, but is unrelated unless an administrator invoked it. | No evidence of SuperWoo direct mutation for #8886. Production version/admin activity unavailable. |
| Fatal/exception prevented gateway completion? | No incident-window PHP error log supplied. | **Unknown.** |
| Capture/callback/cancellation race? | Woo cancellation reason is consistent with unpaid-order timeout. | **Plausible but unverified.** Capture time and callback timeline missing. |
| Razorpay version interaction? | Local records document an earlier isolated Razorpay 4.8.8 installation, without credentials; no incident trace from its payment handler. | Production version and actual integration behavior **unknown**. |
| Does 1.6.35 fix this incident? | It includes Buy Now cart/session race handling and a separate kill switch. | No basis to say it fixes #8886; it is explicitly not to be deployed for this audit. |

## Reproduction and test results

### Local regression checks run for this focused review

| Check | Result |
|---|---|
| php tests/order-payment-isolation.test.php | **PASS — 92 assertions.** No direct SuperWoo payment/order-status mutation patterns detected in covered scopes. |
| php tests/buy-now-cart-isolation.test.php | **PASS.** Buy Now snapshot persistence, session replacement, overlapping-request/recovery behavior, retry, cart, coupon, variation, shipping snapshot, and failure isolation checks passed. No payment transaction was created. |
| php tests/offer-lifecycle.test.php | **PASS — 136 assertions.** Offer transitions, nested totals, tiers/scopes, metadata, and failure recovery. |
| php tests/offer-sale-discount.test.php | **PASS.** Sale pricing, tier discounts, quantities, session refresh, and INR rounding. |
| php tests/order-recovery-payment-record.test.php | **PASS — 28 checks.** Explicit payment-only recovery path checks. |
| node --test tests/buy-now-cart-browser.test.js | **BLOCKED at browser launch.** Local Chrome exited with SIGABRT before producing a DOM; no assertion was evaluated. This is an environment failure, not a passed browser regression. |

The isolated WooCommerce integration results in INTEGRATION_GAP_CLOSURE_REPORT.md and SUPERWOO_1.6.35_RC_REPORT.md are earlier synthetic cart/HPOS results (including Buy Now and shipping CRUD). They are not repeated here or represented as payment acceptance. No Razorpay checkout, capture, callback, webhook, cancellation race, or #8886-shaped end-to-end synthetic test ran: the isolated checkout runtime does not contain the complete Razorpay PHP integration, there are no dedicated Razorpay test credentials in this session, and production access is unavailable.

No new code defect was reproduced. Therefore no source fix or incident-specific test was added; a speculative workaround could change cart or Offers behavior without evidence.

## Root-cause conclusion

**Classification: ROOT CAUSE UNVERIFIED.**

1. The reported cancellation reason and time are consistent with WooCommerce’s unpaid-order cancellation mechanism, but the order’s status before cancellation, hold-stock configuration, scheduled action execution, and status-note actor are unavailable.
2. The empty payment method and transaction ID reported on the cancelled order are consistent with payment confirmation not being persisted on that order by the time it was inspected. They do not show whether confirmation never arrived, arrived after cancellation, failed validation, was linked to another order, or was later overwritten.
3. Current local SuperWoo source has checkout-adjacent cart/session logic for Buy Now, but the scoped code and passing static tests show no direct SuperWoo payment or status transition. The production-installed version is unknown, so this finding cannot clear production SuperWoo.
4. No exact Razorpay payment ID or verified provider-side order/payment association is available. Capture-before-cancel versus capture-after-cancel cannot be determined.

**Confidence:** High that the supplied evidence is insufficient for historical attribution; moderate that local source does not directly cancel or mark this order paid; low/none for any specific indirect SuperWoo, Razorpay callback, WooCommerce scheduler, or third-party root cause.

### Proposed remediation after evidence

- If Razorpay shows capture occurred **after** WooCommerce cancelled the unpaid order, inspect provider callback lifecycle and order-pay retry behavior; reconcile the existing order by exact IDs and do not create a duplicate.
- If capture occurred **before** cancellation, inspect webhook delivery/HTTP responses, gateway verification logs, Action Scheduler timing, and any callback exception between capture and status update.
- If payment ID maps to another WooCommerce order, treat #8886 as ambiguous/manual review; do not attach a second payment.
- If exact IDs show the order was paid and then cancelled by a non-core actor, inspect the corresponding status-change hook/admin audit trail before assigning responsibility.
- Any eventual correction must preserve order #8886 where possible, use WooCommerce CRUD/HPOS-compatible APIs, verify capture/refund state transaction by transaction, include an idempotency guard and audit note, and receive separate explicit authorization before writes.

## Evidence still required from the owner

Provide a narrow, sanitized evidence pack for #8886; do not send production API secrets or full customer PII:

1. **WooCommerce order export/view:** exact status-note timeline (including actor/source), order creation method, currency, item IDs/variations/quantities/line totals/taxes, shipping line and rate/tax, fees, billing/shipping field-presence flags, payment method, transaction ID, all Razorpay metadata/receipt/notes, and any order revisions. Preserve exact provider IDs for private matching.
2. **Razorpay payment detail/export:** payment ID, Razorpay order ID, captured/failed/refunded state, amount/currency, authorized/captured/refunded timestamps, refund state, and notes/receipt. Confirm whether order_Tw72UdsMOf5FBo is the provider order ID for the captured payment.
3. **Webhook delivery history:** relevant event IDs/types (such as order/payment capture events), attempt timestamps, retry sequence, endpoint identity with token redacted, and HTTP response/status body summary. Do not replay events.
4. **Gateway/Woo/PHP/host logs:** Razorpay gateway log, WooCommerce log, PHP fatal/error log, access-log request IDs, and Action Scheduler pending/failed/completed records around 13:00–17:30 UTC on Nov 4. Include the woocommerce_cancel_unpaid_orders action run and effective hold-stock/stock-management settings at incident time if available.
5. **Read-only production inventory:** installed SuperWoo, Razorpay gateway, WooCommerce, WordPress and PHP versions; active checkout-related plugins/theme; HPOS authority/sync state. Do not change settings or access credentials.

Exact payment/order IDs may be replaced with stable pseudonyms only if the same mapping is applied across all exports. Amounts and timestamps alone are not sufficient to reconcile.

## Production decision

ORDER_8886_INCIDENT_FACTS=REPORTED — raw production records not inspected  
RAZORPAY_CAPTURE=MERCHANT_REPORTED; NOT INDEPENDENTLY VERIFIED  
CAPTURE_VS_CANCELLATION_ORDERING=UNKNOWN  
WOO_STATUS_TIMELINE=UNKNOWN beyond reported create/cancel timestamps  
PRODUCTION_SUPERWOO_VERSION=UNKNOWN  
LOCAL_SUPERWOO_VERSION=1.6.35 (not production proof)  
SUPERWOO_DIRECT_PAYMENT_OR_STATUS_MUTATION=NONE FOUND in current scoped source; 92 static assertions pass  
SUPERWOO_INDIRECT_SESSION_CONTRIBUTION=UNVERIFIED  
WOO_UNPAID_TIMEOUT=PLAUSIBLE for reported cancellation note; scheduler/settings not verified  
RAZORPAY_CALLBACK_DELIVERY=UNKNOWN  
INCIDENT_REPRODUCTION=BLOCKED — no complete gateway runtime/credentials; production records absent  
TARGETED_PHP_REGRESSION_CHECKS=PASS  
TARGETED_BROWSER_CHECK=BLOCKED — Chrome SIGABRT before assertions  
ORDER_RECOVERY_WRITES=NONE  
PRODUCTION_ORDER_OR_PAYMENT_CHANGED=NO  
GATEWAY_SETTINGS_CHANGED=NO  
SUPERWOO_1_6_35_CLIENT_INSTALLATION=UNKNOWN — incident brief says undeployed; local record says feed published; no site inventory  
RECOVERY_GO=NO — exact-ID transaction verification and dry-run proposal required  
DEPLOYMENT_GO=NO — incident remains open; no payment acceptance or production parity evidence  
ROOT_CAUSE=UNVERIFIED
