# Emergency Production Order Recovery — November 2–4, 2026

**Prepared:** 2026-11-05 (Asia/Kolkata)  
**Scope:** Read-only evidence review and recovery preparation. No production store, order, payment, gateway setting, or database was changed.  
**Status:** **BLOCKED — production records and incident-window exports were not available in this session.**

## Executive result

No transaction-level reconciliation can be completed from the evidence currently available. The workspace contains earlier October reports and logs, but no November 2–4 WooCommerce, Razorpay, webhook-delivery, or Action Scheduler exports. There is also no connected authenticated browser session: browser discovery returned no available sessions. Therefore this report does not identify any newly confirmed missing orders, cancelled captured orders, or amount/shipping/address discrepancies.

The previous incident report for orders **#8780** and **#8784** remains the only incident-specific evidence. It records their reported shapes and explicitly concludes that their historical causes were not established. The October log set previously checked did not contain exact records for those order IDs. A local synthetic WooCommerce control is not evidence of what happened to those production payments.

The user states that SuperWoo **1.6.35 is an undeployed release candidate**. That is treated as the incident brief, not an independently inspected production plugin inventory. The local 1.6.35 package/feed history shows that a feed publication was recorded on October 31, but no client installation was recorded. The exact currently installed production version and HPOS authority remain **unknown**.

**No order recovery is proposed for execution yet.** Without exact Razorpay payment/order IDs and WooCommerce transaction metadata, matching by amount, customer, or approximate timestamp would risk attaching a captured payment to the wrong order or duplicating a paid order.

## Phase A — evidence preservation and environment baseline

| Requirement | Result |
|---|---|
| Production changes/deployment/payment attempts | None made in this investigation. |
| Authenticated production access | Blocked; no connected browser session was available. |
| Production WordPress/WooCommerce/SuperWoo/Razorpay versions | Unknown. Prior October evidence indicated WooCommerce 11.2.1 and Razorpay WooCommerce 4.8.8, but does not establish current versions. |
| HPOS authority and synchronization state | Unknown on production. The HPOS result in the prior report applies only to a disposable local clone. |
| November 2–4 log exports | Not present in workspace or checked Desktop inventory. Available local log files are dated October 12–18 and do not cover these incidents. |
| Production order/payment baseline | Not captured; live admin and gateway records unavailable. |
| Evidence preservation | No source evidence was edited or deleted. No raw customer/payment data was copied into this report. |

The exact required exports and fields are in **Owner actions** below. Preserve original exports under the merchant’s normal restricted retention policy and provide redacted copies for analysis. Do not expose API credentials, webhook secrets, cookies, customer names, full addresses, emails, or phone numbers.

## Phase B — reconciliation results

### Verified missing-order list

**No newly verified missing orders.** This means “not classifiable from available evidence,” not “no missing orders exist.”

| Date range / reference | Status | Reason |
|---|---|---|
| Nov 2–4, 2026 | **BLOCKED** | No Razorpay captured-payment export, WooCommerce order export, webhook-delivery records, or matching event-window logs provided. |
| WooCommerce #8780 | **UNVERIFIED** | Prior report describes a reported ₹833 merchandise / ₹75 shipping discrepancy and incomplete address. No exact transaction-level Razorpay IDs or callback trace were found in the available October evidence. |
| WooCommerce #8784 | **UNVERIFIED** | Prior report describes a reported ₹269 WooCommerce total versus ₹344 captured, cancelled status, no shipping line, and incomplete address. No exact transaction-level Razorpay IDs or callback trace were found in the available October evidence. |

### Classification matrix

| Requested class | Nov 2–4 result | Evidence required to classify |
|---|---|---|
| Captured payment with correct order | Not classifiable | Captured Razorpay payment ID/order ID plus matching Woo transaction ID/gateway metadata, amount, and status history. |
| Captured payment with cancelled order | Not classifiable | Same ID correlation plus order status-note timestamps and provider capture time. |
| Captured payment with incorrect order total | Not classifiable | Provider captured amount/currency and persisted WooCommerce order total, correlated by IDs. |
| Captured payment with missing shipping | Not classifiable | Correlated payment/order and Woo shipping item/rate/tax breakdown. |
| Captured payment with incomplete customer address | Not classifiable | Correlated order and redacted field-presence flags from Woo and the checkout/provider payload. |
| Captured payment with no WooCommerce order | Not classifiable | Full captured-payment export with Razorpay order notes/receipt and a complete Woo order/transaction search for the same IDs. |
| Duplicate or ambiguous payment/order relationship | Not classifiable | All provider payment and order IDs, Woo transaction IDs, duplicate candidates, and timestamps. |

**Amount-only matches are not accepted.** Each relationship must be supported first by Razorpay payment ID, Razorpay order ID, WooCommerce transaction ID, or exact gateway metadata/receipt linkage. Amount and timestamp are corroboration only.

## Phase C — recovery preparation

No discrepancy is sufficiently evidenced to authorize a specific repair proposal. Once a row is correlated, use the following proposal rules:

| Confirmed case | Proposed recovery path (proposal only) |
|---|---|
| Existing Woo order; captured payment ID matches; order is cancelled/failed | Preserve the Woo order ID. Verify provider capture/refund state and amount directly, inspect status history and fulfillment state, then prepare a WooCommerce CRUD status-repair proposal for manual approval. Never mark paid solely from a spreadsheet or description. |
| Existing order; payment matches; total/shipping line is wrong or absent | Preserve the order ID and original evidence. Compare the checkout’s selected shipping rate and provider amount with Woo line items and taxes. Prepare a CRUD repair only if source records prove the intended amount and shipping service. Do not invent a shipping line from a payment delta alone. |
| Captured payment; no matching Woo order | First search all Woo order storage (CRUD/HPOS and legacy lookup as applicable) by exact payment ID/order ID/receipt and verify provider notes. If truly absent, prepare a single recovery order from verified product/variation/quantity/tax/shipping/customer data. Do not create it until exact items and fulfillment data are supported. |
| Missing or conflicting customer delivery fields | Manual review. Do not infer or copy customer data from another order/payment. Contact the customer through the merchant’s approved process if required. |
| Duplicate or ambiguous provider/order mapping | Manual review only. No order creation, status update, or payment attachment. |

Any eventual repair must use WooCommerce order CRUD (HPOS-compatible), preserve the original order ID where one exists, use an idempotency key based on the verified Razorpay payment ID, record before/after values and operator/time in an append-only audit trail, and require transaction-level verification before changing payment/order status. No direct HPOS SQL writes.

## Phase D — root-cause evidence and SuperWoo comparison

### Historical incidents #8780 and #8784

| Incident | Supported evidence | Root cause / confidence |
|---|---|---|
| #8780 | Prior incident report records a reported ₹833 merchandise amount, ₹75 captured shipping amount and an order with no shipping line/incomplete address. A local synthetic CRUD control showed that shipping-method text in metadata alone does not create a shipping line; a separately constructed real ₹75 shipping item persists. | **Historical cause unverified; confidence insufficient.** The local control only demonstrates WooCommerce persistence semantics. It does not prove which amount Razorpay requested, what shipping rate checkout selected, or which callback wrote order #8780. |
| #8784 | Prior incident report records a reported ₹269 Woo total versus ₹344 capture, cancelled order, absent shipping line and incomplete address. | **Historical cause unverified; confidence insufficient.** ₹269 + ₹75 is arithmetically consistent, but no provider IDs, status timeline, webhook delivery result, checkout payload, or persisted order snapshot is available to establish causality. |

### Focused SuperWoo source evidence

The local source and prior source audit show:

- The Buy Now module can temporarily isolate the product-page cart for Razorpay Magic Checkout’s `/1cc/v1/order/create` request and restore the saved WooCommerce cart/session. This is checkout-adjacent cart/session behavior and warrants production-version parity checks.
- The module returns the gateway REST response and does not call WooCommerce `payment_complete()`, `set_paid()`, or order `update_status()` in its ordinary Buy Now path.
- The abandoned-cart webhook records a redacted receipt; it is not a payment webhook and does not mutate WooCommerce orders.
- Order Recovery status/payment-record creation is an explicit administrative workflow, not an automatic payment callback.
- The prior local lifecycle audit found no ordinary SuperWoo payment/order-status callback. That is evidence about the audited local source, not proof of which code is installed on production.

Accordingly, **no evidence currently attributes the November incidents or #8780/#8784 to SuperWoo**. A production-installed SuperWoo version mismatch, a lost cart/shipping selection, Razorpay amount construction, callback/webhook handling, another extension, or delayed Action Scheduler work remain possibilities, not confirmed causes. The November incidents cannot be attributed or cleared without production event traces.

## Phase E — read-only monitor proposal

No production monitor was installed or enabled. Use a least-privilege, read-only reconciliation job with provider payment export/API data and WooCommerce CRUD data. The job must:

1. Correlate on exact Razorpay payment ID/order ID and Woo transaction ID/gateway metadata; mark multiple matches ambiguous.
2. Compare capture/refund state, currency and minor-unit amount against Woo total and payment state.
3. Check cancelled/failed status, shipping line presence/value, and required delivery-field presence flags.
4. Detect captured payment with no order, duplicate mapping, order/payment amount mismatch, missing shipping, incomplete delivery data, and delayed/missing webhook or callback trace.
5. Emit deduplicated alerts keyed by payment ID plus discrepancy type, with redacted identifiers, timestamps, evidence source, and a manual-review state.
6. Remain read-only: never create orders, change totals/status, attach payment IDs, issue refunds, send customer messages, or alter inventory.

## Safe recovery execution plan

Execution remains stopped before any production mutation. After the evidence pack is received:

1. Preserve/hash original exports and record source, export time/timezone, and filters.
2. Normalize times to UTC and amounts to currency minor units.
3. Match provider and Woo rows by exact stable IDs; report unmatched and multiply matched records separately.
4. Produce a dry-run table with source IDs, discrepancy class, relevant totals/shipping/address-presence flags, proposed CRUD action, idempotency key, and evidence citations.
5. Have a second authorized reviewer verify every proposed paid-order repair against Razorpay’s captured/refund state and the Woo status-note timeline.
6. Obtain explicit owner authorization for named order IDs and exact operations before writes. Back up the database and exact plugin state first; run through WooCommerce CRUD with HPOS authoritative and log each operation.
7. Re-read each repaired order through WooCommerce CRUD and reconcile against provider records. No batch action on ambiguous rows.

## Owner actions required to unblock

Provide a restricted, redacted evidence pack for **2026-11-02 through 2026-11-04** containing:

- WooCommerce order export including order ID/number, status and status-note timestamps, currency/totals, line items, shipping items/rates/tax, fees/tax, payment method, transaction ID, Razorpay order/payment metadata, and address-field presence flags.
- Razorpay captured/failed/refunded payment export with payment ID, order ID, captured amount/currency, refund amount/state, receipt/notes (including Woo ID if present), event timestamps, and payment status. Preserve exact IDs consistently across both exports; they can be pseudonymized with the same stable mapping if that still permits joins.
- Razorpay webhook delivery history for relevant payment/order events: event ID/type, attempt time, HTTP response code, retry sequence, and endpoint identity (redact endpoint token/signature).
- WooCommerce/Razorpay gateway logs, hosting access/error logs, and Action Scheduler failed/pending actions around each transaction window. Include source timezone and request correlation IDs; redact credentials, PII, cookies, and full request payloads.
- Read-only production inventory: WordPress, WooCommerce, SuperWoo, Razorpay gateway versions; active checkout-related plugins/theme; HPOS enabled/authoritative state and unsynced count; current order counts/status baseline.
- For **#8780 and #8784**, the exact Razorpay payment ID and order ID, plus Woo status notes and gateway metadata. Do not match from amount alone.

If production administrator access is preferred, provide an authenticated read-only browser session; none is connected now. Do not send production API secrets in chat. A direct read-only export is sufficient and safer.

## Final status

```text
NOV_2_4_PRODUCTION_RECONCILIATION=BLOCKED — incident-window records unavailable
VERIFIED_MISSING_ORDER_LIST=NONE VERIFIED — not evidence that none exist
ORDERS_8780_8784=UNVERIFIED — no exact provider/Woo transaction linkage
PRODUCTION_SUPERWOO_VERSION=UNKNOWN — 1.6.35 undeployed per incident brief; install not independently inspected
PRODUCTION_WP_WC_RAZORPAY_VERSIONS=UNKNOWN — prior October evidence is historical only
HPOS_PRODUCTION_AUTHORITY=UNKNOWN
ROOT_CAUSE_ATTRIBUTED_TO_SUPERWOO=NO — no supporting transaction-level evidence
RECOVERY_PROPOSALS=RULES PREPARED; no transaction-specific repair approved
RECOVERY_WRITES=NONE
MONITOR=DESIGN ONLY — not installed or active
PRODUCTION_ORDERS_CHANGED=NO
PAYMENT_OR_GATEWAY_SETTINGS_CHANGED=NO
DEPLOYMENT=NO
GO_FOR_RECOVERY_EXECUTION=NO — requires exact-ID reconciliation, dry-run review, and separate explicit authorization
```

## Existing evidence references

- [Incident #8780 / #8784 reproduction status](INCIDENT_8780_8784_REPRODUCTION.md)
- [Integration gap closure report](INTEGRATION_GAP_CLOSURE_REPORT.md)
- [Payment callback and order status audit](PAYMENT_CALLBACK_AND_ORDER_STATUS_AUDIT.md)
- [Read-only production diagnostics checklist](PRODUCTION_READ_ONLY_DIAGNOSTICS.md)
- [Read-only payment reconciliation design](PAYMENT_RECONCILIATION_DESIGN.md)
- [SuperWoo 1.6.35 feed publication record](../../releases/SUPERWOO_1.6.35_PUBLICATION_REPORT.md)
