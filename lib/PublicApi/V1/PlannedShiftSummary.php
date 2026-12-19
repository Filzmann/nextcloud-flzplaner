<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\PublicApi\V1;

use InvalidArgumentException;

/**
 * Öffentlicher V1-Vertrag: aggregierte Soll-Schichtzahl eines Teams in einem Planungsmonat
 * (Wert Objekt). Enthält bewusst keine personenbezogenen Angaben — nur Team-Code, Monat
 * und die Anzahl aktiver Schicht-Slots.
 */
final class PlannedShiftSummary {
    public const CONTRACT_VERSION = Contract::VERSION;

    public function __construct(
        private string $teamCode,
        private string $month,
        private int $plannedShifts,
    ) {
        if (trim($teamCode) === '' || strlen($teamCode) > 100) throw new InvalidArgumentException('Ungültiger Team-Code.');
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) throw new InvalidArgumentException('Ungültiger Planungsmonat.');
        if ($plannedShifts < 0) throw new InvalidArgumentException('Soll-Schichtzahl darf nicht negativ sein.');
        $this->teamCode = trim($teamCode);
    }

    public function contractVersion(): string { return self::CONTRACT_VERSION; }
    public function teamCode(): string { return $this->teamCode; }
    public function month(): string { return $this->month; }
    public function plannedShifts(): int { return $this->plannedShifts; }

    /** @return array{teamCode:string,month:string,plannedShifts:int} */
    public function toArray(): array {
        return [
            'teamCode' => $this->teamCode,
            'month' => $this->month,
            'plannedShifts' => $this->plannedShifts,
        ];
    }
}
