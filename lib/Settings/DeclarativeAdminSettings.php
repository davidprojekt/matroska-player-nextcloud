<?php

declare(strict_types=1);

namespace OCA\MkvPlayer\Settings;

use OCA\MkvPlayer\AppInfo\Application;
use OCA\MkvPlayer\Service\ConfigService;
use OCP\IL10N;
use OCP\Settings\DeclarativeSettingsTypes;
use OCP\Settings\IDeclarativeSettingsForm;

/**
 * Admin settings for the in-browser ffmpeg.wasm audio transcoder. The app bundles an audio-only
 * core and serves it same-origin; an administrator can opt in to an external build instead (ESM
 * single-thread core + wasm URLs).
 * Declarative form: Nextcloud renders the UI; DeclarativeSettingsListener reads and stores the
 * values via ConfigService, under the field ids (see ConfigService::KEY_*).
 */
class DeclarativeAdminSettings implements IDeclarativeSettingsForm {
	public function __construct(
		private IL10N $l,
	) {
	}

	public function getSchema(): array {
		return [
			'id' => 'matroskaplayer_ffmpeg',
			'priority' => 50,
			'section_type' => DeclarativeSettingsTypes::SECTION_TYPE_ADMIN,
			'section_id' => Application::APP_ID,
			'storage_type' => DeclarativeSettingsTypes::STORAGE_TYPE_EXTERNAL,
			'title' => $this->l->t('Audio conversion (ffmpeg.wasm)'),
			'description' => $this->l->t(
				'Audio the browser can\'t play itself (e.g. Vorbis, AC-3, FLAC) is converted to AAC or '
				. 'Opus in the browser with ffmpeg.wasm. The app ships an ffmpeg.wasm without E-AC-3, DTS '
				. 'and TrueHD and serves it from this server. Conversion is optional, and you can use your '
				. 'own ffmpeg.wasm build instead.'
			),
			'fields' => [
				[
					'id' => ConfigService::KEY_TRANSCODE,
					'title' => $this->l->t('Convert audio the browser can\'t play'),
					'description' => $this->l->t('On by default. When off, ffmpeg.wasm is never loaded and only audio the browser supports itself has sound.'),
					'type' => DeclarativeSettingsTypes::CHECKBOX,
					'default' => ConfigService::DEFAULT_TRANSCODE,
				],
				[
					'id' => ConfigService::KEY_DEBUG,
					'title' => $this->l->t('Show debug status overlay'),
					'description' => $this->l->t('Shows loading and error messages over the player, for troubleshooting. Off by default.'),
					'type' => DeclarativeSettingsTypes::CHECKBOX,
					'default' => false,
				],
				[
					'id' => ConfigService::KEY_EXTERNAL,
					'title' => $this->l->t('Use your own ffmpeg.wasm build'),
					'description' => $this->l->t(
						'Loads ffmpeg.wasm from the two URLs below instead of the bundled one, e.g. a build '
						. 'with more codecs (see the app README). If they point to another server, each '
						. 'viewer\'s browser contacts that server, which sees their IP address. Off by default.'
					),
					'type' => DeclarativeSettingsTypes::CHECKBOX,
					'default' => false,
				],
				[
					'id' => ConfigService::KEY_CORE_URL,
					'title' => $this->l->t('ffmpeg core URL (ffmpeg-core.js)'),
					'description' => $this->l->t('Used only when the option above is on.'),
					'type' => DeclarativeSettingsTypes::URL,
					'default' => '',
					'placeholder' => 'https://example.com/ffmpeg/ffmpeg-core.js',
				],
				[
					'id' => ConfigService::KEY_WASM_URL,
					'title' => $this->l->t('ffmpeg wasm URL (ffmpeg-core.wasm)'),
					'type' => DeclarativeSettingsTypes::URL,
					'default' => '',
					'placeholder' => 'https://example.com/ffmpeg/ffmpeg-core.wasm',
				],
			],
		];
	}
}
