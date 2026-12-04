<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Listener;

use OCA\FlzPlaner\Vendor\Filzmann\Shared\SuiteNavigation\StandaloneNavigationListener as SuiteStandaloneNavigationListener;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\SuiteNavigation\SuiteMenuReader;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapabilitiesManager;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * Dünne app-spezifische Subklasse des Kategorie-A-Moduls SuiteNavigation aus
 * flz_shared 0.5.0 (orgsuite-SuiteMenuCapability-Consumer-Regel Simon
 * 2026-12-01): Das Vendor-Modul implementiert die Fallback-Logik (eigener
 * Eintrag, wenn orgsuite nicht aktiv ist ODER menu_enabled === false ODER die
 * eigene App-ID in menu_apps der eigenen Suite fehlt); app-lokal bleiben nur
 * App-ID, Suite und der Navigationseintrag. Der öffentliche Capability-Vertrag
 * wird ausschließlich über die öffentliche OCP-Capabilities-API gelesen.
 * Navigation erteilt keine Rechte.
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
final class StandaloneNavigationListener extends SuiteStandaloneNavigationListener {
    public const ORDER = 81;
    private const APP_ID = 'flzplaner';
    private const SUITE = 'flz';

    public function __construct(
        IUserSession $userSession,
        IAppManager $appManager,
        INavigationManager $navigation,
        ?ICapabilitiesManager $capabilities,
        private IURLGenerator $url,
        private IL10N $l10n,
    ) {
        parent::__construct(
            $userSession,
            $appManager,
            $navigation,
            $capabilities !== null
                ? new SuiteMenuReader($capabilities)
                : new SuiteMenuReader(new class implements ICapabilitiesManager {
                    public function registerCapability(callable $callable): void {}
                    public function getCapabilities(): array { return []; }
                }),
            self::APP_ID,
            self::SUITE,
            fn (): array => [
                'id' => self::APP_ID,
                'type' => INavigationManager::TYPE_APPS,
                'app' => self::APP_ID,
                'href' => $this->url->linkToRoute('flzplaner.page.index'),
                'icon' => $this->url->imagePath(self::APP_ID, 'app.svg'),
                'name' => $this->l10n->t('Assistenzplanung'),
                'order' => self::ORDER,
            ],
        );
    }
}
