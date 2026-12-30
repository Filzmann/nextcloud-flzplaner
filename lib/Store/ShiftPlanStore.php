<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Store;

use OCA\FlzPlaner\Model\DayNote;
use OCA\FlzPlaner\Model\ShiftCandidate;
use OCA\FlzPlaner\Model\ShiftSlot;
use OCA\FlzPlaner\Repository\ShiftPlanRepository;

class ShiftPlanStore {
    public function __construct(
        private ShiftPlanRepository $repository
    ) {
    }

    public function transactional(callable $operation): mixed {
        return $this->repository->transactional($operation);
    }

    public function slotsForMonth(string $teamCode, string $month): array {
        return ShiftSlot::get_all($this->repository->findSlotsForMonth($teamCode, $month));
    }

    public function slotForMonth(int $slotId, string $teamCode, string $month): ?ShiftSlot {
        $row = $this->repository->findSlot($slotId, $teamCode, $month);

        return ShiftSlot::get($row);
    }

    public function candidatesForSlotIds(array $slotIds): array {
        $rowsBySlot = $this->repository->candidatesForSlotIds($slotIds);
        $candidatesBySlot = [];

        foreach ($rowsBySlot as $slotId => $rows) {
            $candidatesBySlot[(int)$slotId] = ShiftCandidate::get_all($rows);
        }

        return $candidatesBySlot;
    }

    public function dayNotesForMonth(string $teamCode, string $month): array {
        $notes = [];
        foreach ($this->repository->dayNotes($teamCode, $month) as $workDate => $note) {
            $notes[(string)$workDate] = new DayNote($teamCode, (string)$workDate, (string)$note);
        }

        return $notes;
    }

    public function monthStatus(string $teamCode, string $month): string {
        return $this->repository->monthStatus($teamCode, $month) ?? 'draft';
    }

    public function ensureMonthStatus(string $teamCode, string $month, string $updatedByUid): void {
        $this->repository->ensureMonthStatus($teamCode, $month, $updatedByUid);
    }

    public function lockMonthStatus(string $teamCode, string $month, array $expectedStatuses): ?string {
        return $this->repository->lockMonthStatus($teamCode, $month, $expectedStatuses);
    }

    public function transitionMonthStatus(
        string $teamCode,
        string $month,
        string $expectedStatus,
        string $targetStatus,
        string $updatedByUid
    ): bool {
        return $this->repository->transitionMonthStatus(
            $teamCode,
            $month,
            $expectedStatus,
            $targetStatus,
            $updatedByUid
        );
    }

    public function insertSlot(
        string $teamCode,
        string $month,
        string $workDate,
        string $segmentKey,
        string $label,
        string $startsAt,
        string $endsAt,
        bool $enabled
    ): int {
        return $this->repository->insertSlot(
            $teamCode,
            $month,
            $workDate,
            $segmentKey,
            $label,
            $startsAt,
            $endsAt,
            $enabled
        );
    }

    public function updateSlotDefinition(int $slotId, string $label, string $startsAt, string $endsAt, bool $enabled): void {
        $this->repository->updateSlotDefinition($slotId, $label, $startsAt, $endsAt, $enabled);
    }

    public function addCandidate(int $slotId, string $assistantUid, string $createdByUid): void {
        $this->repository->addCandidate($slotId, $assistantUid, $createdByUid);
    }

    public function removeCandidate(int $slotId, string $assistantUid): void {
        $this->repository->removeCandidate($slotId, $assistantUid);
    }

    /**
     * DPA-Angebots-Log (Merkmal „D“): Eintrag in flz_planer_dpa_log.
     *
     * @param array{slot_id: int, assistant_uid: string, kind: string, channel: ?string, outcome: ?string, actor_uid: string, occurred_at: string, created_at: string} $row
     */
    public function addDpaLog(array $row): void {
        $this->repository->addDpaLog($row);
    }

    /** @return list<array<string, mixed>> */
    public function listDpaLogForSlot(int $slotId): array {
        return $this->repository->listDpaLogForSlot($slotId);
    }

    /** @return list<array<string, mixed>> */
    public function listDpaLogForAssistant(string $assistantUid): array {
        return $this->repository->listDpaLogForAssistant($assistantUid);
    }

    public function markFixedCandidateDeleted(int $slotId, string $assistantUid): bool {
        return $this->repository->markFixedCandidateDeleted($slotId, $assistantUid);
    }

    public function materializeFixedCandidate(int $slotId, string $assistantUid): void {
        $this->repository->materializeFixedCandidate($slotId, $assistantUid);
    }

    public function regularShiftRulesForTeam(string $teamCode): array {
        return array_map(static fn(array $row): array => [
            'userUid' => (string)$row['user_uid'],
            'weekday' => (int)$row['weekday'],
            'segmentKey' => (string)$row['segment_key'],
        ], $this->repository->regularShiftRulesForTeam($teamCode));
    }

    public function replaceRegularShiftRules(string $teamCode, string $uid, array $rules): void {
        $this->repository->replaceRegularShiftRules($teamCode, $uid, $rules);
    }

    public function fixedConflictReports(array $slotIds): array {
        return $this->repository->fixedConflictReports($slotIds);
    }

    public function reportFixedConflict(int $slotId, string $uid): void {
        $this->repository->reportFixedConflict($slotId, $uid);
    }

    public function resolveFixedConflict(int $slotId, string $keptUid, string $resolvedByUid): void {
        $this->repository->resolveFixedConflict($slotId, $keptUid, $resolvedByUid);
    }

    public function candidateForSlot(int $slotId, string $assistantUid): ?ShiftCandidate {
        return ShiftCandidate::get($this->repository->findCandidate($slotId, $assistantUid));
    }

    public function deletedFixedSlotIds(array $slotIds,string $uid): array {
        return $this->repository->deletedFixedSlotIds($slotIds,$uid);
    }

    public function updateCandidateMetadata(int $slotId, string $assistantUid, string $preference, string $note): bool {
        return $this->repository->updateCandidateMetadata($slotId, $assistantUid, $preference, $note);
    }

    public function workloadLimitsForTeam(string $teamCode): array {
        $result = [];
        foreach ($this->repository->workloadLimitsForTeam($teamCode) as $uid => $row) {
            $result[(string)$uid] = [
                'weeklyMin' => isset($row['weekly_min']) ? (int)$row['weekly_min'] : null,
                'weeklyMax' => isset($row['weekly_max']) ? (int)$row['weekly_max'] : null,
                'monthlyMin' => isset($row['monthly_min']) ? (int)$row['monthly_min'] : null,
                'monthlyMax' => isset($row['monthly_max']) ? (int)$row['monthly_max'] : null,
            ];
        }
        return $result;
    }

    public function saveWorkloadLimits(string $teamCode, string $uid, array $limits): void {
        $this->repository->saveWorkloadLimits($teamCode, $uid, $limits);
    }

    public function candidateDates(string $teamCode, string $from, string $to): array {
        return $this->repository->candidateDates($teamCode, $from, $to);
    }

    /** @return list<array<string,mixed>> aktive Zuweisungen des Assistenten (Export „Alle meine Einsätze") */
    public function assignmentsForAssistant(string $assistantUid): array {
        return $this->repository->findAssignmentsByAssistantUid($assistantUid);
    }

    public function saveDayNote(string $teamCode, string $workDate, string $note, string $updatedByUid): void {
        $this->repository->saveDayNote($teamCode, $workDate, $note, $updatedByUid);
    }

    public function deleteDayNote(string $teamCode, string $workDate): void {
        $this->repository->deleteDayNote($teamCode, $workDate);
    }
}
