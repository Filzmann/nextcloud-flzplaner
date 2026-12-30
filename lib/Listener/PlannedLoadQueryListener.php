<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Listener;

use DateTimeImmutable;
use DateTimeZone;
use OCA\FlzPlaner\Repository\ShiftPlanRepository;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Meldet die eigenen geplanten EB-Zuweisungen (aktivierte Slots mit Kandidat)
 * als PlannedLoadInterval an flz_kapazitaet (öffentlicher planned-load-V1-Vertrag),
 * damit die DPA-Absicherung um bereits geplante Stunden gekürzt werden kann.
 * Read-only: es werden keine Planungsdaten verändert; ohne ladbare
 * Vertragsklassen (flz_kapazitaet nicht installiert) bleibt der Event unbeantwortet.
 */
class PlannedLoadQueryListener implements IEventListener {
    private const SOURCE = 'flzplaner';

    public function __construct(private ShiftPlanRepository $plans) {}

    /**
     * Seam: Überschreibbar für Tests, um den „Provider fehlt"-Zweig zu testen.
     */
    protected function providerAvailable(): bool
    {
        return class_exists('OCA\\FlzKapazitaet\\PublicApi\\V1\\PlannedLoadQueryEvent')
            && class_exists('OCA\\FlzKapazitaet\\PublicApi\\V1\\PlannedLoadInterval');
    }

    public function handle(Event $event): void {
        if (!$this->providerAvailable()) return;
        if (!$event instanceof \OCA\FlzKapazitaet\PublicApi\V1\PlannedLoadQueryEvent) return;

        $utc = new DateTimeZone('UTC');
        foreach ($event->employeeUids() as $uid) {
            foreach ($this->plans->candidateIntervalsForEmployee($uid, $event->start(), $event->end()) as $row) {
                $start = new DateTimeImmutable($row['work_date'] . ' ' . $row['starts_at'] . ':00', $utc);
                $end = new DateTimeImmutable($row['work_date'] . ' ' . $row['ends_at'] . ':00', $utc);
                if ($end <= $start) {
                    // Über-Nacht-Segment: endet am Folgetag.
                    $end = $end->modify('+1 day');
                }
                $hundredths = (int)round(($end->getTimestamp() - $start->getTimestamp()) / 36);
                if ($hundredths <= 0) continue;
                $event->add(new \OCA\FlzKapazitaet\PublicApi\V1\PlannedLoadInterval($uid, self::SOURCE, $start, $end, $hundredths));
            }
        }
    }
}
