<?php

declare(strict_types=1);

namespace OCP\App {
    if (!interface_exists(IAppManager::class)) { interface IAppManager { public function isEnabledForUser($appId, $user = null); } }
}

namespace OCP {
    if (!interface_exists(IServerContainer::class)) { interface IServerContainer { public function get(string $class); } }
    if (!interface_exists(IConfig::class)) { interface IConfig { public function getSystemValueString(string $key, string $default = ''); } }
}

namespace OCP\EventDispatcher {
    if (!interface_exists(IEventDispatcher::class)) { interface IEventDispatcher { public function dispatchTyped(object $event): void; } }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\Model\ShiftCandidate;
    use OCA\FlzPlaner\Model\ShiftSlot;
    use OCA\FlzPlaner\Model\Team;
    use OCA\FlzPlaner\Vendor\Filzmann\Shared\Capacity\V1\CapacityQueryClient;
    use OCA\FlzPlaner\Vendor\Filzmann\Shared\Dpa\V1\DpaDMarkClient;
    use OCA\FlzPlaner\Service\DpaOfferLogger;
    use OCA\FlzKapazitaet\PublicApi\V1\CapacityInterval;
    use OCA\FlzKapazitaet\PublicApi\V1\CapacityQueryEvent;
    use OCA\FlzPlaner\Service\FixedShiftService;
    use OCA\FlzPlaner\Service\PlanerPermissionPolicy;
    use OCA\FlzPlaner\Service\PlanningHintService;
    use OCA\FlzPlaner\Service\ScheduleService;
    use OCA\FlzPlaner\Service\ShiftConfigService;
    use OCA\FlzPlaner\Service\TeamAccessService;
    use OCA\FlzPlaner\Service\WorkloadPreferenceService;
    use OCA\FlzPlaner\Store\ShiftPlanStore;
    use OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider;
    use OCP\App\IAppManager;
    use OCP\IServerContainer;

    /*
     * Invariante: Fremde EB-Zuweisungen (addCandidate mit targetUid != currentUid)
     * und Absagen (removeCandidate) an D-markierte DPA-AS werden in
     * flz_planer_dpa_log mitgeloggt; eigene Zuweisungen, nicht markierte AS und
     * deaktiviertes flz_dpa erzeugen keine Einträge.
     */
    $fail = static function (string $message): void { throw new RuntimeException($message); };
    $assertSame = static function (mixed $expected, mixed $actual, string $message) use ($fail): void {
        if ($expected !== $actual) $fail($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    };

    class DpaFakeStore extends ShiftPlanStore {
        public array $added = [];
        public array $removed = [];
        public array $dpaLog = [];
        public function __construct() {}
        public function transactional(callable $operation): mixed { return $operation(); }
        public function monthStatus(string $teamCode, string $month): string { return 'draft'; }
        public function ensureMonthStatus(string $teamCode, string $month, string $updatedByUid): void {}
        public function lockMonthStatus(string $teamCode, string $month, array $expectedStatuses): ?string {
            return in_array('draft', $expectedStatuses, true) ? 'draft' : null;
        }
        public function slotForMonth(int $slotId, string $teamCode, string $month): ?ShiftSlot {
            return new ShiftSlot($slotId, $teamCode, $month, $month . '-01', 'early', 'Früh', '08:00', '14:00', true);
        }
        public function addCandidate(int $slotId, string $assistantUid, string $createdByUid): void {
            $this->added[] = compact('slotId', 'assistantUid', 'createdByUid');
        }
        public function removeCandidate(int $slotId, string $assistantUid): void {
            $this->removed[] = compact('slotId', 'assistantUid');
        }
        public function candidateForSlot(int $slotId, string $assistantUid): ?ShiftCandidate {
            return new ShiftCandidate(1, $slotId, $assistantUid, $assistantUid);
        }
        public function addDpaLog(array $row): void { $this->dpaLog[] = $row; }
        public function listDpaLogForSlot(int $slotId): array {
            return array_values(array_filter($this->dpaLog, static fn($r) => (int)$r['slot_id'] === $slotId));
        }
        public function listDpaLogForAssistant(string $assistantUid): array {
            return array_values(array_filter($this->dpaLog, static fn($r) => $r['assistant_uid'] === $assistantUid));
        }
    }

    class DpaFakeTeamAccess extends TeamAccessService {
        public function __construct() {}
    }

    class DpaFakeHints extends PlanningHintService {
        public function __construct() {}
        public function contextForMonth(string $month, array $employeeUids, array $segments): array {
            return ['hints' => [], 'unavailable' => []];
        }
        public function assertAvailableForSlot(ShiftSlot $slot, string $employeeUid): void {}
    }

    $appManager = static function (bool $enabled): IAppManager {
        return new class($enabled) implements IAppManager {
            public function __construct(private bool $enabled) {}
            public function isEnabledForUser($appId, $user = null) { return $this->enabled && $appId === 'flz_dpa'; }
        };
    };
    $container = static function (array $uids, array $capacities = []): IServerContainer {
        return new class($uids, $capacities) implements IServerContainer {
            public function __construct(private array $uids, private array $capacities) {}
            public function get(string $class) {
                if ($class !== DpaDMarkProvider::class) throw new RuntimeException('Unbekannte Klasse: ' . $class);
                return new DpaDMarkProvider(['contract' => 'dpa-d-marked', 'version' => '1.0', 'uids' => $this->uids, 'capacities' => $this->capacities]);
            }
        };
    };
    $config = new class implements \OCP\IConfig {
        public function getSystemValueString(string $key, string $default = ''): string { return $key === 'timezone' ? 'UTC' : $default; }
    };
    $dispatcher = static function (array $intervals): \OCP\EventDispatcher\IEventDispatcher {
        return new class($intervals) implements \OCP\EventDispatcher\IEventDispatcher {
            public function __construct(private array $intervals) {}
            public function dispatchTyped(object $event): void {
                if ($event instanceof CapacityQueryEvent) {
                    foreach ($this->intervals as $interval) $event->add($interval);
                }
            }
        };
    };
    $logger = static fn (bool $enabled, array $uids, ShiftPlanStore $store, array $intervals = [], array $capacities = []): DpaOfferLogger =>
        new DpaOfferLogger(new DpaDMarkClient($appManager($enabled), $container($uids, $capacities)), $store, new CapacityQueryClient($dispatcher($intervals), $config));

    $assistants = [
        ['uid' => 'as-d', 'displayName' => 'D Assistenz', 'isEb' => false, 'canReceiveShifts' => true],
        ['uid' => 'as-other', 'displayName' => 'Andere', 'isEb' => false, 'canReceiveShifts' => true],
        ['uid' => 'test-eb', 'displayName' => 'Test EB', 'isEb' => true, 'canReceiveShifts' => false],
    ];
    $settings = ['shifts' => [['key' => 'early', 'label' => 'Früh', 'startsAt' => '08:00', 'endsAt' => '14:00', 'enabled' => true]]];
    $ebTeam = new Team('A1', 'ASN-A1', 'Team A1', $assistants, true, $settings, [...PlanerPermissionPolicy::TEAM_MEMBER_PERMISSIONS, ...PlanerPermissionPolicy::TEAM_EB_PERMISSIONS]);

    $build = static function (ShiftPlanStore $store, ?DpaOfferLogger $logger): ScheduleService {
        return new ScheduleService($store, new ShiftConfigService(), new DpaFakeTeamAccess(), new DpaFakeHints(), new WorkloadPreferenceService($store), new FixedShiftService($store, new ShiftConfigService()), null, $logger);
    };

    // Allow: fremde EB-Zuweisung und Absage an D-markierte AS werden geloggt.
    $store = new DpaFakeStore();
    $service = $build($store, $logger(true, ['as-d'], $store, [new CapacityInterval('as-d', '2026-07-01')], ['as-d' => 4000]));
    $service->addCandidate($ebTeam, '2026-07', 9, 'as-d', 'test-eb');
    $service->addCandidate($ebTeam, '2026-07', 9, 'as-other', 'test-eb');
    $service->addCandidate($ebTeam, '2026-07', 9, 'as-d', 'as-d'); // eigene Zuweisung: kein Log
    $service->removeCandidate($ebTeam, '2026-07', 9, 'as-d', 'test-eb');
    $log = $store->listDpaLogForSlot(9);
    $assertSame(2, count($log), 'Nur fremde Zuweisung und Absage an die D-markierte AS dürfen geloggt werden.');
    $assertSame('offer', $log[0]['kind'], 'Zuweisung muss als offer geloggt werden.');
    $assertSame('planer', $log[0]['channel'], 'Der Kanal planer muss im Log stehen.');
    $assertSame(null, $log[0]['outcome'], 'Eine Zuweisung hat kein Absage-Ergebnis.');
    $assertSame('as-d', $log[0]['assistant_uid'], 'Die AS muss im Log stehen.');
    $assertSame('test-eb', $log[0]['actor_uid'], 'Die EB muss als Bearbeiter im Log stehen.');
    $assertSame('declined', $log[1]['outcome'], 'Absage muss als declined mitgeloggt werden.');
    $assertSame('within', $log[0]['capacity_check'], 'Zuweisung innerhalb der deklarierten Arbeitskapazität muss als within geloggt werden.');
    $assertSame(4000, $log[0]['capacity_hundredths'], 'Die deklarierte Absicherung muss im Log stehen.');
    $assertSame('within', $log[1]['capacity_check'], 'Auch die Absage muss den Kapazitäts-Check führen.');
    $assertSame(2, count($store->listDpaLogForAssistant('as-d')), 'Pro-AS-Abfrage muss beide Einträge liefern.');
    $assertSame([], $store->listDpaLogForAssistant('as-other'), 'Nicht markierte AS darf keine Einträge haben.');

    // Fail-closed: flz_dpa deaktiviert => kein Logging, Planung funktioniert normal.
    $storeOff = new DpaFakeStore();
    $serviceOff = $build($storeOff, $logger(false, ['as-d'], $storeOff));
    $serviceOff->addCandidate($ebTeam, '2026-07', 9, 'as-d', 'test-eb');
    $serviceOff->removeCandidate($ebTeam, '2026-07', 9, 'as-d', 'test-eb');
    $assertSame([], $storeOff->dpaLog, 'Ohne flz_dpa darf nichts geloggt werden.');
    $assertSame(1, count($storeOff->added), 'Die Planung muss ohne flz_dpa normal funktionieren.');
    $assertSame(1, count($storeOff->removed), 'Die Absage muss ohne flz_dpa normal funktionieren.');

    // Kapazitäts-Korrelation: keine Kapazitätsmeldung überlappt => outside.
    $storeOut = new DpaFakeStore();
    $serviceOut = $build($storeOut, $logger(true, ['as-d'], $storeOut, []));
    $serviceOut->addCandidate($ebTeam, '2026-07', 9, 'as-d', 'test-eb');
    $logOut = $storeOut->listDpaLogForSlot(9);
    $assertSame('outside', $logOut[0]['capacity_check'] ?? null, 'Ohne überlappende Kapazitätsmeldung muss outside geloggt werden.');

    // Ohne Logger (null) bleibt der Service unverändert funktionsfähig.
    $storeNull = new DpaFakeStore();
    $serviceNull = $build($storeNull, null);
    $serviceNull->addCandidate($ebTeam, '2026-07', 9, 'as-d', 'test-eb');
    $assertSame(1, count($storeNull->added), 'Ohne Logger muss die Zuweisung normal gespeichert werden.');
    $assertSame([], $storeNull->dpaLog, 'Ohne Logger darf nichts geloggt werden.');

    echo "ScheduleServiceDpaLogTest: OK\n";
}
