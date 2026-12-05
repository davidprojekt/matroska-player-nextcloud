# Development

How the app is built, how the bundled ffmpeg.wasm is made and checked, how to run a local
Nextcloud for testing, and how releases are made. For what the app does and how to use it, see the
[README](README.md).

## How it fits together

The playback engine comes entirely from the
[`@matroska-js/player`](https://www.npmjs.com/package/@matroska-js/player) npm package: WASM
Matroska→fMP4 remuxing, Media Source Extensions playback, the controls, subtitle rendering and the
ffmpeg.wasm audio transcoder. There is no Rust/WASM build in this repo.

Frontend (`src/`):

- `main.js` registers the Viewer handler for `video/x-matroska` and `audio/x-matroska` and installs
  the range-fetch fix before any playback.
- `views/player-view.js` is the Viewer component: a plain Vue options object with a render function
  (not a compiled `.vue` file), so it runs on the Viewer's own Vue runtime. It loads the player
  library lazily on first open and passes it the admin settings.
- `range-fetch-fix.js` works around Nextcloud's `fetch` wrapper, which drops the `Range` header of
  the player's byte-range reads; without it the server answers `200` instead of `206`.

Backend (`lib/`):

- `AppInfo/Application.php` registers everything below.
- `Listener/LoadViewerListener.php` injects the script and the admin settings (initial state)
  wherever the Viewer can open: Files, apps that load the Viewer, public share pages.
- `Listener/CspListener.php` allows WebAssembly, module workers and `blob:` media, plus the origin
  of your own ffmpeg.wasm build while that option is on.
- `Settings/PlayerAdminSettings.php` and `Settings/DeclarativeAdminSettings.php` are the two admin
  forms. They use external storage: `Listener/DeclarativeSettingsListener.php` reads and writes
  their values through `Service/ConfigService.php`, which keeps booleans as booleans.

## Building

```sh
npm ci
npm run build:ffmpeg   # once, and again after updating @matroska-js/player (see below)
npm run deploy
```

| Script | What it does |
|---|---|
| `npm run dev` | Vite build in watch mode (development) |
| `npm run build:app` | Clean, then build into `js/`, `css/`, `dist/` (wasm) and `assets/` (workers) |
| `npm run build:ffmpeg` | Compile the ffmpeg.wasm core from `ffmpeg-profiles/nextcloud-audio.env` |
| `npm run setup:ffmpeg` | Copy the built core into `ffmpeg/` |
| `npm run verify:ffmpeg` | Check the built core (see below) |
| `npm run assemble` | Stage the deployable app in `deploy/matroskaplayer/` (no `node_modules`) |
| `npm run deploy` | `build:app` → `setup:ffmpeg` → `verify:ffmpeg` → `assemble` |
| `npm run release` | Build, sign and pack a release (see [Releasing](#releasing)) |

`vite.config.js` uses `@nextcloud/vite-config` with two overrides the player library needs:
`nodePolyfills: false` (the polyfill plugin breaks the remuxer's wasm glue) and a relative
`renderBuiltUrl` (the default resolves asset URLs through `window.OC`, which doesn't exist inside
the jassub and ffmpeg workers).

## The bundled ffmpeg.wasm

The codec set is defined in this repo, in `ffmpeg-profiles/nextcloud-audio.env`: an LGPL,
audio-only build that decodes Vorbis, Opus, FLAC, ALAC, WavPack, TTA, PCM, AAC and AC-3 and encodes
AAC, Opus and FLAC. `scripts/build-ffmpeg.sh` copies the profile into the build recipe that ships
with `@matroska-js/player` and runs it.

- **Requires** podman or docker buildx. The first build compiles ffmpeg with Emscripten and takes
  tens of minutes; later builds reuse the cached layers.
- **Edit the profile here, never inside `node_modules`:** `npm install` would silently undo the
  change.
- **The built core lives in `node_modules`** (`@matroska-js/player/ffmpeg-core/dist/nextcloud-audio/`),
  so reinstalling or updating `@matroska-js/player` deletes it. Run `npm run build:ffmpeg` again
  afterwards.
- **Without a built core**, `deploy` still works. The app then has no bundled ffmpeg.wasm, and
  audio that needs converting plays without sound (the player shows a notice).

### Checking the core

`npm run verify:ffmpeg` (part of `deploy`) loads the built core in headless Chromium and asks
ffmpeg which codecs it registered. It fails if

1. a non-audio codec is registered,
2. an excluded codec is present (`DENY` in `scripts/verify-core.mjs`: `eac3`, `dca`, `truehd`,
   `mlp`, `libfdk_aac`),
3. the registered codecs differ from the profile, or
4. the core was configured with `--enable-gpl` or `--enable-nonfree`.

It skips with a warning when there is no core or no browser, so it doesn't block everyday work. For
a release, run `VERIFY_CORE=strict npm run deploy` (or set `CI=true`) to turn skips into failures.
Set `CHROME_PATH` if it doesn't find Chromium/Chrome; `VERIFY_CORE_DEBUG=1` prints ffmpeg's raw
output.

Don't check the codec set with `strings` on the wasm: ffmpeg always compiles a table naming every
codec it knows, so the names show up whether a codec is built in or not.

To change the codec set, edit the profile, adjust `DENY` if you add an excluded codec, and rebuild.

### Your own build

To serve a different ffmpeg.wasm through the admin setting *Use your own ffmpeg.wasm build*, add a
profile next to the default one and build it:

```sh
cp ffmpeg-profiles/nextcloud-audio.env ffmpeg-profiles/my-audio.env   # then add decoders (and parsers)
FFMPEG_PROFILE=my-audio npm run build:ffmpeg
```

The result is in `node_modules/@matroska-js/player/ffmpeg-core/dist/my-audio/`. Host its
`ffmpeg-core.js` and `ffmpeg-core.wasm` and enter both URLs in the admin settings. Keep the Matroska
demuxer, the MP4 muxer, the AAC/Opus encoders and the `aresample`/`aformat` filters: the player
needs them for every conversion.

## Local Nextcloud (podman)

```sh
npm run deploy
podman-compose up -d   # Nextcloud 34 with SQLite, installs itself on first start (~30 s)
bash dev/sync.sh       # copy the staged app into the container and enable it
# → http://localhost:8080 (admin / admin)
```

After every change, run `npm run deploy && bash dev/sync.sh` and hard-reload the browser. Two
things that look like "my change didn't apply":

- `dev/sync.sh` copies from `deploy/matroskaplayer/`, which only `assemble` (part of `deploy`)
  refreshes. `build:app` alone doesn't reach the container.
- The app version doesn't change between builds, so Nextcloud's cache-busting parameter stays the
  same and the browser keeps the old JS/CSS. Hard-reload (Ctrl+Shift+R) or disable the cache in
  the developer tools.

The app is copied into the container rather than bind-mounted: with rootless podman, a bind mount
into `custom_apps/` creates that directory owned by root, and Nextcloud's installer then refuses to
run. `dev/php-dev.ini` makes PHP pick up synced code changes immediately.

`dev/viewer-probe.mjs` and `dev/fetch-diag.mjs` are debugging helpers that drive the dev instance
with headless Chromium (`playwright-core`, system `/usr/bin/chromium`).

Stop the instance with `podman-compose down`; add `-v` to delete its data as well.

## Releasing

Releases are signed with the app's certificate from Nextcloud, expected at
`~/.nextcloud/certificates/matroskaplayer.key` and `.crt` (see Nextcloud's
[code signing documentation](https://docs.nextcloud.com/server/latest/developer_manual/app_publishing_maintenance/code_signing.html)).

1. Set the new version in `appinfo/info.xml` and `package.json`, add a section for it to
   `CHANGELOG.md`, and commit.
2. Start the dev container (`podman-compose up -d`) and run:

   ```sh
   npm run release
   ```

   It builds the app with the strict core check (`VERIFY_CORE=strict`), signs the code with the
   container's `occ integrity:sign-app`, packs `release/matroskaplayer-<version>.tar.gz`, signs the
   archive, and checks the packed app with `occ integrity:check-app`. Set `MATROSKAPLAYER_KEY` and
   `MATROSKAPLAYER_CERT` if the key and certificate are somewhere else.
3. Follow the steps it prints: tag and push, create the GitHub release with the tarball attached,
   then add the release on the [App Store](https://apps.nextcloud.com/developer/apps/releases/new)
   with the tarball's download URL and the contents of the `.sig` file.

The App Store takes the release notes from the `CHANGELOG.md` inside the tarball.

Before its first release, the app has to be registered once at
[apps.nextcloud.com/developer/apps/new](https://apps.nextcloud.com/developer/apps/new) with the
certificate and a signature of the app id:

```sh
echo -n "matroskaplayer" | openssl dgst -sha512 -sign ~/.nextcloud/certificates/matroskaplayer.key | openssl base64
```
