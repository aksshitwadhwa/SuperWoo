---
name: superwoo-release
description: Build and publish a SuperWoo plugin release to the digtize.com update server (update.json + zip over FTPS), including rollback releases. Use whenever the user asks to release, publish, ship, push an update, or roll back SuperWoo to their sites.
---

# SuperWoo release flow

Every store running SuperWoo polls `https://digtize.com/plugins/superwoo/update.json`
and installs whatever newer version it advertises (within ~12 hours). Publishing
therefore updates **all connected sites**. Follow these steps in order and never
skip a stop.

## 0. Preconditions (check, don't assume)
- Changes are merged into `main` and pushed; `git status` is clean.
- The owner has said the changes passed staging. If not, stop and ask.
- One-time setup exists (if missing, tell the owner what to create; never ask
  for or type the FTP password yourself):
  - `.release.env` in the repo root (gitignored):
    ```
    RELEASE_FTP_HOST=<ftp host>
    RELEASE_FTP_DIR=<remote dir that serves /plugins/superwoo/>
    ```
  - `~/.netrc` with `machine <ftp host> login <user> password <pass>`, `chmod 600`,
    created by the owner.

## 1. Bump the version (commit on main via PR or as the owner prefers)
Set the same `X.Y.Z` in three places: `superwoo.php` header `Version:`,
`define('SUPERWOO_VERSION', ...)` in `superwoo.php`, and `Stable tag:` in
`readme.txt`. Add a changelog entry in `readme.txt` if one exists for the
previous version. Commit, merge to `main`, pull.

## 2. Build
```bash
tools/release/build.sh X.Y.Z "One-line description shown on the update screen"
```
It refuses to run off `main`, with uncommitted changes, with a version not newer
than the live feed, or if any `tests/*.test.php` fails. It writes
`release-candidates/X.Y.Z/` (zip, `update.json`, `SHA256SUMS.txt`,
`SOURCE_COMMIT.txt`) and checks the zip contains only plugin files under
`SuperWoo/`.

Also build the matching rollback now, so it is ready if needed (code of the
current live version, stamped one version higher):
```bash
tools/release/build.sh X.Y.(Z+1) "Rollback to <live version> code" --from <commit of live version>
```
Do not publish it unless asked. `release-candidates/<live>/SOURCE_COMMIT.txt`
or the previous release record gives the commit.

## 3. Dry run
```bash
tools/release/publish.sh X.Y.Z --dry-run
```
Confirms credentials, remote directory, live feed version and package
integrity. Uploads nothing.

## 4. STOP: get explicit approval
Show the owner: version, live version it replaces, zip size and sha256, the
description, the source commit, and that it goes to all connected sites. Ask
plainly: "Publish SuperWoo X.Y.Z to all sites now?" Proceed only on a clear yes
in chat for this exact version. Approval for an earlier release does not carry
over.

## 5. Publish
```bash
tools/release/publish.sh X.Y.Z --confirm X.Y.Z
```
The script uploads to temporary names, verifies bytes over FTPS and HTTPS,
renames the zip into place, keeps the previous feed as
`update.json.rollback-<old>-before-<new>-<timestamp>`, activates the new
`update.json` and reads everything back over HTTPS. It writes
`release-candidates/X.Y.Z/PUBLICATION-<timestamp>.txt`.

If it fails, report the exact step and message. Do not retry blindly or edit
files on the server by hand; temporary `*.uploading-*` / `*.candidate-*` files
may remain and are harmless.

## 6. After publishing
- Commit `release-candidates/X.Y.Z/` and copy its `update.json` to the repo
  root `update.json`, then commit (PR or as the owner prefers).
- Tag: `git tag vX.Y.Z <source commit> && git push origin vX.Y.Z`.
- Tell the owner: sites update on their next check; for an immediate check,
  WordPress admin -> Dashboard -> Updates -> Check Again on one site, and
  confirm that site shows X.Y.Z working.

### Page caches on updated sites
WP Rocket (and similar optimizers) keep minified copies of SuperWoo's scripts
and can serve the old ones after an update; GGM ran pre-1.6.36 drawer code
until its cache was cleared. From the version that ships
`includes/class-cache-busting.php`, each site clears WP Rocket's minify and
page cache itself on the first request after updating. Still verify on one
updated site: view source and check that `cart-drawer.js` (direct or under
`wp-content/cache/min/`) contains code from this release. If it does not, use
WP Rocket -> Clear and Preload Cache on that site (with the owner's OK).

## Rolling back
Restoring the old `update.json` only stops sites that have not updated yet; it
does not downgrade sites already on the new version. To undo a bad release
everywhere, publish the prepared rollback build (step 2) with steps 3-5 and
the same approval stop.

## Never
- Never type, print or ask for the FTP password; credentials live only in
  `~/.netrc`.
- Never publish without step 4 approval, never reuse a version number, never
  delete files on the server.
- Never sign or publish `update-signed.json`; signing keys stay on the owner's
  offline signing workstation.
