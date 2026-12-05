<?php

declare(strict_types=1);

namespace OCA\MkvPlayer\Listener;

use OCA\MkvPlayer\AppInfo\Application;
use OCA\MkvPlayer\Service\ConfigService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Settings\Events\DeclarativeSettingsGetValueEvent;
use OCP\Settings\Events\DeclarativeSettingsSetValueEvent;

/**
 * Reads and writes the values of the app's declarative admin forms. They use external storage, so
 * Nextcloud asks for and hands over each value through these events; ConfigService stores them
 * with their proper type (bool for checkboxes, string for URLs) under the field ids.
 *
 * @template-implements IEventListener<Event>
 */
class DeclarativeSettingsListener implements IEventListener {
	public function __construct(
		private ConfigService $config,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof DeclarativeSettingsGetValueEvent) {
			if ($event->getApp() !== Application::APP_ID) {
				return;
			}
			$value = $this->config->getFormValue($event->getFieldId());
			if ($value !== null) {
				$event->setValue($value);
			}
			return;
		}

		if ($event instanceof DeclarativeSettingsSetValueEvent) {
			if ($event->getApp() !== Application::APP_ID) {
				return;
			}
			$this->config->setFormValue($event->getFieldId(), $event->getValue());
		}
	}
}
