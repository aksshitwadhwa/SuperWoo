# SuperWoo 1.6.35 — Release Candidate Preparation

**Prepared:** 2026-10-31  
**Status:** Local release candidate built; **production NO-GO**. Nothing was published, uploaded, deployed, or installed on a client site.

## Decision

The local 1.6.35 release candidate contains the 1.6.34 release baseline, the three previously identified fixes, and an independent Buy Now cart-preservation control. Version 1.6.35 was unused in the local release history before this candidate was prepared, and follows the latest published release identified in the release records (1.6.34).

The candidate passes local PHP/Node/browser and isolated WooCommerce/HPOS tests. It is **not ready for production**: the installed production version is unknown, there is no actual Razorpay sandbox payment acceptance, and production backup/restore readiness has not been demonstrated. Do not offer it through the update feed until those gates and an explicit deployment approval are complete.

## 1. Release scope and comparison

The comparison used the immutable local **SuperWoo 1.6.34 ZIP** at `/tmp/superwoo-release-1.6.34/SuperWoo-1.6.34.zip` (SHA-256 `c2daec79c81d3d5f261717db3568d8c417e057d42be963a820d26114dd344ce8`) against the source used to build this candidate.

Exactly nine packaged files differ from that archive:

| File | Change in 1.6.35 candidate |
|---|---|
| `includes/class-cart-drawer.php` | Smart Cart quantity recursion/stock validation and cross-sell validation fix, already identified in the prior canary plan. |
| `includes/class-buy-now-cart.php` | Durable Buy Now snapshot/session race fix, plus the independent preservation switch and stale-snapshot safety. |
| `includes/order-recovery/class-order-recovery-payment-record.php` | Order Recovery claim release before order save starts; retain claim after save begins. |
| `includes/functions.php` | Adds `enable_buy_now_cart_preservation`, default on so existing stores retain prior behavior. |
| `includes/class-plugin.php` | Sanitizes/persists the independent checkbox using existing settings merge rules. |
| `admin/views/settings-page.php` | Adds a separate “Buy Now Cart Preservation” row, independent of Cart Drawer and Offers controls. |
| `public/js/buy-now-cart.js` | If a cached page receives the feature-disabled response, passes the click through to the gateway without creating a SuperWoo recovery marker. Other snapshot failures remain blocking. |
| `superwoo.php` | Plugin header and runtime version become 1.6.35. |
| `readme.txt` | Stable tag and 1.6.35 changelog. |

### What was already in 1.6.34

The 1.6.34 archive already includes the prior offer repricing, coupon interaction, cart-tax display, sale-badge, store-currency-only behavior, cart drawer and other accumulated changes described by `SUPERWOO_1.6.34_RELEASE_REPORT.md`. Those changes are retained as the release baseline; they are not new 1.6.35 deltas. The offer/pricing source files and cart display template match the 1.6.34 archive byte-for-byte.

The only current source differences from 1.6.34 are the nine listed above. No additional pricing, coupon, shipping-rate, gateway configuration, payment execution, payment status, order status, authorization, capture, or redirect modification is introduced by this 1.6.35 delta. Buy Now still observes the gateway request boundary to manage cart recovery; it does not change the payment request or payment state.

Tests and release documentation are not included in the plugin ZIP. The candidate package also excludes `update.json`, `.git`, local test environments, development tools, and key/secret files.

## 2. Independent Buy Now control

The new setting is `enable_buy_now_cart_preservation`, defaults to **on**, and is saved independently of Smart Cart and Offers. Turning it off stops new SuperWoo preservation requests and makes the order preparation hook leave the provider’s Buy Now cart handling alone. WooCommerce standard checkout, Smart Cart, Offers, and the gateway’s own supported Buy Now integration are not disabled by this setting.

For pages served from cache before a setting change, the server rejects the stale snapshot request with `410 superwoo_buy_now_disabled`; the browser listener then replays the original click so Razorpay or the theme can handle it without SuperWoo preservation. Non-disabled snapshot errors do not get this bypass.

On an off-state recovery, a snapshot is eligible only when its flow ID is still the durable session flow, its timestamp is within the bounded recovery window, and its cart exactly matches the durable cart. A newer durable cart wins; a stale in-memory cart is discarded. An in-flight recovery is restored only when the durable cart still matches, then finalized when normal storefront recovery completes. The switch does not disable Razorpay itself.

The setting has dedicated unit, real WooCommerce session, browser pass-through, settings-persistence and concurrency regression coverage. Smart Cart and Offers were also tested in all four enabled/disabled combinations.

## 3. Immutable local artifact

| Item | Value |
|---|---|
| Candidate version | `1.6.35` |
| ZIP (preserved local copy) | `release-candidates/1.6.35/SuperWoo-1.6.35.zip` |
| SHA-256 | `41b3bd70241e285c59cc355eeb52a8668fdb63f91674e4c7523f5e4ddf202adb` |
| Sidecar checksum | `release-candidates/1.6.35/SHA256SUMS.txt` |
| Local access controls | Directory mode `0700`; ZIP, checksum, and `.htaccess` mode `0600`; HTTP access denied by `.htaccess`. This is a local owner-only copy, not an off-device backup. |
| Package contents | 106 source files under `SuperWoo/` (119 ZIP entries including directories) |
| Content verification | Every package file matched the reviewed source byte-for-byte; archive passed `unzip -t`. |
| Development material/secrets | Tests, docs, tools, `.git`, local environments and signing keys excluded. |

The package root layout and plugin headers are compatible with the current custom WordPress updater (`SuperWoo/` directory, `Update URI: https://digtize.com/plugins/superwoo/`, plugin version 1.6.35 and stable tag 1.6.35). The updater's package integrity logic expects the published release metadata to contain the exact ZIP URL, SHA-256 and package size.

The local `update.json` remains at 1.6.34 and was not modified for this task; it is not part of the ZIP. The live feed was not accessed or changed. Therefore **1.6.35 is not available in WordPress dashboards**. Update-feed publication is a separate production action and is not authorized here.

The existing updater still has its documented transitional unsigned-feed mode until signed-only mode is provisioned. This candidate does not add signing keys, change that mode, or improve the authentication of the live update channel. A feed and package hash alone are not an authenticated release channel.

## 4. Verification results

### Local PHP, Node and browser suites

- PHP syntax: **69/69 packaged PHP files passed**; **35/35 PHP test files linted**.
- PHP unit/regression suite: **35 test files passed**, including the loopback signed-update endpoint test run outside the sandbox with an ephemeral key.
- Node/browser suite: **33/33 passed**. All five browser fixtures ran in Chrome; no production URLs or gateway transactions were involved.
- JavaScript syntax checks: passed for `public/js/*.js`.
- `git diff --check`: passed.

### Disposable HPOS WooCommerce environment

Environment inventory: WordPress **7.1.4**, WooCommerce **11.2.1**, Razorpay WooCommerce **4.8.8 active**, SuperWoo source loaded directly from this working tree for tests, HPOS enabled and authoritative (`woocommerce_custom_orders_table_enabled=yes`, synchronization enabled). This is not evidence of production-version parity.

| Area | Result |
|---|---|
| Buy Now persistence, concurrent cart update, feature off/on | **PASS** — 40 real WooCommerce session/cart checks; no payment or order created. |
| Quantity callback re-entry | **PASS** — guarded quantity retained the requested quantity and allowed unrelated callback additions. |
| Stock validation / rollback | **PASS** — pricing/cart integration assertions F3a/F3b. |
| Offers and discount calculations | **PASS** — 129 real WooCommerce offer checks, including the screenshot case (₹3,745 eligible subtotal, one 10% offer discount ₹374.50, total ₹3,370.50). |
| Coupons | **PASS** — native coupon matrix and offer-plus-coupon/removal checks; 39 pricing integration checks plus standalone coupon assertions. |
| Shipping / order persistence | **PASS** — ₹269 merchandise + ₹75 shipping = ₹344; real shipping line, total and synthetic addresses persisted through WooCommerce CRUD and authoritative HPOS rows. Metadata-only shipping was not charged. |
| HPOS persistence | **PASS** for the synthetic CRUD fixture; HPOS was verified authoritative in the disposable database. |
| Razorpay plugin compatibility | **PARTIAL** — version 4.8.8 was active while source-level Buy Now/session integrations ran. No actual Razorpay payment, authorization, capture, failure or callback lifecycle was tested. |
| Smart Cart / Offers isolation | **PASS** — all four combinations (both off, drawer only, offers only, both on). |
| Razorpay sandbox acceptance | **BLOCKED** — no authorized test credentials were available; no transaction attempted. |

WP-CLI emitted a deprecation notice from its bundled React dependency. It did not fail these test runs.

## 5. Backup and rollback requirements

Before any production rollout, the authorized administrator must:

1. Record the target's actual SuperWoo, WordPress, WooCommerce, Razorpay/Magic Checkout, PHP, theme and checkout versions; verify HPOS authority and sync status.
2. Create a consistent, access-controlled database backup including HPOS tables and order item tables; create and hash an exact backup of the installed SuperWoo plugin directory/package. Store backups outside the web root and verify checksums.
3. Export/checksum the complete `superwoo_settings`, Offers rules (`pbi_bundle_rules`), free-delivery threshold, WooCommerce shipping/tax/coupon/payment settings, plugin/theme inventory, and current order/status counts. Preserve values exactly; do not resave settings screens during the canary.
4. Rehearse restoration of the backup on a disposable clone matching the target's WooCommerce and HPOS state. Confirm WooCommerce CRUD can read restored orders and totals.
5. Name the restore owner, maintenance window, cache/transient handling plan, and evidence/log retention location.

No database schema migration was introduced by the nine-file 1.6.35 delta; it adds one settings option key. Still verify database backups and compatibility because the installed production version is unknown and the package includes the whole 1.6.34 baseline.

### Feature-level rollback

In WordPress Admin → **SuperWoo → Settings → Cart**, uncheck **Buy Now Cart Preservation** and save. Leave Smart Cart, Offers, shipping, coupon and payment settings unchanged. This stops new SuperWoo preservation flows while allowing the gateway's own checkout handler to continue. Confirm that the switch is effective on a fresh page and on a cached page (cached snapshot request should be rejected and the original Buy Now click should pass through). Do not use the Cart Drawer toggle as a substitute.

### Full package rollback

If the plugin itself must be rolled back, restore the exact pre-canary plugin archive/directory, not an assumed version. The local 1.6.34 ZIP is a candidate rollback only if the production inventory confirms 1.6.34 was installed. Do not roll back the entire database for a plugin-code rollback. If an unexpected schema/data migration is found, stop writes and have the database owner plan point-in-time recovery; a database restore can erase later orders/payments. Reconcile settings snapshots and preserve logs before taking action.

## 6. Staging and production monitoring checklist

### Staging acceptance before production

- Match production plugin/theme/PHP/WP/WooCommerce/Razorpay versions, settings, checkout implementation and authoritative HPOS mode.
- Verify quantities, variation stock limits, oversell prevention, coupons, every current offer tier, priority, free-gift behavior and repeated recalculation.
- Verify ₹75 shipping in the checkout selection and persisted shipping item; reconcile the ₹269 + ₹75 = ₹344 amount through the order and gateway test request.
- Exercise Buy Now with a populated cart, coupon and selected shipping, cancel/return, concurrent normal-cart edit, second Buy Now request, feature toggle off/on and cached product page.
- Test Razorpay test-mode standard and Magic Checkout success/failure/retry, delayed/duplicate callbacks, browser closure, cancellation after captured sandbox payment and unexpected status transitions. Record requested/confirmed amounts, Woo total, shipping item and customer fields using synthetic data.
- Confirm Smart Cart and Offers independently and together. Verify no SuperWoo change to payment amount processing, capture or order status.

### Read-only canary monitoring

Compare authorized order and gateway reports, without automatic edits, for:

- captured payment without a matching WooCommerce order;
- captured payment linked to cancelled/failed order;
- gateway and Woo order amount/currency mismatch;
- expected shipping with missing/mismatched Woo shipping line;
- missing required delivery name/address fields;
- unexplained order status changes or HPOS unsynced orders;
- Buy Now cart/coupon/quantity loss.

Log timestamps, release version/hash, Woo order ID, redacted gateway IDs, amounts/currency, shipping-line presence/value, status history and address-field presence booleans. Restrict log access and redact customer data. The monitor must only alert; it must not alter orders, payment state, shipping or customer information.

**Stop and roll back** on any unexplained payment discrepancy, missing order for a captured payment, captured payment on a cancelled/failed order, incorrect/missing shipping, missing delivery data, unexpected status transition, HPOS inconsistency, or loss of a pre-existing cart/coupon. Preserve evidence; never auto-refund, mark paid or recreate orders during monitoring.

## 7. Remaining risks and gates

- Actual production-installed SuperWoo version, store settings and environment parity remain **unknown**.
- The supplied historical offer screenshot is not proof of today's Offers rules; live values must be exported and preserved by the administrator.
- The actual Razorpay payment lifecycle was not tested because dedicated sandbox credentials were unavailable. Plugin activation/version is not payment acceptance.
- Production backup and restore rehearsal are not complete.
- The live update feed was not changed; published update-channel signature setup is still transitional/unsigned.
- A versioned immutable local candidate exists, but it is not deployed or discoverable in WordPress dashboard updates.

```text
RELEASE_CANDIDATE=SuperWoo 1.6.35
VERSION_SEQUENCE=PASS — no earlier 1.6.35 release artifact/feed record found; follows published 1.6.34
PRODUCTION_INSTALLED_VERSION=UNKNOWN
PACKAGE_SOURCE_MATCH=PASS — 106 packaged files match reviewed source byte-for-byte
PACKAGE_SHA256=41b3bd70241e285c59cc355eeb52a8668fdb63f91674e4c7523f5e4ddf202adb
BUY_NOW_KILL_SWITCH=PASS — independent, default on, regression tested
PHP_TESTS=PASS — 35 files
NODE_BROWSER_TESTS=PASS — 33/33
HPOS_AND_WOOCOMMERCE_INTEGRATION=PASS — disposable local site
RAZORPAY_PLUGIN=4.8.8 active in local test environment
RAZORPAY_PAYMENT_ACCEPTANCE=BLOCKED — no sandbox credentials/transactions
PRODUCTION_BACKUP_AND_RESTORE_REHEARSAL=NOT DONE
UPDATE_FEED=UNCHANGED — remains 1.6.34; no dashboard update offered
DEPLOYMENT=NO
PRODUCTION_READINESS=NO-GO — production version parity, backup rehearsal, and Razorpay sandbox acceptance remain open
```
