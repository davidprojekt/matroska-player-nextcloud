# Changelog

All notable changes to this app are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.1] - 2026-12-11

### Changed

- Supports Nextcloud 35

## [0.1.0] - 2026-12-05

First release.

### Added

- Play Matroska (`.mkv`) videos in the Viewer, in Files and on public share links, without
  conversion on the server
- Audio track menu. Audio the browser can't play (e.g. Vorbis, AC-3, FLAC) is converted in the
  browser with a bundled, audio-only ffmpeg.wasm
- Audio that can't be converted (E-AC-3, DTS, TrueHD) falls back to another audio track, or the
  video plays without sound, with a short notice
- ASS/SSA subtitles with embedded fonts and styling, and PGS subtitles; two tracks at once
- Chapters: menu, markers on the timeline, previous/next buttons
- Admin settings: watermark, audio conversion, your own ffmpeg.wasm build, debug overlay

[0.1.1]: https://github.com/davidprojekt/matroska-player-nextcloud/releases/tag/v0.1.1
[0.1.0]: https://github.com/davidprojekt/matroska-player-nextcloud/releases/tag/v0.1.0
