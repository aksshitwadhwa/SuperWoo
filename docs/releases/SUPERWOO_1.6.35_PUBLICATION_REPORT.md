# SuperWoo 1.6.35 — Update Feed Publication

**Published:** 2026-10-31 (UTC)  
**Authorization:** Owner's explicit request to make 1.6.35 available as a WordPress update.  
**Scope:** Published the versioned ZIP and update manifest only. No client WordPress installation, plugin setting, production order, gateway configuration, or payment was changed.

## Publication result

- Update feed: [https://digtize.com/plugins/superwoo/update.json](https://digtize.com/plugins/superwoo/update.json)
- Package: [https://digtize.com/plugins/superwoo/SuperWoo-1.6.35.zip](https://digtize.com/plugins/superwoo/SuperWoo-1.6.35.zip)
- Version advertised: `1.6.35`
- Package size: `328858` bytes
- Package SHA-256: `41b3bd70241e285c59cc355eeb52a8668fdb63f91674e4c7523f5e4ddf202adb`
- Previous manifest retained at `/plugins/superwoo/update.json.rollback-1.6.34-before-1.6.35-20261031T161232Z`.
- Previous public 1.6.34 ZIP was downloaded over HTTPS and matched the local rollback archive byte-for-byte: SHA-256 `c2daec79c81d3d5f261717db3568d8c417e057d42be963a820d26114dd344ce8`, 326329 bytes.

## Steps and verification

1. Read the live manifest over certificate-verified HTTPS; it advertised 1.6.34 and matched its recorded package hash and size.
2. Confirmed the target 1.6.35 filename was absent in the update directory.
3. Uploaded the reviewed ZIP and new manifest to temporary names using explicit FTPS with certificate verification enabled.
4. Downloaded both staged files over FTPS and compared byte-for-byte with the local candidates. Then fetched their temporary public HTTPS URLs and confirmed byte-for-byte equality.
5. Renamed the ZIP to the versioned immutable `SuperWoo-1.6.35.zip` filename. The public HTTPS response was HTTP 200, `application/zip`, no redirect, 328858 bytes, and matched the expected SHA-256.
6. Renamed the prior live `update.json` to the rollback filename above, then activated the verified candidate manifest as `update.json`.
7. Read back the active feed, rollback feed, and package over HTTPS. The active manifest advertises version 1.6.35; the package's public bytes match the manifest SHA-256 and size; the rollback manifest exactly matches the previous live 1.6.34 manifest.
8. The active feed responds HTTP 200 with `application/json` and `Cache-Control: max-age=0`.

The local [update.json](../../update.json) now matches the active public manifest. The local release candidate and checksum remain preserved in `release-candidates/1.6.35/`.

## Availability and limits

The update offer is now available through the configured legacy WordPress updater for installations that are below 1.6.35 and using the legacy feed mode. WordPress dashboard visibility was not verified because no authenticated production browser session was connected. WordPress may cache update transients; an administrator can use **Dashboard → Updates → Check Again** and allow the updater's normal refresh interval.

The update channel remains the existing **unsigned flat JSON** protocol. HTTPS, pinned host/path, strict redirects, package size/hash verification, and ZIP validation are used by the local updater. The hash and size are not a cryptographic signature over the feed; compromise of the update host/account could replace both. No production signing key or signed feed was created or deployed.

This publication does not clear the release-installation NO-GO gates from [SUPERWOO_1.6.35_FINAL_ACCEPTANCE.md](SUPERWOO_1.6.35_FINAL_ACCEPTANCE.md): production version/settings parity, exact installed-package rollback rehearsal, and Razorpay Magic Checkout sandbox acceptance remain incomplete. The feed can present the update, but this action did not install it on any customer site.

```text
ZIP_UPLOAD=PASS — explicit FTPS, verified bytes
PUBLIC_ZIP=PASS — HTTP 200, exact size and SHA-256
ACTIVE_FEED=PASS — 1.6.35 advertised and read back over HTTPS
PREVIOUS_FEED_ROLLBACK=PASS — exact previous 1.6.34 manifest retained
WORDPRESS_DASHBOARD_VISIBILITY=NOT VERIFIED — no authenticated production browser session
CLIENT_SITE_INSTALLATION=NO
PRODUCTION_SETTINGS_CHANGED=NO
PAYMENT_OR_ORDER_ACTION=NONE
UPDATE_CHANNEL_SIGNATURE=NOT PRESENT — existing unsigned legacy feed retained
```
