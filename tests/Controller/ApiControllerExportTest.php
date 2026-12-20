<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest {}
    }
    if (!interface_exists(IL10N::class)) {
        interface IL10N { public function t(string $text, array $parameters = []): string; }
    }
}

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
    if (!class_exists(Response::class)) {
        class Response {}
    }
    if (!class_exists(DataResponse::class)) {
        class DataResponse extends Response { public function __construct(mixed $data = [], int $status = 200) {} }
    }
    if (!class_exists(JSONResponse::class)) {
        final class JSONResponse {
            public function __construct(private array $data = [], private int $status = 200) {}
            public function getData(): array { return $this->data; }
            public function getStatus(): int { return $this->status; }
        }
    }
    if (!class_exists(DataDownloadResponse::class)) {
        final class DataDownloadResponse {
            public function __construct(private string $content, private string $filename, private string $contentType, private int $status = 200) {}
            public function getContent(): string { return $this->content; }
            public function getFilename(): string { return $this->filename; }
            public function getContentType(): string { return $this->contentType; }
            public function getStatus(): int { return $this->status; }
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
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function error(string|\Stringable $message, array $context = []): void; }
    }
}

namespace OCA\FlzPlaner\AppInfo {
    if (!class_exists(Application::class)) {
        final class Application { public const APP_ID = 'flzplaner'; }
    }
}

namespace OCA\FlzPlaner\Store {
    if (!class_exists(ShiftPlanStore::class)) {
        class ShiftPlanStore {
            /** @var array<string, list<array<string,mixed>>> */
            public array $byAssistant = [];
            public ?string $lastAssistantUid = null;
            public bool $throwOnRead = false;

            /** @return list<array<string,mixed>> */
            public function assignmentsForAssistant(string $assistantUid): array {
                $this->lastAssistantUid = $assistantUid;
                if ($this->throwOnRead) {
                    throw new \RuntimeException('synthetic db failure');
                }
                return $this->byAssistant[$assistantUid] ?? [];
            }
        }
    }
}

namespace OCA\FlzPlaner\Service {
    if (!class_exists(TeamAccessService::class)) {
        class TeamAccessService {
            public ?string $uid = 'alice';
            public function currentUserId(): string {
                if ($this->uid === null) {
                    throw new \RuntimeException('Nicht angemeldet.');
                }
                return $this->uid;
            }
        }
    }
    if (!class_exists(TeamSettingsService::class)) { class TeamSettingsService {} }
    if (!class_exists(ShiftConfigService::class)) { class ShiftConfigService {} }
    if (!class_exists(PlanningHintService::class)) { class PlanningHintService {} }
    if (!class_exists(WorkloadPreferenceService::class)) { class WorkloadPreferenceService {} }
    if (!class_exists(FixedShiftService::class)) { class FixedShiftService {} }
    if (!class_exists(FlzPlanerLogger::class)) {
        class FlzPlanerLogger {
            public array $errors = [];
            public function error(string $message, array $context = []): void {
                $this->errors[] = $message;
            }
        }
    }
}

namespace OCA\FlzPlaner\Vendor\Filzmann\Shared\Controller {
    if (!class_exists(ApiResponder::class)) {
        class ApiResponder {}
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\Controller\ApiController;
    use OCA\FlzPlaner\Service\FixedShiftService;
    use OCA\FlzPlaner\Service\FlzPlanerLogger;
    use OCA\FlzPlaner\Service\PlanningHintService;
    use OCA\FlzPlaner\Service\ScheduleService;
    use OCA\FlzPlaner\Service\ShiftConfigService;
    use OCA\FlzPlaner\Service\TeamAccessService;
    use OCA\FlzPlaner\Service\TeamSettingsService;
    use OCA\FlzPlaner\Service\WorkloadPreferenceService;
    use OCA\FlzPlaner\Store\ShiftPlanStore;
    use OCA\FlzPlaner\Vendor\Filzmann\Shared\Controller\ApiResponder;

    $store = new ShiftPlanStore();
    $store->byAssistant['alice'] = [
        [
            'id' => '11', 'team_code' => 'TEAM-A', 'plan_month' => '2026-12', 'work_date' => '2026-12-08',
            'segment_key' => 'early', 'label' => 'Frühschicht', 'starts_at' => '06:00', 'ends_at' => '14:00',
            'assignment_source' => 'manual', 'preference' => 'favorite', 'candidate_note' => 'Synthetische Notiz',
        ],
        [
            'id' => '12', 'team_code' => 'TEAM-A', 'plan_month' => '2026-12', 'work_date' => '2026-12-09',
            'segment_key' => 'late', 'label' => 'Spätschicht', 'starts_at' => '14:00', 'ends_at' => '22:00',
            'assignment_source' => 'regular', 'preference' => 'neutral', 'candidate_note' => 'Zeile mit "Anführungszeichen", Komma' . "\n" . 'und Umbruch',
        ],
        [
            'id' => '13', 'team_code' => 'TEAM-A', 'plan_month' => '2026-12', 'work_date' => '2026-12-10',
            'segment_key' => 'night', 'label' => 'Nachtschicht', 'starts_at' => '22:00', 'ends_at' => '06:00',
            'assignment_source' => 'manual', 'preference' => 'neutral', 'candidate_note' => '=SUM(A1:A2) Pfad\\Name',
        ],
    ];
    $store->byAssistant['bob'] = [
        [
            'id' => '99', 'team_code' => 'TEAM-B', 'plan_month' => '2026-12', 'work_date' => '2026-12-08',
            'segment_key' => 'early', 'label' => 'Früh', 'starts_at' => '06:00', 'ends_at' => '14:00',
            'assignment_source' => 'manual', 'preference' => 'neutral', 'candidate_note' => 'fremder Eintrag',
        ],
    ];

    $access = new TeamAccessService();
    $logger = new FlzPlanerLogger();
    $service = new ScheduleService($store, new ShiftConfigService(), $access, new PlanningHintService(), new WorkloadPreferenceService(), new FixedShiftService());
    $controller = new ApiController(
        new class implements \OCP\IRequest {},
        $access,
        new TeamSettingsService(),
        $service,
        $logger,
        new ApiResponder(),
        new WorkloadPreferenceService(),
        new FixedShiftService(),
    );

    // 1) Nicht angemeldet: 403, Store wird nicht angefasst.
    $access->uid = null;
    $store->lastAssistantUid = null;
    $response = $controller->export('json');
    if ($response->getStatus() !== 403 || $store->lastAssistantUid !== null) {
        throw new \RuntimeException('Ohne Session darf kein Export laufen (403 erwartet).');
    }
    $access->uid = 'alice';

    // 2) JSON-Export: nur eigene Zuweisungen, korrekte Metadaten und gemappte Zeilen.
    $response = $controller->export('json');
    if (!$response instanceof \OCP\AppFramework\Http\DataDownloadResponse) {
        throw new \RuntimeException('JSON-Export muss ein DataDownloadResponse liefern.');
    }
    if ($store->lastAssistantUid !== 'alice') {
        throw new \RuntimeException('Export muss auf den aufrufenden Assistenten begrenzt sein.');
    }
    $payload = json_decode($response->getContent(), true);
    if (!is_array($payload) || ($payload['app'] ?? '') !== 'flzplaner' || ($payload['assistant_uid'] ?? '') !== 'alice' || ($payload['count'] ?? -1) !== 3) {
        throw new \RuntimeException('JSON-Payload muss app/assistant_uid/count korrekt gesetzt haben.');
    }
    $first = $payload['assignments'][0] ?? [];
    if (($first['slot_id'] ?? null) !== 11 || ($first['team_code'] ?? '') !== 'TEAM-A' || ($first['work_date'] ?? '') !== '2026-12-08') {
        throw new \RuntimeException('JSON-Zeilen müssen die Slot-Daten gemappt enthalten.');
    }
    if (str_contains($response->getContent(), 'fremder Eintrag')) {
        throw new \RuntimeException('Export darf keine Fremddaten enthalten.');
    }
    if (!str_starts_with($response->getFilename(), 'flzplaner-export-alice-') || !str_ends_with($response->getFilename(), '.json')) {
        throw new \RuntimeException('JSON-Dateiname muss flzplaner-export-<uid>-<datum>.json sein.');
    }
    if ($response->getContentType() !== 'application/json; charset=utf-8') {
        throw new \RuntimeException('JSON-Content-Type falsch.');
    }

    // 3) CSV-Export: Header + escaping (Anführungszeichen, Komma, Umbruch).
    $response = $controller->export('csv');
    $lines = explode("\n", $response->getContent());
    if (trim($lines[0]) !== 'slot_id,team_code,plan_month,work_date,segment_key,label,starts_at,ends_at,assignment_source,preference,candidate_note') {
        throw new \RuntimeException('CSV-Header falsch: ' . $lines[0]);
    }
    if (!str_contains($response->getContent(), '"Zeile mit ""Anführungszeichen"", Komma') || !str_contains($response->getContent(), "und Umbruch\"")) {
        throw new \RuntimeException('CSV-Escaping von Anführungszeichen/Komma/Umbruch fehlt.');
    }
    if (!str_contains($response->getContent(), '11,TEAM-A,2026-12,2026-12-08,early,Frühschicht,06:00,14:00,manual,favorite')) {
        throw new \RuntimeException('CSV-Datenzeile fehlt oder ist falsch.');
    }
    if ($response->getContentType() !== 'text/csv; charset=utf-8' || !str_ends_with($response->getFilename(), '.csv')) {
        throw new \RuntimeException('CSV-Content-Type/Dateiname falsch.');
    }
    // Formel-Neutralisierung (SEC-02): führendes =, +, -, @ (auch nach Leerzeichen) erhält ein Apostroph-Präfix.
    if (!str_contains($response->getContent(), "'=SUM(A1:A2) Pfad\\Name")) {
        throw new \RuntimeException('CSV-Formelpräfix muss neutralisiert werden (Apostroph-Präfix).');
    }
    // Backslash-Escape deaktiviert: Backslashes bleiben wörtlich.
    if (!str_contains($response->getContent(), 'Pfad\\Name') || str_contains($response->getContent(), 'Pfad\\"')) {
        throw new \RuntimeException('Backslash muss wörtlich bleiben (leeres Escape-Zeichen).');
    }

    // 3b) PDF-Export: valides PDF mit eigenem Titel, application/pdf.
    $response = $controller->export('pdf');
    if (!$response instanceof \OCP\AppFramework\Http\DataDownloadResponse) {
        throw new \RuntimeException('PDF-Export muss ein DataDownloadResponse liefern.');
    }
    $content = $response->getContent();
    if (!str_starts_with($content, '%PDF-') || !str_ends_with($content, "%%EOF\n") || !str_contains($content, 'xref')) {
        throw new \RuntimeException('PDF muss valides Geruest (Header/xref/%%EOF) liefern.');
    }
    if (str_contains($content, 'fremder Eintrag')) {
        throw new \RuntimeException('PDF-Export darf keine Fremddaten enthalten.');
    }
    if ($response->getContentType() !== 'application/pdf' || !str_ends_with($response->getFilename(), '.pdf') || !str_starts_with($response->getFilename(), 'flzplaner-export-alice-')) {
        throw new \RuntimeException('PDF-Content-Type/Dateiname falsch.');
    }

    // 4) Ungültiges Format: 400, Store wird nicht gelesen.
    $store->lastAssistantUid = null;
    $response = $controller->export('xml');
    if ($response->getStatus() !== 400 || ($response->getData()['error'] ?? '') !== 'Ungültiges Exportformat.' || $store->lastAssistantUid !== null) {
        throw new \RuntimeException('Ungültiges Format muss 400 liefern, ohne den Store zu lesen.');
    }

    // 5) Unerwarteter Fehler: 500 + Logeintrag, kein Download.
    $store->throwOnRead = true;
    $response = $controller->export('json');
    if ($response->getStatus() !== 500 || ($response->getData()['error'] ?? '') !== 'Der Export konnte nicht erstellt werden.' || $logger->errors === []) {
        throw new \RuntimeException('Fehlerpfad muss 500 + Log liefern.');
    }
    $store->throwOnRead = false;

    echo 'FlzPlaner ApiController export tests passed' . PHP_EOL;
}
