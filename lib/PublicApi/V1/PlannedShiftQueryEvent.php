<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\PublicApi\V1;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCP\EventDispatcher\Event;

/**
 * Zweck: Fragt aktivierte Provider synchron nach aggregierten Soll-Schichtzahlen
 * (geplante aktive Schicht-Slots) je Team und Planungsmonat eines Zeitraums.
 * Zusammenspiel: Konsumenten (z. B. flz_prognose) dispatchen das Event; der Provider
 * (flzplaner) fügt ausschließlich passende PlannedShiftSummary-Objekte hinzu.
 * Vertrag: Ohne installierten Provider (class_exists schlägt fehl) bleibt das Ergebnis
 * leer — ein gültiger Standalone-Zustand. Leer übergebene Team-Liste bedeutet „alle Teams“.
 */
final class PlannedShiftQueryEvent extends Event {
    /** @var array<string,true>|null null = alle Teams */
    private ?array $teams;
    /** @var list<PlannedShiftSummary> */
    private array $summaries = [];

    /** @param list<string> $teamCodes */
    public function __construct(private DateTimeImmutable $start, private DateTimeImmutable $end, array $teamCodes = []) {
        parent::__construct();
        if ($start >= $end) throw new InvalidArgumentException('Ungültiger Abfragezeitraum.');
        $teamCodes = array_values(array_unique(array_filter(array_map('strval', $teamCodes))));
        $this->teams = $teamCodes === [] ? null : array_fill_keys($teamCodes, true);
    }

    public function start(): DateTimeImmutable { return $this->start; }
    public function end(): DateTimeImmutable { return $this->end; }
    /** @return list<string> */
    public function teamCodes(): array { return $this->teams === null ? [] : array_keys($this->teams); }
    public function allTeams(): bool { return $this->teams === null; }

    public function add(PlannedShiftSummary $summary): void {
        if ($this->teams !== null && !isset($this->teams[$summary->teamCode()])) return;
        if (!$this->monthOverlaps($summary->month())) return;
        $this->summaries[] = $summary;
    }

    /** @return list<PlannedShiftSummary> */
    public function summaries(): array { return $this->summaries; }

    private function monthOverlaps(string $month): bool {
        $monthStart = new DateTimeImmutable($month . '-01 00:00:00', new DateTimeZone('UTC'));
        $monthEnd = $monthStart->modify('first day of next month');
        return $this->start < $monthEnd && $this->end > $monthStart;
    }
}
