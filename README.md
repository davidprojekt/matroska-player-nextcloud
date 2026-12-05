# MKV Player for Nextcloud

Plays Matroska (`.mkv`) videos directly in Nextcloud's built-in Viewer. Click a file in Files or on
a public share link and it plays right there: no download first, no conversion on the server. All
the work happens in the viewer's browser; your server only serves the file.

The player itself is the [`@matroska-js/player`](https://www.npmjs.com/package/@matroska-js/player)
library ([matroska.js](https://github.com/davidprojekt/matroska.js)); this app connects it to the
Viewer and adds admin settings.

## Features

- Plays `.mkv` in the Viewer, in Files and on public share links
- Audio track menu, with audio conversion in the browser where needed
- Subtitles: ASS/SSA with embedded fonts and styling, and PGS; two tracks at once
- Chapters: menu, markers on the timeline, previous/next buttons
- Fullscreen and keyboard shortcuts

## Requirements

- Nextcloud 29 to 34 (developed and tested on 34)
- A browser with Media Source Extensions: current Chrome, Edge, Firefox and Safari on desktop.
  Safari on iPhone does not offer them.

## Installation

The app is not in the Nextcloud App Store yet. To try it, build it from source (needs Node.js; the
optional audio converter also needs podman or docker buildx):

```sh
git clone https://github.com/davidprojekt/matroska-player-nextcloud.git
cd matroska-player-nextcloud
npm ci
npm run build:ffmpeg   # optional: the bundled audio converter, slow the first time
npm run deploy
```

Copy `deploy/matroskaplayer/` into your Nextcloud's apps directory (e.g. `custom_apps/`) and enable
it with `occ app:enable matroskaplayer`. More on the build: [DEVELOPMENT.md](DEVELOPMENT.md).

## What plays

**Video** is never converted, so your browser must support the codec. H.264 plays everywhere;
HEVC, VP9 and AV1 play where your browser and device support them.

**Audio** your browser supports plays as it is. Other formats are converted in the browser (see
below): Vorbis, AC-3, FLAC, ALAC, WavPack, TTA and PCM. E-AC-3, DTS and TrueHD are not converted:
unless your browser plays them itself, the player switches to another audio track or plays the
video without sound, shows a short notice, and greys the track out in the audio menu.

**Subtitles:** ASS/SSA and PGS. Text subtitles (SRT, WebVTT) are listed but can't be shown yet.

## Audio conversion is optional

Audio conversion uses [ffmpeg.wasm](https://github.com/ffmpegwasm/ffmpeg.wasm). The app ships an
audio-only build (LGPL) and serves it from your own server, so nothing is loaded from elsewhere. Its
license and source offer are served alongside it (`ffmpeg/LICENSE`, `ffmpeg/SOURCE.md`).

The converter is entirely optional:

- **Turn it off** under *Administration → MKV Player*. ffmpeg.wasm is then never loaded, and only
  audio the browser supports itself has sound.
- **Leave it out of the build** by skipping `npm run build:ffmpeg`. Audio that needs converting then
  has no sound, and the player says so.
- **Replace it with your own build**, for example one with more codecs (see below).

### Using your own ffmpeg.wasm build

Under *Administration → MKV Player*, turn on **Use your own ffmpeg.wasm build** and enter the URLs
of your `ffmpeg-core.js` and `ffmpeg-core.wasm`. The build must be a single-threaded ffmpeg.wasm
core for `@ffmpeg/ffmpeg` 0.12 that can read Matroska and write fragmented MP4 with AAC or Opus.
The easiest way to get one is this repo's build script with a profile of your own; see
[DEVELOPMENT.md](DEVELOPMENT.md#your-own-build).

If the files are on another server, it must allow cross-origin requests (CORS), and each viewer's
browser then contacts that server. The app permits that origin in its Content Security Policy only
while the option is on.

## Settings

*Administration → MKV Player*:

| Setting | Default | Notes |
|---|---|---|
| Show watermark | on | Small mark in the bottom-right corner of the video |
| Convert audio the browser can't play | on | See [Audio conversion](#audio-conversion-is-optional) |
| Show debug status overlay | off | Loading and error messages over the player |
| Use your own ffmpeg.wasm build | off | Plus the two URLs |

## Privacy

Playback and audio conversion run in the viewer's browser. The file is read through the same
authenticated requests the Viewer uses. The app makes no external requests, unless an administrator
loads ffmpeg.wasm from another server.

## `.mka` files

Matroska audio files are not enabled by default, because Nextcloud has no MIME type for `.mka`. To
enable them, map `mka` to `audio/x-matroska` in `config/mimetypemapping.json`:

```json
{ "mka": ["audio/x-matroska"] }
```

then run `occ maintenance:mimetype:update-db`. This is a video player; audio-only playback works as
a side effect.

## Troubleshooting

- **The video stays black or doesn't start:** your browser probably can't decode the video codec
  (often HEVC). Check the file's codecs, e.g. with MediaInfo, and try another browser.
- **No sound, with a notice:** the audio codec isn't converted by the bundled ffmpeg.wasm. Pick
  another audio track, use a browser that plays it, or use your own ffmpeg.wasm build.
- **Anything else:** turn on *Show debug status overlay* and look at the browser console (F12).

## Reporting bugs

Please [open an issue](https://github.com/davidprojekt/matroska-player-nextcloud/issues). If a
specific file plays wrongly (audio, subtitles, seeking), the cause is often in the player library;
those issues can also go to [matroska.js](https://github.com/davidprojekt/matroska.js/issues).

## License

AGPL-3.0-only. For other licensing terms, contact licensing@davidschneider.xyz.

The bundled ffmpeg.wasm is licensed under the LGPL; see `ffmpeg/LICENSE` in the built app.
