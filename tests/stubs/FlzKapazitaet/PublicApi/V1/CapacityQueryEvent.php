<?php

declare(strict_types=1);

namespace OCA\FlzKapazitaet\PublicApi\V1;

use DateTimeImmutable;

/** Test-Stub des CapacityQueryEvent: Provider hängt CapacityInterval-Objekte an. */
final class CapacityQueryEvent
{
    /** @var list<CapacityInterval> */
    private array $capacities = [];

    public function __construct(
        private DateTimeImmutable $start,
        private DateTimeImmutable $end,
        private array $employeeUids,
    )
    {
    }

    public function start(): DateTimeImmutable { return $this->start; }
    public function end(): DateTimeImmutable { return $this->end; }

    public function add(CapacityInterval $capacity): void
    {
        if (!in_array($capacity->employeeUid(), $this->employeeUids, true)) return;
        $this->capacities[] = $capacity;
    }

    /** @return list<CapacityInterval> */
    public function capacities(): array
    {
        return $this->capacities;
    }
}
