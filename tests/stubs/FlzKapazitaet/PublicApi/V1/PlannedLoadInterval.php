<?php

declare(strict_types=1);

namespace OCA\FlzKapazitaet\PublicApi\V1;

use DateTimeImmutable;

/** Test-Stub des PlannedLoadInterval (Semantik wie im echten Vertrag). */
final class PlannedLoadInterval
{
    public function __construct(
        private string $employeeUid,
        private string $source,
        private DateTimeImmutable $start,
        private DateTimeImmutable $end,
        private int $hoursHundredths,
        private ?int $days = null,
    )
    {
    }

    public function employeeUid(): string { return $this->employeeUid; }
    public function source(): string { return $this->source; }
    public function start(): DateTimeImmutable { return $this->start; }
    public function end(): DateTimeImmutable { return $this->end; }
    public function hoursHundredths(): int { return $this->hoursHundredths; }
    public function days(): ?int { return $this->days; }

    public function overlaps(DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        return $start < $this->end && $end > $this->start;
    }
}
