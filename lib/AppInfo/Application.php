<?php

declare(strict_types=1);

namespace OCA\MkvPlayer\AppInfo;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\Files_Sharing\Event\BeforeTemplateRenderedEvent as ShareBeforeTemplateRenderedEvent;
use OCA\MkvPlayer\Listener\CspListener;
use OCA\MkvPlayer\Listener\DeclarativeSettingsListener;
use OCA\MkvPlayer\Listener\LoadViewerListener;
use OCA\MkvPlayer\Settings\DeclarativeAdminSettings;
use OCA\MkvPlayer\Settings\PlayerAdminSettings;
use OCA\Viewer\Event\LoadViewer;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use OCP\Settings\Events\DeclarativeSettingsGetValueEvent;
use OCP\Settings\Events\DeclarativeSettingsSetValueEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'matroskaplayer';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		// Inject the Viewer handler script wherever the Viewer can be opened:
		//  - LoadViewer: apps that explicitly load the Viewer.
		//  - LoadAdditionalScriptsEvent: the authenticated Files app UI.
		//  - Files_Sharing BeforeTemplateRenderedEvent: public link share pages.
		$context->registerEventListener(LoadViewer::class, LoadViewerListener::class);
		$context->registerEventListener(LoadAdditionalScriptsEvent::class, LoadViewerListener::class);
		$context->registerEventListener(ShareBeforeTemplateRenderedEvent::class, LoadViewerListener::class);

		// Relax the CSP so the player's WASM + module workers (mkv-player, jassub, ffmpeg) run.
		$context->registerEventListener(AddContentSecurityPolicyEvent::class, CspListener::class);

		// Admin settings: general player options (watermark) and the ffmpeg.wasm transcoder. The
		// section is declared in info.xml and Nextcloud renders the forms. Values are read and
		// stored by the app itself (external storage), so each keeps its type: Nextcloud's
		// internal storage saves admin values as strings, and Nextcloud 34 rejects the 0/1 a
		// checkbox sends.
		$context->registerDeclarativeSettings(PlayerAdminSettings::class);
		$context->registerDeclarativeSettings(DeclarativeAdminSettings::class);
		$context->registerEventListener(DeclarativeSettingsGetValueEvent::class, DeclarativeSettingsListener::class);
		$context->registerEventListener(DeclarativeSettingsSetValueEvent::class, DeclarativeSettingsListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
