<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Controller;

use OCA\FlzPlaner\AppInfo\Application;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

class PageController extends Controller {
    public function __construct(IRequest $request, private TemporaryAdminAccessManager $adminAccess) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoCSRFRequired]
    #[NoAdminRequired]
    public function index(): TemplateResponse {
        $canManageAdminAccess = $this->adminAccess->canManageGrants();
        $showMissingAdminGrant = $this->adminAccess->currentAdminNeedsGrant() && $this->isDataProtectionActive();
        return new TemplateResponse(Application::APP_ID, 'index', [
            'canManageAdminAccess' => $canManageAdminAccess,
            'showMissingAdminGrant' => $showMissingAdminGrant,
            'showAdminAccessLink' => $canManageAdminAccess && $showMissingAdminGrant,
        ]);
    }

    /**
     * Das Admin-Warn-Overlay darf nur gerendert werden, wenn die Privacy-App
     * flz_data_protection mit bestätigter Datenschutzrolle aktiv ist.
     * Deny by default: fehlende/werfende Capability bedeutet false.
     */
    private function isDataProtectionActive(): bool {
        try {
            $caps = \OCP\Server::get('\\OC\\CapabilitiesManager')->getCapabilities();
            $dp = $caps['flz_data_protection'] ?? null;
            return is_array($dp) && ($dp['available'] ?? false) === true && ($dp['dpo_configured'] ?? false) === true;
        } catch (\Throwable) {
            return false;
        }
    }
}
