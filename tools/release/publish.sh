#!/usr/bin/env bash
# Publish a built SuperWoo release to the update server over FTPS (curl).
#
#   tools/release/publish.sh 1.6.36 --dry-run          # checks only, uploads nothing
#   tools/release/publish.sh 1.6.36 --confirm 1.6.36   # publishes to ALL sites
#
# Publishing changes update.json, which every connected store polls. Only run
# it with --confirm after the owner has approved this exact version.
#
# Connection settings come from .release.env in the repo root (gitignored):
#   RELEASE_FTP_HOST=ftp.example.com
#   RELEASE_FTP_DIR=/   (path as seen by the FTP account; / if the account is scoped to the superwoo folder)
# The login comes from ~/.netrc (chmod 600), which the owner creates:
#   machine ftp.example.com login USER password PASS
# This script never reads, prints or accepts the password itself.
set -euo pipefail

usage() { echo "Usage: $0 VERSION (--dry-run | --confirm VERSION)" >&2; exit 2; }
[ $# -ge 2 ] || usage
VERSION="$1"; shift
MODE=""
case "$1" in
  --dry-run) MODE=dry ;;
  --confirm) [ $# -eq 2 ] && [ "$2" = "$VERSION" ] || { echo "--confirm must repeat the exact version" >&2; exit 2; }; MODE=publish ;;
  *) usage ;;
esac

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"
PUBLIC_BASE="https://digtize.com/plugins/superwoo"
OUT="release-candidates/$VERSION"
ZIP_NAME="SuperWoo-$VERSION.zip"
TS="$(date -u +%Y%m%dT%H%M%SZ)"
LOG="$OUT/PUBLICATION-$TS.txt"

fail() { echo "PUBLISH FAILED: $*" >&2; if [ -d "$OUT" ]; then echo "FAILED: $*" >> "$LOG"; fi; exit 1; }
step() { echo "==> $*"; if [ -d "$OUT" ]; then echo "$*" >> "$LOG"; fi; }
sha() { shasum -a 256 "$1" | awk '{print $1}'; }

[ -f .release.env ] || fail ".release.env missing (see header of this script)"
# shellcheck disable=SC1091
source .release.env
: "${RELEASE_FTP_HOST:?set in .release.env}" "${RELEASE_FTP_DIR:?set in .release.env}"
grep -Eq "^[[:space:]]*machine[[:space:]]+$RELEASE_FTP_HOST([[:space:]]|$)" "$HOME/.netrc" 2>/dev/null \
  || fail "no ~/.netrc entry for $RELEASE_FTP_HOST"
[ "$(stat -f %Lp "$HOME/.netrc")" = "600" ] || fail "~/.netrc must be chmod 600"

for f in "$ZIP_NAME" update.json SHA256SUMS.txt; do [ -f "$OUT/$f" ] || fail "missing $OUT/$f (run tools/release/build.sh first)"; done
[ "$(jq -r .version "$OUT/update.json")" = "$VERSION" ] || fail "manifest version mismatch"
[ "$(jq -r .sha256 "$OUT/update.json")" = "$(sha "$OUT/$ZIP_NAME")" ] || fail "manifest sha256 does not match the zip"
[ "$(jq -r .package_size "$OUT/update.json")" = "$(stat -f %z "$OUT/$ZIP_NAME")" ] || fail "manifest size does not match the zip"
[ "$(jq -r .package "$OUT/update.json")" = "$PUBLIC_BASE/$ZIP_NAME" ] || fail "manifest package URL is wrong"

# curl reads ~/.netrc reliably (lftp ignored it and logged in anonymously).
# Explicit FTPS with certificate verification; passive mode without EPSV.
REMOTE_DIR="/${RELEASE_FTP_DIR#/}"; REMOTE_DIR="${REMOTE_DIR%/}/"; [ "$REMOTE_DIR" = "//" ] && REMOTE_DIR="/"
FTP_URL="ftp://$RELEASE_FTP_HOST$REMOTE_DIR"
FTP_OPTS=(-sS --netrc --ssl-reqd --disable-epsv --connect-timeout 20 --max-time 600 --retry 1)
ftp_list() { curl "${FTP_OPTS[@]}" --list-only "$FTP_URL" | tr -d '\r'; }
ftp_put()  { curl "${FTP_OPTS[@]}" -T "$1" "$FTP_URL$2" -o /dev/null; }
ftp_get()  { curl "${FTP_OPTS[@]}" -o "$2" "$FTP_URL$1"; }
ftp_mv()   { curl "${FTP_OPTS[@]}" -Q "RNFR $REMOTE_DIR$1" -Q "RNTO $REMOTE_DIR$2" --list-only "$FTP_URL" -o /dev/null; }
https_get() { curl -fsS --proto '=https' --max-redirs 0 --max-time 60 -o "$2" "$1"; }

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
echo "SuperWoo $VERSION publication ($MODE) $TS" > "$LOG"

step "1. Read live feed over HTTPS"
https_get "$PUBLIC_BASE/update.json?nocache=$TS" "$WORK/live.json" || fail "cannot read live update.json"
LIVE_VERSION="$(jq -r .version "$WORK/live.json")"
php -r 'exit(version_compare($argv[1], $argv[2], ">") ? 0 : 1);' "$VERSION" "$LIVE_VERSION" \
  || fail "$VERSION is not newer than live $LIVE_VERSION"
cp "$WORK/live.json" "$OUT/update.json.live-before-$TS"
echo "    live version $LIVE_VERSION"

step "2. Connect over FTPS and check the target name is free"
LISTING="$(ftp_list)" || fail "FTPS connection or login failed"
printf '%s\n' "$LISTING" | grep -qx "update.json" || fail "update.json not found in $RELEASE_FTP_DIR (wrong directory?)"
! printf '%s\n' "$LISTING" | grep -qx "$ZIP_NAME" || fail "$ZIP_NAME already exists on the server; versions are immutable"

if [ "$MODE" = dry ]; then
  step "DRY RUN OK: credentials, directory, live feed ($LIVE_VERSION) and package checks pass. Nothing uploaded."
  exit 0
fi

TMP_ZIP="$ZIP_NAME.uploading-$TS"
TMP_JSON="update.json.candidate-$VERSION-$TS"
ROLLBACK_JSON="update.json.rollback-$LIVE_VERSION-before-$VERSION-$TS"

step "3. Upload zip and manifest to temporary names"
ftp_put "$OUT/$ZIP_NAME" "$TMP_ZIP" || fail "zip upload failed"
ftp_put "$OUT/update.json" "$TMP_JSON" || fail "manifest upload failed"

step "4. Verify staged bytes over FTPS and HTTPS"
ftp_get "$TMP_ZIP" "$WORK/ftp.zip" || fail "zip download-back failed"
ftp_get "$TMP_JSON" "$WORK/ftp.json" || fail "manifest download-back failed"
cmp -s "$WORK/ftp.zip" "$OUT/$ZIP_NAME" || fail "staged zip differs over FTPS"
cmp -s "$WORK/ftp.json" "$OUT/update.json" || fail "staged manifest differs over FTPS"
https_get "$PUBLIC_BASE/$TMP_ZIP" "$WORK/https-tmp.zip" || fail "staged zip not reachable over HTTPS"
cmp -s "$WORK/https-tmp.zip" "$OUT/$ZIP_NAME" || fail "staged zip differs over HTTPS"

step "5. Activate the versioned zip and verify it publicly"
ftp_mv "$TMP_ZIP" "$ZIP_NAME" || fail "rename of zip failed"
CODE="$(curl -sS --proto '=https' --max-redirs 0 -o "$WORK/public.zip" -w '%{http_code}' "$PUBLIC_BASE/$ZIP_NAME")"
[ "$CODE" = "200" ] || fail "public zip returned HTTP $CODE"
cmp -s "$WORK/public.zip" "$OUT/$ZIP_NAME" || fail "public zip bytes differ"

step "6. Swap update.json (previous feed kept as $ROLLBACK_JSON)"
ftp_mv update.json "$ROLLBACK_JSON" || fail "could not move the live feed aside; live feed unchanged"
if ! ftp_mv "$TMP_JSON" update.json; then
  ftp_mv "$ROLLBACK_JSON" update.json || true
  fail "could not activate the new feed; previous feed restored"
fi

step "7. Read back the active feed, rollback feed and package over HTTPS"
https_get "$PUBLIC_BASE/update.json?nocache=$TS-after" "$WORK/active.json" || fail "cannot read active feed"
cmp -s "$WORK/active.json" "$OUT/update.json" || fail "active feed differs from the candidate (CDN cache?) - check manually"
https_get "$PUBLIC_BASE/$ROLLBACK_JSON" "$WORK/rollback.json" || fail "rollback feed not readable"
cmp -s "$WORK/rollback.json" "$WORK/live.json" || fail "rollback feed does not match the previous live feed"

step "PUBLISHED: update.json now advertises $VERSION (was $LIVE_VERSION). Sites pick it up on their next update check (up to ~12h)."
echo "    previous feed: $PUBLIC_BASE/$ROLLBACK_JSON"
echo "    record: $LOG"
