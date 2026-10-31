# SuperWoo — Controlled Production Canary Preparation

> **Phase 5 status update (2026-10-31):** This earlier planning snapshot is superseded for release version, artifact, and Buy Now kill-switch status by [SUPERWOO_1.6.35_RC_REPORT.md](SUPERWOO_1.6.35_RC_REPORT.md). The independent Buy Now preservation setting is now implemented and locally tested, and a 1.6.35 candidate ZIP has been built. Production-version parity, backup/restore rehearsal, and Razorpay sandbox acceptance remain unverified; production remains **NO-GO**. No deployment or feed publication occurred.

**Prepared:** 2026-10-31  
**Status:** **NO-GO pending release artifact and production-parity gates.** This is a deployment plan only. No production files, settings, orders, payments, or services were touched.

## Executive decision

Do not canary the currently published 1.6.34 ZIP as the package for all three requested fixes. The immutable local 1.6.34 archive differs from the current tested working tree in exactly three runtime files, and the current source still identifies itself as 1.6.34. A same-version replacement would be ambiguous and could be skipped by WordPress update checks. Build a newly versioned, reviewed artifact after the current source changes are finalized; compare that exact ZIP with the tested source and publish it only after explicit deployment approval.

The installed production SuperWoo version and current production offer/cart settings are not verified. A dated October 18 log contains a `1.5.3` semver token, but no surrounding evidence establishes that it is SuperWoo’s installed version. Historical reports say the update feed advertised 1.6.34 and that customer sites were not remotely updated; this does not prove which version is installed now.

## 1. Exact targeted changes

The comparison below is between the local immutable `SuperWoo-1.6.34.zip` and the current working tree. All three differences are scoped to the targeted areas:

### Smart Cart quantity fix — `includes/class-cart-drawer.php`

- Routes quantity corrections through a guarded WooCommerce quantity setter instead of directly changing cart line quantity. The guard blocks same-product recursive re-entry caused by callbacks during quantity updates while allowing unrelated product operations.
- Applies WooCommerce cart-level stock validation after a quantity change; if stock validation fails, restores the prior quantity, recalculates, persists the cart and returns an error.
- Applies WooCommerce add-to-cart validation to cross-sell additions.
- Does not define shipping rates or change payment execution/status. It does participate in cart validation, stock, recalculation and session persistence, so smoke tests must compare final cart amounts and selected shipping results.

### Buy Now session race fix — `includes/class-buy-now-cart.php`

- Synchronously saves and verifies the original cart recovery snapshot before acknowledging the browser request; refuses Buy Now if durable persistence cannot be verified.
- Assigns a unique flow ID and checks the durable session row before creating the temporary single-product cart.
- Binds the request-local recovery snapshot to the same customer/session. If a concurrent cart edit or newer Buy Now flow supersedes it, rehydrates the latest committed cart rather than overwriting it with stale state after a Razorpay REST request.
- Keeps passive cart reads from prematurely clearing recovery and finalizes recovery before ordinary cart edits.
- This necessarily touches the `/1cc/v1/` request/session lifecycle around Buy Now. It does not implement a payment request, set a gateway, alter a Razorpay amount, transition an order status, or handle capture/failure.

### Order Recovery claim fix — `includes/order-recovery/class-order-recovery-payment-record.php`

- Releases only matching incomplete payment/historical-order claims when preflight checks fail before WooCommerce order save begins.
- Preserves the claim once saving starts, because an exception may occur after an order has been persisted and releasing it could permit a duplicate recovery record.
- Applies only to the explicit administrative payment-recovery review-order path; it does not change normal checkout or gateway callbacks.

## 2. Release scope and unrelated changes

### Artifact comparison

The exact 1.6.34 ZIP contains 106 files. Compared with current working-tree files, it has content differences in exactly:

```text
includes/class-cart-drawer.php
includes/class-buy-now-cart.php
includes/order-recovery/class-order-recovery-payment-record.php
```

The current source matches the 1.6.34 ZIP for `class-bundle-offers.php`, `class-discount-percentage.php`, `functions.php`, settings view, and cart template. This supports that the *post-archive delta* does not modify those pricing/offer display sources. It does not make 1.6.34 a minimal three-fix release.

### Important scope caveat

The published **1.6.34 release itself** includes offer price recalculation, WooCommerce cart tax display, sale-badge behavior and disabling unsupported multi-currency display, in addition to cart/offer work. Those are broader financial/UI changes than the three fixes requested for this canary. The Buy Now fix is checkout-adjacent because it observes Razorpay REST requests and restores cart/session state, though it does not change payment processing. No claim is made that the entire 1.6.34 payload contains no checkout-related code.

Before producing a canary artifact, the release owner must decide whether the canary includes all accumulated changes since the production-installed version or a deliberately scoped hotfix. Do not silently include or drop already released fixes. Use a new monotonically higher plugin version and an immutable ZIP; do not overwrite 1.6.34.

## 3. Production comparison and settings preservation

| Item | Current evidence | Canary requirement |
|---|---|---|
| Installed SuperWoo version | **Unknown.** Historical semver token in an October 18 log is not sufficient; current authenticated plugin inventory unavailable. | Read installed plugin header/version and update history from authorized admin before choosing upgrade path. |
| Latest published candidate | Prior release report records feed/ZIP 1.6.34 as published. | Candidate must be a new version with a hash recorded before upload. |
| Offers rules | Last supplied screenshot showed a specific-product free-product rule (priority 1), a whole-store free-product tier ₹2,000–₹2,999 (priority 4), discounts ₹3,000–₹7,000 at 10% (priority 3), ₹7,001–₹14,000 at 15% (priority 2), and ₹14,001+ at 20% (priority 1). Screenshot is historical, not proof of current values. | Export and checksum the live `pbi_bundle_rules` option and offer settings. Compare after update; do not edit or recreate them from screenshot. |
| Free-delivery threshold | Last supplied Offers screenshot showed ₹999. | Export `superwoo_offer_free_delivery_threshold`; confirm the current value read-only. Preserve exactly. |
| Smart Cart settings | Cart drawer was visible in supplied storefront screenshots; exact current option values are unknown. | Export the entire `superwoo_settings` option, including cart drawer enablement, cart display/consent settings, cross-sell and style values; preserve exact serialized value. |
| WooCommerce checkout/shipping | Exact current zones, rates, tax treatment, coupons and checkout extensions are not verified here. | Export/document shipping zones/methods, taxes, coupons, payment methods and checkout extension versions before canary; do not change them. |

Snapshot all relevant settings before installation and compare after. Do not save the SuperWoo, Offers, WooCommerce shipping, coupon or payment settings screens during the canary.

## 4. Backup and rollback runbook

### Pre-canary backup and compatibility gate

Run as the authorized hosting administrator on the target site, with a private backup directory outside the web root. These are instructions only; no command was run:

```sh
wp core version
wp plugin get superwoo --fields=name,status,version
wp plugin get woocommerce --fields=name,status,version
wp plugin list --format=table
wp wc hpos status
wp db check
wp db export /secure-backup/superwoo-pre-canary-YYYYMMDD-HHMM.sql
tar -czf /secure-backup/superwoo-plugin-pre-canary-YYYYMMDD-HHMM.tar.gz -C wp-content/plugins superwoo
```

Also preserve, encrypted and access-controlled:

- Exact current SuperWoo plugin directory/archive and SHA-256.
- The full database dump including HPOS tables (`wp_wc_orders`, order addresses, order operations, order metadata, order items and item metadata) and compatibility-sync state. Do not assume the table prefix is `wp_`.
- Separate exact snapshots/checksums for `superwoo_settings`, `pbi_bundle_rules`, `superwoo_offer_free_delivery_threshold`, WooCommerce shipping-zone/method settings, tax settings and coupons.
- Current active plugin/theme inventory, PHP/WP/WooCommerce versions, HPOS authoritative/sync status, and recent order/payment counts/status totals.
- A restore rehearsal on a disposable clone using the same WooCommerce/HPOS version. Verify the restored HPOS tables and load orders through WooCommerce CRUD before production canary.

Require a consistent database snapshot (transaction-consistent database backup or maintenance window), sufficient disk space, verified backup checksums and a documented restore owner. Keep backups outside the public web root.

### Rollback sequence

1. Stop further update attempts and preserve logs/screenshots and the exact canary ZIP/hash.
2. If any trigger below occurs, immediately disable the affected feature using a **pre-tested independent kill switch** if present; otherwise restore the complete prior SuperWoo plugin package. Do not toggle the whole cart drawer and assume Buy Now is disabled.
3. Restore the exact pre-canary SuperWoo plugin files from the verified archive; clear only relevant object/page caches and update transients after the files are restored.
4. Compare the protected settings snapshots. Restore only a setting proven to have changed unexpectedly. Do not restore a full database merely to roll back plugin code.
5. If an actual schema/data migration is discovered, stop writes and coordinate a consistent point-in-time DB + files restore. A full DB rollback can erase post-backup orders and payment records; reconcile and preserve newer orders before any restore.
6. Verify WP/WooCommerce boot, HPOS status/unsynced count, order list/counts, shipping/coupon/offer settings, cart operations and logs. Keep the failed canary artifact for diagnosis.
7. Restoring the update feed to its previous manifest only withdraws future update offers; it does **not** downgrade sites that already installed the release. Site plugin files require their own rollback.

No schema migration is identified in the three targeted deltas (session/options and WooCommerce CRUD paths only); still run the database compatibility/restore checks above because the whole release may contain earlier changes.

## 5. Buy Now feature-level rollback

**Current capability: not independently available.** `SuperWoo_Plugin` hooks `SuperWoo_Buy_Now_Cart` unconditionally after the WooCommerce guard. The `enable_cart_drawer` setting controls the drawer, not the Buy Now session module; switching it off is not a safe independent Buy Now rollback.

Before a production canary, the release must provide and test a dedicated Buy Now cart-preservation kill switch that can disable only SuperWoo’s Buy Now preservation hooks while leaving Offers and Smart Cart active. Its off-state must have explicit safe behavior for a pending/in-flight saved-cart snapshot and must not allow a stale callback to overwrite a newer cart. Until that switch exists and is tested, the operational fallback is full SuperWoo package rollback, not feature-level disablement. This is a GO gate, not an instruction to change production now.

## 6. Canary smoke-test checklist

### Staging acceptance (synthetic customers; Razorpay test mode only)

- Verify current theme, plugin versions, HPOS authority/sync and settings snapshots match the approved production baseline.
- Add, increment, decrement and remove cart lines; include variation and stock-limit cases. Confirm displayed quantities and final Woo totals match after refresh/new session.
- Apply/remove a valid coupon and an invalid coupon; confirm discount rows and payable totals. Confirm offer × coupon policy matches the merchant’s current policy.
- Test each active offer tier and the exact priority behavior; confirm free gift eligibility/removal and no repeated discount compounding.
- Confirm ₹75 shipping is a real selected Woo shipping rate/line; verify merchandise ₹269 + shipping ₹75 = ₹344 at checkout and in the persisted HPOS order.
- Run Buy Now with an existing cart and coupon; cancel/return; confirm original cart, quantities, coupons and selected shipping are preserved. Repeat with concurrent cart edit/second Buy Now request.
- Verify Orders are read through WooCommerce CRUD, persisted in authoritative HPOS tables, and have matching line totals, shipping item, billing/shipping fields and expected status.
- Exercise Razorpay standard checkout and Magic Checkout only with sandbox credentials. Cover success/failure/retry, delayed/duplicate callback, browser close, cancellation after capture and unexpected status transition. Capture amounts in paise and redacted IDs/timelines.
- Run Smart Cart and Offers independently as well as together. Confirm no unexpected payment status/order mutation from SuperWoo.

### Production canary (no test purchase without separate authorization)

- Start with a read-only storefront check: cart quantity, coupon display, offer notice, shipping estimate, checkout total, and Razorpay method/button availability. Stop before checkout submission/payment authorization.
- Observe only naturally occurring authorized customer orders; do not create a fake/live test order. Use the read-only monitor below and compare order counts/statuses with the pre-canary baseline.
- If a real canary purchase is desired, obtain separate explicit authorization and a documented refund/fulfillment plan first; this plan does not authorize it.

## 7. Monitoring and rollback triggers

Use read-only order/gateway reconciliation with stable Woo/Razorpay IDs. Alert on captured payment without a Woo order; captured payment linked to cancelled/failed order; captured/provider amount differing from Woo total; expected delivery with no Woo shipping line or amount mismatch; missing required delivery fields; unexpected order status transition; or new HPOS unsynced records. Do not automatically edit orders, status, payment state, shipping or customer data.

Compare alerts against a pre-canary baseline and record timestamp, release hash, Woo order ID, redacted gateway ID, amounts/currency, shipping-line presence/value, order status history and address-field presence booleans. Restrict access and redact PII/secrets.

**Immediate rollback/stop triggers:** any payment amount discrepancy; a captured payment without a matching Woo order; a captured payment with an unexplained cancelled/failed order; an incorrect/missing shipping charge compared with checkout selection; any order status transition not explained by expected Woo/gateway lifecycle; missing required delivery details; HPOS unsynced order; or loss/overwrite of pre-existing cart items/coupons during Buy Now.

On a trigger: stop further rollout, preserve the evidence, use the tested Buy Now kill switch if applicable, otherwise restore the prior plugin package, and reconcile all affected transactions manually. Never auto-cancel, mark paid, refund or reconstruct customer/order data.

## 8. Release readiness gate

```text
TARGETED_FIXES_IDENTIFIED=YES
PUBLISHED_1_6_34_ZIP_CONTAINS_CURRENT_THREE_FIX_DELTAS=NO — exactly three runtime files differ
CURRENT_SOURCE_VERSION_BUMPED_FOR_THOSE_DELTAS=NO — source remains 1.6.34
CURRENT_PRODUCTION_INSTALLED_VERSION=UNKNOWN
1_6_34_CONTAINS_ONLY_THREE_TARGETED_FIXES=NO — also includes prior pricing/offer/tax/currency changes
UNRELATED_PAYMENT_PROCESSING_OR_GATEWAY_CONFIG_CHANGE_IN_THREE_DELTAS=NONE IDENTIFIED
BUY_NOW_CHANGE_TOUCHES_GATEWAY_REQUEST_SESSION_LIFECYCLE=YES, CART-RESTORATION ONLY
CURRENT_BUY_NOW_INDEPENDENT_KILL_SWITCH=NO
CURRENT_OFFERS_AND_SMART_CART_VALUES=NOT LIVE-VERIFIED; screenshot snapshot only
BACKUP_AND_ROLLBACK_PLAN=PREPARED; restore rehearsal required before execution
SMOKE_TEST_PLAN=PREPARED; Razorpay sandbox acceptance still required
PRODUCTION_CANARY=NO-GO pending exact production version, settings export, new versioned exact artifact, tested independent Buy Now kill switch, and staging acceptance
DEPLOYMENT=NOT AUTHORIZED / NOT PERFORMED
LIVE_PAYMENT=NOT AUTHORIZED / NOT PERFORMED
```

### Required approvals before any deployment

1. Confirm the target site’s currently installed SuperWoo version and authorize one named canary site/window.
2. Approve whether the canary contains only the three targeted deltas or all changes since the installed version; approve the resulting new version and immutable package hash.
3. Approve the exact backup location, restore owner, maintenance window and tested rollback path.
4. Approve implementation and verification of the independent Buy Now kill switch.
5. Complete staging Razorpay sandbox acceptance. Production payments remain separately unauthorized.
6. Obtain explicit deployment approval after the exact artifact and settings-preservation diff are reviewed.
