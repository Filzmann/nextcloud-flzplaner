<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use DateTimeImmutable;
use OCA\FlzPlaner\Store\ShiftPlanStore;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\Capacity\V1\CapacityQueryClient;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\Dpa\V1\DpaDMarkClient;

/**
 * Mitloggen fremder EB-Zuweisungen (addCandidate) und Absagen
 * (removeCandidate) an DPA-AS mit Merkmal „D“ in flz_planer_dpa_log.
 * Fail-closed: ohne flz_dpa bzw. ohne erkanntes D-Merkmal wird nichts
 * geschrieben (Standalone bleibt der Log leer).
 */
final class DpaOfferLogger
{
    public function __construct(
        private readonly DpaDMarkClient $dMark,
        private readonly ShiftPlanStore $store,
        private readonly CapacityQueryClient $capacityCheck,
    )
    {
    }

    /** Fremde EB-Zuweisung eines Slots an eine Assistenz. */
    public function logAssignment(int $slotId, string $assistantUid, string $actorUid, string $startsAt, string $endsAt): void
    {
        $this->log($slotId, $assistantUid, 'offer', 'planer', null, $actorUid, $startsAt, $endsAt);
    }

    /** Absage/Entfernung einer fremden Zuweisung durch die EB. */
    public function logDecline(int $slotId, string $assistantUid, string $actorUid, string $startsAt, string $endsAt): void
    {
        $this->log($slotId, $assistantUid, 'offer', 'planer', 'declined', $actorUid, $startsAt, $endsAt);
    }

    private function log(int $slotId, string $assistantUid, string $kind, ?string $channel, ?string $outcome, string $actorUid, string $startsAt, string $endsAt): void
    {
        if (!$this->dMark->isDMarked($assistantUid))
        {
            return;
        }
        // Korrelation mit den deklarierten Arbeitskapazitäten (flz_kapazitaet V1, fail-closed).
        $capacityCheck = $this->capacityCheck->check($assistantUid, new DateTimeImmutable($startsAt), new DateTimeImmutable($endsAt));
        $now = new DateTimeImmutable();
        $this->store->addDpaLog([
            'slot_id' => $slotId,
            'assistant_uid' => $assistantUid,
            'kind' => $kind,
            'channel' => $channel,
            'outcome' => $outcome,
            'actor_uid' => $actorUid,
            'occurred_at' => $now->format(DATE_ATOM),
            'created_at' => $now->format(DATE_ATOM),
            'capacity_check' => $capacityCheck,
            'capacity_hundredths' => $this->dMark->capacityFor($assistantUid),
        ]);
    }
}
