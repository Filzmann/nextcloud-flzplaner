<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    class Event { public function __construct() {} }
    interface IEventListener { public function handle(Event $event): void; }
}

namespace OCP {
    interface IDBConnection {}
}

namespace {
    require_once __DIR__ . '/bootstrap.php';

    use OCA\FlzPlaner\Listener\PlannedShiftQueryListener;
    use OCA\FlzPlaner\PublicApi\V1\PlannedShiftQueryEvent;
    use OCA\FlzPlaner\PublicApi\V1\PlannedShiftSummary;
    use OCA\FlzPlaner\Repository\ShiftPlanRepository;
    use function OCA\FlzPlaner\Tests\assertSameValue;

    final class PlannedShiftPlanRepositoryFake extends ShiftPlanRepository {
        /** @var array<string,int> teamCode|month => Anzahl aktiver Slots */
        public array $enabledSlots = [];

        public function __construct() {}

        public function distinctTeamCodes(): array {
            $teams = [];
            foreach (array_keys($this->enabledSlots) as $key) {
                $teams[substr((string)$key, 0, (int)strpos((string)$key, '|'))] = true;
            }
            return array_keys($teams);
        }

        public function countEnabledSlots(string $teamCode, string $month): int {
            return $this->enabledSlots[$teamCode . '|' . $month] ?? 0;
        }
    }

    $repo = new PlannedShiftPlanRepositoryFake();
    $repo->enabledSlots = [
        'team-a|2026-09' => 12,
        'team-a|2026-10' => 0,
        'team-b|2026-09' => 7,
    ];
    $listener = new PlannedShiftQueryListener($repo);

    // Alle Teams, September 2026
    $event = new PlannedShiftQueryEvent(
        new \DateTimeImmutable('2026-09-01T00:00:00+00:00'),
        new \DateTimeImmutable('2026-11-01T00:00:00+00:00')
    );
    $listener->handle($event);
    $rows = array_map(static fn(PlannedShiftSummary $s): array => $s->toArray(), $event->summaries());
    usort($rows, static fn(array $a, array $b): int => [$a['teamCode'], $a['month']] <=> [$b['teamCode'], $b['month']]);
    assertSameValue([
        ['teamCode' => 'team-a', 'month' => '2026-09', 'plannedShifts' => 12],
        ['teamCode' => 'team-a', 'month' => '2026-10', 'plannedShifts' => 0],
        ['teamCode' => 'team-b', 'month' => '2026-09', 'plannedShifts' => 7],
        ['teamCode' => 'team-b', 'month' => '2026-10', 'plannedShifts' => 0],
    ], $rows, 'Der Listener muss je Team und Monat im Zeitraum ausschließlich die aggregierte Slot-Anzahl melden (auch 0).');

    // Eingeschränkte Team-Liste und Überlappungsfilter
    $scoped = new PlannedShiftQueryEvent(
        new \DateTimeImmutable('2026-09-15T00:00:00+00:00'),
        new \DateTimeImmutable('2026-10-01T00:00:00+00:00'),
        ['team-b']
    );
    $listener->handle($scoped);
    $scopedRows = array_map(static fn(PlannedShiftSummary $s): array => $s->toArray(), $scoped->summaries());
    assertSameValue([
        ['teamCode' => 'team-b', 'month' => '2026-09', 'plannedShifts' => 7],
    ], $scopedRows, 'Bei Team-Einschränkung darf nur dieses Team gemeldet werden; angeschnittene Monate außerhalb des Zeitraums entfallen.');

    // Vertragsversion und Wert-Validierung
    $summary = new PlannedShiftSummary('team-a', '2026-09', 3);
    assertSameValue('1.0', $summary->contractVersion(), 'Der öffentliche Vertrag muss mit Version 1.0 ausgezeichnet sein.');
    foreach ([
        static fn(): PlannedShiftSummary => new PlannedShiftSummary('', '2026-09', 1),
        static fn(): PlannedShiftSummary => new PlannedShiftSummary('team-a', '2026-9', 1),
        static fn(): PlannedShiftSummary => new PlannedShiftSummary('team-a', '2026-09', -1),
    ] as $invalid) {
        $thrown = false;
        try { $invalid(); } catch (\InvalidArgumentException) { $thrown = true; }
        assertSameValue(true, $thrown, 'Ungültige Summary-Werte müssen abgelehnt werden.');
    }

    // Ungültiger Zeitraum wird abgelehnt
    $thrown = false;
    try {
        new PlannedShiftQueryEvent(
            new \DateTimeImmutable('2026-10-01T00:00:00+00:00'),
            new \DateTimeImmutable('2026-09-01T00:00:00+00:00')
        );
    } catch (\InvalidArgumentException) { $thrown = true; }
    assertSameValue(true, $thrown, 'Ein invertierter Abfragezeitraum muss abgelehnt werden.');

    // Fremd-Events werden ignoriert
    $other = new \OCP\EventDispatcher\Event();
    $before = count($event->summaries());
    $listener->handle($other);
    assertSameValue($before, count($event->summaries()), 'Fremde Events dürfen nicht verarbeitet werden.');

    // Registrierung in der Application nachweisen
    $application = (string)file_get_contents(__DIR__ . '/../lib/AppInfo/Application.php');
    assertSameValue(true, str_contains($application, 'PlannedShiftQueryEvent::class, PlannedShiftQueryListener::class'), 'Die Application muss den Listener für PlannedShiftQueryEvent registrieren.');
}
