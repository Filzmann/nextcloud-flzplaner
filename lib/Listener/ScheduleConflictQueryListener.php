<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Listener;

use DateTimeImmutable;
use DateTimeZone;
use OCA\FlzPlaner\Repository\ShiftPlanRepository;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/** Veröffentlicht aktive Assistenzzuweisungen read-only über die öffentliche Konflikt-API. */
final class ScheduleConflictQueryListener implements IEventListener {
    public function __construct(private ShiftPlanRepository $plans) {}

    public function handle(Event $event): void {
        // Nur verarbeiten, wenn die Event-Klasse existiert
        if (!class_exists('OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflictQueryEvent')
            || !$event instanceof $event) {
            // Ursprüngliche Event-Klasse wird nicht verwendet, überspringen
            return;
        }

        $timezone = new DateTimeZone('UTC');
        foreach ($this->plans->candidateIntervalsForEmployee($event->employeeUid(), $event->start(), $event->end()) as $row) {
            if ((bool)($row['fixed_deleted'] ?? false)) continue;
            $start = new DateTimeImmutable((string)$row['work_date'] . ' ' . (string)$row['starts_at'], $timezone);
            $end = new DateTimeImmutable((string)$row['work_date'] . ' ' . (string)$row['ends_at'], $timezone);
            if ($end <= $start) $end = $end->modify('+1 day');
            if ($start >= $event->end() || $end <= $event->start()) continue;

            // Nur ScheduleConflict hinzufügen, wenn die Klasse existiert
            if (class_exists('OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflict')) {
                $scheduleConflictClass = 'OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflict';
                $event->add(new $scheduleConflictClass('shift', $start, $end, 'Assistenz', 'flzplaner'));
            }
        }
    }
}
