#!/usr/bin/env bash
# Build a SuperWoo release candidate: zip, SHA256SUMS.txt and update.json.
#
#   tools/release/build.sh 1.6.36 "One-line description for the update screen"
#   tools/release/build.sh 1.6.37 "Rollback to 1.6.35 code" --from <git-ref>
#
# Normal build: packages the committed HEAD of main, whose version must
# already equal VERSION. Rollback build (--from REF): packages REF's code but
# stamps it with VERSION, so sites already on a newer version still update.
# Output: release-candidates/VERSION/. Nothing is uploaded.
set -euo pipefail

usage() { echo "Usage: $0 VERSION \"DESCRIPTION\" [--from GIT_REF]" >&2; exit 2; }
[ $# -ge 2 ] || usage
VERSION="$1"; DESCRIPTION="$2"; shift 2
FROM_REF=""
if [ $# -gt 0 ]; then
  [ "$1" = "--from" ] && [ $# -eq 2 ] || usage
  FROM_REF="$2"
fi
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "VERSION must look like 1.6.36" >&2; exit 2; }

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"
PUBLIC_BASE="https://digtize.com/plugins/superwoo"
OUT="release-candidates/$VERSION"
ZIP_NAME="SuperWoo-$VERSION.zip"
INCLUDE=(admin includes public templates readme.txt superwoo.php uninstall.php)

fail() { echo "BUILD FAILED: $*" >&2; exit 1; }

[ -z "$(git status --porcelain --untracked-files=no)" ] || fail "working tree has uncommitted changes"
if [ -z "$FROM_REF" ]; then
  [ "$(git rev-parse --abbrev-ref HEAD)" = "main" ] || fail "normal releases must be built from main"
  SOURCE_REF="HEAD"
else
  git rev-parse --verify --quiet "$FROM_REF^{commit}" >/dev/null || fail "unknown ref $FROM_REF"
  SOURCE_REF="$FROM_REF"
fi
[ ! -e "$OUT/$ZIP_NAME" ] || fail "$OUT/$ZIP_NAME already exists; versions are immutable"

# The version must be strictly newer than what the live feed advertises.
LIVE_VERSION="$(curl -fsS --proto '=https' --max-time 20 "$PUBLIC_BASE/update.json" | jq -r .version)" || fail "could not read live update.json"
php -r 'exit(version_compare($argv[1], $argv[2], ">") ? 0 : 1);' "$VERSION" "$LIVE_VERSION" \
  || fail "$VERSION is not newer than live $LIVE_VERSION (a rollback must use a higher version)"

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/SuperWoo"
git archive "$SOURCE_REF" "${INCLUDE[@]}" | tar -x -C "$WORK/SuperWoo"

PKG="$WORK/SuperWoo"
if [ -n "$FROM_REF" ]; then
  sed -i '' -E "s/^( \* Version: ).*/\1$VERSION/" "$PKG/superwoo.php"
  sed -i '' -E "s/define\('SUPERWOO_VERSION', '[^']*'\)/define('SUPERWOO_VERSION', '$VERSION')/" "$PKG/superwoo.php"
  sed -i '' -E "s/^(Stable tag: ).*/\1$VERSION/" "$PKG/readme.txt"
fi
grep -q "^ \* Version: $VERSION\$" "$PKG/superwoo.php" || fail "superwoo.php header Version is not $VERSION"
grep -q "define('SUPERWOO_VERSION', '$VERSION');" "$PKG/superwoo.php" || fail "SUPERWOO_VERSION is not $VERSION"
grep -q "^Stable tag: $VERSION\$" "$PKG/readme.txt" || fail "readme.txt Stable tag is not $VERSION"

while IFS= read -r -d '' f; do php -l "$f" >/dev/null || fail "PHP syntax error in ${f#$WORK/}"; done \
  < <(find "$PKG" -name '*.php' -print0)

if [ -z "$FROM_REF" ]; then
  for t in tests/*.test.php; do php "$t" >/dev/null 2>&1 || fail "test failed: $t (run: php $t)"; done
fi

mkdir -p "$OUT"
(cd "$WORK" && find SuperWoo -exec touch -h -t 202601010000 {} + && find SuperWoo | LC_ALL=C sort | zip -X -q "$ROOT/$OUT/$ZIP_NAME" -@)

# Package must contain only plugin files under SuperWoo/.
BAD="$(unzip -Z1 "$OUT/$ZIP_NAME" | grep -Ev '^SuperWoo/$|^SuperWoo/(admin|includes|public|templates)/|^SuperWoo/(readme\.txt|superwoo\.php|uninstall\.php)$' || true)"
[ -z "$BAD" ] || { rm -f "$OUT/$ZIP_NAME"; fail "unexpected files in package: $BAD"; }
if unzip -Z1 "$OUT/$ZIP_NAME" | grep -Eiq '\.(md|zip|sql|log|env)$|/tests/|/tools/'; then
  rm -f "$OUT/$ZIP_NAME"; fail "package contains dev-only files"
fi

SHA="$(shasum -a 256 "$OUT/$ZIP_NAME" | awk '{print $1}')"
SIZE="$(stat -f %z "$OUT/$ZIP_NAME")"
REQUIRES="$(grep -m1 -E '^Requires at least:' readme.txt | sed -E 's/.*: *//' || true)"
REQUIRES_PHP="$(grep -m1 -E '^Requires PHP:' readme.txt | sed -E 's/.*: *//' || true)"
echo "$SHA  $ZIP_NAME" > "$OUT/SHA256SUMS.txt"
jq -n --arg v "$VERSION" --arg req "${REQUIRES:-6.2}" --arg php "${REQUIRES_PHP:-7.4}" \
      --arg pkg "$PUBLIC_BASE/$ZIP_NAME" --arg sha "$SHA" --argjson size "$SIZE" \
      --arg home "$PUBLIC_BASE/" --arg desc "$DESCRIPTION" \
  '{name:"SuperWoo", slug:"superwoo", version:$v, requires:$req, requires_php:$php,
    package:$pkg, sha256:$sha, package_size:$size, homepage:$home, description:$desc}' \
  > "$OUT/update.json"
git rev-parse "$SOURCE_REF" > "$OUT/SOURCE_COMMIT.txt"

echo "BUILD OK"
echo "  version:  $VERSION (live: $LIVE_VERSION)"
echo "  source:   $(cat "$OUT/SOURCE_COMMIT.txt")${FROM_REF:+ (rollback build from $FROM_REF)}"
echo "  package:  $OUT/$ZIP_NAME ($SIZE bytes, $(unzip -Z1 "$OUT/$ZIP_NAME" | wc -l | tr -d ' ') files)"
echo "  sha256:   $SHA"
echo "  manifest: $OUT/update.json"
