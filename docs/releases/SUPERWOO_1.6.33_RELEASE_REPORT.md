# SuperWoo 1.6.33 — Buy Now Cart Recovery

**Date:** 2026-10-31  
**Status:** Published to the existing Digtize dashboard update feed. Customer installations were not changed.

## Reproduced recovery gaps

The snapshot AJAX endpoint previously acknowledged success after checking only the current session object's in-memory values. WooCommerce's storage write remained deferred to shutdown. A new regression test failed against that implementation because the recovery copy was unavailable to a subsequent session before the response was acknowledged.

The drawer refresh endpoint also cleared the snapshot during passive/background refreshes, although later gateway requests could still replace the cart. A repeated Buy Now attempt could then capture the temporary single-product cart instead of the original cart. Existing tests reused one session object and did not check persistence before the response or replacement of the session object.

These are reproduced source/runtime gaps. A trace of the merchant's exact production cancellation was not captured: the public storefront request from this environment timed out, and no live Buy Now, order, or payment flow was initiated.

## Fix

- Restore a pending original cart before taking a new Buy Now snapshot.
- Give each snapshot a distinct flow identifier. Set the customer session cookie and synchronously call the session handler's save operation before acknowledging success; verify snapshot contents through its storage-read API when available. Refuse to continue if persistence is unavailable or verification fails.
- Retain a request-local recovery copy bound to the same shopper identity before gateway dispatch, so losing the snapshot through session replacement does not erase the original cart. Preserve gateway response objects.
- Keep recovery during passive drawer/Store API reads. Finalize it before authenticated SuperWoo cart edits, normal Add to Cart validation, or Store API cart mutations, so subsequent customer edits become the baseline for the next attempt.
- Keep existing storefront-return recovery, product/variation validation, nonce checks, and payment/order boundaries.

There is no new payment operation, gateway configuration, order creation/status mutation, customer endpoint, or production database migration.

## Verification

- Buy Now standalone regression: passed, including persistence failure, repeated attempts, session replacement, same-shopper binding, original items/quantities/coupons, variations, empty carts, and normal cart edits.
- Drawer AJAX regression: passed, including passive refresh retention, finalization before quantity edits, invalid nonce rejection, saved totals, and gift safeguards.
- Real WooCommerce integration: **26 checks passed** on the guarded disposable `superwoo_phase14_candidate` database and loopback site. Uses real products, session serialization, database writes, and cart hydration across fresh session objects. Directly verifies the session database row exists before the snapshot response is acknowledged. Synthetic products and session rows are removed afterward. No orders or payments.
- Existing sandboxed Chromium Buy Now and drawer suites: **2 passed**, 0 failed. They use local frontend fixtures, not the merchant's live gateway.
- Payment/order isolation guard: **92 assertions passed**. Native coupon contract: **12 passed**. Free-gift pricing regression passed.
- Updater compatibility: **36 legacy + 36 signed assertions passed**; settings persistence: **30 assertions passed**.
- Package PHP lint: **71 files passed**. JS syntax and diff checks passed.
- Exact archive upgrade: **1.6.32 → 1.6.33 passed** on disposable WordPress 7.1.4 / WooCommerce 11.2.1. Both plugins active afterward; settings hash unchanged at `16708407865b0b032b31332e0bff89d7114b8d0f9c4fb0b342d88ed8a8c0fed4`.
- Archive inventory matches the prior release: only `class-buy-now-cart.php`, `class-cart-drawer.php`, main version header, and changelog differ in runtime contents.

WP-CLI emitted its pre-existing PHP 8.5 React dependency deprecation; no plugin fatal occurred in the passing run. The earlier integration test failure concerned an incomplete native Add to Cart test harness; it was corrected to invoke WooCommerce's real validation filter before adding the synthetic item.

## Publication

- Feed: `https://digtize.com/plugins/superwoo/update.json`
- ZIP: `https://digtize.com/plugins/superwoo/SuperWoo-1.6.33.zip`
- Size: **317,151 bytes**; 106 runtime files, excluding directory entries.
- SHA-256: `a2140b8a093ba40501205e548e53488f50305b26026c722d0b53b5f7cf48510b`
- Local ZIP: `/tmp/superwoo-release-1.6.33/SuperWoo-1.6.33.zip`

The previous live feed was verified as 1.6.32 over HTTPS and matched the FTPS copy. The new ZIP and temporary feed were uploaded over certificate-verified explicit FTPS and verified over public HTTPS before activation. The active feed now advertises 1.6.33 and matches the tested package's exact bytes, size, and SHA-256; redirects were not followed.

The existing legacy unsigned channel is preserved. No signed endpoint, production signing identity, customer trust anchor, site settings, order, or payment was changed.

## Rollback and acceptance boundary

The retained feed `update.json.rollback-1.6.32-before-1.6.33` was verified against the original 1.6.32 metadata. Restoring it as `update.json` withdraws future 1.6.33 offers; it does not downgrade sites that installed 1.6.33. Both versioned ZIPs remain available.

Install 1.6.33 on the merchant site to exercise its actual theme/Razorpay cancellation path. Those integrations and simultaneous requests from separate tabs were not verified in a production browser. A cart already lost without a remaining snapshot cannot be reconstructed by this fix.

For reference, the current upstream Razorpay [cart source](https://github.com/razorpay/razorpay-woocommerce/blob/master/includes/api/cart.php) and [API initializer](https://github.com/razorpay/razorpay-woocommerce/blob/master/includes/api/api.php) were reviewed to understand cart replacement. This does not establish the installed merchant gateway version.
