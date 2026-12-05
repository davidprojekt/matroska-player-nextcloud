<?php

declare(strict_types=1);

namespace OCA\MkvPlayer\Settings;

use OCA\MkvPlayer\AppInfo\Application;
use OCA\MkvPlayer\Service\ConfigService;
use OCP\IL10N;
use OCP\Settings\DeclarativeSettingsTypes;
use OCP\Settings\IDeclarativeSettingsForm;

/**
 * General player settings, shown above the transcoding form in the app's admin section.
 * Declarative form: Nextcloud renders the UI; DeclarativeSettingsListener reads and stores the
 * values via ConfigService, under the field ids (see ConfigService::KEY_*).
 */
class PlayerAdminSettings implements IDeclarativeSettingsForm {
	public function __construct(
		private IL10N $l,
	) {
	}

	public function getSchema(): array {
		return [
			'id' => 'matroskaplayer_player',
			'priority' => 40,
			'section_type' => DeclarativeSettingsTypes::SECTION_TYPE_ADMIN,
			'section_id' => Application::APP_ID,
			'storage_type' => DeclarativeSettingsTypes::STORAGE_TYPE_EXTERNAL,
			'title' => $this->l->t('Player'),
			'fields' => [
				[
					'id' => ConfigService::KEY_WATERMARK,
					'title' => $this->l->t('Show watermark'),
					'description' => $this->l->t('Shows a small watermark in the bottom-right corner of the video. On by default.'),
					'type' => DeclarativeSettingsTypes::CHECKBOX,
					'default' => ConfigService::DEFAULT_WATERMARK,
				],
			],
		];
	}
}
