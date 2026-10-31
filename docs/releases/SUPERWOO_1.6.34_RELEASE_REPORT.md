# SuperWoo 1.6.34 — Cart, Offer and Price Reconciliation

**Release date:** 2026-10-31  
**Status:** Published to the existing Digtize WordPress update feed. Customer WordPress installations were not remotely updated.

## Release content

- Cart quantity AJAX now applies WooCommerce's quantity validation and cart-wide stock checks, rolls rejected edits back, and returns totals calculated from the final retained cart quantities.
- Cross-sell additions now use WooCommerce's add-to-cart validation contract.
- Offer price recalculation preserves a changed price supplied by another pricing integration and avoids compounding the same offer on repeated totals passes.
- Cart display uses the configured WooCommerce cart tax context; mixed variable-product sale states no longer show false 100% discount badges.
- The unsupported multi-currency UI and conversion display behavior were disabled. Legacy currency settings are ignored and WooCommerce store currency is used consistently.

## Published artifacts

- Update feed: `https://digtize.com/plugins/superwoo/update.json`
- ZIP: `https://digtize.com/plugins/superwoo/SuperWoo-1.6.34.zip`
- ZIP size: **326,329 bytes**; 106 runtime files.
- ZIP SHA-256: `c2daec79c81d3d5f261717db3568d8c417e057d42be963a820d26114dd344ce8`
- Local candidate: `/tmp/superwoo-release-1.6.34/SuperWoo-1.6.34.zip`
- Rollback feed retained on the update server: `update.json.rollback-1.6.33-before-1.6.34`.

The package was uploaded over explicit FTPS with certificate verification, promoted to its immutable versioned filename, then fetched over HTTPS. The public ZIP returned HTTP 200, `application/zip`, without following redirects, and matched the local candidate byte-for-byte, including size and SHA-256. The feed was staged under a temporary name, compared over FTPS, and activated only after the ZIP verified. The active public feed then returned HTTP 200 with `application/json` and exactly matched the local 1.6.34 metadata.

## Verification

- Standalone PHP regression suite: **27 scripts passed**, including cart, coupon, offer, Buy Now, security, updater, and settings checks.
- JavaScript/browser suite: **33 passed, 0 failed, 0 skipped**.
- Disposable WooCommerce pricing/cart/coupon integration harness: **39 checks passed**.
- PHP lint: **101 files passed**; ZIP integrity and `git diff --check` passed.
- The 1.6.34 integration harness covered final cart quantity totals, quantity and cross-sell validation, stock rollback, externally supplied dynamic prices, repeat offer calculations, cart tax display, coupon behavior, free-gift pricing, shipping/fees, variable sale badges, and store-currency fallback.

WP-CLI emitted the pre-existing PHP 8.5 React dependency deprecation during local integration checks; it did not fail the tests. One older optional offer integration suite was unavailable because its disposable database had stopped. Its standalone offer lifecycle checks passed, and the new 39-check WooCommerce harness passed.

## Update channel and rollback

This release continues to use the existing **unsigned legacy `update.json` channel**, as directed. SHA-256 and package size detect artifact mismatch but do not authenticate an attacker-controlled feed/package pair. No signing setup was activated.

If the dashboard offer needs to be withdrawn, restore `update.json.rollback-1.6.33-before-1.6.34` as `update.json` over certificate-verified FTPS. Keep both versioned ZIPs. This removes the future 1.6.34 offer but does not automatically downgrade sites that already installed it.

No customer WordPress installation was updated, and no production order, payment, database or site setting was changed. After refreshing the site's WordPress update check, the administrator can install 1.6.34 from Dashboard → Updates.
