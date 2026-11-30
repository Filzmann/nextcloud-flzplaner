<?php

declare(strict_types=1);

/**
 * TDD tests for the overlay-gating rule in PageController::index():
 *
 * The temp-admin warning overlay (showMissingAdminGrant) may only be true when
 * the flz_data_protection privacy app exposes its capability with
 * available=true AND dpo_configured=true. Deny by default: missing capability,
 * available=false, dpo_configured=false or a throwing capability access all
 * suppress the overlay even when the admin grant is missing.
 *
 * showAdminAccessLink stays coupled to canManageAdminAccess && showMissingAdminGrant.
 */

namespace OCP {
    interface IRequest {}
    interface IUser { public function getUID(): string; }
    interface IUserSession { public function getUser(): ?IUser; }
    interface IGroupManager { public function isAdmin(string $uid): bool; public function isInGroup(string $uid, string $gid): bool; public function getUserGroupIds($user): array; }
}

namespace OCP\AppFramework\Utility {
    interface ITimeFactory { public function now(): \DateTimeImmutable; }
}

namespace OCP\Capabilities {
    interface ICapabilitiesManager { public function getCapabilities(): array; }
}

namespace OCP {
    if (!class_exists('OCP\Server')) {
        class Server {
            private static $mockInstance = null;
            private static $shouldThrow = false;

            public static function setMock(?callable $mock): void { self::$mockInstance = $mock; }
            public static function setShouldThrow(bool $throw): void { self::$shouldThrow = $throw; }
            public static function reset(): void { self::$mockInstance = null; self::$shouldThrow = false; }

            public static function get(string $className) {
                if (self::$shouldThrow) {
                    throw new \RuntimeException('CapabilitiesManager not available');
                }
                if (self::$mockInstance !== null) {
                    return (self::$mockInstance)($className);
                }
                throw new \RuntimeException("Cannot instantiate {$className} - no mock set");
            }
        }
    }
}

namespace OCP\AppFramework {
    if (!class_exists(Controller::class)) {
        class Controller { public function __construct(string $appName, \OCP\IRequest $request) {} }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(Response::class)) {
        class Response {}
    }
    if (!class_exists(TemplateResponse::class)) {
        class TemplateResponse extends Response {
            public array $params;
            public function __construct(string $appName, string $templateName, array $params = []) {
                $this->params = $params;
            }
        }
    }
}

namespace OCP\AppFramework\Http\Attribute {
    if (!class_exists(NoAdminRequired::class)) {
        #[\Attribute(\Attribute::TARGET_METHOD)] class NoAdminRequired {}
    }
    if (!class_exists(NoCSRFRequired::class)) {
        #[\Attribute(\Attribute::TARGET_METHOD)] class NoCSRFRequired {}
    }
}

namespace Psr\Log {
    interface LoggerInterface {
        public function info(string|\Stringable $message, array $context = []): void;
        public function error(string|\Stringable $message, array $context = []): void;
    }
}

namespace OCA\FlzPlaner\AppInfo {
    if (!class_exists(Application::class)) {
        final class Application {
            public const APP_ID = 'flzplaner';
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\Controller\PageController;
    use OCA\FlzPlaner\Permission\PlanerPermissionSourceInterface;
    use OCA\FlzPlaner\Repository\TemporaryAdminAccessRepositoryInterface;
    use OCA\FlzPlaner\Service\PlanerPermissionPolicy;
    use OCA\FlzPlaner\Service\TemporaryAdminAccessService;
    use OCP\Capabilities\ICapabilitiesManager;
    use OCP\Server;

    class OverlayGateCapabilitiesManager implements ICapabilitiesManager {
        public function __construct(private array $capabilities) {}
        public function getCapabilities(): array { return $this->capabilities; }
    }

    function buildController(): PageController {
        $request = new class implements \OCP\IRequest {};
        $session = new class implements \OCP\IUserSession {
            public function getUser(): ?\OCP\IUser {
                return new class implements \OCP\IUser { public function getUID(): string { return 'native-admin'; } };
            }
        };
        $groups = new class implements \OCP\IGroupManager {
            public function isAdmin(string $uid): bool { return $uid === 'native-admin'; }
            public function isInGroup(string $uid, string $gid): bool { return false; }
            public function getUserGroupIds($user): array { return []; }
        };
        $repository = new class implements TemporaryAdminAccessRepositoryInterface {
            public function replaceActive(string $targetUid, string $grantedBy, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array {
                return ['id' => 1, 'targetUid' => $targetUid];
            }
            public function revokeActive(string $targetUid, string $revokedBy, DateTimeImmutable $revokedAt): bool { return false; }
            public function activeFor(string $targetUid, DateTimeImmutable $at): ?array { return null; } // Grant fehlt
            public function history(): array { return []; }
            public function historyForUid(string $uid, int $limit): array { return []; }
        };
        $clock = new class implements \OCP\AppFramework\Utility\ITimeFactory {
            public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-09-22T10:00:00Z'); }
        };
        $logger = new class implements \Psr\Log\LoggerInterface {
            public function info(string|\Stringable $message, array $context = []): void {}
            public function error(string|\Stringable $message, array $context = []): void {}
        };
        $permissionSource = new class implements PlanerPermissionSourceInterface {
            public function teamGroupIds(): array { return ['ASN-TeamA']; }
            public function ebGroupId(): string { return 'EB'; }
        };
        // native-admin ohne Freigabe -> currentAdminNeedsGrant() === true
        $service = new TemporaryAdminAccessService($session, $groups, $repository, $clock, $logger, $permissionSource, new PlanerPermissionPolicy());
        return new PageController($request, $service);
    }

    function setCapabilities(?array $capabilities, bool $throw = false): void {
        Server::reset();
        Server::setShouldThrow($throw);
        if ($capabilities !== null) {
            Server::setMock(fn(string $className) => $className === '\\OC\\CapabilitiesManager'
                ? new OverlayGateCapabilitiesManager($capabilities)
                : throw new RuntimeException("Cannot instantiate {$className}"));
        }
    }

    function renderParams(): array {
        return buildController()->index()->params;
    }

    // Positiv: available=true + dpo_configured=true + Grant fehlt -> Overlay sichtbar
    setCapabilities(['flz_data_protection' => ['available' => true, 'dpo_configured' => true]]);
    $params = renderParams();
    if ($params['showMissingAdminGrant'] !== true) {
        throw new RuntimeException('Positiv FAILED: showMissingAdminGrant muss true sein, wenn flz_data_protection available+dpo_configured=true und der Grant fehlt.');
    }
    $expectedLink = ($params['canManageAdminAccess'] ?? false) && true;
    if ($params['showAdminAccessLink'] !== $expectedLink) {
        throw new RuntimeException('Positiv FAILED: showAdminAccessLink muss an canManageAdminAccess && showMissingAdminGrant gekoppelt bleiben.');
    }
    echo "Positiv available=true+dpo_configured=true, Grant fehlt -> showMissingAdminGrant=true: PASS\n";

    // Negativ: Capability fehlt komplett
    setCapabilities([]);
    if (renderParams()['showMissingAdminGrant'] !== false) {
        throw new RuntimeException('Negativ FAILED: fehlende Capability muss showMissingAdminGrant=false erzwingen.');
    }
    echo "Negativ Capability fehlt -> false: PASS\n";

    // Negativ: dpo_configured=false
    setCapabilities(['flz_data_protection' => ['available' => true, 'dpo_configured' => false]]);
    if (renderParams()['showMissingAdminGrant'] !== false) {
        throw new RuntimeException('Negativ FAILED: dpo_configured=false muss showMissingAdminGrant=false erzwingen.');
    }
    echo "Negativ dpo_configured=false -> false: PASS\n";

    // Negativ: available=false
    setCapabilities(['flz_data_protection' => ['available' => false, 'dpo_configured' => true]]);
    if (renderParams()['showMissingAdminGrant'] !== false) {
        throw new RuntimeException('Negativ FAILED: available=false muss showMissingAdminGrant=false erzwingen.');
    }
    echo "Negativ available=false -> false: PASS\n";

    // Negativ: Capability-Zugriff wirft
    setCapabilities(null, true);
    $params = renderParams();
    if ($params['showMissingAdminGrant'] !== false || $params['showAdminAccessLink'] !== false) {
        throw new RuntimeException('Negativ FAILED: werfender Capability-Zugriff muss Overlay und Link unterdruecken.');
    }
    echo "Negativ Capability-Zugriff wirft -> false: PASS\n";

    Server::reset();
    echo "\nPageController overlay-gate tests: ALL PASS\n";
}
