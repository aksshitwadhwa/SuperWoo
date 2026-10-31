# SuperWoo 1.6.35 — Final Release Acceptance

**Date:** 2026-10-31  
**Decision:** **NO-GO for installing the release on customer sites.** This acceptance review was prepared before the owner separately asked to publish the update offer. That follow-up publication is recorded in [SUPERWOO_1.6.35_PUBLICATION_REPORT.md](SUPERWOO_1.6.35_PUBLICATION_REPORT.md). No production plugin/settings/orders were touched and no payment was initiated.

## Gate results

| Gate | Result | Evidence / remaining action |
|---|---|---|
| Preserve the reviewed RC and checksum | **PASS** | Canonical local copy is `release-candidates/1.6.35/SuperWoo-1.6.35.zip`, SHA-256 `41b3bd70241e285c59cc355eeb52a8668fdb63f91674e4c7523f5e4ddf202adb`. Directory is owner-only (`0700`); files are owner-only (`0600`); `.htaccess` denies HTTP access. It is also published at the versioned update URL. The owner should copy the local RC and checksum to organizational release storage for independent long-term retention. |
| ZIP equals tested source | **PASS** | Rechecked 106 packaged files byte-for-byte against the working source; no mismatches. ZIP integrity check passed. |
| Document the 1.6.34 → 1.6.35 package delta | **PASS** | Exactly nine package files differ; listed below. |
| Obtain production version/settings evidence | **BLOCKED** | No production admin browser session was available (`agent.browsers.list()` returned no connected browsers). The installed plugin version, complete SuperWoo settings, active offers, shipping, and checkout configuration were not observed. Site administrator must provide a read-only plugin/version inventory and sanitized settings exports/screenshots. |
| Compare production version and enumerate deployed changes | **BLOCKED** | Production’s installed version is unknown. If the administrator verifies 1.6.34, the nine-file delta below is the deployment diff. If older, the deployment diff is every change between that exact installed package and this candidate; that comparison cannot be asserted without the installed package/version. |
| Buy Now kill switch and module isolation | **PASS (local)** | Default is on. Off rejects new SuperWoo snapshot/preservation flows; a cached-page disabled response passes the original click to the gateway without writing a SuperWoo recovery marker. In-flight recovery uses the durable flow/cart checks, and stale carts do not replace newer durable carts. Smart Cart and Offers remain separately enabled/disabled; settings, concurrency, and browser tests passed. This verifies plugin behavior locally, not the production configuration. |
| Exact previous-production-package rollback rehearsal | **BLOCKED** | The exact package currently installed in production and its hash are unavailable. A local 1.6.34 archive exists, but it cannot be represented as the production rollback package until production version parity is verified. Site administrator must provide an authenticated backup/export of the exact installed plugin package and its checksum; then rehearse restore on an isolated clone matching production. |
| Razorpay Magic Checkout sandbox acceptance | **BLOCKED** | No dedicated Razorpay test credentials or transaction-level sandbox evidence were available. Razorpay 4.8.8 was present in the local HPOS compatibility environment, but that is not payment acceptance. Gateway owner must provision sandbox credentials through approved secure configuration and provide a matching staging checkout. |
| Shipping, order totals, addresses and HPOS persistence | **PASS (synthetic local); BLOCKED end-to-end with Razorpay** | Isolated WooCommerce/HPOS tests persisted a ₹269 item + ₹75 shipping = ₹344 total, shipping line, and synthetic billing/shipping addresses through WooCommerce CRUD and authoritative HPOS rows. Payment state and gateway amount reconciliation were not tested in a Razorpay transaction; sandbox gate remains blocked. |
| Update offer publication | **PASS** | Published at the owner's follow-up request. The live `update.json` advertises 1.6.35; feed and package were read back over HTTPS and verified. |
| Production plugin installation approval | **BLOCKED / NO-GO** | Requires production inventory/settings evidence, exact rollback package and restore rehearsal, and Razorpay sandbox acceptance. No client-site plugin installation was performed. |

## Exact packaged-file differences from 1.6.34

Compared local 1.6.34 ZIP: `/tmp/superwoo-release-1.6.34/SuperWoo-1.6.34.zip`, SHA-256 `c2daec79c81d3d5f261717db3568d8c417e057d42be963a820d26114dd344ce8`.

1. `admin/views/settings-page.php` — independent Buy Now Cart Preservation setting.
2. `includes/class-buy-now-cart.php` — Buy Now session-race fix, safe disabled behavior, and bounded recovery handling.
3. `includes/class-cart-drawer.php` — guarded quantity updates, stock validation/rollback, and cross-sell validation.
4. `includes/class-plugin.php` — sanitized persistence for the new setting.
5. `includes/functions.php` — new setting default, on for existing installations.
6. `includes/order-recovery/class-order-recovery-payment-record.php` — Order Recovery claim handling around order-save boundaries.
7. `public/js/buy-now-cart.js` — safe cached-page pass-through when preservation is disabled.
8. `readme.txt` — 1.6.35 stable tag and release changelog.
9. `superwoo.php` — plugin/runtime version 1.6.35.

The 1.6.34 baseline already contains the earlier offer/pricing/tax-display/sale-badge and store-currency behavior documented in the 1.6.34 report. In this candidate comparison, offer/pricing files and the cart template are byte-identical to that archive. No new payment amount calculation, shipping-rate, gateway configuration, authorization/capture, payment/order status, or checkout redirect behavior is introduced by this nine-file delta. The Buy Now fix remains adjacent to Razorpay's cart/session request path; the local 4.8.8 integration tests do not establish full payment lifecycle acceptance.

Tests and documentation are excluded from the ZIP. `update.json`, `.git`, local environments, development tools, and secrets are also excluded.

## Verification record

### Rechecked for this acceptance

- Package file/source comparison: **106/106 byte matches**.
- 1.6.34 comparison: **exactly nine differing package files**.
- ZIP integrity and SHA-256: **PASS**, checksum above.
- `tests/buy-now-cart-isolation.test.php`: **PASS**.
- `tests/settings-persistence.test.php`: **PASS, 40 assertions**.
- `tests/buy-now-cart-browser.test.js`: **PASS** after Chrome required unsandboxed local execution; no network/payment access.
- `git diff --check`: **PASS**.

### Prior Phase 5 local evidence retained

- PHP lint: **69/69 package PHP files**; **35/35 test PHP files**.
- Full PHP regression suite: **35 test files passed**.
- Full Node/browser regression suite: **33/33 passed**, including five browser fixtures.
- WooCommerce 11.2.1 / WordPress 7.1.4 / HPOS authoritative integration environment; Razorpay WooCommerce 4.8.8 installed.
- Buy Now session, quantity, offer/coupon, shipping persistence, HPOS persistence, and Smart Cart/Offers module-isolation checks passed with synthetic local data.

No real or sandbox Razorpay transaction was run. The production environment may differ from the isolated test environment.

## Buy Now switch behavior and operator rollback

The setting key is `enable_buy_now_cart_preservation`. It defaults to `true` so existing stores preserve current behavior. It is independent of Cart Drawer and Offers.

To disable locally or during an expressly approved future canary: **SuperWoo → Settings → Cart → Buy Now Cart Preservation → off → Save**. Do not turn off Smart Cart or Offers to disable Buy Now preservation. With the feature off, SuperWoo must not start a new preservation/single-product cart flow; WooCommerce and a gateway's own supported Buy Now handler continue to receive the click. Existing pending recovery is accepted only when its flow identifier and cart still match the durable session state; stale snapshots must not overwrite a newer cart. The feature off state does not disable Razorpay, but no production setting was changed here.

## Final checklist before deployment

- [ ] Production administrator supplies read-only SuperWoo/WP/Woo/Razorpay/PHP/theme/checkout version evidence and current HPOS authoritative/sync state.
- [ ] Production administrator supplies a sanitized, read-only export of `superwoo_settings`, current Offers rules, free-delivery threshold, Woo shipping/tax/coupon/payment settings; owner compares and confirms preservation plan.
- [ ] Production administrator supplies the exact currently installed SuperWoo package plus SHA-256; record it as rollback artifact.
- [ ] Authorized operator rehearses both plugin rollback and backup restoration on a clone matching production, verifies HPOS/CRUD orders and settings, and records result.
- [ ] Release owner copies the RC and checksum to approved organizational release storage with access controls and retention; verify the hash after copy.
- [ ] Razorpay owner provisions dedicated test-mode credentials through a secure mechanism (never chat) and provides matching staging checkout/configuration.
- [ ] Staging acceptance confirms ₹269 + ₹75 = ₹344; standard checkout and Buy Now; offers on/off; guest/customer address persistence; success/failure/retry, delayed/duplicate callbacks, browser closure, cancellation after captured sandbox payment, cart concurrency, and expected order states.
- [ ] Reconcile requested/confirmed Razorpay amount, Woo total, shipping line, synthetic customer address fields, payment IDs, final status, and HPOS persistence per scenario.
- [ ] Release owner reviews the exact installed-to-candidate diff and package hash, confirms settings snapshots remain unchanged, and separately authorizes any feed publication and named canary deployment.

Do not publish the update feed or install the candidate until every relevant blocker above is resolved and deployment is separately approved. Never use live credentials or real customer payments for acceptance.

## Required owner actions to unblock

1. **Production site administrator:** provide the read-only installed version and sanitized configuration evidence. Browser access could not be reached in this session.
2. **Hosting administrator:** provide the exact production plugin directory/archive and checksum from the pre-release backup, then run the restore rehearsal on an isolated clone.
3. **Razorpay account owner:** create/provide dedicated test-mode credentials using approved secure configuration, plus the matching staging Magic Checkout setup. No credentials should be pasted into chat.
4. **Release owner:** place the artifact and checksum in approved organizational release storage. Publication was completed at the owner's follow-up request; separately authorize any client-site installation after the other gates pass.

```text
RC_ARTIFACT_PRESERVED_LOCAL=PASS
RC_SHA256=41b3bd70241e285c59cc355eeb52a8668fdb63f91674e4c7523f5e4ddf202adb
ZIP_MATCHES_TESTED_SOURCE=PASS
NINE_FILE_DIFF_DOCUMENTED=PASS
PRODUCTION_VERSION_AND_SETTINGS=BLOCKED
PRODUCTION_DEPLOYMENT_DIFF=BLOCKED
BUY_NOW_KILL_SWITCH_LOCAL=PASS
EXACT_PRODUCTION_ROLLBACK_REHEARSAL=BLOCKED
RAZORPAY_SANDBOX_ACCEPTANCE=BLOCKED
SHIPPING_TOTAL_ADDRESS_HPOS_SYNTHETIC=PASS
RAZORPAY_PAYMENT_STATE_AND_AMOUNT=BLOCKED
FINAL_DEPLOYMENT=NO-GO
UPDATE_FEED_PUBLISHED=YES — follow-up owner request; live feed verified
PRODUCTION_PLUGIN_INSTALLED=NO
PRODUCTION_FILES_OR_SETTINGS_CHANGED=NO
LIVE_TRANSACTION_INITIATED=NO
```
