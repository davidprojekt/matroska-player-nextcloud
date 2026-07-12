# MKV Player — Nextcloud app

Plays Matroska `.mkv` / `.mka` files directly in Nextcloud's built-in **Viewer** — in-browser,
offline, with no server-side transcoding. The player itself (WASM MKV→fMP4 remux + MSE + video.js
controls, libass/PGS subtitles, optional ffmpeg.wasm audio transcoding, corner watermark) is the
published [`@matroska-js/player`](https://www.npmjs.com/package/@matroska-js/player) library; this
app wraps it in a Viewer handler, serves an audio-only ffmpeg.wasm core from the instance, and adds
admin settings.

## Build

```sh
npm install
npm run deploy      # = build:app (Vite) + setup:ffmpeg (copy the core) + assemble (stage deploy/matroskaplayer)
```

The playback engine (the WASM remuxer and player UI) comes entirely from the `@matroska-js/player`
npm package pulled in by `npm install` — there is no Rust/WASM build in this repo.

The Vite build uses `@nextcloud/vite-config` with two required overrides for this wasm/worker
library (see `vite.config.js`): `nodePolyfills:false` and a relative `renderBuiltUrl` (so the
jassub/ffmpeg workers don't reference `window.OC`, which doesn't exist in a Worker). It emits
one JS entry, `matroskaplayer-main` (the Viewer handler). Output lands in the app root — `js/` (entries), `dist/` (wasm),
`assets/` (workers), `css/`.

## Local dev instance (podman)

```sh
npm run deploy
podman-compose up -d          # Nextcloud 34 + SQLite, auto-installs (~30s)
bash dev/sync.sh              # copy the staged app in + enable it
# → http://localhost:8080   (admin / admin)
```

Re-run `npm run deploy && bash dev/sync.sh` after **any** change, then **hard-reload** the browser.
Two gotchas that look like "my change didn't apply":

- `dev/sync.sh` copies from `deploy/matroskaplayer/`, which only `npm run assemble` (part of `deploy`)
  refreshes. Running `build:app` alone updates the app root but not `deploy/`, so always run the
  full `deploy` before syncing.
- The app version is unchanged between builds, so Nextcloud's asset cache-buster (`?v=…`) stays the
  same and the browser serves cached JS/CSS. Hard-reload (Ctrl+Shift+R), or keep DevTools open with
  “Disable cache”.

The app is **not** bind-mounted: bind-mounting into `/var/www/html/custom_apps/…` makes rootless
podman pre-create that path owned by root, and NC's installer then aborts with "Cannot write into
apps directory" because the writable `custom_apps` path isn't writable by `www-data`. So we install
cleanly first and `podman cp` the app in (`dev/sync.sh`). Only the built assets + PHP are staged
(`scripts/assemble.sh`) — never `node_modules`.

Teardown: `podman-compose down` (add `-v` / `podman volume rm matroskaplayer-nc_nextcloud_html` to
wipe the instance).

## Audio transcoding (offline)

Matroska video always plays via in-browser remuxing. Audio codecs the browser can't decode natively
in the remuxed MP4 (Vorbis, AC-3, E-AC-3, DTS core, …) are transcoded to **AAC-LC** (preferred —
universal, incl. Safari) or **Opus** with ffmpeg.wasm.

The app **serves an audio-only ffmpeg.wasm core from your own server**: no external requests, works
offline. It is **LGPL / AGPL-compatible** (all native/BSD codecs, no x264/x265). It decodes
Vorbis/Opus/FLAC/ALAC/PCM plus AAC-LC, AC-3, E-AC-3 and DTS core, and encodes AAC-LC/Opus. Transcoding
is on by default; the bundled `ffmpeg/LICENSE` and `ffmpeg/SOURCE.md` (the LGPL source offer) are
served alongside the core.

The core is **not committed** — it is compiled from source using the build recipe that ships inside
`@matroska-js/player` (installed under `node_modules/@matroska-js/player/ffmpeg-core/`) and copied
in at deploy time. Build order:

```sh
npm run build:ffmpeg   # compile the core from @matroska-js/player's recipe (podman/Docker; slow once)
npm run deploy         # build:app → setup:ffmpeg (copies the core into ffmpeg/) → assemble
```

If the core hasn't been built, `deploy` still works but transcoding is disabled until it exists.

**TrueHD/MLP, DTS-HD and HE-AAC** are not included. To support
them, build a fuller ffmpeg.wasm yourself (`FFMPEG_PROFILE=full` — see the ffmpeg-core README in
`@matroska-js/player`) and point the app at it:
*Administration → MKV Player → **Advanced: load ffmpeg.wasm from an external server*** + the
core/wasm URLs. ⚠️ That external option makes each viewer's browser contact the third-party host
(privacy: exposes their IP); it's off by default. The app adds the configured origin to the CSP
`connect-src` only when it's enabled.

> **Video is remuxed, not transcoded.** The video track must be one the browser can decode: H.264
> everywhere; HEVC/H.265, VP9, AV1 only where the browser/OS supports them. Unsupported video won't
> play — the app cannot convert it.

## Watermark

The player shows a small watermark in the bottom-right corner of the video. It stays visible but
fades and lifts above the control bar with the player UI (pure CSS off the skin's control-visibility
state; no per-frame JS).

## File types

`.mkv` (`video/x-matroska`) works out of the box. `.mka` (Matroska audio) is **not** enabled yet:
Nextcloud has no default MIME mapping for `.mka` (it detects as `application/octet-stream`) and the
Viewer matches handlers by MIME only, so an admin would need to map `.mka` → `audio/x-matroska`
(custom `config/mimetypemapping.json` + `occ maintenance:mimetype:update-db`). The handler already
registers `audio/x-matroska`, so it will work once that mapping exists — but this is a video player,
so audio-only playback is just a byproduct.

## License

AGPL-3.0-only. © David Schneider.
