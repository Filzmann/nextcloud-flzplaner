<?php

declare(strict_types=1);

/**
 * TDD tests for SuiteMenuCapability consumer rule in StandaloneNavigationListener
 * 
 * Contract for flzplaner:
 * Consumer apps show their own navigation entry when:
 * - orgsuite is NOT enabled for user (existing behavior)
 * - orgsuite IS enabled for user AND SuiteMenuCapability returns menu_enabled === false (NEW)
 * 
 * Consumer apps do NOT show their own navigation entry when:
 * - orgsuite IS enabled for user AND SuiteMenuCapability returns menu_enabled === true
 * - orgsuite IS enabled for user AND SuiteMenuCapability is missing/throws (defensive default)
 * 
 * Test cases:
 * - (a) orgsuite disabled -> own entry (covered by StandaloneNavigationListenerTest.php)
 * - (b) orgsuite enabled + menu_enabled true/missing -> no entry
 * - (c) orgsuite enabled + menu_enabled === false -> own entry
 * - (d) capability throws/absent -> no entry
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
}
namespace OCP {
    if (!interface_exists(INavigationManager::class)) {
        interface INavigationManager { public const TYPE_APPS = 'link'; public function add(callable $entry): void; }
    }
}
namespace OCP\App {
    if (!interface_exists(IAppManager::class)) {
        interface IAppManager { public function isEnabledForUser($appId, $user = null); }
    }
}

// Define Server class for mocking BEFORE the listener is loaded
namespace OCP {
    if (!class_exists('OCP\Server')) {
        class Server {
            private static $mockInstance = null;
            private static $shouldThrow = false;
            
            public static function setMock($mock) {
                self::$mockInstance = $mock;
            }
            
            public static function setShouldThrow(bool $throw) {
                self::$shouldThrow = $throw;
            }
            
            public static function reset() {
                self::$mockInstance = null;
                self::$shouldThrow = false;
            }
            
            public static function get(string $className) {
                if (self::$shouldThrow) {
                    throw new RuntimeException('CapabilitiesManager not available');
                }
                if (self::$mockInstance !== null) {
                    return (self::$mockInstance)($className);
                }
                throw new RuntimeException("Cannot instantiate {$className} - no mock set");
            }
        }
    }
}

namespace {
    require_once __DIR__ . '/../bootstrap.php';
    use OCA\FlzPlaner\Listener\StandaloneNavigationListener;
    use OCP\App\IAppManager;
    use OCP\IL10N;
    use OCP\IURLGenerator;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
    use OCP\INavigationManager;
    use OCP\Server;

    /**
     * Mock CapabilitiesManager
     */
    class MockCapabilitiesManager {
        private array $capabilities;
        
        public function __construct(array $capabilities) {
            $this->capabilities = $capabilities;
        }
        
        public function getCapabilities(): array {
            return $this->capabilities;
        }
    }

    // Test (b): orgsuite enabled + menu_enabled true -> no entry (default behavior)
    Server::reset();
    Server::setShouldThrow(false);
    Server::setMock(function(string $className) {
        if ($className === '\OC\CapabilitiesManager') {
            return new MockCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]);
        }
        throw new RuntimeException("Cannot instantiate {$className}");
    });
    
    $l10n = new class implements IL10N { public function t(string $text, array $parameters = []): string { return $text; } };
    $user = new class implements IUser { public function getUID(): string { return 'test-user'; } };
    $session = new class($user) implements IUserSession { 
        private ?IUser $user; 
        public function __construct($user) { $this->user = $user; } 
        public function getUser(): ?IUser { return $this->user; } 
    };
    $apps = new class implements IAppManager { 
        public function isEnabledForUser($appId, $user = null): bool { 
            return $appId === 'orgsuite'; 
        }
    };
    $nav = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $url = new class implements IURLGenerator {
        public function linkToRoute(string $routeName, array $arguments = []): string { return $routeName; }
        public function imagePath(string $appName, string $file): string { return "$appName/$file"; }
    };

    $listener = new StandaloneNavigationListener($session, $apps, $nav, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    
    if (count($nav->entries) !== 0) {
        throw new RuntimeException('Test (b) FAILED: Expected 0 entries when orgsuite enabled and menu_enabled=true, got ' . count($nav->entries));
    }
    echo "Test (b) orgsuite enabled + menu_enabled=true -> no entry: PASS\n";

    // Test (c): orgsuite enabled + menu_enabled === false -> own entry
    Server::reset();
    Server::setShouldThrow(false);
    Server::setMock(function(string $className) {
        if ($className === '\OC\CapabilitiesManager') {
            return new MockCapabilitiesManager(['orgsuite' => ['menu_enabled' => false]]);
        }
        throw new RuntimeException("Cannot instantiate {$className}");
    });
    
    $nav2 = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener2 = new StandaloneNavigationListener($session, $apps, $nav2, $url, $l10n);
    $listener2->handle(new LoadAdditionalEntriesEvent());
    
    if (count($nav2->entries) !== 1) {
        throw new RuntimeException('Test (c) FAILED: Expected 1 entry when orgsuite enabled and menu_enabled=false, got ' . count($nav2->entries));
    }
    $entry = ($nav2->entries[0])();
    if (($entry['id'] ?? '') !== 'flzplaner') {
        throw new RuntimeException('Test (c) FAILED: Expected flzplaner entry, got ' . ($entry['id'] ?? 'none'));
    }
    echo "Test (c) orgsuite enabled + menu_enabled=false -> own entry: PASS\n";

    // Test (d): capability throws/absent -> no entry
    Server::reset();
    Server::setShouldThrow(true);
    
    $nav3 = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener3 = new StandaloneNavigationListener($session, $apps, $nav3, $url, $l10n);
    $listener3->handle(new LoadAdditionalEntriesEvent());
    
    if (count($nav3->entries) !== 0) {
        throw new RuntimeException('Test (d) FAILED: Expected 0 entries when capability throws, got ' . count($nav3->entries));
    }
    echo "Test (d) capability throws -> no entry: PASS\n";

    // Test: menu_enabled missing (not set) -> no entry (default behavior)
    Server::reset();
    Server::setShouldThrow(false);
    Server::setMock(function(string $className) {
        if ($className === '\OC\CapabilitiesManager') {
            return new MockCapabilitiesManager(['orgsuite' => []]); // menu_enabled not present
        }
        throw new RuntimeException("Cannot instantiate {$className}");
    });
    
    $nav4 = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener4 = new StandaloneNavigationListener($session, $apps, $nav4, $url, $l10n);
    $listener4->handle(new LoadAdditionalEntriesEvent());
    
    if (count($nav4->entries) !== 0) {
        throw new RuntimeException('Test (d2) FAILED: Expected 0 entries when menu_enabled is missing, got ' . count($nav4->entries));
    }
    echo "Test (d2) menu_enabled missing -> no entry: PASS\n";

    // Test: orgsuite capability missing entirely -> no entry
    Server::reset();
    Server::setShouldThrow(false);
    Server::setMock(function(string $className) {
        if ($className === '\OC\CapabilitiesManager') {
            return new MockCapabilitiesManager([]); // no orgsuite capability
        }
        throw new RuntimeException("Cannot instantiate {$className}");
    });
    
    $nav5 = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener5 = new StandaloneNavigationListener($session, $apps, $nav5, $url, $l10n);
    $listener5->handle(new LoadAdditionalEntriesEvent());
    
    if (count($nav5->entries) !== 0) {
        throw new RuntimeException('Test (d3) FAILED: Expected 0 entries when orgsuite capability missing, got ' . count($nav5->entries));
    }
    echo "Test (d3) orgsuite capability missing -> no entry: PASS\n";

    echo "\nSuiteMenuCapability consumer rule tests: ALL PASS\n";
    Server::reset();
}
