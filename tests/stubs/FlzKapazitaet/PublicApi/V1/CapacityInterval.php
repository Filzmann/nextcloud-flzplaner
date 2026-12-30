<?php

declare(strict_types=1);

namespace OCA\FlzKapazitaet\PublicApi\V1;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Test-Stub des Kapazitätsintervalls. coversShift implementiert die
 * Abgleichregel vereinfacht (Kalendertag in lokaler Zeitzone; frueh/spaet
 * nach Startstunde, tag/nacht über Mitternachtsanteil) — die echte Regel
 * wird in flz_kapazitaet getestet.
 */
final class CapacityInterval
{
    public function __construct(
        private string $employeeUid,
        private string $day,
        private string $restriction = '',
    )
    {
    }

    public function employeeUid(): string { return $this->employeeUid; }
    public function day(): string { return $this->day; }
    public function restriction(): string { return $this->restriction; }

    public function overlaps(DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        $dayStart = new DateTimeImmutable($this->day . ' 00:00:00', new DateTimeZone('UTC'));
        return $start < $dayStart->modify('+1 day') && $end > $dayStart;
    }

    public function coversShift(DateTimeImmutable $start, DateTimeImmutable $end, string $timezone): bool
    {
        if ($end <= $start) return false;
        $z = new DateTimeZone($timezone);
        if ($start->setTimezone($z)->format('Y-m-d') !== $this->day) return false;
        $r = strtolower(trim($this->restriction));
        if ($r === '') return true;
        $hour = (int)$start->setTimezone($z)->format('G');
        $night = $end->setTimezone($z)->format('Y-m-d') !== $start->setTimezone($z)->format('Y-m-d')
            || $hour >= 22 || (int)$end->setTimezone($z)->format('G') <= 6 && $end->setTimezone($z)->format('Y-m-d') !== $start->setTimezone($z)->format('Y-m-d');
        foreach (explode(',', $r) as $part) {
            $part = trim($part);
            $matches = match ($part) {
                'frueh' => $hour < 12,
                'spaet' => $hour >= 12,
                'nacht' => $night,
                'tag' => !$night,
                default => false,
            };
            if ($matches) return true;
        }
        return false;
    }
}
