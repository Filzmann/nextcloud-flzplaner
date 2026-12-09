<?php

declare(strict_types=1);

/**
 * SuiteMenuCapability-Consumer-Regel (orgsuite-SuiteMenu-Vertrag) gegen das
 * zentrale SuiteNavigation-Modul aus flz_shared 0.5.0:
 *
 * Contract for flzplaner:
 * Consumer apps show their own navigation entry when:
 * - orgsuite is NOT enabled for user (existing behavior)
 * - orgsuite IS enabled for user AND SuiteMenuCapability returns menu_enabled === false
 * - orgsuite IS enabled AND menu_enabled === true AND menu_apps for suite 'flz'
 *   exists but does not contain 'flzplaner' (Fallback gegen stilles Verschwinden,
 *   verbindlicher SuiteMenu-Vertrag 2026-12-01)
 *
 * Consumer apps do NOT show their own navigation entry when:
 * - orgsuite IS enabled for user AND SuiteMenuCapability returns menu_enabled === true
 *   (with or without menu_apps that contains flzplaner)
 * - orgsuite IS enabled for user AND SuiteMenuCapability is missing/invalid/throws
 *   (defensive default)
 *
 * The capability is read exclusively via the DI-registered native
 * OC\CapabilitiesManager (SuiteMenuReader; NC 35 provides no public OCP reader
 * interface), not via OCP\Server.
 */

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
    require_once __DIR__ . '/../bootstrap.php';
    use OCA\FlzPlaner\Listener\StandaloneNavigationListener;
    use OCP\App\IAppManager;
    use OC\CapabilitiesManager;
    use OCP\IL10N;
    use OCP\INavigationManager;
    use OCP\IURLGenerator;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

    $l10n = new class implements IL10N { public function t(string $text, array $parameters = []): string { return $text; } };
    $user = new class implements IUser { public function getUID(): string { return 'test-user'; } };
    $session = new class($user) implements IUserSession {
        public function __construct(private ?IUser $user) {}
        public function getUser(): ?IUser { return $this->user; }
    };
    $apps = new class implements IAppManager {
        public function isEnabledForUser($appId, $user = null): bool { return $appId === 'orgsuite'; }
    };
    $url = new class implements IURLGenerator {
        public function linkToRoute(string $routeName, array $arguments = []): string { return $routeName; }
        public function imagePath(string $appName, string $file): string { return "$appName/$file"; }
    };
    $newNav = static fn(): INavigationManager => new class implements INavigationManager {
        public array $entries = [];
        public function add(callable $entry): void { $this->entries[] = $entry; }
    };
    $caps = static fn(array $capabilities, bool $throws = false): CapabilitiesManager => new class($capabilities, $throws) extends CapabilitiesManager {
        public function __construct(private array $capabilities, private bool $throws) {}
        public function registerCapability(callable $callable): void {}
        public function getCapabilities(bool $public = false, bool $initialState = false): array {
            if ($this->throws) { throw new \RuntimeException('capabilities broken'); }
            return $this->capabilities;
        }
    };
    $run = static function (INavigationManager $nav, CapabilitiesManager $caps) use ($session, $apps, $url, $l10n): void {
        $listener = new StandaloneNavigationListener($session, $apps, $nav, $caps, $url, $l10n);
        $listener->handle(new LoadAdditionalEntriesEvent());
    };

    // Test (b): orgsuite enabled + menu_enabled=true -> no entry (default behavior)
    $nav = $newNav();
    $run($nav, $caps(['orgsuite' => ['menu_enabled' => true]]));
    if (count($nav->entries) !== 0) {
        throw new RuntimeException('Test (b) FAILED: Expected 0 entries when orgsuite enabled and menu_enabled=true, got ' . count($nav->entries));
    }
    echo "Test (b) orgsuite enabled + menu_enabled=true -> no entry: PASS\n";

    // Test (c): orgsuite enabled + menu_enabled === false -> own entry
    $nav = $newNav();
    $run($nav, $caps(['orgsuite' => ['menu_enabled' => false]]));
    if (count($nav->entries) !== 1) {
        throw new RuntimeException('Test (c) FAILED: Expected 1 entry when orgsuite enabled and menu_enabled=false, got ' . count($nav->entries));
    }
    $entry = ($nav->entries[0])();
    if (($entry['id'] ?? '') !== 'flzplaner' || ($entry['order'] ?? null) !== 81 || ($entry['name'] ?? '') !== 'Assistenzplanung') {
        throw new RuntimeException('Test (c) FAILED: unexpected entry ' . json_encode($entry));
    }
    echo "Test (c) orgsuite enabled + menu_enabled=false -> own entry: PASS\n";

    // Test (d): capability access throws -> no entry (defensive default)
    $nav = $newNav();
    $run($nav, $caps([], throws: true));
    if (count($nav->entries) !== 0) {
        throw new RuntimeException('Test (d) FAILED: Expected 0 entries when capability throws, got ' . count($nav->entries));
    }
    echo "Test (d) capability throws -> no entry: PASS\n";

    // Test (d2): menu_enabled missing -> no entry (default behavior)
    $nav = $newNav();
    $run($nav, $caps(['orgsuite' => []]));
    if (count($nav->entries) !== 0) {
        throw new RuntimeException('Test (d2) FAILED: Expected 0 entries when menu_enabled is missing, got ' . count($nav->entries));
    }
    echo "Test (d2) menu_enabled missing -> no entry: PASS\n";

    // Test (d3): orgsuite capability missing entirely -> no entry
    $nav = $newNav();
    $run($nav, $caps([]));
    if (count($nav->entries) !== 0) {
        throw new RuntimeException('Test (d3) FAILED: Expected 0 entries when orgsuite capability missing, got ' . count($nav->entries));
    }
    echo "Test (d3) orgsuite capability missing -> no entry: PASS\n";

    // Test (e): menu_enabled=true + menu_apps contains flzplaner -> no entry
    $nav = $newNav();
    $run($nav, $caps(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flzplaner']]]]));
    if (count($nav->entries) !== 0) {
        throw new RuntimeException('Test (e) FAILED: Expected 0 entries when menu_apps contains flzplaner, got ' . count($nav->entries));
    }
    echo "Test (e) menu_apps contains flzplaner -> no entry: PASS\n";

    // Test (f): menu_enabled=true + menu_apps without flzplaner -> own entry (Fallback)
    $nav = $newNav();
    $run($nav, $caps(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flzurlaub']]]]));
    if (count($nav->entries) !== 1) {
        throw new RuntimeException('Test (f) FAILED: Expected 1 entry when flzplaner missing in menu_apps, got ' . count($nav->entries));
    }
    $entry = ($nav->entries[0])();
    if (($entry['id'] ?? '') !== 'flzplaner' || ($entry['href'] ?? '') !== 'flzplaner.page.index') {
        throw new RuntimeException('Test (f) FAILED: unexpected entry ' . json_encode($entry));
    }
    echo "Test (f) menu_apps without flzplaner -> own entry (fallback): PASS\n";

    echo "\nSuiteMenuCapability consumer rule tests (flz_shared 0.5.0 SuiteNavigation): ALL PASS\n";
}
