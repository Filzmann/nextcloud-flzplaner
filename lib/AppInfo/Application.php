<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\AppInfo;

use OCA\FlzPlaner\Listener\SuiteViewProviderListener;
use OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent;

use OCA\FlzPlaner\Listener\DemoContentStateChangedListener;
use OCA\FlzPlaner\Listener\IntegrationCapabilityQueryListener;
use OCA\FlzPlaner\Listener\PlannedLoadQueryListener;
use OCA\FlzPlaner\Listener\PlannedShiftQueryListener;
use OCA\FlzPlaner\Listener\ScheduleConflictQueryListener;
use OCA\FlzPlaner\Listener\StandaloneNavigationListener;
use OCA\FlzPlaner\Privacy\PlanerProcessingMetadataProviderListener;
use OCA\FlzPlaner\Privacy\PlanerPrivacyProviderListener;
use OCA\FlzPlaner\Permission\PlanerPermissionChangeHandlerListener;
use OCA\FlzPlaner\Permission\PlanerPermissionProviderListener;
use OCA\FlzPlaner\Permission\PlanerPermissionSourceInterface;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\Capacity\V1\CapacityQueryClient;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\Dpa\V1\DpaDMarkClient;
use OCA\FlzPlaner\Service\DpaOfferLogger;
use OCA\FlzPlaner\Service\PlanerTemporaryAdminAccessManagerPolicy;
use OCA\FlzPlaner\Permission\NextcloudPlanerPermissionSource;
use OCA\FlzPlaner\PublicApi\V1\PlannedShiftQueryEvent;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\DbTemporaryAdminAccessRepository;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessService;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/** Zweck: Registriert Assistenzplanfähigkeit und Standalone-Navigation im Nextcloud-Bootstrap. */
class Application extends App implements IBootstrap {
    public const APP_ID = 'flzplaner';

    public function __construct(array $urlParams = []) {
        require_once dirname(__DIR__, 2) . '/vendor/flz-shared/php/vendor/autoload.php';
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void
    {
        $context->registerEventListener(RegisterSuiteViewProvidersEvent::class, SuiteViewProviderListener::class);
        $context->registerCapability(\OCA\FlzPlaner\Capability\ProductFamilyCapability::class);
        // Nur Event-Listener registrieren, wenn die Event-Klassen existieren (Provider-Apps verfügbar)
        // App-Praesenz statt class_exists auf die Fremdklasse: ein frueher class_exists-
        // Aufruf (App-Boot-Reihenfolge) wuerde den Autoload-Fehlschlag im Composer-Loader
        // cachen und die Event-Klasse des Providers fuer den ganzen Prozess unladbar machen.
        $appManager = \OC::$server->get(\OCP\App\IAppManager::class);
        if ($appManager->isEnabledForUser('flz_organization')) {
            $context->registerEventListener(
                'OCA\\FlzOrganization\\PublicApi\\V1\\IntegrationCapabilityQueryEvent',
                IntegrationCapabilityQueryListener::class
            );
        }

        if ($appManager->isEnabledForUser('flz_organization')) {
            $context->registerEventListener(
                'OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflictQueryEvent',
                ScheduleConflictQueryListener::class
            );
        }

        if ($appManager->isEnabledForUser('flz_kapazitaet')) {
            $context->registerEventListener(
                'OCA\\\\FlzKapazitaet\\\\PublicApi\\\\V1\\\\PlannedLoadQueryEvent',
                PlannedLoadQueryListener::class
            );
        }

        $context->registerEventListener(PlannedShiftQueryEvent::class, PlannedShiftQueryListener::class);
        $context->registerEventListener(LoadAdditionalEntriesEvent::class, StandaloneNavigationListener::class);
        $context->registerEventListener(RegisterPersonalDataProvidersEvent::class, PlanerPrivacyProviderListener::class);
        $context->registerEventListener(RegisterProcessingMetadataProvidersEvent::class, PlanerProcessingMetadataProviderListener::class);
        $context->registerEventListener(RegisterPermissionProvidersEvent::class, PlanerPermissionProviderListener::class);
        $context->registerEventListener(RegisterPermissionChangeHandlersEvent::class, PlanerPermissionChangeHandlerListener::class);
        // Gemeinsamer Demo-Content-Vertrag V1 (DC-01): zentraler Aktiv-/Deaktivierungs-Status wird app-eigen abgebildet.
        $context->registerEventListener(DemoContentStateChangedEvent::class, DemoContentStateChangedListener::class);
        $context->registerServiceAlias(PlanerPermissionSourceInterface::class, NextcloudPlanerPermissionSource::class);
        // App-lokaler Admin-Vollzugriff (ADR 0004) kommt aus dem Kategorie-A-Bundle;
        // Tabelle und Manager-Gruppe bleiben app-lokal konfiguriert.
        $context->registerService(DbTemporaryAdminAccessRepository::class, static fn($c): DbTemporaryAdminAccessRepository => new DbTemporaryAdminAccessRepository($c->get(IDBConnection::class), 'flz_planer_admin_access', $c->get(ILockingProvider::class)));
        $context->registerServiceAlias(TemporaryAdminAccessRepositoryInterface::class, DbTemporaryAdminAccessRepository::class);
        // App-lokale Fachregel: Datenschutzbeauftragte oder EB mit gültigem ASN-Team.
        $context->registerServiceAlias(TemporaryAdminAccessManagerPolicy::class, PlanerTemporaryAdminAccessManagerPolicy::class);
        $context->registerServiceAlias(TemporaryAdminAccessChecker::class, TemporaryAdminAccessService::class);
        $context->registerServiceAlias(TemporaryAdminAccessManager::class, TemporaryAdminAccessService::class);
        // DPA-Angebots-Logging (Merkmal „D“): fail-closed Consumer des flz_dpa-V1-Vertrags dpa-d-marked.
        $context->registerService(DpaDMarkClient::class, static fn($c): DpaDMarkClient => new DpaDMarkClient($c->get(\OCP\App\IAppManager::class), $c->get(\OCP\IServerContainer::class)));
        $context->registerService(CapacityQueryClient::class, static fn($c): CapacityQueryClient => new CapacityQueryClient($c->get(\OCP\EventDispatcher\IEventDispatcher::class), $c->get(\OCP\IConfig::class)));
        $context->registerService(DpaOfferLogger::class, static fn($c): DpaOfferLogger => new DpaOfferLogger($c->get(DpaDMarkClient::class), $c->get(\OCA\FlzPlaner\Store\ShiftPlanStore::class), $c->get(CapacityQueryClient::class)));
    }

    public function boot(IBootContext $context): void {
    }
}
