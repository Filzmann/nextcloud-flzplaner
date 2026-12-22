<?php

declare(strict_types=1);

namespace OCA\FlzKapazitaet\PublicApi\V1;

use DateTimeImmutable;

/** Test-Stub des PlannedLoadQueryEvent: Provider hängt PlannedLoadInterval-Objekte an. */
final class PlannedLoadQueryEvent extends \OCP\EventDispatcher\Event
{
    /** @var list<PlannedLoadInterval> */
    private array $loads = [];

    public function __construct(
        private DateTimeImmutable $start,
        private DateTimeImmutable $end,
        private array $employeeUids,
    )
    {
        parent::__construct();
    }

    public function start(): DateTimeImmutable { return $this->start; }
    public function end(): DateTimeImmutable { return $this->end; }
    /** @return list<string> */
    public function employeeUids(): array { return $this->employeeUids; }

    public function add(PlannedLoadInterval $load): void
    {
        if (!in_array($load->employeeUid(), $this->employeeUids, true)) return;
        if (!$load->overlaps($this->start, $this->end)) return;
        $this->loads[] = $load;
    }

    /** @return list<PlannedLoadInterval> */
    public function loads(): array
    {
        return $this->loads;
    }
}
