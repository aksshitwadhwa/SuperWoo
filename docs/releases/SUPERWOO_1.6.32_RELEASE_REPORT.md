# SuperWoo 1.6.32 Release Report

**Release date:** 2026-10-31  
**Status:** Published to the Digtize WordPress update feed.

## Release content

Version 1.6.32 improves the contrast of progress-bar labels on the filled and unfilled tracks. It also contains the previously tested cart and updater changes already included in the exact local candidate archive.

## Published artifacts

- Public update feed: `https://digtize.com/plugins/superwoo/update.json`
- Package: `https://digtize.com/plugins/superwoo/SuperWoo-1.6.32.zip`
- Package size: **325,619 bytes**
- Package SHA-256: `1c773a909bd70bb405f245de55a51a63d2ffa563cbcaf6131900a90d2fd21781`
- Retained rollback feed: `https://digtize.com/plugins/superwoo/update.json.phase17-rollback-1.6.31-20261031`
- Previous package `SuperWoo-1.6.31.zip` was retained.

The new ZIP was uploaded under a temporary name over certificate-verified explicit FTPS, renamed to its immutable versioned filename, then downloaded from the public HTTPS URL. Its public response was HTTP 200 with `application/zip`, 325,619 bytes, no redirect, and byte-for-byte equality with the locally tested archive. The new feed was uploaded as a non-active temporary file, retrieved over HTTPS and compared byte-for-byte, then renamed into `update.json` after moving the previous feed to its rollback filename.

The final public feed returned HTTP 200 with `application/json`, no redirect, and the exact 1.6.32 metadata. Its package URL, SHA-256, and size all match the public package bytes. The retained rollback feed was retrieved over HTTPS and matched the original 1.6.31 feed byte-for-byte.

## Update channel and security status

This release uses the existing **unsigned legacy `update.json` channel**, as requested. The signed endpoint and production trust anchors were not activated. The package hash and size detect accidental artifact mismatch, but because the feed is unsigned they do not protect against an attacker who can replace both the feed and package.

No customer WordPress installation was updated by this action. Each site must refresh its own WordPress update transient and install the update from its dashboard. No orders, payment settings, production WordPress settings, or customer databases were changed.

## Verification

- Local exact 1.6.32 ZIP: integrity passed; SHA-256 and size match feed.
- Public ZIP: HTTP 200 over HTTPS, no redirect, matching bytes and hash.
- Public active feed: HTTP 200 over HTTPS, no redirect, exact 1.6.32 JSON.
- Previous live feed backup: exact 1.6.31 JSON retained and verified.
- Updater compatibility tests: 36 legacy assertions passed.
- Signed updater tests: 36 assertions passed; empty-anchor and signed-latch tests passed.
- Signing workflow tests: 9 assertions passed using ephemeral test keys only.
- Local signed endpoint fixture: 13 HTTP assertions passed using an ephemeral test key only.

## Rollback

If the dashboard release must be withdrawn, rename `update.json.phase17-rollback-1.6.31-20261031` back to `update.json` over certificate-verified FTPS. Keep both versioned ZIPs in place. The old feed and package were not deleted. This rollback affects only future update offers; sites that have already installed 1.6.32 are not automatically downgraded.
