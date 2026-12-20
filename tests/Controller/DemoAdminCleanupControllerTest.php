<?php

declare(strict_types=1);

namespace OCP\AppFramework {
    if (!class_exists(Controller::class)) {
        class Controller { public function __construct(string $appName, \OCP\IRequest $request) {} }
    }
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_BAD_REQUEST = 400;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_INTERNAL_SERVER_ERROR = 500;
        }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(JSONResponse::class)) {
        final class JSONResponse {
            public function __construct(public array $data = [], public int $status = 200) {}
            public function getData(): array { return $this->data; }
            public function getStatus(): int { return $this->status; }
        }
    }
}

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest {}
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(); }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isAdmin($uid); }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function error(string|\Stringable $message, array $context = []): void; }
    }
}

namespace OCA\FlzPlaner\AppInfo {
    if (!class_exists(Application::class)) {
        final class Application { public const APP_ID = 'flzplaner'; }
    }
}

namespace OCA\FlzPlaner\Service {
    if (!class_exists(PlanerDemoPackService::class)) {
        class PlanerDemoPackService {
            public int $cleanupCalls = 0;
            public bool $throwOnCleanup = false;
            public function cleanup(): array {
                $this->cleanupCalls++;
                if ($this->throwOnCleanup) {
                    throw new \RuntimeException('SQL password=synthetic-secret');
                }
                return ['deletedUsers' => 9, 'deletedGroups' => 4, 'keptGroups' => [], 'teams' => ['A', 'B', 'C']];
            }
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\Controller\DemoAdminController;
    use OCA\FlzPlaner\Service\PlanerDemoPackService;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUserSession;
    use Psr\Log\LoggerInterface;

    $request = new class implements IRequest {};
    $session = new class implements IUserSession {
        public function getUser(): object {
            return new class {
                public function getUID(): string { return 'admin-test'; }
            };
        }
    };
    $groups = new class implements IGroupManager {
        public bool $admin = true;
        public function isAdmin($uid): bool { return $this->admin && $uid === 'admin-test'; }
    };
    $logger = new class implements LoggerInterface {
        public array $errors = [];
        public function error(string|\Stringable $message, array $context = []): void {
            $this->errors[] = compact('message', 'context');
        }
    };
    $demoPack = new PlanerDemoPackService();
    $controller = new DemoAdminController($request, $session, $groups, $demoPack, $logger);

    $unconfirmed = $controller->cleanup(false);
    if ($unconfirmed->getStatus() !== 400 || $demoPack->cleanupCalls !== 0) {
        throw new RuntimeException('Ein unbestaetigtes Demo-Cleanup muss ohne Mutation mit HTTP 400 abgewiesen werden.');
    }

    $confirmed = $controller->cleanup(true);
    if ($confirmed->getStatus() !== 200 || $demoPack->cleanupCalls !== 1 || ($confirmed->getData()['result']['deletedUsers'] ?? 0) !== 9) {
        throw new RuntimeException('Ein bestaetigtes Admin-Cleanup muss den Demo-Service genau einmal ausfuehren.');
    }

    $controller->cleanup(false);
    if ($demoPack->cleanupCalls !== 1) {
        throw new RuntimeException('Jedes Demo-Cleanup muss erneut ausdruecklich bestaetigt werden.');
    }

    foreach (['true', '1', 1, null] as $manipulatedConfirmation) {
        $manipulated = $controller->cleanup($manipulatedConfirmation);
        if ($manipulated->getStatus() !== 400 || $demoPack->cleanupCalls !== 1) {
            throw new RuntimeException('Nur das JSON-Boolean true darf das Demo-Cleanup bestaetigen.');
        }
    }

    $groups->admin = false;
    $forbidden = $controller->cleanup(true);
    if ($forbidden->getStatus() !== 403 || $demoPack->cleanupCalls !== 1) {
        throw new RuntimeException('Ein bestaetigtes Nicht-Admin-Cleanup muss ohne Mutation mit HTTP 403 abgewiesen werden.');
    }

    $groups->admin = true;
    $demoPack->throwOnCleanup = true;
    $failed = $controller->cleanup(true);
    if ($failed->getStatus() !== 500 || ($failed->getData()['error'] ?? '') !== 'Demo-Daten konnten nicht entfernt werden.') {
        throw new RuntimeException('Interne Demo-Fehler muessen ohne technische Details als generische HTTP-500-Antwort erscheinen.');
    }
    if (str_contains(json_encode($failed->getData()), 'synthetic-secret') || count($logger->errors) !== 1) {
        throw new RuntimeException('Interne Fehlermeldungen duerfen nur im Serverlog und nie in der API-Antwort landen.');
    }

    echo 'FlzPlaner demo admin cleanup controller tests passed' . PHP_EOL;
}
