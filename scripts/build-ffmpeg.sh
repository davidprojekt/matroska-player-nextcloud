#!/usr/bin/env bash
# Compile the ffmpeg.wasm core using THIS repo's codec profile (ffmpeg-profiles/), not upstream's.
#
# Why a wrapper rather than editing the profile in node_modules: upstream's build.sh resolves its
# profile from its OWN directory (node_modules/@matroska-js/player/ffmpeg-core/profiles/), and
# anything edited there is silently reverted by the next `npm install`/`npm ci`. That failure mode is
# invisible — you'd get a core that quietly regains the codecs we deliberately dropped. So we keep
# the profile in git and copy it in on every build.
#
# The profile is named distinctly (not `free-audio`) on purpose: setup-ffmpeg-core.mjs resolves
# ffmpeg-core/dist/<profile>, so a stale upstream `free-audio` core left over from an earlier build
# can never be staged into the app by accident. Both scripts read FFMPEG_PROFILE (see package.json).
#
#   npm run build:ffmpeg     # build the profile below (podman/docker buildx; slow on first run)
#
# Output (gitignored, lives under node_modules):
#   node_modules/@matroska-js/player/ffmpeg-core/dist/<profile>/
set -euo pipefail

here="$(cd "$(dirname "$0")/.." && pwd)"
profile="${FFMPEG_PROFILE:-nextcloud-audio}"
src="$here/ffmpeg-profiles/$profile.env"
core="$here/node_modules/@matroska-js/player/ffmpeg-core"

[ -f "$src" ] || { echo "ERROR: no profile at $src"; exit 1; }
[ -d "$core/profiles" ] || { echo "ERROR: @matroska-js/player not installed ($core). Run npm install."; exit 1; }

cp "$src" "$core/profiles/$profile.env"
echo "[build-ffmpeg] using repo profile '$profile' (ffmpeg-profiles/$profile.env)"
FFMPEG_PROFILE="$profile" bash "$core/build.sh"
