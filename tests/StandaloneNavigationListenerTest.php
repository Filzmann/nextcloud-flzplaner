<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
        interface IEventListener { public function handle(Event $event): void; }
    }
}
namespace OCP\Navigation\Events {
    if (!class_exists(LoadAdditionalEntriesEvent::class)) {
        class LoadAdditionalEntriesEvent extends \OCP\EventDispatcher\Event {}
    }
}
namespace OCP {
    if (!interface_exists(IUser::class)) {
        interface IUser { public function getUID(): string; }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(): ?IUser; }
    }
    if (!interface_exists(IURLGenerator::class)) {
        interface IURLGenerator { public function linkToRoute(string $routeName, array $arguments = []): string; public function imagePath(string $appName, string $file): string; }
    }
    if (!interface_exists(IL10N::class)) {
        interface IL10N { public function t(string $text, array $parameters = []): string; }
    }
    // Korrekte NC-Schnittstelle: OCP\INavigationManager mit TYPE_APPS === 'link'.
    if (!interface_exists(INavigationManager::class)) {
        interface INavigationManager { public const TYPE_APPS = 'link'; public function add(callable $entry): void; }
    }
}
namespace OCP\App {
    if (!interface_exists(IAppManager::class)) {
        interface IAppManager { public function isEnabledForUser($appId, $user = null); }
    }
}
namespace OC {
    if (!class_exists(CapabilitiesManager::class)) {
        class CapabilitiesManager { public function registerCapability(callable $callable): void {} public function getCapabilities(bool $public = false, bool $initialState = false): array { return []; } }
    }
}

namespace {
    require_once __DIR__ . '/bootstrap.php';
    use OCA\FlzPlaner\Listener\StandaloneNavigationListener;
    use OCP\App\IAppManager;
    use OC\CapabilitiesManager;
    use OCP\IL10N;
    use OCP\INavigationManager;
    use OCP\IURLGenerator;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
    use OCP\EventDispatcher\Event;

    // Test fixtures
    $user = new class implements IUser { public function getUID(): string { return 'navigation-user'; } };
    $session = new class($user) implements IUserSession {
        public function __construct(private ?IUser $user) {}
        public function getUser(): ?IUser { return $this->user; }
    };
    $noSession = new class implements IUserSession { public function getUser(): ?IUser { return null; } };
    $url = new class implements IURLGenerator {
        public function linkToRoute(string $routeName, array $arguments = []): string { return $routeName; }
        public function imagePath(string $appName, string $file): string { return "$appName/$file"; }
    };
    $l10n = new class implements IL10N { public function t(string $text, array $parameters = []): string { return $text; } };

    function createAppManager(bool $orgsuiteEnabled): IAppManager {
        return new class($orgsuiteEnabled) implements IAppManager {
            public function __construct(private bool $enabled) {}
            public function isEnabledForUser($appId, $user = null): bool { return $this->enabled && $appId === 'orgsuite'; }
        };
    }

    function createCapabilitiesManager(array $capabilities, bool $throws = false): CapabilitiesManager {
        return new class($capabilities, $throws) extends CapabilitiesManager {
            public function __construct(private array $capabilities, private bool $throws) {}
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array {
                if ($this->throws) { throw new \RuntimeException('capabilities broken'); }
                return $this->capabilities;
            }
        };
    }

    function createNavigationManager(): INavigationManager {
        return new class implements INavigationManager {
            public array $entries = [];
            public function add(callable $entry): void { $this->entries[] = $entry; }
        };
    }

    function assertNavigationCount(INavigationManager $nav, int $expectedCount, string $testName): void {
        if (count($nav->entries) !== $expectedCount) {
            throw new \RuntimeException("$testName: Expected $expectedCount entries, got " . count($nav->entries));
        }
    }

    function assertNavigationEntry(INavigationManager $nav, int $index, array $expected, string $testName): void {
        if (!isset($nav->entries[$index])) {
            throw new \RuntimeException("$testName: Entry at index $index not found");
        }
        $entry = ($nav->entries[$index])();
        foreach ($expected as $key => $value) {
            if (($entry[$key] ?? null) !== $value) {
                throw new \RuntimeException("$testName: Entry[$key] expected " . var_export($value, true) . ", got " . var_export($entry[$key] ?? null, true));
            }
        }
    }

    /** Exakt bisheriger Navigationseintrag der App (byte-identisch zum frueheren app-lokalen Listener). */
    $expectedEntry = [
        'id' => 'flzplaner',
        'type' => 'link',
        'app' => 'flzplaner',
        'href' => 'flzplaner.page.index',
        'icon' => 'flzplaner/app.svg',
        'name' => 'Assistenzplanung',
        'order' => 81,
    ];

    // Fremdes Event wird ignoriert.
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n);
    $listener->handle(new Event());
    assertNavigationCount($nav, 0, 'Test (0) fremdes Event');

    // Kein eingeloggter Nutzer: keine Navigation.
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($noSession, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (0b) ohne Session');

    // Test (a): orgsuite deaktiviert -> eigener Eintrag (bisheriges Verhalten)
    $navA = createNavigationManager();
    $listenerA = new StandaloneNavigationListener($session, createAppManager(false), $navA, createCapabilitiesManager([]), $url, $l10n);
    $listenerA->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navA, 1, 'Test (a)');
    assertNavigationEntry($navA, 0, $expectedEntry, 'Test (a)');

    // Test (b): orgsuite aktiv + menu_enabled=true -> kein eigener Eintrag
    $navB = createNavigationManager();
    $listenerB = new StandaloneNavigationListener($session, createAppManager(true), $navB, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n);
    $listenerB->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navB, 0, 'Test (b)');

    // Test (c): orgsuite aktiv + menu_enabled=false -> eigener Eintrag
    $navC = createNavigationManager();
    $listenerC = new StandaloneNavigationListener($session, createAppManager(true), $navC, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => false]]), $url, $l10n);
    $listenerC->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navC, 1, 'Test (c)');
    assertNavigationEntry($navC, 0, $expectedEntry, 'Test (c)');

    // Test (d): orgsuite aktiv + Capability-Zugriff wirft -> kein eigener Eintrag (defensiver Default)
    $navD = createNavigationManager();
    $listenerD = new StandaloneNavigationListener($session, createAppManager(true), $navD, createCapabilitiesManager([], throws: true), $url, $l10n);
    $listenerD->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navD, 0, 'Test (d)');

    // Test (d2): orgsuite aktiv + Capability fehlt komplett -> kein eigener Eintrag
    $navD2 = createNavigationManager();
    $listenerD2 = new StandaloneNavigationListener($session, createAppManager(true), $navD2, createCapabilitiesManager([]), $url, $l10n);
    $listenerD2->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navD2, 0, 'Test (d2)');

    // Test (e): orgsuite aktiv + menu_enabled=true + menu_apps enthaelt flzplaner -> kein eigener Eintrag
    $navE = createNavigationManager();
    $listenerE = new StandaloneNavigationListener($session, createAppManager(true), $navE, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flzplaner'], 'br' => ['brtop']]]]), $url, $l10n);
    $listenerE->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navE, 0, 'Test (e)');

    // Test (f): orgsuite aktiv + menu_enabled=true + menu_apps ohne flzplaner -> eigener Eintrag (Fallback gegen stilles Verschwinden)
    $navF = createNavigationManager();
    $listenerF = new StandaloneNavigationListener($session, createAppManager(true), $navF, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flzurlaub'], 'br' => ['brtop']]]]), $url, $l10n);
    $listenerF->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navF, 1, 'Test (f)');
    assertNavigationEntry($navF, 0, $expectedEntry, 'Test (f)');

    // Test (g): orgsuite aktiv + menu_enabled=true + menu_apps fehlt (alte OrgSuite) -> kein eigener Eintrag (Abwaertskompatibilitaet)
    $navG = createNavigationManager();
    $listenerG = new StandaloneNavigationListener($session, createAppManager(true), $navG, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n);
    $listenerG->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navG, 0, 'Test (g)');

    // Test (h): menu_enabled ist kein bool -> ungueltige Capability, kein eigener Eintrag
    $navH = createNavigationManager();
    $listenerH = new StandaloneNavigationListener($session, createAppManager(true), $navH, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => 'yes', 'menu_apps' => ['flz' => []]]]), $url, $l10n);
    $listenerH->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navH, 0, 'Test (h)');

    // Test (i): null CapabilitiesManager (Fallback-Reader) + orgsuite deaktiviert -> eigener Eintrag
    $navI = createNavigationManager();
    $listenerI = new StandaloneNavigationListener($session, createAppManager(false), $navI, null, $url, $l10n);
    $listenerI->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navI, 1, 'Test (i)');
    assertNavigationEntry($navI, 0, $expectedEntry, 'Test (i)');

    // Test (j): null CapabilitiesManager (Fallback-Reader) + orgsuite aktiv -> kein eigener Eintrag
    $navJ = createNavigationManager();
    $listenerJ = new StandaloneNavigationListener($session, createAppManager(true), $navJ, null, $url, $l10n);
    $listenerJ->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($navJ, 0, 'Test (j)');

    echo "Filzmann Assistenzplanung standalone navigation test passed (SuiteNavigation aus flz_shared 0.5.0)\n";
}
