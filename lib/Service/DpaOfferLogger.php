<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use DateTimeImmutable;
use OCA\FlzPlaner\Store\ShiftPlanStore;

/**
 * Mitloggen fremder EB-Zuweisungen (addCandidate) und Absagen
 * (removeCandidate) an DPA-AS mit Merkmal „D“ in flz_planer_dpa_log.
 * Fail-closed: ohne flz_dpa bzw. ohne erkanntes D-Merkmal wird nichts
 * geschrieben (Standalone bleibt der Log leer).
 */
final class DpaOfferLogger
{
    public function __construct(
        private readonly DpaDMarkService $dMark,
        private readonly ShiftPlanStore $store,
    )
    {
    }

    /** Fremde EB-Zuweisung eines Slots an eine Assistenz. */
    public function logAssignment(int $slotId, string $assistantUid, string $actorUid): void
    {
        $this->log($slotId, $assistantUid, 'offer', 'planer', null, $actorUid);
    }

    /** Absage/Entfernung einer fremden Zuweisung durch die EB. */
    public function logDecline(int $slotId, string $assistantUid, string $actorUid): void
    {
        $this->log($slotId, $assistantUid, 'offer', 'planer', 'declined', $actorUid);
    }

    private function log(int $slotId, string $assistantUid, string $kind, ?string $channel, ?string $outcome, string $actorUid): void
    {
        if (!$this->dMark->isDMarked($assistantUid))
        {
            return;
        }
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
        ]);
    }
}
