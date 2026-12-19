<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) { class Event { public function __construct() {} } }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\PublicApi\V1\AcuteShiftTeam;
    use OCA\FlzPlaner\PublicApi\V1\Contract;
    use OCA\FlzPlaner\PublicApi\V1\PlannedShiftQueryEvent;
    use OCA\FlzPlaner\PublicApi\V1\PlannedShiftSummary;

    $fail = static function (string $message): void { throw new RuntimeException($message); };

    // --- Versionshandshake: Contract-Klasse mit APP_ID/VERSION/supports ---
    if (Contract::APP_ID !== 'flzplaner') $fail('Contract::APP_ID muss flzplaner sein.');
    if (Contract::VERSION !== '1.0') $fail('Contract::VERSION muss 1.0 sein.');
    if (!Contract::supports('1.0')) $fail('Contract::supports muss die eigene VERSION 1.0 bestätigen.');
    foreach (['', '0.9', '1.1', '1.0.0', '2.0'] as $version) {
        if (Contract::supports($version)) $fail('Contract::supports darf fremde Version nicht bestätigen: ' . $version);
    }

    // --- Öffentliche Wert-Objekte tragen die Vertragsversion (additive Kopplung an den Handshake) ---
    if (PlannedShiftSummary::CONTRACT_VERSION !== Contract::VERSION) $fail('PlannedShiftSummary::CONTRACT_VERSION muss Contract::VERSION entsprechen.');
    if ((new PlannedShiftSummary('team-a', '2026-12', 3))->contractVersion() !== Contract::VERSION) $fail('PlannedShiftSummary::contractVersion muss Contract::VERSION liefern.');
    if (AcuteShiftTeam::CONTRACT_VERSION !== Contract::VERSION) $fail('AcuteShiftTeam::CONTRACT_VERSION muss Contract::VERSION entsprechen.');
    if ((new AcuteShiftTeam('team-a', 'Team A', 'buero-1', [], []))->contractVersion() !== Contract::VERSION) $fail('AcuteShiftTeam::contractVersion muss Contract::VERSION liefern.');

    // --- Fail-closed-Fehlersemantik des Event-Vertrags ---
    $start = new DateTimeImmutable('2026-12-01T00:00:00+00:00');
    $end = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
    try {
        new PlannedShiftQueryEvent($end, $start);
        $fail('PlannedShiftQueryEvent darf invertierten Zeitraum nicht akzeptieren.');
    } catch (InvalidArgumentException) {
    }
    // Ohne Listener bleibt das Ergebnis leer — gültiger Standalone-Zustand, keine Rechte, keine Fallback-Daten.
    $event = new PlannedShiftQueryEvent($start, $end);
    if ($event->summaries() !== []) $fail('PlannedShiftQueryEvent muss ohne Listener leer bleiben (fail-closed).');
    $event->add(new PlannedShiftSummary('team-a', '2026-12', 8));
    if (count($event->summaries()) !== 1) $fail('Passende Summary muss aufgenommen werden.');
    // Nicht angefragte Teams und nicht überlappende Monate werden ignoriert.
    $filtered = new PlannedShiftQueryEvent($start, $end, ['team-a']);
    $filtered->add(new PlannedShiftSummary('team-b', '2026-12', 1));
    $filtered->add(new PlannedShiftSummary('team-a', '2027-06', 1));
    if ($filtered->summaries() !== []) $fail('Nicht angefragte Teams/Monate dürfen nicht aufgenommen werden.');

    // --- InvalidArgument bei manipulierten Werten ---
    foreach ([['', '2026-12', 1], ['team-a', '2026-1', 1], ['team-a', '2026-12', -1]] as $args) {
        try {
            new PlannedShiftSummary(...$args);
            $fail('PlannedShiftSummary akzeptiert ungültige Werte: ' . json_encode($args));
        } catch (InvalidArgumentException) {
        }
    }
    try {
        new AcuteShiftTeam('', 'Team A', 'buero-1', [], []);
        $fail('AcuteShiftTeam akzeptiert leeren Team-Code.');
    } catch (InvalidArgumentException) {
    }

    echo "PublicApiV1ContractTest: OK\n";
}
