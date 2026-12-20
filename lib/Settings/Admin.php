<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Settings;

use OCA\FlzPlaner\AppInfo\Application;
use OCA\FlzPlaner\Service\PlanerDemoPackService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\ISettings;

/** Zweck: Bindet app-spezifische Assistenzplaner-Administration in den Nextcloud-Adminbereich ein. */
final class Admin implements ISettings {
    public function __construct(private PlanerDemoPackService $demoPack) {
    }

    public function getForm(): TemplateResponse {
        return new TemplateResponse(Application::APP_ID, 'admin', ['demoActive' => $this->demoPack->isActive()]);
    }
    public function getSection(): string { return Application::APP_ID; }
    public function getPriority(): int { return 30; }
}
