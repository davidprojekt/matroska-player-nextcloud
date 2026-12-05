<?php

declare(strict_types=1);

namespace OCA\MkvPlayer\Service;

use OCP\AppFramework\Services\IAppConfig;

/**
 * Reads/writes the app's admin configuration and shapes it for the frontend.
 *
 * The app bundles an LGPL, audio-only ffmpeg.wasm core (built from
 * ffmpeg-profiles/nextcloud-audio.env) and serves it same-origin (offline,
 * no external calls) — that's the default. Transcoding audio the browser can't play natively is on
 * by default and uses that bundled core. An admin can optionally opt in to loading ffmpeg from an
 * external server (e.g. a self-hosted fuller build); only then are the core/wasm URLs used.
 */
class ConfigService {
	public const KEY_TRANSCODE = 'transcode_enabled';
	public const KEY_DEBUG = 'debug';
	public const KEY_EXTERNAL = 'ffmpeg_external';
	public const KEY_CORE_URL = 'ffmpeg_core_url';
	public const KEY_WASM_URL = 'ffmpeg_wasm_url';
	public const KEY_WATERMARK = 'watermark_enabled';

	public const DEFAULT_TRANSCODE = true;
	public const DEFAULT_WATERMARK = true;

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	public function isTranscodeEnabled(): bool {
		return $this->appConfig->getAppValueBool(self::KEY_TRANSCODE, self::DEFAULT_TRANSCODE);
	}

	public function isDebugEnabled(): bool {
		return $this->appConfig->getAppValueBool(self::KEY_DEBUG, false);
	}

	/** Whether the player shows its corner watermark. On by default; an admin can turn it off. */
	public function isWatermarkEnabled(): bool {
		return $this->appConfig->getAppValueBool(self::KEY_WATERMARK, self::DEFAULT_WATERMARK);
	}

	/** Whether to load ffmpeg from an external server instead of the bundled same-origin core. */
	public function isExternal(): bool {
		return $this->appConfig->getAppValueBool(self::KEY_EXTERNAL, false);
	}

	public function getCoreUrl(): string {
		return $this->appConfig->getAppValueString(self::KEY_CORE_URL, '');
	}

	public function getWasmUrl(): string {
		return $this->appConfig->getAppValueString(self::KEY_WASM_URL, '');
	}

	/** External core/wasm URLs, but only when the external opt-in is on and both are set. */
	public function getExternalUrls(): ?array {
		if (!$this->isExternal()) {
			return null;
		}
		$core = trim($this->getCoreUrl());
		$wasm = trim($this->getWasmUrl());
		if ($core === '' || $wasm === '') {
			return null;
		}
		return ['coreURL' => $core, 'wasmURL' => $wasm];
	}

	/**
	 * Current value of an admin-form field (the field id is the config key), typed as the form
	 * expects it: bool for checkboxes, string for URLs. Null for an id this app doesn't own.
	 */
	public function getFormValue(string $key): bool|string|null {
		return match ($key) {
			self::KEY_TRANSCODE => $this->isTranscodeEnabled(),
			self::KEY_DEBUG => $this->isDebugEnabled(),
			self::KEY_EXTERNAL => $this->isExternal(),
			self::KEY_WATERMARK => $this->isWatermarkEnabled(),
			self::KEY_CORE_URL => $this->getCoreUrl(),
			self::KEY_WASM_URL => $this->getWasmUrl(),
			default => null,
		};
	}

	/**
	 * Store a value submitted by an admin form. Checkboxes arrive as 0/1 (or true/false) and are
	 * stored as booleans; URLs are stored as trimmed strings. Unknown ids are ignored.
	 */
	public function setFormValue(string $key, mixed $value): void {
		switch ($key) {
			case self::KEY_TRANSCODE:
			case self::KEY_DEBUG:
			case self::KEY_EXTERNAL:
			case self::KEY_WATERMARK:
				$this->appConfig->setAppValueBool($key, filter_var($value, FILTER_VALIDATE_BOOLEAN));
				break;
			case self::KEY_CORE_URL:
			case self::KEY_WASM_URL:
				$this->appConfig->setAppValueString($key, is_scalar($value) ? trim((string)$value) : '');
				break;
		}
	}

	/**
	 * The shape consumed by the frontend (the Viewer component), via initial state. When `external`
	 * is null the frontend uses the bundled same-origin core (URL built client-side).
	 *
	 * @return array{transcodeEnabled: bool, debug: bool, external: ?array{coreURL: string, wasmURL: string}, watermark: bool}
	 */
	public function getFrontendConfig(): array {
		return [
			'transcodeEnabled' => $this->isTranscodeEnabled(),
			'debug' => $this->isDebugEnabled(),
			'external' => $this->getExternalUrls(),
			'watermark' => $this->isWatermarkEnabled(),
		];
	}
}
