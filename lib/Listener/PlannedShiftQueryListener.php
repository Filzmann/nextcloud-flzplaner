<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Listener;

use DateTimeImmutable;
use DateTimeZone;
use OCA\FlzPlaner\PublicApi\V1\PlannedShiftQueryEvent;
use OCA\FlzPlaner\PublicApi\V1\PlannedShiftSummary;
use OCA\FlzPlaner\Repository\ShiftPlanRepository;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Beantwortet PlannedShiftQueryEvent aus der eigenen Schichtplan-Tabelle. Liefert
 * ausschließlich Aggregationen (Team, Monat, Anzahl aktiver Slots) — keine
 * personenbezogenen Zuweisungen.
 */
final class PlannedShiftQueryListener implements IEventListener {
    public function __construct(private ShiftPlanRepository $plans) {}

    public function handle(Event $event): void {
        if (!$event instanceof PlannedShiftQueryEvent) return;
        $teamCodes = $event->allTeams() ? $this->plans->distinctTeamCodes() : $event->teamCodes();
        foreach ($teamCodes as $teamCode) {
            foreach ($this->monthsInRange($event->start(), $event->end()) as $month) {
                $event->add(new PlannedShiftSummary($teamCode, $month, $this->plans->countEnabledSlots($teamCode, $month)));
            }
        }
    }

    /** @return list<string> Planungsmonate (JJJJ-MM) im überlappenden Zeitraum */
    private function monthsInRange(DateTimeImmutable $start, DateTimeImmutable $end): array {
        $utc = new DateTimeZone('UTC');
        $months = [];
        $cursor = new DateTimeImmutable($start->format('Y-m-01') . ' 00:00:00', $utc);
        $last = new DateTimeImmutable($end->format('Y-m-01') . ' 00:00:00', $utc);
        while ($cursor <= $last) {
            $months[] = $cursor->format('Y-m');
            $cursor = $cursor->modify('first day of next month');
        }
        return $months;
    }
}
