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
    require_once __DIR__ . '/../bootstrap.php';

    use OCA\FlzKapazitaet\PublicApi\V1\PlannedLoadInterval;
    use OCA\FlzKapazitaet\PublicApi\V1\PlannedLoadQueryEvent;
    use OCA\FlzPlaner\Listener\PlannedLoadQueryListener;
    use OCA\FlzPlaner\Repository\ShiftPlanRepository;

    /*
     * Invariante: Der Listener beantwortet PlannedLoadQueryEvent (flz_kapazitaet V1)
     * read-only mit einer PlannedLoadInterval je aktiver EB-Zuweisung im Zeitraum —
     * Quelle „flzplaner", Dauer in Hundertstel Stunden, Über-Nacht-Segmente auf den
     * Folgetag gerechnet. Ohne ladbare Vertragsklassen bleibt der Event unbeantwortet.
     */
    $fail = static function (string $message): void { throw new RuntimeException($message); };
    $assertSame = static function (mixed $expected, mixed $actual, string $message) use ($fail): void {
        if ($expected !== $actual) $fail($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    };

    final class PlannedLoadPlanRepositoryFake extends ShiftPlanRepository {
        /** @var array<string, list<array{work_date:string,starts_at:string,ends_at:string}>> */
        public array $intervals = [];

        public function __construct() {}

        public function candidateIntervalsForEmployee(string $employeeUid, DateTimeImmutable $start, DateTimeImmutable $end): array {
            return $this->intervals[$employeeUid] ?? [];
        }
    }

    $repo = new PlannedLoadPlanRepositoryFake();
    $repo->intervals = [
        'alice' => [
            ['work_date' => '2026-11-10', 'starts_at' => '08:00', 'ends_at' => '14:00'], // 6 h = 600
            ['work_date' => '2026-11-20', 'starts_at' => '20:00', 'ends_at' => '08:00'], // über Nacht: 12 h = 1200
        ],
        'bob' => [
            ['work_date' => '2026-11-12', 'starts_at' => '10:00', 'ends_at' => '11:00'], // 1 h = 100
        ],
    ];

    $listener = new PlannedLoadQueryListener($repo);
    $event = new PlannedLoadQueryEvent(new DateTimeImmutable('2026-11-01T00:00:00+00:00'), new DateTimeImmutable('2026-12-01T00:00:00+00:00'), ['alice', 'bob']);
    $listener->handle($event);

    $loads = $event->loads();
    $assertSame(3, count($loads), 'Jede Zuweisung im Zeitraum muss gemeldet werden.');
    $byUid = [];
    foreach ($loads as $load) {
        $byUid[$load->employeeUid()][] = $load;
    }
    $assertSame([600, 1200], array_map(static fn(PlannedLoadInterval $l): int => $l->hoursHundredths(), $byUid['alice']), 'Dauern müssen in Hundertstel Stunden gemeldet werden (inkl. Über-Nacht).');
    $assertSame('flzplaner', $byUid['alice'][0]->source(), 'Die Quelle muss flzplaner sein.');
    $assertSame('2026-11-21T08:00:00+00:00', $byUid['alice'][1]->end()->format(DATE_ATOM), 'Über-Nacht-Ende muss am Folgetag liegen.');
    $assertSame(100, $byUid['bob'][0]->hoursHundredths(), 'Bob meldet nur seine eigene Zuweisung.');

    // Außerhalb des Abfragezeitraums: keine Meldung.
    $empty = new PlannedLoadQueryEvent(new DateTimeImmutable('2026-12-01T00:00:00+00:00'), new DateTimeImmutable('2027-01-01T00:00:00+00:00'), ['alice']);
    $listener->handle($empty);
    $assertSame([], $empty->loads(), 'Zuweisungen außerhalb des Zeitraums dürfen nicht gemeldet werden.');

    // Provider fehlt (Vertragsklassen nicht ladbar): Event bleibt unbeantwortet, kein Fehler.
    $noProvider = new class($repo) extends PlannedLoadQueryListener {
        protected function providerAvailable(): bool { return false; }
    };
    $guard = new PlannedLoadQueryEvent(new DateTimeImmutable('2026-11-01T00:00:00+00:00'), new DateTimeImmutable('2026-12-01T00:00:00+00:00'), ['alice']);
    $noProvider->handle($guard);
    $assertSame([], $guard->loads(), 'Ohne ladbare Vertragsklassen darf nichts gemeldet werden.');

    echo "PlannedLoadQueryListenerTest: OK\n";
}
