<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use OCA\FlzPlaner\Model\ShiftSlot;
use OCA\FlzPlaner\Model\Team;
use OCA\FlzPlaner\Service\FixedShiftService;
use OCA\FlzPlaner\Service\PlanerPermissionPolicy;
use OCA\FlzPlaner\Service\ShiftConfigService;
use OCA\FlzPlaner\Service\WorkloadPreferenceService;
use OCA\FlzPlaner\Store\ShiftPlanStore;
use function OCA\FlzPlaner\Tests\assertSameValue;

final class FixedShiftVisibilityStoreFake extends ShiftPlanStore {
    public array $rules = [];
    public array $materialized = [];
    public array $assignments = [];
    public function __construct() {}
    public function regularShiftRulesForTeam(string $teamCode): array { return $this->rules; }
    public function materializeFixedCandidate(int $slotId, string $uid): void { $this->materialized[] = compact('slotId', 'uid'); }
    public function markFixedCandidateDeleted(int $slotId, string $uid): bool { return true; }
    public function candidatesForSlotIds(array $slotIds): array { return []; }
    public function candidateDates(string $teamCode, string $from, string $to): array { return $this->assignments; }
    public function workloadLimitsForTeam(string $teamCode): array { return []; }
}

$assistants = [
    ['uid'=>'a','displayName'=>'A','isEb'=>false,'canReceiveShifts'=>true],
    ['uid'=>'gone','displayName'=>'Nicht mehr zuteilbar','isEb'=>false,'canReceiveShifts'=>false],
];
$settings = ['shifts'=>[
    ['key'=>'early','label'=>'Früh','startsAt'=>'08:00','endsAt'=>'14:10','enabled'=>true],
    ['key'=>'late','label'=>'Spät','startsAt'=>'14:00','endsAt'=>'20:00','enabled'=>true],
]];
$team = new Team('A1','ASN-A1','Team A1',$assistants,false,$settings,PlanerPermissionPolicy::TEAM_MEMBER_PERMISSIONS);

$store = new FixedShiftVisibilityStoreFake();
$store->rules = [
    ['userUid'=>'a','weekday'=>1,'segmentKey'=>'early'],
];
$fixedShifts = new FixedShiftService($store, new ShiftConfigService());

// Anforderung: Im Urlaub wird keine Festschicht vergeben (nicht materialisiert).
$slots = [
    new ShiftSlot(10,'A1','2026-09','2026-09-07','early','Früh','08:00','14:10',true),
    new ShiftSlot(11,'A1','2026-09','2026-09-07','late','Spät','14:00','20:00',true),
];
$fixedShifts->materializeMonth($team, $slots, ['2026-09-07|early'=>['a'=>true]]);
assertSameValue([], $store->materialized, 'Eine Festschicht an einem Urlaubstag darf nicht vergeben werden.');

// Anforderung: Dieselbe Urlaubsschicht darf auch nicht mitzählen; ebenso wenig eine
// entfernte (fixed_deleted) Festschicht oder Regeln nicht zuteilbarer Personen.
$workloadStore = new FixedShiftVisibilityStoreFake();
$workloadStore->rules = [
    ['userUid'=>'a','weekday'=>1,'segmentKey'=>'early'],
    ['userUid'=>'gone','weekday'=>1,'segmentKey'=>'early'],
];
$workloadStore->assignments = [
    ['assistant_uid'=>'a','work_date'=>'2026-09-14','segment_key'=>'early','assignment_source'=>'regular','fixed_deleted'=>true],
];
$unavailable = [
    '2026-09-07|early' => ['a' => true],
    '2026-09-21|early' => ['a' => true],
    '2026-09-28|early' => ['a' => true],
];
$workload = (new WorkloadPreferenceService($workloadStore))->overview($team, '2026-09', 'a', $unavailable);
// September 2026 hat 4 Montage; 3 davon Urlaub, 1 entfernt -> 0 mitgezählt.
assertSameValue(0, $workload[0]['monthCount'] ?? null, 'Urlaubs- und entfernte Festschichten dürfen nicht mitzählen.');
assertSameValue(['a'], array_column($workload, 'uid'), 'Nicht zuteilbare Personen erhalten keine Auslastungszeile und zählen nicht mit.');

// Ohne Urlaub zählen die Regel-Vorkommen normal mit.
$workloadFull = (new WorkloadPreferenceService($workloadStore))->overview($team, '2026-09', 'a');
assertSameValue(3, $workloadFull[0]['monthCount'] ?? null, 'Ohne Urlaub zählen 3 der 4 Montage (eine ist entfernt).');

echo "FlzPlaner fixed shift visibility tests passed\n";
