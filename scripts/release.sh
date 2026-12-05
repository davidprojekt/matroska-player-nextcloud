#!/usr/bin/env bash
# Build, sign and package a release for the Nextcloud App Store.
#
#   npm run release
#
# Writes to release/:
#   matroskaplayer-<version>.tar.gz       the app, code-signed (appinfo/signature.json)
#   matroskaplayer-<version>.tar.gz.sig   signature of the archive, for the App Store upload form
#   notes-<version>.md                    this version's CHANGELOG.md section, for the GitHub release
#
# Tagging, pushing and uploading stay manual; the script prints those steps at the end.
#
# Needs:
#   - a clean git tree, the same version in appinfo/info.xml and package.json, and a
#     "## [<version>]" section in CHANGELOG.md
#   - the built ffmpeg.wasm core (npm run build:ffmpeg) and Chromium or Chrome to check it
#   - the app's private key and certificate, by default ~/.nextcloud/certificates/matroskaplayer.key
#     and .crt (or set MATROSKAPLAYER_KEY / MATROSKAPLAYER_CERT)
#   - the dev container running (podman-compose up -d): its occ signs the code and checks the
#     signed tarball. The key is copied into the container only for signing and removed after.
set -euo pipefail

here="$(cd "$(dirname "$0")/.." && pwd)"
cd "$here"

app=matroskaplayer
c=matroskaplayer-nc
key="${MATROSKAPLAYER_KEY:-$HOME/.nextcloud/certificates/$app.key}"
cert="${MATROSKAPLAYER_CERT:-$HOME/.nextcloud/certificates/$app.crt}"

say() { echo "[release] $*"; }
die() { echo "[release] ERROR: $*" >&2; exit 1; }
occ() { podman exec -u www-data "$c" php occ "$@"; }

# --- Checks ------------------------------------------------------------------------------------

version="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml)"
[ -n "$version" ] || die "no <version> in appinfo/info.xml"
pkg_version="$(node -p "require('./package.json').version")"
[ "$version" = "$pkg_version" ] ||
  die "version mismatch: appinfo/info.xml has $version, package.json has $pkg_version"
grep -qF "## [$version]" CHANGELOG.md || die "CHANGELOG.md has no '## [$version]' section"

[ -z "$(git status --porcelain)" ] || die "the git tree has uncommitted changes"
tag="v$version"
if tagged="$(git rev-parse -q --verify "refs/tags/$tag^{commit}")"; then
  [ "$tagged" = "$(git rev-parse HEAD)" ] || die "tag $tag exists but doesn't point at HEAD"
fi

[ -f "$key" ] || die "private key not found: $key"
[ -f "$cert" ] || die "certificate not found: $cert"
[ "$(podman container inspect -f '{{.State.Running}}' "$c" 2>/dev/null)" = "true" ] ||
  die "dev container $c is not running (podman-compose up -d)"

# --- Build -------------------------------------------------------------------------------------

say "building $app $version"
# strict: a missing core or a missing browser fails the check instead of skipping it.
VERIFY_CORE=strict npm run deploy
[ -f "deploy/$app/ffmpeg/ffmpeg-core.wasm" ] || die "the staged app has no ffmpeg.wasm core"

work="$(mktemp -d)"
ctmp="/tmp/$app-release-$$"
cleanup() {
  rm -rf "$work"
  podman exec "$c" rm -rf "$ctmp" >/dev/null 2>&1 || true
}
trap cleanup EXIT
cp -a "deploy/$app" "$work/$app"

# --- Code signing (appinfo/signature.json) ------------------------------------------------------

say "signing the code with occ integrity:sign-app"
podman exec "$c" mkdir -p "$ctmp"
podman cp "$work/$app" "$c:$ctmp/$app"
podman cp "$key" "$c:$ctmp/signing.key"
podman cp "$cert" "$c:$ctmp/signing.crt"
podman exec "$c" chown -R www-data:www-data "$ctmp"
occ integrity:sign-app --privateKey="$ctmp/signing.key" --certificate="$ctmp/signing.crt" \
  --path="$ctmp/$app"
podman exec "$c" rm -f "$ctmp/signing.key"
podman cp "$c:$ctmp/$app/appinfo/signature.json" "$work/$app/appinfo/signature.json"

# --- Tarball and archive signature -------------------------------------------------------------

mkdir -p release
tarball="release/$app-$version.tar.gz"
tar --sort=name --owner=0 --group=0 --numeric-owner -czf "$tarball" -C "$work" "$app"

say "signing the archive"
openssl dgst -sha512 -sign "$key" "$tarball" | openssl base64 -A > "$tarball.sig"
openssl x509 -in "$cert" -pubkey -noout > "$work/pubkey.pem"
openssl base64 -d -A -in "$tarball.sig" > "$work/sig.bin"
openssl dgst -sha512 -verify "$work/pubkey.pem" -signature "$work/sig.bin" "$tarball" >/dev/null ||
  die "the archive signature doesn't verify against $cert"

# --- Check the tarball as Nextcloud will see it ------------------------------------------------

say "checking the code signature of the packed app"
mkdir "$work/check"
tar -xzf "$tarball" -C "$work/check"
[ -f "$work/check/$app/appinfo/info.xml" ] || die "the tarball has no $app/appinfo/info.xml"
podman cp "$work/check" "$c:$ctmp/check"
podman exec "$c" chown -R www-data:www-data "$ctmp/check"
occ integrity:check-app "$app" --path="$ctmp/check/$app" ||
  die "occ integrity:check-app reported errors"

# --- Release notes -----------------------------------------------------------------------------

notes="release/notes-$version.md"
awk -v head="## [$version]" '
  index($0, head) == 1 { f = 1; next }
  f && (/^## \[/ || /^\[[^]]+\]: /) { exit }
  f { print }
' CHANGELOG.md | sed -e '/./,$!d' > "$notes"

# --- Next steps --------------------------------------------------------------------------------

repo="$(sed -n 's:.*<website>\(.*\)</website>.*:\1:p' appinfo/info.xml)"
asset="$app-$version.tar.gz"
step_tag="git tag $tag && git push origin main $tag"
[ -n "${tagged:-}" ] && step_tag="git push origin main $tag"

cat <<EOF

[release] done: $tarball ($(du -h "$tarball" | cut -f1))

Next steps:
  1. Tag and push:
       $step_tag
  2. Create the GitHub release $tag and attach the tarball, e.g.:
       gh release create $tag $tarball --title "$tag" --notes-file $notes
  3. Upload it to the App Store: https://apps.nextcloud.com/developer/apps/releases/new
       Download:  $repo/releases/download/$tag/$asset
       Signature: the contents of $tarball.sig
EOF
